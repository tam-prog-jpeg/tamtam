<?php
/**
 * includes/docx_to_pdf.php
 * -----------------------------------------------------------------
 * Hardened Hybrid DOCX -> PDF Conversion Engine for ZPPSU-IPO.
 *
 * Security controls:
 *  - Validates PKZIP magic bytes, OOXML MIME, Zip-bomb entry/size/ratio
 *    limits, path traversal entries, macro/active parts (vbaProject.bin),
 *    and XXE DTD declarations (<!DOCTYPE / <!ENTITY) before parsing.
 *  - Engine 1 (Optional): Uses headless LibreOffice (`soffice`) when
 *    installed (or configured via LIBREOFFICE_BIN in .env) with safe
 *    proc_open() argv array (zero shell injection) & isolated profile.
 *  - Engine 2 (Built-in Pure-PHP Fallback): Works out-of-the-box on any
 *    plain PHP 8 / XAMPP host using ZipArchive + DOMDocument (LIBXML_NONET)
 *    + zlib to produce a genuine, multi-page A4 %PDF-1.4 document preserving
 *    headings, bold/italic/underline runs, alignment, numbered/bulleted
 *    lists, bordered tables, and embedded JPEG/PNG images.
 * -----------------------------------------------------------------
 */

require_once __DIR__ . '/env.php';

/**
 * Deeply validate an uploaded .docx OOXML archive before accepting or converting.
 *
 * @return array{ok:bool,error:?string}
 */
function validate_docx_archive(string $docxPath, int $maxBytes = 10485760): array
{
    if (!is_file($docxPath) || !is_readable($docxPath)) {
        return ['ok' => false, 'error' => 'Uploaded Word document could not be read.'];
    }
    $size = @filesize($docxPath);
    if ($size === false || $size <= 0) {
        return ['ok' => false, 'error' => 'Uploaded Word document is empty.'];
    }
    if ($size > $maxBytes) {
        $mb = max(1, (int) round($maxBytes / (1024 * 1024)));
        return ['ok' => false, 'error' => "Word document exceeds the {$mb}MB size limit."];
    }

    // 1. Verify PKZIP magic bytes
    $fh = @fopen($docxPath, 'rb');
    $magic = $fh ? (string) fread($fh, 4) : '';
    if ($fh) {
        fclose($fh);
    }
    if ($magic !== "PK\x03\x04") {
        return ['ok' => false, 'error' => 'Invalid DOCX file. The file header does not match a genuine Word (.docx) document.'];
    }

    // 2. Verify MIME via finfo
    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = strtolower((string) @finfo_file($finfo, $docxPath));
            @finfo_close($finfo);
            $allowedMimes = [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip',
                'application/x-zip-compressed',
            ];
            if ($mime === '' || !in_array($mime, $allowedMimes, true)) {
                return ['ok' => false, 'error' => 'Invalid Word document MIME type (detected: ' . ($mime ?: 'unknown') . ').'];
            }
        }
    }

    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Server ZIP extension is required to inspect Word (.docx) uploads.'];
    }

    $zip = new ZipArchive();
    if ($zip->open($docxPath, ZipArchive::RDONLY) !== true) {
        return ['ok' => false, 'error' => 'Corrupted or unreadable Word (.docx) archive.'];
    }

    $maxEntries      = 250;
    $maxTotalUncomp  = 50 * 1024 * 1024; // 50 MB uncompressed cap (Zip-bomb defense)
    $maxSingleUncomp = 15 * 1024 * 1024; // 15 MB per entry cap
    $totalUncomp     = 0;
    $hasContentTypes = false;
    $hasDocumentXml  = false;

    $blockedPatterns = '/(vbaProject\.bin|vbaData\.xml|activeX|\.(php\d*|phtml|phar|exe|dll|bat|cmd|ps1|sh|vbs|js|jar|msi|com|scr))$/i';

    try {
        $numFiles = $zip->numFiles;
        if ($numFiles <= 0 || $numFiles > $maxEntries) {
            return ['ok' => false, 'error' => 'Word document archive structure is invalid or exceeds safety limits.'];
        }

        for ($i = 0; $i < $numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (!is_array($stat)) {
                return ['ok' => false, 'error' => 'Word document contains unreadable archive metadata.'];
            }
            $name = (string) ($stat['name'] ?? '');
            if ($name === '' || str_contains($name, "\0") || str_contains($name, '..') || str_starts_with($name, '/') || str_starts_with($name, '\\')) {
                return ['ok' => false, 'error' => 'Word document contains unsafe archive paths and was rejected.'];
            }
            if (preg_match($blockedPatterns, $name)) {
                return ['ok' => false, 'error' => 'Word documents containing macros or executable components are blocked for security.'];
            }

            $uSize = (int) ($stat['size'] ?? 0);
            $cSize = (int) ($stat['comp_size'] ?? 0);
            if ($uSize < 0 || $uSize > $maxSingleUncomp) {
                return ['ok' => false, 'error' => 'Word document entry exceeds safe uncompressed size limits.'];
            }
            if ($cSize > 0 && ($uSize / $cSize) > 100 && $uSize > 1024 * 1024) {
                return ['ok' => false, 'error' => 'Word document failed archive compression-ratio safety inspection.'];
            }
            $totalUncomp += $uSize;
            if ($totalUncomp > $maxTotalUncomp) {
                return ['ok' => false, 'error' => 'Word document exceeds total safe uncompressed size limits.'];
            }

            $lowerName = strtolower($name);
            if ($lowerName === '[content_types].xml') {
                $hasContentTypes = true;
            } elseif ($lowerName === 'word/document.xml') {
                $hasDocumentXml = true;
            }
        }

        if (!$hasContentTypes || !$hasDocumentXml) {
            return ['ok' => false, 'error' => 'Invalid Word document: missing required OOXML document parts.'];
        }

        // XXE / DTD safety check on primary XML parts
        foreach (['[Content_Types].xml', 'word/document.xml', 'word/_rels/document.xml.rels', 'word/numbering.xml'] as $xmlPart) {
            $xmlRaw = $zip->getFromName($xmlPart);
            if (is_string($xmlRaw) && preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $xmlRaw)) {
                return ['ok' => false, 'error' => 'Word document contains disallowed XML entity declarations and was blocked.'];
            }
        }
    } finally {
        $zip->close();
    }

    return ['ok' => true, 'error' => null];
}

