<?php
/**
 * applicant/receipt.php
 * -----------------------------------------------------------------
 * Official IPOPHL-Style Application Filing Receipt (BCRR FORM 2025-1 /
 * 2025-2 / IPOPHL Form 300 / UM Rev. 01 / General IP Filing Receipt).
 *
 * Dynamically populates all filled-in fields from `applications`,
 * `applications.form_data` JSON, `co_authors`, `applicants`, `users`,
 * and `documents` into a print-ready A4 boxed form layout matching
 * official IPOPHL forms.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ipophl_forms.php';
require_role([ROLE_APPLICANT, ROLE_ADMIN, ROLE_EVALUATOR]);

$applicationId = (int) ($_GET['id'] ?? 0);
$actorUid      = (int) ($_SESSION['user_id'] ?? 0);
$actorRole     = normalize_role_name($_SESSION['role_name'] ?? '');

$whereOwner = '';
$bindTypes  = 'i';
$bindParams = [$applicationId];

if ($actorRole === ROLE_APPLICANT) {
    $apStmt = mysqli_prepare($conn, "SELECT applicant_id FROM applicants WHERE user_id = ? LIMIT 1");
    mysqli_stmt_bind_param($apStmt, 'i', $actorUid);
    mysqli_stmt_execute($apStmt);
    $applicantId = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($apStmt))['applicant_id'] ?? 0);
    mysqli_stmt_close($apStmt);
    $whereOwner   = ' AND a.applicant_id = ?';
    $bindTypes   .= 'i';
    $bindParams[] = $applicantId;
} elseif ($actorRole === ROLE_EVALUATOR) {
    $whereOwner   = ' AND a.assigned_evaluator_id = ?';
    $bindTypes   .= 'i';
    $bindParams[] = $actorUid;
}

$stmt = mysqli_prepare($conn, "
    SELECT a.*, t.type_name, c.college_code, c.college_name, d.department_name,
           ap.applicant_type, ap.address AS applicant_address,
           u.first_name, u.middle_initial, u.last_name, u.email, u.contact_number
    FROM applications a
    JOIN application_types t ON t.type_id = a.type_id
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    WHERE a.application_id = ?{$whereOwner}
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, $bindTypes, ...$bindParams);
mysqli_stmt_execute($stmt);
$app = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

$backAppUrl = match ($actorRole) {
    ROLE_ADMIN     => BASE_URL . 'admin/application_view.php?id=' . $applicationId,
    ROLE_EVALUATOR => BASE_URL . 'evaluator/evaluation_view.php?id=' . $applicationId,
    default        => BASE_URL . 'applicant/application_view.php?id=' . $applicationId,
};
$backListUrl = match ($actorRole) {
    ROLE_ADMIN     => BASE_URL . 'admin/applications.php',
    ROLE_EVALUATOR => BASE_URL . 'evaluator/dashboard.php',
    default        => BASE_URL . 'applicant/my_applications.php',
};
$backListLabel = match ($actorRole) {
    ROLE_ADMIN     => 'Applications',
    ROLE_EVALUATOR => 'Evaluation Queue',
    default        => 'My Applications',
};

if (!$app) {
    http_response_code(404);
    die('<div style="font-family:\'Public Sans\',Arial,sans-serif;padding:48px;text-align:center;color:#334155;"><h2>Receipt Not Found</h2><p>This application does not exist or you do not have permission to view its receipt.</p><p><a href="' . BASE_URL . 'applicant/my_applications.php" style="color:#105430;font-weight:600;">&larr; Back to My Applications</a></p></div>');
}

// Fetch documents
$docsStmt = mysqli_prepare($conn, "SELECT file_name, file_type, file_size, version, uploaded_at FROM documents WHERE application_id = ? ORDER BY uploaded_at ASC");
mysqli_stmt_bind_param($docsStmt, 'i', $applicationId);
mysqli_stmt_execute($docsStmt);
$docRes = mysqli_stmt_get_result($docsStmt);
$docRows = [];
while ($dr = mysqli_fetch_assoc($docRes)) {
    $docRows[] = $dr;
}
mysqli_stmt_close($docsStmt);

$trackingCode  = !empty($app['tracking_code']) ? $app['tracking_code'] : ('APP-' . $applicationId);
$ownerName     = format_user_row_name($app);
$categoryLabel = get_application_category_label($app);
$academicUnit  = ($app['college_name'] ?: '—') . (!empty($app['department_name']) ? ' · ' . $app['department_name'] : '');
$coAuthorsList = parse_co_authors($app['co_authors'] ?? '');
$formData      = ipophl_decode_form_data($app['form_data'] ?? null);
$sections      = parse_disclosure_sections($app['description'] ?? '');
$formCodeRaw   = (string) ($formData['form_code'] ?? '');

$formBadge = match ($formCodeRaw) {
    'BCRR-2025-1'     => 'BCRR FORM 2025-1',
    'IPOPHL-UM-2015'  => 'UM REV. 01',
    'IPOPHL-FORM-300' => 'IPOPHL FORM 300',
    default           => strtoupper((string) ($app['type_name'] ?? 'IPO FILING')),
};

$receiptHeading = match ($formCodeRaw) {
    'BCRR-2025-1'     => 'Copyright Registry Enrollment Receipt',
    'IPOPHL-UM-2015'  => 'Utility Model Application Filing Receipt',
    'IPOPHL-FORM-300' => 'Industrial Design Registration Receipt',
    default           => $categoryLabel . ' Application Filing Receipt',
};

// Direct PDF download (?download=1) matching the full boxed HTML form layout (multi-page A4)
if (!empty($_GET['download'])) {
    require_once __DIR__ . '/../includes/docx_to_pdf.php';

    $pageW = 595.28; $pageH = 841.89; $mL = 36.0; $mR = 36.0; $mB = 42.0; $cW = $pageW - $mL - $mR;
    $pages = [];
    $stream = '';
    $y = $pageH - 38.0;

    $flushPage = static function () use (&$pages, &$stream, &$y, $pageH): void {
        $pages[] = $stream;
        $stream = '';
        $y = $pageH - 38.0;
    };
    $ensureSpace = static function (float $need) use (&$y, $mB, $flushPage, &$stream): void {
        if ($y - $need < $mB && $stream !== '') {
            $flushPage();
        }
    };
    $drawBox = static function (float $x, float $top, float $w, float $h, string $fillRgb = '') use (&$stream): void {
        $bot = $top - $h;
        if ($fillRgb !== '') {
            $stream .= sprintf("%s rg %.2f %.2f %.2f %.2f re f\n", $fillRgb, $x, $bot, $w, $h);
        }
        $stream .= sprintf("0.14 0.16 0.18 RG 0.65 w %.2f %.2f %.2f %.2f re S\n", $x, $bot, $w, $h);
    };
    $drawText = static function (float $x, float $yPos, string $txt, float $sz = 9.0, bool $bold = false, string $rgb = '0.06 0.07 0.08') use (&$stream): void {
        $f = $bold ? '/F2' : '/F1';
        $win = docx_pdf_escape(docx_pdf_to_winansi($txt));
        $stream .= sprintf("%s rg BT %s %.2f Tf %.2f %.2f Td (%s) Tj ET\n", $rgb, $f, $sz, $x, $yPos, $win);
    };
    $drawSecBar = static function (string $title, string $rightTxt = '') use (&$y, $mL, $cW, $ensureSpace, $drawBox, $drawText): void {
        $ensureSpace(22.0);
        $drawBox($mL, $y, $cW, 17, '0.23 0.24 0.26');
        $drawText($mL + 6, $y - 12, strtoupper($title), 8.2, true, '1 1 1');
        if ($rightTxt !== '') {
            $drawText($mL + $cW - 110, $y - 12, $rightTxt, 7.5, false, '0.92 0.94 0.95');
        }
        $y -= 17;
    };
    $drawSubBar = static function (string $title) use (&$y, $mL, $cW, $ensureSpace, $drawBox, $drawText): void {
        $ensureSpace(16.0);
        $drawBox($mL, $y, $cW, 14, '0.85 0.86 0.87');
        $drawText($mL + 6, $y - 10, strtoupper($title), 7.5, true, '0.08 0.09 0.10');
        $y -= 14;
    };
    $drawPairRow = static function (array $cells) use (&$y, $mL, $cW, $ensureSpace, $drawBox, $drawText): void {
        $cols = count($cells);
        $colW = $cW / max(1, $cols);
        $wrapChars = $cols === 1 ? 96 : ($cols === 2 ? 46 : 28);
        $wrapped = [];
        $maxLines = 1;
        foreach ($cells as $ci => [$lbl, $val]) {
            $lines = explode("\n", wordwrap(trim((string) $val) !== '' ? trim((string) $val) : 'N/A', $wrapChars, "\n", true));
            $lines = array_slice($lines, 0, 5);
            $wrapped[$ci] = [$lbl, $lines];
            $maxLines = max($maxLines, count($lines));
        }
        $rh = 15.0 + ($maxLines * 10.5);
        $ensureSpace($rh + 4.0);
        foreach ($wrapped as $ci => [$lbl, $lines]) {
            $cx = $mL + ($ci * $colW);
            $drawBox($cx, $y, $colW, $rh);
            $drawText($cx + 5, $y - 9.5, strtoupper($lbl), 6.8, true, '0.28 0.31 0.34');
            foreach ($lines as $li => $lt) {
                $drawText($cx + 5, $y - 19.5 - ($li * 10.5), $lt, 8.5, false);
            }
        }
        $y -= $rh;
    };

    // Header
    $drawText($mL, $y, 'Republic of the Philippines', 8.0, false, '0.25 0.28 0.30');
    $drawText($mL, $y - 11, 'Zamboanga Peninsula Polytechnic State University', 10.0, true, '0.06 0.33 0.19');
    $drawText($mL, $y - 22, 'Intellectual Property Office (ZPPSU-IPO)', 9.0, true, '0.06 0.33 0.19');
    $drawBox($pageW - $mR - 130, $y + 3, 130, 22, '0.96 0.97 0.98');
    $drawText($pageW - $mR - 122, $y - 11, $formBadge . ' · ' . $trackingCode, 8.2, true);
    $y -= 38;

    $drawText($mL + 95, $y, $receiptHeading, 13.0, true);
    $y -= 15;

    // Control Strip
    $drawPairRow([
        ['Tracking / Reference Code', $trackingCode],
        ['Date & Time Filed', format_date($app['submitted_at'], 'Y/m/d h:i A')],
        ['Primary Applicant', $ownerName],
        ['Status / Role', status_label($app['status']) . ' (Applicant)'],
    ]);
    $y -= 6;

    // Body sections matching HTML form
    if (is_array($formData) && !empty($formData)) {
        $drawSecBar((string) ($formData['form_title'] ?? 'Official IPOPHL Filing Record'), $formBadge);
        $drawPairRow([['Title of Work / Invention / Design', (string) $app['title']]]);
        $drawPairRow([
            ['Primary Applicant / Creator', $ownerName],
            ['Email Address', (string) $app['email']],
            ['Contact Number', trim((string) ($app['contact_number'] ?? '')) ?: 'N/A'],
        ]);

        foreach ($formData as $sectionKey => $sectionVal) {
            if (in_array($sectionKey, ['form_code', 'form_title', 'schema_version', 'title', 'consents'], true)) continue;
            if (is_array($sectionVal)) {
                $pairs = [];
                foreach ($sectionVal as $k => $v) {
                    if (is_array($v)) {
                        $flat = [];
                        foreach ($v as $subK => $subV) {
                            $sv = is_array($subV) ? implode(', ', array_map('strval', $subV)) : trim((string) $subV);
                            if ($sv !== '') $flat[] = (is_string($subK) ? ucwords(str_replace('_', ' ', $subK)) . ': ' : '') . $sv;
                        }
                        $valStr = implode('; ', $flat);
                    } else {
                        $valStr = trim((string) $v);
                    }
                    if ($valStr !== '') {
                        $lbl = is_int($k) ? ucwords(str_replace('_', ' ', (string) $sectionKey)) : ucwords(str_replace('_', ' ', (string) $k));
                        $pairs[] = [$lbl, $valStr];
                    }
                }
                if (!empty($pairs)) {
                    $drawSubBar(ucwords(str_replace('_', ' ', (string) $sectionKey)));
                    foreach (array_chunk($pairs, 2) as $pr) {
                        $drawPairRow($pr);
                    }
                }
            } elseif (trim((string) $sectionVal) !== '') {
                $drawPairRow([[ucwords(str_replace('_', ' ', (string) $sectionKey)), (string) $sectionVal]]);
            }
        }
    } else {
        $drawSecBar('Application & Technical Disclosure Record', $categoryLabel);
        $drawPairRow([['Title of Work / Invention / Mark', (string) $app['title']]]);
        $drawPairRow([
            ['Primary Applicant / Inventor', $ownerName],
            ['Email & Contact', trim((string) $app['email']) . (!empty($app['contact_number']) ? ' / ' . $app['contact_number'] : '')],
        ]);
        if (!empty($coAuthorsList)) {
            $drawPairRow([['Co-Authors / Co-Inventors', implode('; ', $coAuthorsList)]]);
        }
        foreach ($sections as $sec) {
            $drawPairRow([[(string) $sec['label'], (string) $sec['value']]]);
        }
    }

    $drawPairRow([['Submitted Documents', !empty($docRows) ? implode(', ', array_map(static fn($d) => $d['file_name'] . ' (v' . (int) $d['version'] . ')', $docRows)) : 'None']]);
    $y -= 6;

    // Data Privacy & Signature Box
    $drawSecBar('ZPPSU-IPO Data Privacy Statement (R.A. 10173) and Signature');
    $ensureSpace(54.0);
    $drawBox($mL, $y, $cW, 50);
    $drawText($mL + 6, $y - 12, '[X] I/WE AGREE — Consent granted to ZPPSU-IPO and IPOPHL for processing under R.A. 10173.', 8.0, true);
    $drawText($mL + 6, $y - 26, 'Applicant Signature Over Printed Name: ' . $ownerName . '   |   Date: ' . format_date($app['submitted_at'], 'Y/m/d'), 8.2, false);
    $drawText($mL + 6, $y - 40, 'Generated: ' . format_date(date('Y-m-d H:i:s'), 'M d, Y h:i A') . '   |   Ref: ' . $trackingCode, 7.5, false, '0.35 0.38 0.40');

    if ($stream !== '') {
        $pages[] = $stream;
    }

    // Assemble multi-page PDF 1.4
    $objs = [
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        2 => '',
        3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
    ];
    $pageIds = [];
    $nextId = 5;
    foreach ($pages as $pgStream) {
        $cid = $nextId++;
        $comp = function_exists('gzcompress') ? @gzcompress($pgStream, 6) : false;
        $objs[$cid] = $comp !== false
            ? "<< /Filter /FlateDecode /Length " . strlen($comp) . " >>\nstream\n" . $comp . "\nendstream"
            : "<< /Length " . strlen($pgStream) . " >>\nstream\n" . $pgStream . "\nendstream";
        $pid = $nextId++;
        $objs[$pid] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', $pageW, $pageH, $cid);
        $pageIds[] = $pid;
    }
    $objs[2] = '<< /Type /Pages /Kids [ ' . implode(' ', array_map(static fn($id) => "{$id} 0 R", $pageIds)) . ' ] /Count ' . count($pageIds) . ' >>';
    ksort($objs);

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offs = [0 => 0];
    foreach ($objs as $id => $body) {
        $offs[$id] = strlen($pdf);
        $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
    }
    $xrefPos = strlen($pdf);
    $cnt = count($objs) + 1;
    $pdf .= "xref\n0 {$cnt}\n0000000000 65535 f \n";
    for ($i = 1; $i < $cnt; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offs[$i]);
    }
    $pdf .= "trailer\n<< /Size {$cnt} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";

    $dlName = 'ZPPSU-IPO_Form_' . preg_replace('/[^A-Za-z0-9\-_]/', '_', $trackingCode) . '.pdf';
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $dlName . '"');
    header('Content-Length: ' . strlen($pdf));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    echo $pdf;
    exit;
}

function r_val($v, string $fallback = 'N/A'): string
{
    $s = trim((string) ($v ?? ''));
    return $s !== '' ? $s : $fallback;
}

function r_chk(bool $checked, string $label): string
{
    $mark = $checked ? '&#10003;' : '&nbsp;';
    return '<span class="rf-chk-item"><span class="rf-chk-box' . ($checked ? ' is-on' : '') . '">' . $mark . '</span><span>' . clean($label) . '</span></span>';
}

function r_person(array $p, string $lastKey = 'surname'): string
{
    $last  = trim((string) ($p[$lastKey] ?? ''));
    $first = trim((string) ($p['first_name'] ?? ''));
    $mid   = trim((string) ($p['middle_name'] ?? ''));
    $suf   = trim((string) ($p['suffix'] ?? ''));
    if (strtoupper($mid) === 'N/A') $mid = '';
    if (strtoupper($suf) === 'N/A') $suf = '';
    $out = trim($last . ($last !== '' && $first !== '' ? ', ' : '') . $first);
    if ($mid !== '') $out .= ' ' . $mid;
    if ($suf !== '') $out .= ' ' . $suf;
    return $out !== '' ? $out : 'N/A';
}

$autoPrint = !empty($_GET['print']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Official Receipt <?= clean($trackingCode) ?> — ZPPSU-IPO</title>
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 22px 16px 40px;
            background: #E9ECEF;
            color: #111111;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            line-height: 1.35;
        }
        .rc-toolbar {
            max-width: 850px;
            margin: 0 auto 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .rc-toolbar-left, .rc-toolbar-right {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .rc-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 14px;
            border: 1px solid #94A39B;
            border-radius: 2px;
            background: #FFFFFF;
            color: #161816;
            font-size: 12.5px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }
        .rc-btn:hover { background: #F1F5F3; }
        .rc-btn-primary {
            background: #105430;
            border-color: #105430;
            color: #FFFFFF;
        }
        .rc-btn-primary:hover { background: #0B3D22; }

        /* Official IPOPHL Printed Sheet */
        .rf-sheet {
            max-width: 850px;
            margin: 0 auto 22px;
            background: #FFFFFF;
            border: 1px solid #222222;
            padding: 26px 28px 24px;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.10);
        }
        .rf-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            margin-bottom: 10px;
        }
        .rf-brand {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .rf-brand img {
            width: 52px;
            height: 52px;
            object-fit: contain;
        }
        .rf-brand-text {
            font-size: 9.5px;
            line-height: 1.3;
        }
        .rf-brand-text .rf-rep { font-weight: 400; }
        .rf-brand-text .rf-office { font-weight: 700; font-size: 10.5px; }
        .rf-brand-text .rf-sub { font-weight: 700; font-size: 11px; color: #105430; }
        .rf-meta-right {
            text-align: right;
            font-size: 8.8px;
            line-height: 1.3;
        }
        .rf-form-code-box {
            display: inline-block;
            margin-top: 6px;
            padding: 4px 10px;
            border: 1px solid #222222;
            font-weight: 700;
            font-size: 10.5px;
            letter-spacing: 0.03em;
            background: #F8F9FA;
        }
        .rf-title {
            text-align: center;
            font-size: 17px;
            font-weight: 700;
            margin: 8px 0 12px;
            letter-spacing: -0.01em;
        }

        /* Dark Charcoal & Grey Bars matching BCRR FORM 2025-1 / 2025-2 */
        .rf-sec-bar {
            background: #3B3E42;
            color: #FFFFFF;
            font-weight: 700;
            font-size: 10.5px;
            text-transform: uppercase;
            padding: 4px 8px;
            border: 1px solid #222222;
            border-bottom: none;
            letter-spacing: 0.02em;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .rf-sub-bar {
            background: #D9DCDE;
            color: #111111;
            font-weight: 700;
            font-size: 9.5px;
            text-transform: uppercase;
            text-align: center;
            padding: 3px 8px;
            border: 1px solid #222222;
            border-bottom: none;
        }
        .rf-note-bar {
            background: #E9ECEF;
            color: #111111;
            font-size: 9.2px;
            padding: 4px 8px;
            border: 1px solid #222222;
            border-bottom: none;
        }

        /* Crisp 1px Box-Grid Rows */
        .rf-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .rf-grid td, .rf-grid th {
            border: 1px solid #222222;
            padding: 4px 7px 5px;
            vertical-align: top;
            text-align: left;
            font-size: 10px;
        }
        .rf-lbl {
            display: block;
            font-size: 8.2px;
            font-weight: 700;
            color: #2B2F33;
            margin-bottom: 2px;
            text-transform: uppercase;
            letter-spacing: 0.02em;
        }
        .rf-val {
            font-size: 10.5px;
            font-weight: 600;
            color: #000000;
            word-break: break-word;
            white-space: pre-wrap;
        }
        .rf-val-mono {
            font-family: "Courier New", Consolas, monospace;
            font-weight: 700;
        }

        .rf-chk-wrap {
            display: flex;
            flex-wrap: wrap;
            gap: 4px 12px;
            margin-top: 2px;
        }
        .rf-chk-item {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 9.2px;
        }
        .rf-chk-box {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 11px;
            height: 11px;
            border: 1px solid #222222;
            font-size: 9px;
            font-weight: 700;
            line-height: 1;
            background: #FFFFFF;
        }
        .rf-chk-box.is-on {
            background: #105430;
            border-color: #105430;
            color: #FFFFFF;
        }

        .rf-decl-list {
            margin: 0;
            padding: 4px 8px 4px 20px;
            font-size: 8.8px;
            line-height: 1.35;
        }
        .rf-decl-list li {
            margin-bottom: 3px;
        }
        .rf-sig-box {
            min-height: 52px;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            align-items: center;
            text-align: center;
            padding-top: 18px;
        }
        .rf-sig-line {
            width: 86%;
            border-top: 1px solid #222222;
            padding-top: 3px;
            font-size: 8.5px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .rf-footer {
            display: flex;
            justify-content: space-between;
            font-size: 8.5px;
            color: #444444;
            margin-top: 6px;
        }
        .rf-page-break {
            page-break-before: always;
            break-before: page;
        }

        @media print {
            body {
                background: #FFFFFF;
                padding: 0;
            }
            .rc-toolbar {
                display: none !important;
            }
            .rf-sheet {
                box-shadow: none;
                margin: 0 auto 10px;
                padding: 16px 18px;
                max-width: 100%;
            }
            .rf-sec-bar {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .rf-sub-bar, .rf-note-bar, .rf-chk-box.is-on {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>

<div class="rc-toolbar">
    <div class="rc-toolbar-left">
        <a href="<?= clean($backAppUrl) ?>" class="rc-btn">&larr; Back to Application</a>
        <a href="<?= clean($backListUrl) ?>" class="rc-btn"><?= clean($backListLabel) ?></a>
    </div>
    <div class="rc-toolbar-right">
        <span style="font-family:monospace;font-weight:700;font-size:12.5px;padding:5px 10px;border:1px solid #94A39B;background:#fff;">Ref: <?= clean($trackingCode) ?></span>
        <a href="<?= BASE_URL ?>applicant/receipt.php?id=<?= (int) $applicationId ?>&amp;download=1" class="rc-btn rc-btn-primary">Download PDF</a>
        <button type="button" onclick="window.print()" class="rc-btn">Print</button>
    </div>
</div>

<!-- ===============================================================
     PAGE 1: OFFICIAL IPOPHL-STYLE BOXED FILING RECEIPT
     =============================================================== -->
<section class="rf-sheet" aria-label="Official Application Filing Receipt">
    <header class="rf-header">
        <div class="rf-brand">
            <img src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png" alt="ZPPSU-IPO Seal">
            <div class="rf-brand-text">
                <div class="rf-rep">Republic of the Philippines</div>
                <div class="rf-office">Zamboanga Peninsula Polytechnic State University</div>
                <div class="rf-sub">Intellectual Property Office (ZPPSU-IPO)</div>
            </div>
        </div>
        <div class="rf-meta-right">
            <div>ZPPSU Intellectual Property Center</div>
            <div>R.T. Lim Blvd., Baliwasan, Zamboanga City 7000</div>
            <div>ipo@zppsu.edu.ph &middot; Status: <strong><?= clean(status_label($app['status'])) ?></strong></div>
            <div class="rf-form-code-box"><?= clean($formBadge) ?></div>
        </div>
    </header>

    <h1 class="rf-title"><?= clean($receiptHeading) ?></h1>

    <!-- Receipt Control Strip -->
    <table class="rf-grid">
        <tbody>
            <tr>
                <td style="width:26%;">
                    <span class="rf-lbl">Tracking / Reference Code</span>
                    <span class="rf-val rf-val-mono"><?= clean($trackingCode) ?></span>
                </td>
                <td style="width:24%;">
                    <span class="rf-lbl">Date &amp; Time Filed</span>
                    <span class="rf-val"><?= clean(format_date($app['submitted_at'], 'Y/m/d · h:i A')) ?></span>
                </td>
                <td style="width:25%;">
                    <span class="rf-lbl">Primary Applicant / Author</span>
                    <span class="rf-val"><?= clean($ownerName) ?></span>
                </td>
                <td style="width:25%;">
                    <span class="rf-lbl">Academic Unit / Role</span>
                    <span class="rf-val"><?= clean($academicUnit) ?> (<?= clean($app['applicant_type'] ?: 'Applicant') ?>)</span>
                </td>
            </tr>
        </tbody>
    </table>

<?php if ($formCodeRaw === 'BCRR-2025-1' && is_array($formData)):
    $filing   = (array) ($formData['filing'] ?? []);
    $owner    = (array) ($formData['owner'] ?? []);
    $ownerIsAuthor = (string) ($formData['owner_is_author'] ?? 'Yes');
    $author   = is_array($formData['author'] ?? null) ? $formData['author'] : null;
    $work     = (array) ($formData['work'] ?? []);
    $decl     = (array) ($formData['declarations'] ?? []);
    $rec      = (array) ($formData['recordation'] ?? []);
    $parties  = is_array($formData['supplemental_parties'] ?? null) ? $formData['supplemental_parties'] : [];
    $docsSub  = (array) ($formData['documents_submitted'] ?? []);
    $consents = (array) ($formData['consents'] ?? []);

    $disclaimList  = (array) ($work['disclaimers'] ?? []);
    $authClaimList = (array) ($work['authorship_claim'] ?? []);
    $isDeceased    = strcasecmp((string) ($decl['author_deceased'] ?? 'No'), 'Yes') === 0;
    $hasCoAuthors  = strcasecmp((string) ($decl['has_co_authors'] ?? 'No'), 'Yes') === 0 || !empty($parties) || !empty($coAuthorsList);
    $isPublished   = strcasecmp((string) ($decl['is_published'] ?? 'No'), 'Yes') === 0;
    $isDerivative  = strcasecmp((string) ($decl['is_derivative'] ?? 'No'), 'Yes') === 0;
    $isIksp        = strcasecmp((string) ($decl['is_iksp'] ?? 'No'), 'Yes') === 0;
    $usedGenAi     = strcasecmp((string) ($decl['used_gen_ai'] ?? 'No'), 'Yes') === 0;
    $agreeChecked  = strcasecmp((string) ($consents['declarations_agree'] ?? 'Yes'), 'Yes') === 0;
    $privacyAgree  = strcasecmp((string) ($consents['data_privacy'] ?? 'I/WE AGREE'), 'I/WE AGREE') === 0;
?>
    <!-- SECTION 1: WORK/CREATION/PERFORMANCE/BROADCAST INFORMATION -->
    <div class="rf-sec-bar">
        <span>Work / Creation / Performance / Broadcast Information</span>
        <span style="font-size:8.5px;font-weight:400;text-transform:none;">Submission: <?= clean(r_val($filing['submission_type'] ?? 'New Filing')) ?> &middot; Volume: <?= clean(r_val($filing['application_volume'] ?? 'Single Filing')) ?></span>
    </div>
    <table class="rf-grid">
        <tbody>
            <tr>
                <td colspan="2" rowspan="2" style="width:52%;">
                    <span class="rf-lbl">Title of the Work / Creation / Broadcast / Performance</span>
                    <span class="rf-val"><?= clean($app['title']) ?></span>
                </td>
                <td style="width:26%;">
                    <span class="rf-lbl">Date of Creation / Broadcast (YYYY/MM/DD)</span>
                    <span class="rf-val"><?= clean(r_val($work['creation_date'] ?? '')) ?></span>
                </td>
                <td rowspan="2" style="width:22%;">
                    <span class="rf-lbl">Classification of the Work</span>
                    <span class="rf-val"><?= clean(r_val($work['classification'] ?? '')) ?></span>
                </td>
            </tr>
            <tr>
                <td>
                    <span class="rf-lbl">ISBN / ISSN / ISRC / ISWC / ISAN (if applicable)</span>
                    <span class="rf-val"><?= clean(r_val($work['standard_number'] ?? '')) ?></span>
                </td>
            </tr>
            <tr>
                <td colspan="2" rowspan="2">
                    <span class="rf-lbl">Disclaimers (Are you disclaiming authorship of any part/element of the submitted work?)</span>
                    <div class="rf-chk-wrap" style="margin-bottom:4px;">
                        <?= r_chk(empty($disclaimList), 'NONE (All parts/elements were created by the author/s)') ?>
                        <?= r_chk(!empty($disclaimList), 'YES (Disclaimed elements listed below):') ?>
                    </div>
                    <?php if (!empty($disclaimList) || !empty($work['disclaimers_other'])): ?>
                        <div class="rf-val" style="font-size:9.5px;">
                            <?= clean(implode(', ', $disclaimList)) ?><?= !empty($work['disclaimers_other']) ? ' | Others: ' . clean($work['disclaimers_other']) : '' ?>
                        </div>
                    <?php endif; ?>
                </td>
                <td colspan="2">
                    <span class="rf-lbl">Place of Creation / Broadcast / Performance (City &amp; Country)</span>
                    <span class="rf-val"><?= clean(r_val($work['place_of_creation'] ?? '')) ?></span>
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <span class="rf-lbl">Authorship Claim (Checked for classification of this work)</span>
                    <div class="rf-val" style="font-size:9.5px;">
                        <?= !empty($authClaimList) ? clean(implode(', ', $authClaimList)) : 'N/A' ?>
                        <?= !empty($work['authorship_claim_other']) ? ' | Others: ' . clean($work['authorship_claim_other']) : '' ?>
                    </div>
                </td>
            </tr>
        </tbody>
    </table>

    <div class="rf-note-bar">For the following questions, checkmarks (&#10003;) reflect the applicant's submitted answers and supporting details:</div>
    <table class="rf-grid">
        <tbody>
            <tr>
                <td colspan="2" style="width:55%;">
                    <span class="rf-lbl">Is the author/creator/performer deceased?</span>
                    <div class="rf-chk-wrap">
                        <?= r_chk(!$isDeceased, 'No') ?>
                        <?= r_chk($isDeceased, 'Yes') ?>
                        <span style="margin-left:8px;">Date of Death: <strong><?= clean(r_val($decl['author_death_date'] ?? '')) ?></strong></span>
                    </div>
                </td>
                <td colspan="2" style="width:45%;">
                    <span class="rf-lbl">With co-author(s)? (If Yes, see Supplemental Sheet BCRR 2025-2)</span>
                    <div class="rf-chk-wrap">
                        <?= r_chk(!$hasCoAuthors, 'No') ?>
                        <?= r_chk($hasCoAuthors, 'Yes (' . max(count($parties), count($coAuthorsList)) . ' listed)') ?>
                    </div>
                </td>
            </tr>
            <tr>
                <td colspan="4">
                    <span class="rf-lbl">Publication Details</span>
                    <div class="rf-chk-wrap" style="margin-bottom:3px;">
                        <span>Is the work published?</span>
                        <?= r_chk(!$isPublished, 'No') ?>
                        <?= r_chk($isPublished, 'Yes') ?>
                        <span>&middot; Publisher: <strong><?= clean(r_val($decl['publisher_name'] ?? '')) ?></strong></span>
                        <span>&middot; ISNI No.: <strong><?= clean(r_val($decl['publisher_isni'] ?? '')) ?></strong></span>
                    </div>
                    <div style="font-size:9.5px;">
                        Date of First Publication: <strong><?= clean(r_val($decl['first_pub_date'] ?? '')) ?></strong> &nbsp;|&nbsp;
                        Country of First Publication: <strong><?= clean(r_val($decl['first_pub_country'] ?? '')) ?></strong>
                    </div>
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <span class="rf-lbl">Is the work a derivative work?</span>
                    <div class="rf-chk-wrap">
                        <?= r_chk(!$isDerivative, 'No') ?>
                        <?= r_chk($isDerivative, 'Yes') ?>
                        <span>Original Work: <strong><?= clean(r_val($decl['original_work_name'] ?? '')) ?></strong></span>
                    </div>
                </td>
                <td colspan="2">
                    <span class="rf-lbl">Type of Derivative Work</span>
                    <span class="rf-val"><?= clean(r_val($decl['derivative_type'] ?? '')) ?></span>
                </td>
            </tr>
            <tr>
                <td colspan="4">
                    <span class="rf-lbl">Indigenous Knowledge, Systems, and Practices (IKSP)</span>
                    <div class="rf-chk-wrap">
                        <span>Derived from IKSP?</span>
                        <?= r_chk(!$isIksp, 'No') ?>
                        <?= r_chk($isIksp, 'Yes') ?>
                        <span>&middot; Source / Indigenous Community: <strong><?= clean(r_val($decl['iksp_source'] ?? '')) ?></strong></span>
                    </div>
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <span class="rf-lbl">Was Generative AI used in making the work?</span>
                    <div class="rf-chk-wrap">
                        <?= r_chk(!$usedGenAi, 'No') ?>
                        <?= r_chk($usedGenAi, 'Yes') ?>
                        <?php if ($usedGenAi): ?>
                            <span>(<?= clean(r_val($decl['gen_ai_details'] ?? '')) ?>)</span>
                        <?php endif; ?>
                    </div>
                </td>
                <td colspan="2">
                    <span class="rf-lbl">For Class N Applications (Programming Language(s) Used)</span>
                    <span class="rf-val"><?= clean(r_val($decl['class_n_languages'] ?? '')) ?></span>
                </td>
            </tr>
            <tr>
                <td colspan="4">
                    <span class="rf-lbl">For Recordation of Copyright Assignment, Exclusive License, &amp; Mortgage Agreement</span>
                    <div style="font-size:9.5px;">
                        Copyright Cert. No.: <strong><?= clean(r_val($rec['certificate_number'] ?? '')) ?></strong> &nbsp;|&nbsp;
                        Issuance Date: <strong><?= clean(r_val($rec['issuance_date'] ?? '')) ?></strong> &nbsp;|&nbsp;
                        Issued By: <strong><?= clean(r_val($rec['issued_by'] ?? '')) ?><?= !empty($rec['issued_by_other']) ? ' (' . clean($rec['issued_by_other']) . ')' : '' ?></strong>
                    </div>
                </td>
            </tr>
            <tr>
                <td colspan="4">
                    <ol class="rf-decl-list">
                        <li>I declare that I am duly authorized to file this copyright registration/recordation application for and in behalf of all the copyright owner/s.</li>
                        <li>I/We agree and give consent to the publication of my/our contact details to receive technical advice from ZPPSU-IPO / IPOPHL staff regarding licensing or commercialization.</li>
                        <li>I/We am/are requesting, authorizing, and giving consent to the enrollment and official registry indexing of this work.</li>
                        <li>I/We understand the terms for termination of registry posting and hold ZPPSU-IPO and its partners harmless in accordance with RA 8293.</li>
                    </ol>
                    <div class="rf-chk-wrap" style="justify-content:center;padding:2px 0 4px;">
                        <?= r_chk($agreeChecked, 'YES, I/We Agree') ?>
                        <?= r_chk(!$agreeChecked, 'NO, I/We Disagree') ?>
                    </div>
                </td>
            </tr>
            <tr>
                <td colspan="4">
                    <span class="rf-lbl">Documents Submitted (Form Checklist &amp; Attached Registry Files)</span>
                    <div style="font-size:9.5px;margin-bottom:3px;">
                        <strong>Checklist:</strong> <?= !empty($docsSub['items']) ? clean(implode(', ', (array) $docsSub['items'])) : 'Copy of the Work' ?><?= !empty($docsSub['other']) ? ' | Others: ' . clean($docsSub['other']) : '' ?>
                    </div>
                    <div style="font-size:9.2px;color:#222;">
                        <strong>Uploaded PDF(s):</strong>
                        <?php if (!empty($docRows)): ?>
                            <?= clean(implode(', ', array_map(static fn($d) => $d['file_name'] . ' (v' . (int) $d['version'] . ')', $docRows))) ?>
                        <?php else: ?>
                            None
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        </tbody>
    </table>

    <!-- COPYRIGHT OWNER & AUTHOR BLOCK -->
    <div class="rf-sec-bar"><span>Copyright Owner &amp; Applicant Details</span></div>
    <table class="rf-grid">
        <tbody>
            <tr>
                <td style="width:22%;"><span class="rf-lbl">Owner Type</span><span class="rf-val"><?= clean($owner['kind'] ?? 'Individual') ?></span></td>
                <td style="width:44%;"><span class="rf-lbl">Owner / Institution Name</span><span class="rf-val"><?= clean(($owner['kind'] ?? '') === 'Institution' ? r_val($owner['institution_name'] ?? '') : r_person($owner)) ?></span></td>
                <td style="width:34%;"><span class="rf-lbl">Email &amp; Contact</span><span class="rf-val"><?= clean(r_val($owner['email'] ?? ($app['email'] ?? ''))) ?> / <?= clean(r_val($owner['contact_number'] ?? ($app['contact_number'] ?? ''))) ?></span></td>
            </tr>
            <tr>
                <td colspan="3">
                    <span class="rf-lbl">Address (Street, Barangay, City/Municipality, Province, Region, Country, ZIP)</span>
                    <span class="rf-val"><?= clean(implode(', ', array_filter([
                        trim((string) ($owner['address_street'] ?? '')),
                        trim((string) ($owner['address_city'] ?? '')),
                        trim((string) ($owner['address_province'] ?? '')),
                        trim((string) ($owner['address_region'] ?? '')),
                        trim((string) ($owner['address_country'] ?? '')),
                        trim((string) ($owner['address_zip'] ?? '')),
                    ])) ?: ($app['applicant_address'] ?: 'N/A')) ?></span>
                </td>
            </tr>
            <?php if ($ownerIsAuthor === 'No' && is_array($author)): ?>
            <tr>
                <td colspan="3">
                    <span class="rf-lbl">Author / Creator / Performer (Distinct from Copyright Owner)</span>
                    <span class="rf-val"><?= clean(r_person($author)) ?> &middot; Nationality: <?= clean(r_val($author['nationality'] ?? '')) ?> &middot; <?= clean(r_val($author['email'] ?? '')) ?></span>
                </td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>

<?php elseif (is_array($formData) && in_array($formCodeRaw, ['IPOPHL-UM-2015', 'IPOPHL-FORM-300'], true)):
    $ipophlFormData = $formData;
?>
    <div class="rf-sec-bar">
        <span><?= clean($formData['form_title'] ?? 'Official IPOPHL Filing Record') ?></span>
        <span style="font-size:8.5px;font-weight:400;"><?= clean($formBadge) ?></span>
    </div>
    <table class="rf-grid">
        <tbody>
            <tr>
                <td colspan="3">
                    <span class="rf-lbl">Title of Invention / Utility Model / Industrial Design</span>
                    <span class="rf-val"><?= clean($app['title']) ?></span>
                </td>
            </tr>
            <tr>
                <td style="width:34%;"><span class="rf-lbl">Primary Applicant / Creator</span><span class="rf-val"><?= clean($ownerName) ?></span></td>
                <td style="width:33%;"><span class="rf-lbl">Email Address</span><span class="rf-val"><?= clean($app['email']) ?></span></td>
                <td style="width:33%;"><span class="rf-lbl">Contact Number</span><span class="rf-val"><?= clean(r_val($app['contact_number'] ?? '')) ?></span></td>
            </tr>
            <?php
            // Render all key-value groups from formData cleanly inside crisp boxes
            foreach ($formData as $sectionKey => $sectionVal):
                if (in_array($sectionKey, ['form_code', 'form_title', 'supplemental_parties', 'makers', 'designers', 'applicants_list', 'consents'], true)) continue;
                if (is_array($sectionVal)):
                    $pairs = [];
                    foreach ($sectionVal as $k => $v) {
                        $label = ucwords(str_replace('_', ' ', (string) $k));
                        $valStr = is_array($v) ? implode(', ', array_filter(array_map('strval', $v))) : trim((string) $v);
                        if ($valStr !== '') $pairs[] = [$label, $valStr];
                    }
                    if (!empty($pairs)):
            ?>
            <tr>
                <td colspan="3" style="background:#D9DCDE;font-weight:700;font-size:9px;text-transform:uppercase;padding:3px 7px;">
                    <?= clean(ucwords(str_replace('_', ' ', (string) $sectionKey))) ?>
                </td>
            </tr>
            <?php foreach (array_chunk($pairs, 2) as $pairRow): ?>
            <tr>
                <?php if (count($pairRow) === 2): ?>
                    <td style="width:50%;" colspan="1"><span class="rf-lbl"><?= clean($pairRow[0][0]) ?></span><span class="rf-val"><?= clean($pairRow[0][1]) ?></span></td>
                    <td style="width:50%;" colspan="2"><span class="rf-lbl"><?= clean($pairRow[1][0]) ?></span><span class="rf-val"><?= clean($pairRow[1][1]) ?></span></td>
                <?php else: ?>
                    <td colspan="3"><span class="rf-lbl"><?= clean($pairRow[0][0]) ?></span><span class="rf-val"><?= clean($pairRow[0][1]) ?></span></td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
            <?php endif; elseif (trim((string) $sectionVal) !== ''): ?>
            <tr>
                <td colspan="3"><span class="rf-lbl"><?= clean(ucwords(str_replace('_', ' ', (string) $sectionKey))) ?></span><span class="rf-val"><?= clean((string) $sectionVal) ?></span></td>
            </tr>
            <?php endif; endforeach; ?>
            <tr>
                <td colspan="3">
                    <span class="rf-lbl">Submitted Documents</span>
                    <span class="rf-val"><?= !empty($docRows) ? clean(implode(', ', array_map(static fn($d) => $d['file_name'] . ' (v' . (int) $d['version'] . ')', $docRows))) : 'None' ?></span>
                </td>
            </tr>
        </tbody>
    </table>
<?php else: ?>
    <!-- STANDARD PATENT / TRADEMARK / OTHERS BOXED RECEIPT -->
    <div class="rf-sec-bar">
        <span>Application &amp; Technical Disclosure Record</span>
        <span style="font-size:8.5px;font-weight:400;"><?= clean($categoryLabel) ?></span>
    </div>
    <table class="rf-grid">
        <tbody>
            <tr>
                <td colspan="2">
                    <span class="rf-lbl">Title of Work / Invention / Mark</span>
                    <span class="rf-val"><?= clean($app['title']) ?></span>
                </td>
            </tr>
            <tr>
                <td style="width:50%;"><span class="rf-lbl">Primary Applicant / Inventor</span><span class="rf-val"><?= clean($ownerName) ?></span></td>
                <td style="width:50%;"><span class="rf-lbl">Email &amp; Contact</span><span class="rf-val"><?= clean($app['email']) ?> / <?= clean(r_val($app['contact_number'] ?? '')) ?></span></td>
            </tr>
            <?php if (!empty($coAuthorsList)): ?>
            <tr>
                <td colspan="2">
                    <span class="rf-lbl">Co-Authors / Co-Inventors</span>
                    <span class="rf-val"><?= clean(implode('; ', $coAuthorsList)) ?></span>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($sections as $sec): ?>
            <tr>
                <td colspan="2">
                    <span class="rf-lbl"><?= clean($sec['label']) ?></span>
                    <span class="rf-val"><?= clean($sec['value']) ?></span>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr>
                <td colspan="2">
                    <span class="rf-lbl">Attached Registry Documents</span>
                    <span class="rf-val"><?= !empty($docRows) ? clean(implode(', ', array_map(static fn($d) => $d['file_name'] . ' (v' . (int) $d['version'] . ')', $docRows))) : 'None' ?></span>
                </td>
            </tr>
        </tbody>
    </table>
<?php endif; ?>

    <!-- DATA PRIVACY STATEMENT (R.A. 10173) AND SIGNATURE (BOTTOM BOX OF BCRR FORM 2025-1) -->
    <div class="rf-sec-bar"><span>ZPPSU-IPO Data Privacy Statement As Per R.A. 10173 (Data Privacy Act of 2012) and Signature</span></div>
    <table class="rf-grid" style="margin-bottom:4px;">
        <tbody>
            <tr>
                <td style="width:54%;">
                    <div style="font-size:8.5px;line-height:1.35;margin-bottom:6px;">
                        By selecting <strong>"I/WE AGREE"</strong> and submitting this filing, I/We understand that I/We are giving consent to the collection, storage, sharing, publishing, and other necessary processing of the personal information contained in this application by ZPPSU-IPO and IPOPHL in accordance with R.A. 10173 (Data Privacy Act of 2012).
                    </div>
                    <div class="rf-chk-wrap" style="justify-content:center;">
                        <?= r_chk($privacyAgree ?? true, 'I/WE AGREE') ?>
                        <?= r_chk(!($privacyAgree ?? true), 'I/WE DISAGREE') ?>
                    </div>
                </td>
                <td style="width:46%;">
                    <div style="font-size:8.5px;line-height:1.35;">
                        I/We declare that all information provided above and in all attached requirements are true and correct to the best of my/our knowledge.
                    </div>
                    <div class="rf-sig-box">
                        <div style="font-weight:700;font-size:10px;margin-bottom:2px;"><?= clean($ownerName) ?></div>
                        <div class="rf-sig-line">Applicant's Signature Over Printed Name &amp; Date (<?= clean(format_date($app['submitted_at'], 'Y/m/d')) ?>)</div>
                    </div>
                </td>
            </tr>
        </tbody>
    </table>

    <div class="rf-footer">
        <span>Official Filing Receipt &middot; ZPPSU Intellectual Property Office</span>
        <span>Generated: <?= clean(format_date(date('Y-m-d H:i:s'), 'M d, Y · h:i A')) ?> &middot; Ref: <?= clean($trackingCode) ?></span>
    </div>
</section>

<?php
// =========================================================================
// PAGE 2+: SUPPLEMENTAL SHEET (BCRR FORM 2025-2 FORMAT) IF CO-AUTHORS /
// ADDITIONAL PARTIES / MAKERS / DESIGNERS EXIST
// =========================================================================
$suppList = [];
if (is_array($formData)) {
    foreach (['supplemental_parties', 'makers', 'designers', 'applicants_list'] as $pk) {
        if (!empty($formData[$pk]) && is_array($formData[$pk])) {
            foreach ($formData[$pk] as $pRow) {
                if (is_array($pRow)) $suppList[] = $pRow;
            }
        }
    }
}
if (empty($suppList) && !empty($coAuthorsList)) {
    foreach ($coAuthorsList as $caName) {
        $suppList[] = ['full_name_raw' => $caName, 'party_role' => 'Co-Author / Co-Inventor'];
    }
}

if (!empty($suppList)):
?>
<section class="rf-sheet rf-page-break" aria-label="Supplemental Form for Additional Authors and Parties">
    <header class="rf-header">
        <div class="rf-brand">
            <img src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png" alt="ZPPSU-IPO Seal">
            <div class="rf-brand-text">
                <div class="rf-rep">Republic of the Philippines</div>
                <div class="rf-office">Zamboanga Peninsula Polytechnic State University</div>
                <div class="rf-sub">Intellectual Property Office (ZPPSU-IPO)</div>
            </div>
        </div>
        <div class="rf-meta-right">
            <div>ZPPSU Intellectual Property Center</div>
            <div>Ref Code: <strong><?= clean($trackingCode) ?></strong></div>
            <div class="rf-form-code-box"><?= $formCodeRaw === 'BCRR-2025-1' ? 'BCRR FORM 2025-2' : clean($formBadge . ' · SUPP.') ?></div>
        </div>
    </header>

    <h2 class="rf-title" style="font-size:15px;">
        Supplemental Form<br>
        <span style="font-size:12.5px;font-weight:700;">for Additional Author / Creator / Copyright Owner / Co-Inventor</span>
    </h2>

    <div class="rf-sec-bar"><span>Instructions</span></div>
    <table class="rf-grid">
        <tbody>
            <tr>
                <td>
                    1. This supplemental sheet accompanies Tracking Code <strong><?= clean($trackingCode) ?></strong> (<em><?= clean($app['title']) ?></em>).<br>
                    2. Put (N/A) in fields which are not applicable.
                </td>
            </tr>
        </tbody>
    </table>

    <?php foreach ($suppList as $idx => $sp):
        $pRole = (string) ($sp['party_role'] ?? 'Co-Author / Co-Creator');
        $displayFull = !empty($sp['full_name_raw']) ? (string) $sp['full_name_raw'] : r_person($sp);
    ?>
    <div class="rf-sec-bar">
        <span>Number <?= (int) ($idx + 1) ?> &mdash; <?= clean($pRole) ?></span>
        <span style="font-size:8.5px;font-weight:400;"><?= clean($displayFull) ?></span>
    </div>
    <div class="rf-sub-bar">For Individual Information Use Only</div>
    <table class="rf-grid" style="margin-bottom:0;">
        <tbody>
            <tr>
                <td style="width:27%;"><span class="rf-lbl">First Name</span><span class="rf-val"><?= clean(r_val($sp['first_name'] ?? $displayFull)) ?></span></td>
                <td style="width:23%;"><span class="rf-lbl">Middle Name</span><span class="rf-val"><?= clean(r_val($sp['middle_name'] ?? '')) ?></span></td>
                <td style="width:28%;"><span class="rf-lbl">Surname</span><span class="rf-val"><?= clean(r_val($sp['surname'] ?? ($sp['last_name'] ?? ''))) ?></span></td>
                <td style="width:22%;"><span class="rf-lbl">Suffix</span><span class="rf-val"><?= clean(r_val($sp['suffix'] ?? '')) ?></span></td>
            </tr>
            <tr>
                <td><span class="rf-lbl">Nationality / Residency</span><span class="rf-val"><?= clean(r_val($sp['nationality'] ?? ($sp['residency'] ?? ''))) ?></span></td>
                <td><span class="rf-lbl">Date of Birth</span><span class="rf-val"><?= clean(r_val($sp['birth_date'] ?? '')) ?></span></td>
                <td><span class="rf-lbl">Sex</span><span class="rf-val"><?= clean(r_val($sp['sex'] ?? '')) ?></span></td>
                <td><span class="rf-lbl">Civil Status</span><span class="rf-val"><?= clean(r_val($sp['civil_status'] ?? '')) ?></span></td>
            </tr>
        </tbody>
    </table>
    <div class="rf-sub-bar" style="border-top:none;">Contact Information and Address of Individual or Institution</div>
    <table class="rf-grid">
        <tbody>
            <tr>
                <td style="width:45%;"><span class="rf-lbl">Address (Street, Village, Barangay)</span><span class="rf-val"><?= clean(r_val($sp['address_street'] ?? ($sp['address'] ?? ''))) ?></span></td>
                <td style="width:28%;"><span class="rf-lbl">Municipality / City</span><span class="rf-val"><?= clean(r_val($sp['address_city'] ?? '')) ?></span></td>
                <td style="width:27%;"><span class="rf-lbl">Province / State</span><span class="rf-val"><?= clean(r_val($sp['address_province'] ?? '')) ?></span></td>
            </tr>
            <tr>
                <td><span class="rf-lbl">Email Address</span><span class="rf-val"><?= clean(r_val($sp['email'] ?? '')) ?></span></td>
                <td><span class="rf-lbl">Contact Number</span><span class="rf-val"><?= clean(r_val($sp['contact_number'] ?? '')) ?></span></td>
                <td><span class="rf-lbl">Country &amp; ZIP Code</span><span class="rf-val"><?= clean(r_val($sp['address_country'] ?? 'Philippines')) ?> <?= clean($sp['address_zip'] ?? '') ?></span></td>
            </tr>
        </tbody>
    </table>
    <?php endforeach; ?>

    <div class="rf-footer">
        <span>Supplemental Filing Sheet &middot; ZPPSU Intellectual Property Office</span>
        <span>Ref: <?= clean($trackingCode) ?></span>
    </div>
</section>
<?php endif; ?>

<?php if ($autoPrint): ?>
<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });</script>
<?php endif; ?>
</body>
</html>