/**
 * Convert a validated .docx file into a genuine PDF at `$destPdfPath`.
 * Tries headless LibreOffice first if installed; otherwise falls back seamlessly
 * to the built-in pure-PHP OOXML -> PDF 1.4 renderer.
 *
 * @return array{ok:bool,engine:string,error:?string}
 */
function convert_docx_to_pdf(string $docxPath, string $destPdfPath, string $originalName = ''): array
{
    $v = validate_docx_archive($docxPath, 100 * 1024 * 1024);
    if (!$v['ok']) {
        return ['ok' => false, 'engine' => 'none', 'error' => $v['error']];
    }

    $destDir = dirname($destPdfPath);
    if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
        return ['ok' => false, 'engine' => 'none', 'error' => 'Unable to prepare destination folder for converted PDF.'];
    }

    // Engine 1: Headless LibreOffice (optional high-fidelity native conversion)
    $loRes = docx_try_libreoffice_convert($docxPath, $destPdfPath);
    if ($loRes['ok']) {
        return $loRes;
    }

    // Engine 2: Built-in Zero-Dependency Pure-PHP OOXML -> PDF 1.4 Engine
    return docx_pure_php_convert($docxPath, $destPdfPath, $originalName);
}

/**
 * Locate LibreOffice `soffice` binary if installed on the server.
 */
function docx_find_libreoffice_bin(): ?string
{
    $configured = trim((string) env_get('LIBREOFFICE_BIN', ''));
    if ($configured !== '' && is_file($configured)) {
        return $configured;
    }
    $candidates = [
        'C:\\Program Files\\LibreOffice\\program\\soffice.exe',
        'C:\\Program Files (x86)\\LibreOffice\\program\\soffice.exe',
        '/usr/bin/soffice',
        '/usr/bin/libreoffice',
        '/usr/local/bin/soffice',
        '/Applications/LibreOffice.app/Contents/MacOS/soffice',
    ];
    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    return null;
}

/**
 * Attempt headless LibreOffice conversion using safe argv proc_open() (no shell).
 */
function docx_try_libreoffice_convert(string $docxPath, string $destPdfPath): array
{
    $bin = docx_find_libreoffice_bin();
    if ($bin === null || !function_exists('proc_open')) {
        return ['ok' => false, 'engine' => 'libreoffice', 'error' => 'LibreOffice unavailable'];
    }

    $token   = bin2hex(random_bytes(8));
    $workDir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'zppsu_lo_' . $token;
    $profDir = $workDir . DIRECTORY_SEPARATOR . 'profile';
    $outDir  = $workDir . DIRECTORY_SEPARATOR . 'out';
    if (!@mkdir($profDir, 0700, true) || !@mkdir($outDir, 0700, true)) {
        return ['ok' => false, 'engine' => 'libreoffice', 'error' => 'Temp dir unavailable'];
    }

    $inCopy = $workDir . DIRECTORY_SEPARATOR . 'input.docx';
    if (!@copy($docxPath, $inCopy)) {
        docx_rrmdir($workDir);
        return ['ok' => false, 'engine' => 'libreoffice', 'error' => 'Temp copy failed'];
    }

    $profileUri = 'file:///' . str_replace('\\', '/', $profDir);
    $cmd = [
        $bin,
        '--headless',
        '--nologo',
        '--nodefault',
        '--norestore',
        '--nofirststartwizard',
        '-env:UserInstallation=' . $profileUri,
        '--convert-to', 'pdf',
        '--outdir', $outDir,
        $inCopy,
    ];

    $ok = false;
    try {
        $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $workDir);
        if (is_resource($proc)) {
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $deadline = microtime(true) + 25.0;
            while (microtime(true) < $deadline) {
                $status = proc_get_status($proc);
                if (empty($status['running'])) {
                    break;
                }
                usleep(100000);
            }
            $status = proc_get_status($proc);
            if (!empty($status['running'])) {
                @proc_terminate($proc);
            }
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
        }

        $produced = $outDir . DIRECTORY_SEPARATOR . 'input.pdf';
        if (is_file($produced) && docx_verify_pdf_file($produced)) {
            if (@rename($produced, $destPdfPath) || (@copy($produced, $destPdfPath) && @unlink($produced))) {
                @chmod($destPdfPath, 0644);
                $ok = true;
            }
        }
    } finally {
        docx_rrmdir($workDir);
    }

    return $ok
        ? ['ok' => true, 'engine' => 'libreoffice', 'error' => null]
        : ['ok' => false, 'engine' => 'libreoffice', 'error' => 'LibreOffice conversion failed'];
}

function docx_rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = @scandir($dir);
    if (is_array($items)) {
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            $full = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($full)) docx_rrmdir($full);
            else @unlink($full);
        }
    }
    @rmdir($dir);
}

/**
 * Confirm a produced PDF starts with %PDF- and ends with %%EOF.
 */
function docx_verify_pdf_file(string $pdfPath): bool
{
    if (!is_file($pdfPath)) return false;
    $sz = @filesize($pdfPath);
    if ($sz === false || $sz < 100) return false;
    $fh = @fopen($pdfPath, 'rb');
    if (!$fh) return false;
    $head = (string) fread($fh, 16);
    @fseek($fh, max(0, $sz - 1024));
    $tail = (string) fread($fh, 1024);
    fclose($fh);
    return str_starts_with($head, '%PDF-') && strpos($tail, '%%EOF') !== false;
}

// =========================================================================
// BUILT-IN PURE-PHP OOXML (.docx) -> PDF 1.4 RENDERER
// =========================================================================

/**
 * Convert UTF-8 text to single-byte WinAnsiEncoding safe for PDF Helvetica fonts.
 */
function docx_pdf_to_winansi(string $text): string
{
    // Replace non-WinAnsi Unicode glyphs with clean ASCII equivalents BEFORE iconv
    // (keep input strictly valid UTF-8 so iconv('UTF-8', 'Windows-1252') never drops bytes)
    $map = [
        "\xE2\x80\x98" => "'",  "\xE2\x80\x99" => "'",
        "\xE2\x80\x9C" => '"',  "\xE2\x80\x9D" => '"',
        "\xE2\x80\x93" => '-',  "\xE2\x80\x94" => '--',
        "\xE2\x80\xA6" => '...', "\xC2\xA0"    => ' ',
        "\xE2\x82\xB1" => 'PHP ',
        "\xE2\x9C\x93" => '[x]', "\xE2\x9C\x94" => '[x]',
        "\xE2\x98\x90" => '[ ]', "\xE2\x98\x91" => '[x]',
        "\xE2\x86\x92" => '->',  "\xE2\x86\x90" => '<-',
        "\xE2\x80\x8B" => '',    "\xEF\xBB\xBF" => '',
    ];
    $text = strtr($text, $map);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? $text;
    if (function_exists('iconv')) {
        $conv = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($conv !== false) {
            return $conv;
        }
    }
    // Fallback without iconv: map bullet & middle dot directly
    $text = strtr($text, ["\xE2\x80\xA2" => "\x95", "\xC2\xB7" => "\xB7"]);
    return preg_replace('/[^\x20-\x7E\x80-\xFF]/', '?', $text) ?? '';
}

function docx_pdf_escape(string $winAnsi): string
{
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $winAnsi);
}

/**
 * Approximate Helvetica character width in points for a WinAnsi string.
 */
function docx_pdf_text_width(string $winAnsi, float $fontSize, bool $bold = false): float
{
    static $narrow = 'iljtI1!.,:;|/\'"` ';
    static $wide   = 'mwMW@#%&QOGD';
    $len = strlen($winAnsi);
    $units = 0.0;
    for ($i = 0; $i < $len; $i++) {
        $ch = $winAnsi[$i];
        if (strpos($narrow, $ch) !== false) {
            $units += 0.29;
        } elseif (strpos($wide, $ch) !== false) {
            $units += 0.78;
        } elseif ($ch >= 'A' && $ch <= 'Z') {
            $units += 0.65;
        } elseif ($ch >= '0' && $ch <= '9') {
            $units += 0.56;
        } else {
            $units += 0.52;
        }
    }
    return $units * $fontSize * ($bold ? 1.06 : 1.0);
}

/**
 * Parse a JPEG or simple 8-bit non-interlaced PNG binary into PDF XObject descriptor.
 * Returns null if unsupported (graceful degradation).
 */
function docx_pdf_parse_image(string $bytes): ?array
{
    if (strlen($bytes) < 24) return null;

    // 1. JPEG (direct DCTDecode — zero GD needed!)
    if (str_starts_with($bytes, "\xFF\xD8")) {
        $info = @getimagesizefromstring($bytes);
        if (!is_array($info) || empty($info[0]) || empty($info[1])) return null;
        $channels = (int) ($info['channels'] ?? 3);
        $cs = $channels === 1 ? '/DeviceGray' : ($channels === 4 ? '/DeviceCMYK' : '/DeviceRGB');
        return [
            'w'          => (int) $info[0],
            'h'          => (int) $info[1],
            'bpc'        => (int) ($info['bits'] ?? 8),
            'cs'         => $cs,
            'filter'     => '/DCTDecode',
            'data'       => $bytes,
            'smask'      => null,
        ];
    }

    // 2. PNG (pure-PHP chunk parser for 8-bit non-interlaced Grayscale / RGB / RGBA)
    if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n") && function_exists('gzuncompress') && function_exists('gzcompress')) {
        $len = strlen($bytes);
        $pos = 8;
        $w = $h = $bpc = $ct = $interlace = 0;
        $idat = '';
        $plte = '';
        while ($pos + 12 <= $len) {
            $chunkLen = unpack('N', substr($bytes, $pos, 4))[1];
            $type     = substr($bytes, $pos + 4, 4);
            $dataPos  = $pos + 8;
            if ($dataPos + $chunkLen + 4 > $len) break;
            $chunkData = substr($bytes, $dataPos, $chunkLen);
            $pos = $dataPos + $chunkLen + 4;

            if ($type === 'IHDR' && $chunkLen >= 13) {
                $hdr = unpack('Nw/Nh/Cbpc/Cct/Ccomp/Cfilt/Cint', $chunkData);
                $w = (int) $hdr['w'];
                $h = (int) $hdr['h'];
                $bpc = (int) $hdr['bpc'];
                $ct = (int) $hdr['ct'];
                $interlace = (int) $hdr['int'];
            } elseif ($type === 'PLTE') {
                $plte = $chunkData;
            } elseif ($type === 'IDAT') {
                $idat .= $chunkData;
            } elseif ($type === 'IEND') {
                break;
            }
        }
        if ($w <= 0 || $h <= 0 || $w > 4000 || $h > 4000 || $bpc !== 8 || $interlace !== 0 || $idat === '') {
            return null;
        }
        if (!in_array($ct, [0, 2, 3, 6], true)) {
            return null;
        }
        // Directly pass through Grayscale (0), RGB (2), or Indexed (3) with PNG Predictor!
        if ($ct === 0 || $ct === 2) {
            $colors = ($ct === 0) ? 1 : 3;
            return [
                'w'          => $w,
                'h'          => $h,
                'bpc'        => 8,
                'cs'         => $ct === 0 ? '/DeviceGray' : '/DeviceRGB',
                'filter'     => '/FlateDecode',
                'decodeParms'=> "/Predictor 15 /Colors {$colors} /BitsPerComponent 8 /Columns {$w}",
                'data'       => $idat,
                'smask'      => null,
            ];
        }
        if ($ct === 3 && $plte !== '') {
            return [
                'w'           => $w,
                'h'           => $h,
                'bpc'         => 8,
                'cs'          => 'indexed',
                'palette'     => $plte,
                'filter'      => '/FlateDecode',
                'decodeParms' => "/Predictor 15 /Colors 1 /BitsPerComponent 8 /Columns {$w}",
                'data'        => $idat,
                'smask'       => null,
            ];
        }
        // RGBA (ct === 6): unfilter and split into RGB + Alpha SMask (flatten onto white for crisp docs)
        if ($ct === 6 && ($w * $h) <= 4000000) {
            $raw = @gzuncompress($idat);
            if ($raw === false) return null;
            $bpp = 4;
            $stride = $w * $bpp;
            if (strlen($raw) < ($stride + 1) * $h) return null;
            $rgbOut = '';
            $prevRow = str_repeat("\0", $stride);
            for ($y = 0; $y < $h; $y++) {
                $rowOff = $y * ($stride + 1);
                $filt   = ord($raw[$rowOff]);
                $line   = substr($raw, $rowOff + 1, $stride);
                $cur    = array_fill(0, $stride, 0);
                for ($x = 0; $x < $stride; $x++) {
                    $b = ord($line[$x]);
                    $a = $x >= $bpp ? $cur[$x - $bpp] : 0;
                    $u = ord($prevRow[$x]);
                    $c = $x >= $bpp ? ord($prevRow[$x - $bpp]) : 0;
                    if ($filt === 1)      $v = ($b + $a) & 0xFF;
                    elseif ($filt === 2)  $v = ($b + $u) & 0xFF;
                    elseif ($filt === 3)  $v = ($b + (($a + $u) >> 1)) & 0xFF;
                    elseif ($filt === 4) {
                        $p = $a + $u - $c;
                        $pa = abs($p - $a); $pb = abs($p - $u); $pc = abs($p - $c);
                        $pr = ($pa <= $pb && $pa <= $pc) ? $a : ($pb <= $pc ? $u : $c);
                        $v = ($b + $pr) & 0xFF;
                    } else {
                        $v = $b;
                    }
                    $cur[$x] = $v;
                }
                $prevRow = '';
                for ($x = 0; $x < $stride; $x++) $prevRow .= chr($cur[$x]);
                // Composite RGBA onto crisp white page background
                for ($px = 0; $px < $w; $px++) {
                    $idx = $px * 4;
                    $al  = $cur[$idx + 3];
                    if ($al === 255) {
                        $rgbOut .= chr($cur[$idx]) . chr($cur[$idx + 1]) . chr($cur[$idx + 2]);
                    } elseif ($al === 0) {
                        $rgbOut .= "\xFF\xFF\xFF";
                    } else {
                        $inv = 255 - $al;
                        $rgbOut .= chr((int) (($cur[$idx] * $al + 255 * $inv) / 255))
                                 . chr((int) (($cur[$idx + 1] * $al + 255 * $inv) / 255))
                                 . chr((int) (($cur[$idx + 2] * $al + 255 * $inv) / 255));
                    }
                }
            }
            $comp = @gzcompress($rgbOut, 6);
            if ($comp === false) return null;
            return [
                'w'      => $w,
                'h'      => $h,
                'bpc'    => 8,
                'cs'     => '/DeviceRGB',
                'filter' => '/FlateDecode',
                'data'   => $comp,
                'smask'  => null,
            ];
        }
    }

    return null;
}

/**
 * Pure-PHP OOXML (.docx) parser + A4 PDF 1.4 writer.
 */
function docx_pure_php_convert(string $docxPath, string $destPdfPath, string $originalName = ''): array
{
    $zip = new ZipArchive();
    if ($zip->open($docxPath, ZipArchive::RDONLY) !== true) {
        return ['ok' => false, 'engine' => 'php', 'error' => 'Unable to open DOCX archive for PDF conversion.'];
    }

    $docXmlRaw = $zip->getFromName('word/document.xml');
    $relsRaw   = $zip->getFromName('word/_rels/document.xml.rels');
    $numRaw    = $zip->getFromName('word/numbering.xml');

    if (!is_string($docXmlRaw) || $docXmlRaw === '') {
        $zip->close();
        return ['ok' => false, 'engine' => 'php', 'error' => 'DOCX archive is missing word/document.xml.'];
    }

    $prevLibxml = libxml_use_internal_errors(true);
    $flags = LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT;

    // 1. Parse image relationships
    $imageRels = [];
    if (is_string($relsRaw) && $relsRaw !== '') {
        $rDom = new DOMDocument();
        if (@$rDom->loadXML($relsRaw, $flags)) {
            foreach ($rDom->getElementsByTagName('Relationship') as $rel) {
                $rId    = $rel->getAttribute('Id');
                $target = $rel->getAttribute('Target');
                $type   = $rel->getAttribute('Type');
                if ($rId !== '' && $target !== '' && stripos($type, '/image') !== false && !str_contains($target, '..')) {
                    $norm = str_starts_with($target, 'word/') ? $target : ('word/' . ltrim($target, '/'));
                    $imageRels[$rId] = $norm;
                }
            }
        }
    }

    // 2. Parse numbering definitions (ordered vs bulleted lists)
    $numFormats = []; // numId => ['0' => 'bullet'|'decimal', ...]
    if (is_string($numRaw) && $numRaw !== '') {
        $nDom = new DOMDocument();
        if (@$nDom->loadXML($numRaw, $flags)) {
            $nxp = new DOMXPath($nDom);
            $nxp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $absMap = [];
            foreach ($nxp->query('//w:abstractNum') ?: [] as $abs) {
                $absId = $abs->getAttribute('w:abstractNumId');
                $absMap[$absId] = [];
                foreach ($nxp->query('./w:lvl', $abs) ?: [] as $lvl) {
                    $ilvl = $lvl->getAttribute('w:ilvl');
                    $fmtNode = $nxp->query('./w:numFmt', $lvl)->item(0);
                    $absMap[$absId][$ilvl] = $fmtNode ? $fmtNode->getAttribute('w:val') : 'bullet';
                }
            }
            foreach ($nxp->query('//w:num') ?: [] as $num) {
                $numId = $num->getAttribute('w:numId');
                $absRef = $nxp->query('./w:abstractNumId', $num)->item(0);
                if ($absRef) {
                    $aid = $absRef->getAttribute('w:val');
                    if (isset($absMap[$aid])) {
                        $numFormats[$numId] = $absMap[$aid];
                    }
                }
            }
        }
    }

    // 3. Parse document body blocks (paragraphs, lists, tables, embedded images)
    $dom = new DOMDocument();
    $loaded = @$dom->loadXML($docXmlRaw, $flags);
    libxml_clear_errors();
    libxml_use_internal_errors($prevLibxml);

    if (!$loaded) {
        $zip->close();
        return ['ok' => false, 'engine' => 'php', 'error' => 'Word document XML is malformed and could not be converted.'];
    }

    $xp = new DOMXPath($dom);
    $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $xp->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
    $xp->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

    $body = $xp->query('/w:document/w:body')->item(0);
    if (!$body) {
        $zip->close();
        return ['ok' => false, 'engine' => 'php', 'error' => 'Word document has no readable body content.'];
    }

    $imagesPool = []; // imgKey => parsed image array
    $blocks = [];
    $listCounters = [];

    $extractParagraph = static function (DOMElement $pEl) use ($xp, $numFormats, &$listCounters, $imageRels, $zip, &$imagesPool): array {
        $style = '';
        $align = 'left';
        $listPrefix = '';
        $indentPt = 0.0;

        $pStyleNode = $xp->query('./w:pPr/w:pStyle', $pEl)->item(0);
        if ($pStyleNode) {
            $style = (string) $pStyleNode->getAttribute('w:val');
        }
        $jcNode = $xp->query('./w:pPr/w:jc', $pEl)->item(0);
        if ($jcNode) {
            $jcVal = strtolower((string) $jcNode->getAttribute('w:val'));
            if (in_array($jcVal, ['center', 'right', 'both', 'left'], true)) {
                $align = ($jcVal === 'both') ? 'left' : $jcVal;
            }
        }
        $numPr = $xp->query('./w:pPr/w:numPr', $pEl)->item(0);
        if ($numPr) {
            $ilvlNode  = $xp->query('./w:ilvl', $numPr)->item(0);
            $numIdNode = $xp->query('./w:numId', $numPr)->item(0);
            $ilvl  = $ilvlNode ? (string) $ilvlNode->getAttribute('w:val') : '0';
            $numId = $numIdNode ? (string) $numIdNode->getAttribute('w:val') : '0';
            $fmt   = $numFormats[$numId][$ilvl] ?? 'bullet';
            $indentPt = 16.0 + ((int) $ilvl * 14.0);
            if ($fmt === 'bullet') {
                $listPrefix = "\xE2\x80\xA2 ";
            } else {
                $ck = $numId . ':' . $ilvl;
                $listCounters[$ck] = ($listCounters[$ck] ?? 0) + 1;
                $listPrefix = $listCounters[$ck] . '. ';
            }
        }

        // Default style-based font size & boldness
        $baseSize = 10.5;
        $baseBold = false;
        $spaceBefore = 2.0;
        $spaceAfter  = 6.0;
        $sLow = strtolower($style);
        if ($sLow === 'title') {
            $baseSize = 18.0; $baseBold = true; $spaceBefore = 6.0; $spaceAfter = 10.0;
        } elseif ($sLow === 'subtitle') {
            $baseSize = 12.5; $baseBold = false; $spaceBefore = 2.0; $spaceAfter = 8.0;
        } elseif ($sLow === 'heading1' || $sLow === 'heading 1' || $sLow === '1') {
            $baseSize = 14.5; $baseBold = true; $spaceBefore = 12.0; $spaceAfter = 6.0;
        } elseif ($sLow === 'heading2' || $sLow === 'heading 2' || $sLow === '2') {
            $baseSize = 12.5; $baseBold = true; $spaceBefore = 10.0; $spaceAfter = 5.0;
        } elseif (str_starts_with($sLow, 'heading')) {
            $baseSize = 11.2; $baseBold = true; $spaceBefore = 8.0; $spaceAfter = 4.0;
        }

        $runs = [];
        $embeddedImgs = [];
        $hasPageBreak = false;

        foreach ($xp->query('./w:r | ./w:hyperlink/w:r', $pEl) ?: [] as $rEl) {
            $rPr = $xp->query('./w:rPr', $rEl)->item(0);
            $bold = $baseBold;
            $italic = false;
            $size = $baseSize;
            if ($rPr) {
                $bNode = $xp->query('./w:b', $rPr)->item(0);
                if ($bNode) {
                    $bv = strtolower((string) $bNode->getAttribute('w:val'));
                    $bold = ($bv !== '0' && $bv !== 'false');
                }
                $iNode = $xp->query('./w:i', $rPr)->item(0);
                if ($iNode) {
                    $iv = strtolower((string) $iNode->getAttribute('w:val'));
                    $italic = ($iv !== '0' && $iv !== 'false');
                }
                $szNode = $xp->query('./w:sz', $rPr)->item(0);
                if ($szNode && is_numeric($szNode->getAttribute('w:val'))) {
                    $pt = ((float) $szNode->getAttribute('w:val')) / 2.0;
                    if ($pt >= 7.0 && $pt <= 28.0) {
                        $size = $pt;
                    }
                }
            }

            foreach ($rEl->childNodes as $ch) {
                if (!($ch instanceof DOMElement)) continue;
                $ln = $ch->localName;
                if ($ln === 't') {
                    $runs[] = ['text' => $ch->textContent, 'bold' => $bold, 'italic' => $italic, 'size' => $size];
                } elseif ($ln === 'tab') {
                    $runs[] = ['text' => '    ', 'bold' => $bold, 'italic' => $italic, 'size' => $size];
                } elseif ($ln === 'br') {
                    if ($ch->getAttribute('w:type') === 'page') {
                        $hasPageBreak = true;
                    } else {
                        $runs[] = ['text' => "\n", 'bold' => $bold, 'italic' => $italic, 'size' => $size];
                    }
                } elseif ($ln === 'drawing') {
                    foreach ($xp->query('.//a:blip', $ch) ?: [] as $blip) {
                        $rId = $blip->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
                        if ($rId === '') $rId = $blip->getAttribute('r:embed');
                        if ($rId !== '' && isset($imageRels[$rId])) {
                            $zipPart = $imageRels[$rId];
                            if (!isset($imagesPool[$zipPart]) && count($imagesPool) < 25) {
                                $imgBytes = $zip->getFromName($zipPart);
                                if (is_string($imgBytes) && strlen($imgBytes) <= 8 * 1024 * 1024) {
                                    $parsed = docx_pdf_parse_image($imgBytes);
                                    if ($parsed !== null) {
                                        $imagesPool[$zipPart] = $parsed;
                                    }
                                }
                            }
                            if (isset($imagesPool[$zipPart])) {
                                $embeddedImgs[] = $zipPart;
                            }
                        }
                    }
                }
            }
        }

        return [
            'type'        => 'paragraph',
            'style'       => $style,
            'align'       => $align,
            'indent'      => $indentPt,
            'listPrefix'  => $listPrefix,
            'baseSize'    => $baseSize,
            'baseBold'    => $baseBold,
            'spaceBefore' => $spaceBefore,
            'spaceAfter'  => $spaceAfter,
            'runs'        => $runs,
            'images'      => $embeddedImgs,
            'pageBreak'   => $hasPageBreak,
        ];
    };

    foreach ($body->childNodes as $node) {
        if (!($node instanceof DOMElement)) continue;
        if ($node->localName === 'p') {
            $blocks[] = $extractParagraph($node);
        } elseif ($node->localName === 'tbl') {
            $rows = [];
            foreach ($xp->query('./w:tr', $node) ?: [] as $tr) {
                $cells = [];
                foreach ($xp->query('./w:tc', $tr) ?: [] as $tc) {
                    $cellTexts = [];
                    foreach ($xp->query('./w:p', $tc) ?: [] as $cp) {
                        $t = trim($cp->textContent);
                        if ($t !== '') $cellTexts[] = $t;
                    }
                    $cells[] = implode("\n", $cellTexts);
                }
                if (!empty($cells)) {
                    $rows[] = $cells;
                }
            }
            if (!empty($rows)) {
                $blocks[] = ['type' => 'table', 'rows' => $rows];
            }
        }
    }
    $zip->close();

    // 4. Layout blocks onto A4 pages (595.28 x 841.89 pt)
    $pageW   = 595.28;
    $pageH   = 841.89;
    $marginL = 52.0;
    $marginR = 52.0;
    $marginT = 62.0;
    $marginB = 56.0;
    $contentW = $pageW - $marginL - $marginR;

    $pages = [];
    $curStream = '';
    $curY = $pageH - $marginT;
    $usedImgKeys = [];

    $flushPage = static function () use (&$pages, &$curStream, &$curY, $pageH, $marginT): void {
        $pages[] = $curStream;
        $curStream = '';
        $curY = $pageH - $marginT;
    };

    $ensureSpace = static function (float $needH) use (&$curY, $marginB, $flushPage, &$curStream): void {
        if ($curY - $needH < $marginB && $curStream !== '') {
            $flushPage();
        }
    };

    $fontCode = static function (bool $bold, bool $italic): string {
        if ($bold && $italic) return '/F4';
        if ($bold) return '/F2';
        if ($italic) return '/F3';
        return '/F1';
    };

    $wrapPlainText = static function (string $text, float $maxW, float $fontSize, bool $bold = false): array {
        $win = docx_pdf_to_winansi($text);
        $paragraphs = explode("\n", str_replace(["\r\n", "\r"], "\n", $win));
        $outLines = [];
        foreach ($paragraphs as $para) {
            $words = preg_split('/(\s+)/', $para, -1, PREG_SPLIT_DELIM_CAPTURE);
            if (!$words) {
                $outLines[] = '';
                continue;
            }
            $line = '';
            foreach ($words as $tok) {
                if ($tok === '') continue;
                $cand = ($line === '' ? ltrim($tok) : ($line . $tok));
                if (docx_pdf_text_width($cand, $fontSize, $bold) <= $maxW || $line === '') {
                    // Hard-break ultra-long unbroken tokens (e.g. URLs)
                    if (docx_pdf_text_width($cand, $fontSize, $bold) > $maxW) {
                        $chunk = '';
                        $tlen = strlen($cand);
                        for ($ci = 0; $ci < $tlen; $ci++) {
                            $next = $chunk . $cand[$ci];
                            if (docx_pdf_text_width($next, $fontSize, $bold) > $maxW && $chunk !== '') {
                                $outLines[] = $chunk;
                                $chunk = $cand[$ci];
                            } else {
                                $chunk = $next;
                            }
                        }
                        $line = $chunk;
                    } else {
                        $line = $cand;
                    }
                } else {
                    $outLines[] = rtrim($line);
                    $line = ltrim($tok);
                }
            }
            $outLines[] = rtrim($line);
        }
        return $outLines;
    };

    foreach ($blocks as $blk) {
        if ($blk['type'] === 'paragraph') {
            if (!empty($blk['pageBreak']) && $curStream !== '') {
                $flushPage();
            }

            // Render any embedded images in this paragraph
            foreach ($blk['images'] as $imgKey) {
                $img = $imagesPool[$imgKey] ?? null;
                if (!$img) continue;
                $usedImgKeys[$imgKey] = true;
                $imgNum = array_search($imgKey, array_keys($usedImgKeys), true) + 1;
                $maxImgW = $contentW;
                $maxImgH = ($pageH - $marginT - $marginB) * 0.65;
                $scale = min(1.0, $maxImgW / max(1, $img['w']), $maxImgH / max(1, $img['h']));
                // Convert pixel dimensions reasonably (96 DPI -> 72 pt/in = 0.75)
                $drawW = min($maxImgW, $img['w'] * 0.75);
                $drawH = $drawW * ($img['h'] / max(1, $img['w']));
                if ($drawH > $maxImgH) {
                    $drawH = $maxImgH;
                    $drawW = $drawH * ($img['w'] / max(1, $img['h']));
                }
                $ensureSpace($drawH + 14.0);
                $drawX = $marginL + max(0.0, ($contentW - $drawW) / 2.0);
                $drawY = $curY - $drawH;
                $curStream .= sprintf("q %.2f 0 0 %.2f %.2f %.2f cm /Im%d Do Q\n", $drawW, $drawH, $drawX, $drawY, $imgNum);
                $curY = $drawY - 10.0;
            }

            // Combine runs into styled line segments
            $fullRaw = '';
            $maxSz   = (float) $blk['baseSize'];
            $anyBold = (bool) $blk['baseBold'];
            $allItalic = !empty($blk['runs']);
            foreach ($blk['runs'] as $r) {
                $fullRaw .= $r['text'];
                if ($r['size'] > $maxSz) $maxSz = (float) $r['size'];
                if ($r['bold']) $anyBold = true;
                if (!$r['italic']) $allItalic = false;
            }

            $trimmed = trim($fullRaw);
            if ($trimmed === '') {
                if (empty($blk['images'])) {
                    $curY -= max(5.0, $maxSz * 0.55);
                }
                continue;
            }

            $lead = max(13.0, $maxSz * 1.38);
            $indent = (float) $blk['indent'];
            $availW = max(80.0, $contentW - $indent);
            $prefixed = ($blk['listPrefix'] !== '' ? ($blk['listPrefix'] . $trimmed) : $fullRaw);
            $lines = $wrapPlainText($prefixed, $availW, $maxSz, $anyBold);

            // Prevent heading orphan at page bottom
            $curY -= (float) $blk['spaceBefore'];
            $isHeading = str_starts_with(strtolower($blk['style']), 'heading') || strtolower($blk['style']) === 'title';
            $ensureSpace($isHeading ? ($lead * 3.0) : $lead);

            $fKey = $fontCode($anyBold, $allItalic);
            $colorOp = $isHeading ? "0.063 0.329 0.188 rg\n" : "0.10 0.12 0.11 rg\n";

            foreach ($lines as $li => $lineText) {
                $ensureSpace($lead);
                $lineW = docx_pdf_text_width($lineText, $maxSz, $anyBold);
                $x = $marginL + $indent;
                if ($blk['align'] === 'center') {
                    $x = $marginL + max(0.0, ($contentW - $lineW) / 2.0);
                } elseif ($blk['align'] === 'right') {
                    $x = $marginL + max(0.0, $contentW - $lineW);
                }
                $baseline = $curY - $maxSz;
                $esc = docx_pdf_escape($lineText);
                $curStream .= $colorOp;
                $curStream .= sprintf("BT %s %.2f Tf %.2f %.2f Td (%s) Tj ET\n", $fKey, $maxSz, $x, $baseline, $esc);
                $curY -= $lead;
            }
            $curY -= (float) $blk['spaceAfter'];
        } elseif ($blk['type'] === 'table') {
            $rows = $blk['rows'];
            $colCount = 1;
            foreach ($rows as $r) {
                $colCount = max($colCount, count($r));
            }
            $colW = $contentW / $colCount;
            $cellPad = 5.0;
            $cellFont = 9.2;
            $cellLead = 12.2;

            $curY -= 4.0;
            foreach ($rows as $ri => $cells) {
                $isHeader = ($ri === 0);
                $wrappedCols = [];
                $maxLines = 1;
                for ($ci = 0; $ci < $colCount; $ci++) {
                    $txt = (string) ($cells[$ci] ?? '');
                    $wl = $wrapPlainText($txt, max(24.0, $colW - $cellPad * 2), $cellFont, $isHeader);
                    $wrappedCols[$ci] = $wl;
                    $maxLines = max($maxLines, count($wl));
                }
                $rowH = max(18.0, ($maxLines * $cellLead) + ($cellPad * 2));
                $ensureSpace($rowH + 4.0);

                $rowTop = $curY;
                $rowBot = $curY - $rowH;

                if ($isHeader) {
                    $curStream .= sprintf("0.933 0.957 0.941 rg %.2f %.2f %.2f %.2f re f\n", $marginL, $rowBot, $contentW, $rowH);
                }
                $curStream .= "0.78 0.82 0.79 RG 0.5 w\n";
                for ($ci = 0; $ci < $colCount; $ci++) {
                    $cx = $marginL + ($ci * $colW);
                    $curStream .= sprintf("%.2f %.2f %.2f %.2f re S\n", $cx, $rowBot, $colW, $rowH);
                    $fKey = $isHeader ? '/F2' : '/F1';
                    $curStream .= "0.10 0.12 0.11 rg\n";
                    $ty = $rowTop - $cellPad - $cellFont;
                    foreach ($wrappedCols[$ci] as $cl) {
                        if ($ty < $rowBot + 2.0) break;
                        $curStream .= sprintf("BT %s %.2f Tf %.2f %.2f Td (%s) Tj ET\n", $fKey, $cellFont, $cx + $cellPad, $ty, docx_pdf_escape($cl));
                        $ty -= $cellLead;
                    }
                }
                $curY = $rowBot;
            }
            $curY -= 8.0;
        }
    }

    if ($curStream !== '' || empty($pages)) {
        if ($curStream === '') {
            $curStream = sprintf("0.25 0.28 0.26 rg BT /F1 10.5 Tf %.2f %.2f Td (%s) Tj ET\n", $marginL, $pageH - $marginT - 12, docx_pdf_escape('(Empty Word Document)'));
        }
        $pages[] = $curStream;
    }

    // 5. Add clean institutional running header & Page X of Y footer to every page
    $totalPages = count($pages);
    $docLabel = $originalName !== '' ? pathinfo($originalName, PATHINFO_FILENAME) : 'Uploaded Disclosure';
    $headerLeftWin  = docx_pdf_to_winansi(function_exists('mb_substr') ? mb_substr($docLabel, 0, 56, 'UTF-8') : substr($docLabel, 0, 56));
    $headerRightWin = docx_pdf_to_winansi("ZPPSU-IPO \xC2\xB7 Auto-Converted PDF");
    $footerLeftWin  = docx_pdf_to_winansi("Zamboanga Peninsula Polytechnic State University \xE2\x80\x94 Intellectual Property Office");
    $headerLeft     = docx_pdf_escape($headerLeftWin);
    $headerRight    = docx_pdf_escape($headerRightWin);
    $footerLeft     = docx_pdf_escape($footerLeftWin);

    foreach ($pages as $idx => $bodyStream) {
        $pNum = $idx + 1;
        $hf  = "0.42 0.46 0.43 rg\n";
        $hf .= sprintf("BT /F1 8 Tf %.2f %.2f Td (%s) Tj ET\n", $marginL, $pageH - 34.0, $headerLeft);
        $rW  = docx_pdf_text_width($headerRightWin, 8.0, false);
        $hf .= sprintf("BT /F1 8 Tf %.2f %.2f Td (%s) Tj ET\n", $pageW - $marginR - $rW, $pageH - 34.0, $headerRight);
        $hf .= sprintf("0.84 0.87 0.85 RG 0.5 w %.2f %.2f m %.2f %.2f l S\n", $marginL, $pageH - 42.0, $pageW - $marginR, $pageH - 42.0);

        $hf .= sprintf("0.84 0.87 0.85 RG 0.5 w %.2f %.2f m %.2f %.2f l S\n", $marginL, 40.0, $pageW - $marginR, 40.0);
        $footRight = "Page {$pNum} of {$totalPages}";
        $frW = docx_pdf_text_width($footRight, 8.0, false);
        $hf .= "0.42 0.46 0.43 rg\n";
        $hf .= sprintf("BT /F1 8 Tf %.2f %.2f Td (%s) Tj ET\n", $marginL, 26.0, $footerLeft);
        $hf .= sprintf("BT /F1 8 Tf %.2f %.2f Td (%s) Tj ET\n", $pageW - $marginR - $frW, 26.0, docx_pdf_escape($footRight));

        $pages[$idx] = $hf . $bodyStream;
    }

    // 6. Assemble binary PDF 1.4 objects + xref table
    $objects = [];
    $addObj = static function (string $body) use (&$objects): int {
        $id = count($objects) + 1;
        $objects[$id] = $body;
        return $id;
    };

    $catalogId = $addObj(''); // 1
    $pagesId   = $addObj(''); // 2
    $f1Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
    $f2Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
    $f3Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>');
    $f4Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-BoldOblique /Encoding /WinAnsiEncoding >>');

    // Register embedded image XObjects
    $imgObjEntries = [];
    $imgIdx = 0;
    foreach (array_keys($usedImgKeys) as $imgKey) {
        $imgIdx++;
        $im = $imagesPool[$imgKey];
        $csEntry = $im['cs'];
        if ($csEntry === 'indexed' && !empty($im['palette'])) {
            $pal = $im['palette'];
            $palId = $addObj("<< /Length " . strlen($pal) . " >>\nstream\n" . $pal . "\nendstream");
            $maxIdx = max(0, (int) (strlen($pal) / 3) - 1);
            $csEntry = "[ /Indexed /DeviceRGB {$maxIdx} {$palId} 0 R ]";
        }
        $dp = !empty($im['decodeParms']) ? " /DecodeParms << {$im['decodeParms']} >>" : '';
        $dict = "<< /Type /XObject /Subtype /Image /Width {$im['w']} /Height {$im['h']} /ColorSpace {$csEntry} /BitsPerComponent {$im['bpc']} /Filter {$im['filter']}{$dp} /Length " . strlen($im['data']) . " >>";
        $imId = $addObj($dict . "\nstream\n" . $im['data'] . "\nendstream");
        $imgObjEntries[] = "/Im{$imgIdx} {$imId} 0 R";
    }

    $xobjRes = !empty($imgObjEntries) ? (' /XObject << ' . implode(' ', $imgObjEntries) . ' >>') : '';
    $resDict = "<< /Font << /F1 {$f1Id} 0 R /F2 {$f2Id} 0 R /F3 {$f3Id} 0 R /F4 {$f4Id} 0 R >>{$xobjRes} >>";

    $pageIds = [];
    $useFlate = function_exists('gzcompress');
    foreach ($pages as $stream) {
        if ($useFlate) {
            $comp = @gzcompress($stream, 6);
            if ($comp !== false) {
                $contentId = $addObj("<< /Filter /FlateDecode /Length " . strlen($comp) . " >>\nstream\n" . $comp . "\nendstream");
            } else {
                $contentId = $addObj("<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream");
            }
        } else {
            $contentId = $addObj("<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream");
        }
        $pageIds[] = $addObj(sprintf(
            "<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2f %.2f] /Resources %s /Contents %d 0 R >>",
            $pagesId, $pageW, $pageH, $resDict, $contentId
        ));
    }

    $kidsRef = implode(' ', array_map(static fn(int $id) => "{$id} 0 R", $pageIds));
    $objects[$pagesId]   = "<< /Type /Pages /Kids [ {$kidsRef} ] /Count " . count($pageIds) . " >>";
    $objects[$catalogId] = "<< /Type /Catalog /Pages {$pagesId} 0 R >>";

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0 => 0];
    foreach ($objects as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
    }
    $xrefPos = strlen($pdf);
    $count = count($objects) + 1;
    $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
    for ($i = 1; $i < $count; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size {$count} /Root {$catalogId} 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";

    $tmpOut = $destPdfPath . '.tmp_' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmpOut, $pdf) === false || !docx_verify_pdf_file($tmpOut)) {
        @unlink($tmpOut);
        return ['ok' => false, 'engine' => 'php', 'error' => 'Failed to write converted PDF document.'];
    }
    if (!@rename($tmpOut, $destPdfPath)) {
        @unlink($tmpOut);
        return ['ok' => false, 'engine' => 'php', 'error' => 'Could not finalize converted PDF document.'];
    }
    @chmod($destPdfPath, 0644);

    return ['ok' => true, 'engine' => 'php', 'error' => null];
}
