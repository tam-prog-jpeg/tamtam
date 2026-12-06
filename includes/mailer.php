<?php
/**
 * includes/mailer.php
 * -----------------------------------------------------------------
 * Centralized, zero-dependency SMTP Email Delivery Service for ZPPSU-IPO.
 *
 * Implements real RFC 5321 / RFC 3207 (STARTTLS) / RFC 4954 (AUTH LOGIN
 * & AUTH PLAIN) / RFC 5322 multipart/alternative MIME delivery over
 * PHP streams + OpenSSL.
 *
 * Security guarantees:
 *  - Reads SMTP credentials exclusively from environment variables / `.env`
 *  - Strictly strips CR/LF/NUL characters from headers (injection guard)
 *  - Redacts credentials, Base64 auth tokens, and OTP digits from logs
 *  - Prevents duplicate delivery via `email_logs` (event_key + recipient)
 *  - Never fakes delivery on misconfiguration or socket failure
 * -----------------------------------------------------------------
 */

require_once __DIR__ . '/env.php';

class Mailer
{
    /** Known hosted SMTP domains that always require authentication. */
    private const AUTH_REQUIRED_DOMAINS = [
        'gmail.com',
        'googlemail.com',
        'office365.com',
        'outlook.com',
        'hotmail.com',
        'brevo.com',
        'sendinblue.com',
        'sendgrid.net',
        'mailgun.org',
        'mailtrap.io',
        'postmarkapp.com',
        'amazonaws.com',
        'zoho.com',
        'resend.com',
    ];

    /** Per-request cache & pooled SMTP batch state (reduces multi-recipient handshake overhead). */
    private static ?array $cachedConfig = null;
    private static ?array $cachedStatus = null;
    private static int $batchDepth = 0;
    private static bool $batchMode = false;
    private static $poolSocket = null;
    private static string $poolKey = '';
    private static ?string $batchTransportError = null;
    private static bool $shutdownRegistered = false;

    /**
     * Begin a pooled SMTP batch so consecutive `send()` calls reuse one
     * authenticated TLS connection via `RSET` instead of repeating TCP+TLS+AUTH.
     * Supports nesting safely; always pair with `endBatch()` in a `finally` block.
     */
    public static function beginBatch(): void
    {
        self::$batchDepth++;
        if (self::$batchDepth === 1) {
            self::$batchMode = true;
            self::$batchTransportError = null;
        }
        if (!self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function([self::class, 'closePool']);
        }
    }

    /** End a pooled SMTP batch and cleanly QUIT/close the shared socket on outer exit. */
    public static function endBatch(): void
    {
        if (self::$batchDepth > 0) {
            self::$batchDepth--;
        }
        if (self::$batchDepth === 0) {
            self::$batchMode = false;
            self::$batchTransportError = null;
            self::closePool();
        }
    }

    /** Cleanly close any cached pooled SMTP connection. */
    public static function closePool(): void
    {
        if (is_resource(self::$poolSocket)) {
            @fwrite(self::$poolSocket, "QUIT\r\n");
            @fclose(self::$poolSocket);
        }
        self::$poolSocket = null;
        self::$poolKey = '';
    }

    /** Clear cached SMTP configuration (e.g. if settings changed mid-request). */
    public static function resetCache(): void
    {
        self::$cachedConfig = null;
        self::$cachedStatus = null;
    }

    /**
     * Load active SMTP configuration (internal only — contains password).
     */
    private static function loadConfig(?mysqli $conn = null): array
    {
        if (self::$cachedConfig !== null) {
            return self::$cachedConfig;
        }

        $settings = ($conn && function_exists('get_system_settings_map'))
            ? get_system_settings_map($conn)
            : [];

        $siteName  = trim((string) ($settings['site_name'] ?? 'ZPPSU Intellectual Property Office'));
        $siteEmail = trim((string) ($settings['site_email'] ?? 'ipo@zppsu.edu.ph'));

        $encryption = strtolower(trim((string) env_get('MAIL_ENCRYPTION', 'tls')));
        if (!in_array($encryption, ['tls', 'starttls', 'ssl', 'smtps', 'none', ''], true)) {
            $encryption = 'tls';
        }
        if ($encryption === '') {
            $encryption = 'none';
        }

        $fromAddress = trim((string) env_get('MAIL_FROM_ADDRESS', $siteEmail));
        $fromName    = trim((string) env_get('MAIL_FROM_NAME', $siteName));
        $replyTo     = trim((string) env_get('MAIL_REPLY_TO', $siteEmail ?: $fromAddress));

        self::$cachedConfig = [
            'enabled'      => env_bool('MAIL_ENABLED', true),
            'host'         => trim((string) env_get('MAIL_HOST', '')),
            'port'         => env_int('MAIL_PORT', $encryption === 'ssl' || $encryption === 'smtps' ? 465 : 587, 1, 65535),
            'encryption'   => $encryption,
            'username'     => trim((string) env_get('MAIL_USERNAME', '')),
            'password'     => (string) env_get('MAIL_PASSWORD', ''),
            'from_address' => $fromAddress,
            'from_name'    => $fromName !== '' ? $fromName : 'ZPPSU Intellectual Property Office',
            'reply_to'     => $replyTo,
            'timeout'      => env_int('MAIL_TIMEOUT', 10, 3, 60),
            'verify_peer'  => env_bool('MAIL_VERIFY_PEER', true),
        ];
        return self::$cachedConfig;
    }

    /**
     * Return safe, non-secret SMTP readiness metadata for Admin diagnostics UI.
     */
    public static function getPublicStatus(?mysqli $conn = null): array
    {
        if (self::$cachedStatus !== null) {
            return self::$cachedStatus;
        }
        $cfg = self::loadConfig($conn);
        $envFileExists = is_file(__DIR__ . '/../.env');
        $hasAuth = ($cfg['username'] !== '' && $cfg['password'] !== '');
        $needsAuth = self::hostRequiresAuth($cfg['host']);

        $ready = true;
        $reason = 'SMTP transport ready.';

        if (!$cfg['enabled']) {
            $ready = false;
            $reason = 'Email delivery is disabled (MAIL_ENABLED=false).';
        } elseif ($cfg['host'] === '') {
            $ready = false;
            $reason = $envFileExists
                ? 'MAIL_HOST is empty in .env.'
                : 'No .env file found. Copy .env.example to .env and configure SMTP credentials.';
        } elseif (!filter_var($cfg['from_address'], FILTER_VALIDATE_EMAIL)) {
            $ready = false;
            $reason = 'MAIL_FROM_ADDRESS is not a valid email address.';
        } elseif ($needsAuth && !$hasAuth) {
            $ready = false;
            $reason = 'MAIL_USERNAME and MAIL_PASSWORD are required for ' . $cfg['host'] . '.';
        } elseif (in_array($cfg['encryption'], ['tls', 'starttls', 'ssl', 'smtps'], true) && !extension_loaded('openssl')) {
            $ready = false;
            $reason = 'PHP OpenSSL extension is required for TLS/SSL SMTP delivery.';
        }

        self::$cachedStatus = [
            'enabled'         => $cfg['enabled'],
            'env_file_exists' => $envFileExists,
            'host'            => $cfg['host'],
            'port'            => $cfg['port'],
            'encryption'      => strtoupper($cfg['encryption']),
            'from_address'    => $cfg['from_address'],
            'from_name'       => $cfg['from_name'],
            'reply_to'        => $cfg['reply_to'],
            'has_auth'        => $hasAuth,
            'ready'           => $ready,
            'reason'          => $reason,
        ];
        return self::$cachedStatus;
    }

    /**
     * Send a single email over SMTP.
     *
     * @param array $message keys: to (string), to_name (?string), subject (string),
     *                       html (string), text (?string), reply_to (?string),
     *                       redact_tokens (?array of sensitive strings never logged)
     * @return array{ok:bool,status:string,message_id:?string,error:?string,provider:string}
     */
    public static function send(array $message, ?mysqli $conn = null): array
    {
        $cfg = self::loadConfig($conn);
        $redact = isset($message['redact_tokens']) && is_array($message['redact_tokens'])
            ? $message['redact_tokens']
            : [];

        $toEmail = self::cleanAddress((string) ($message['to'] ?? ''));
        $toName  = self::stripHeaderBreaks((string) ($message['to_name'] ?? ''));
        $subject = self::stripHeaderBreaks((string) ($message['subject'] ?? ''));
        $html    = (string) ($message['html'] ?? '');
        $text    = (string) ($message['text'] ?? '');
        $replyTo = self::cleanAddress((string) ($message['reply_to'] ?? $cfg['reply_to']));

        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'status' => 'failed', 'message_id' => null, 'error' => 'Invalid recipient email address.', 'provider' => 'smtp'];
        }
        if ($subject === '') {
            return ['ok' => false, 'status' => 'failed', 'message_id' => null, 'error' => 'Email subject cannot be empty.', 'provider' => 'smtp'];
        }
        if ($text === '' && $html !== '') {
            $text = self::htmlToPlainText($html);
        }

        if (!$cfg['enabled']) {
            return ['ok' => false, 'status' => 'skipped', 'message_id' => null, 'error' => 'Email delivery is disabled (MAIL_ENABLED=false).', 'provider' => 'smtp'];
        }

        $statusCheck = self::getPublicStatus($conn);
        if (!$statusCheck['ready']) {
            return ['ok' => false, 'status' => 'failed', 'message_id' => null, 'error' => $statusCheck['reason'], 'provider' => 'smtp'];
        }

        $fromEmail = self::cleanAddress($cfg['from_address']);
        $fromName  = self::stripHeaderBreaks($cfg['from_name']);
        $domain    = substr(strrchr($fromEmail, '@') ?: '@localhost', 1) ?: 'localhost';
        $heloHost  = preg_replace('/[^A-Za-z0-9.\-]/', '', $domain) ?: 'localhost';
        $messageId = '<' . bin2hex(random_bytes(12)) . '.' . time() . '@' . $heloHost . '>';

        $rawMime = self::buildMimeMessage([
            'from_email' => $fromEmail,
            'from_name'  => $fromName,
            'to_email'   => $toEmail,
            'to_name'    => $toName,
            'reply_to'   => filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? $replyTo : '',
            'subject'    => $subject,
            'message_id' => $messageId,
            'text'       => $text,
            'html'       => $html,
        ]);

        try {
            self::smtpTransmit($cfg, $heloHost, $fromEmail, $toEmail, $rawMime);
            return [
                'ok'         => true,
                'status'     => 'sent',
                'message_id' => $messageId,
                'error'      => null,
                'provider'   => 'smtp',
            ];
        } catch (Throwable $e) {
            $safeErr = self::sanitizeError($e->getMessage(), $cfg, $redact);
            error_log('[ZPPSU-IPO Mailer] Delivery failed to ' . self::maskEmail($toEmail) . ': ' . $safeErr);
            return [
                'ok'         => false,
                'status'     => 'failed',
                'message_id' => null,
                'error'      => $safeErr,
                'provider'   => 'smtp',
            ];
        }
    }

    /**
     * Send an email and record a sanitized audit row in `email_logs`.
     * Prevents duplicate delivery when `event_key` was already marked `sent`
     * for the same recipient.
     *
     * @param array $params keys: event_type (string), event_key (?string),
     *                      application_id (?int), recipient_user_id (?int),
     *                      recipient_role (?string), triggered_by (?int),
     *                      to (string), to_name (?string), subject (string),
     *                      html (string), text (?string), redact_tokens (?array)
     */
    public static function sendLogged(mysqli $conn, array $params): array
    {
        if (function_exists('ensure_email_schema')) {
            ensure_email_schema($conn);
        }

        $toEmail   = strtolower(self::cleanAddress((string) ($params['to'] ?? '')));
        $eventType = substr(trim((string) ($params['event_type'] ?? 'general')), 0, 60);
        $eventKey  = isset($params['event_key']) && trim((string) $params['event_key']) !== ''
            ? substr(trim((string) $params['event_key']), 0, 120)
            : null;
        $subject   = substr(self::stripHeaderBreaks((string) ($params['subject'] ?? '')), 0, 255);
        $appId     = !empty($params['application_id']) ? (int) $params['application_id'] : null;
        $recUserId = !empty($params['recipient_user_id']) ? (int) $params['recipient_user_id'] : null;
        $recRole   = !empty($params['recipient_role']) ? substr(trim((string) $params['recipient_role']), 0, 50) : null;
        $trigBy    = !empty($params['triggered_by']) ? (int) $params['triggered_by'] : null;

        // Deduplication check: never resend an event already delivered to this recipient
        if ($eventKey !== null && $toEmail !== '' && self::wasEventSent($conn, $eventKey, $toEmail)) {
            return [
                'ok'         => true,
                'status'     => 'duplicate_skipped',
                'duplicate'  => true,
                'message_id' => null,
                'error'      => null,
                'provider'   => 'smtp',
            ];
        }

        $result = self::send($params, $conn);

        // Store unique event_key only on successfully sent rows so transient failures remain retryable
        $logEventKey = ($result['status'] === 'sent') ? $eventKey : null;
        $errSummary  = $result['error'] !== null ? substr((string) $result['error'], 0, 490) : null;
        $msgId       = $result['message_id'] !== null ? substr((string) $result['message_id'], 0, 250) : null;
        $status      = in_array($result['status'], ['sent', 'failed', 'skipped'], true) ? $result['status'] : 'failed';
        $provider    = substr((string) ($result['provider'] ?? 'smtp'), 0, 40);

        try {
            $stmt = @mysqli_prepare(
                $conn,
                "INSERT INTO email_logs
                    (event_key, event_type, application_id, recipient_user_id, recipient_email, recipient_role, subject, status, provider, message_id, error_summary, triggered_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if ($stmt) {
                mysqli_stmt_bind_param(
                    $stmt,
                    'ssiisssssssi',
                    $logEventKey,
                    $eventType,
                    $appId,
                    $recUserId,
                    $toEmail,
                    $recRole,
                    $subject,
                    $status,
                    $provider,
                    $msgId,
                    $errSummary,
                    $trigBy
                );
                @mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        } catch (Throwable $logEx) {
            error_log('[ZPPSU-IPO Mailer] Failed to write email_logs row: ' . $logEx->getMessage());
        }

        return $result;
    }

    public static function wasEventSent(mysqli $conn, string $eventKey, string $recipientEmail): bool
    {
        $stmt = @mysqli_prepare(
            $conn,
            "SELECT email_log_id FROM email_logs WHERE event_key = ? AND recipient_email = ? AND status = 'sent' LIMIT 1"
        );
        if (!$stmt) {
            return false;
        }
        $email = strtolower(trim($recipientEmail));
        mysqli_stmt_bind_param($stmt, 'ss', $eventKey, $email);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $exists = ($res && mysqli_num_rows($res) > 0);
        mysqli_stmt_close($stmt);
        return $exists;
    }

    /**
     * Open and authenticate an RFC 5321 SMTP stream socket.
     *
     * @return resource
     */
    private static function openSmtpSession(array $cfg, string $heloHost)
    {
        $enc = $cfg['encryption'];
        $useImplicitSsl = ($enc === 'ssl' || $enc === 'smtps');
        $useStartTls    = ($enc === 'tls' || $enc === 'starttls');

        $remote = ($useImplicitSsl ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . $cfg['port'];
        $contextOpts = [
            'ssl' => [
                'verify_peer'       => (bool) $cfg['verify_peer'],
                'verify_peer_name'  => (bool) $cfg['verify_peer'],
                'allow_self_signed' => !(bool) $cfg['verify_peer'],
            ],
        ];
        $context = stream_context_create($contextOpts);
        $errno = 0;
        $errstr = '';

        $fp = @stream_socket_client($remote, $errno, $errstr, $cfg['timeout'], STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($fp)) {
            throw new RuntimeException("Unable to connect to SMTP server {$cfg['host']}:{$cfg['port']} ({$errstr} [{$errno}]).");
        }

        stream_set_timeout($fp, $cfg['timeout']);

        try {
            self::expectCode($fp, [220], 'SMTP greeting');
            $ehloResp = self::sendCommand($fp, 'EHLO ' . $heloHost, [250], 'EHLO');

            if ($useStartTls) {
                self::sendCommand($fp, 'STARTTLS', [220], 'STARTTLS');
                $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                    $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                }
                $okTls = @stream_socket_enable_crypto($fp, true, $cryptoMethod);
                if ($okTls !== true) {
                    throw new RuntimeException('STARTTLS cryptographic handshake failed.');
                }
                $ehloResp = self::sendCommand($fp, 'EHLO ' . $heloHost, [250], 'EHLO (post-TLS)');
            }

            if ($cfg['username'] !== '') {
                $upperCaps = strtoupper($ehloResp);
                if (strpos($upperCaps, 'AUTH') !== false && strpos($upperCaps, 'LOGIN') === false && strpos($upperCaps, 'PLAIN') !== false) {
                    $token = base64_encode("\0" . $cfg['username'] . "\0" . $cfg['password']);
                    self::sendCommand($fp, 'AUTH PLAIN ' . $token, [235], 'AUTH PLAIN');
                } else {
                    self::sendCommand($fp, 'AUTH LOGIN', [334], 'AUTH LOGIN');
                    self::sendCommand($fp, base64_encode($cfg['username']), [334], 'AUTH username');
                    self::sendCommand($fp, base64_encode($cfg['password']), [235], 'AUTH password');
                }
            }
            return $fp;
        } catch (Throwable $e) {
            @fclose($fp);
            throw $e;
        }
    }

    /**
     * Send one message over an already-authenticated SMTP socket.
     */
    private static function sendMessageOnSocket($fp, string $fromEmail, string $toEmail, string $rawMime): void
    {
        self::sendCommand($fp, 'MAIL FROM:<' . $fromEmail . '>', [250], 'MAIL FROM');
        self::sendCommand($fp, 'RCPT TO:<' . $toEmail . '>', [250, 251], 'RCPT TO');
        self::sendCommand($fp, 'DATA', [354], 'DATA');

        // RFC 5321 dot-stuffing & CRLF normalization
        $normalized = str_replace(["\r\n", "\r"], "\n", $rawMime);
        $normalized = str_replace("\n.", "\n..", $normalized);
        $normalized = str_replace("\n", "\r\n", $normalized);

        self::writeAll($fp, $normalized . "\r\n.\r\n");
        self::expectCode($fp, [250], 'DATA completion');
    }

    /**
     * Perform the RFC 5321 SMTP transaction over a stream socket.
     * Reuses a pooled authenticated connection during `beginBatch()`/`endBatch()`
     * and trips a per-batch circuit breaker on connection/TLS/AUTH failure.
     */
    private static function smtpTransmit(array $cfg, string $heloHost, string $fromEmail, string $toEmail, string $rawMime): void
    {
        if (!self::$batchMode) {
            $fp = self::openSmtpSession($cfg, $heloHost);
            try {
                self::sendMessageOnSocket($fp, $fromEmail, $toEmail, $rawMime);
                @self::writeAll($fp, "QUIT\r\n");
            } finally {
                @fclose($fp);
            }
            return;
        }

        // Fail fast if an earlier recipient in the same batch already hit a transport/auth error
        if (self::$batchTransportError !== null) {
            throw new RuntimeException(self::$batchTransportError);
        }

        $key = md5($cfg['host'] . ':' . $cfg['port'] . ':' . $cfg['encryption'] . ':' . $cfg['username'] . ':' . $heloHost);
        $reused = false;
        if (is_resource(self::$poolSocket) && self::$poolKey === $key && !@feof(self::$poolSocket)) {
            try {
                self::sendCommand(self::$poolSocket, 'RSET', [250], 'RSET');
                $reused = true;
            } catch (Throwable $resetEx) {
                self::closePool();
            }
        } elseif (is_resource(self::$poolSocket)) {
            self::closePool();
        }

        if (!$reused) {
            try {
                self::$poolSocket = self::openSmtpSession($cfg, $heloHost);
                self::$poolKey = $key;
            } catch (Throwable $connEx) {
                self::$batchTransportError = $connEx->getMessage();
                self::closePool();
                throw $connEx;
            }
        }

        try {
            self::sendMessageOnSocket(self::$poolSocket, $fromEmail, $toEmail, $rawMime);
        } catch (Throwable $sendEx) {
            // If a reused socket dropped mid-flight, reconnect once and retry cleanly
            if ($reused && stripos($sendEx->getMessage(), 'rejected') === false) {
                self::closePool();
                try {
                    self::$poolSocket = self::openSmtpSession($cfg, $heloHost);
                    self::$poolKey = $key;
                    self::sendMessageOnSocket(self::$poolSocket, $fromEmail, $toEmail, $rawMime);
                    return;
                } catch (Throwable $retryEx) {
                    self::closePool();
                    throw $retryEx;
                }
            }
            // Keep pooled session clean after a recipient-level rejection (e.g. 550)
            if (is_resource(self::$poolSocket)) {
                try {
                    self::sendCommand(self::$poolSocket, 'RSET', [250], 'RSET');
                } catch (Throwable $e) {
                    self::closePool();
                }
            }
            throw $sendEx;
        }
    }

    private static function sendCommand($fp, string $command, array $expectedCodes, string $stage): string
    {
        self::writeAll($fp, $command . "\r\n");
        return self::expectCode($fp, $expectedCodes, $stage);
    }

    private static function writeAll($fp, string $data): void
    {
        $len = strlen($data);
        $written = 0;
        while ($written < $len) {
            $chunk = @fwrite($fp, substr($data, $written));
            if ($chunk === false || $chunk === 0) {
                $meta = stream_get_meta_data($fp);
                if (!empty($meta['timed_out'])) {
                    throw new RuntimeException('SMTP socket write timed out.');
                }
                throw new RuntimeException('SMTP socket write failed.');
            }
            $written += $chunk;
        }
    }

    private static function expectCode($fp, array $expectedCodes, string $stage): string
    {
        $response = '';
        $code = 0;
        while (($line = @fgets($fp, 4096)) !== false) {
            $response .= $line;
            if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
                $code = (int) $m[1];
                if ($m[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }
        $meta = stream_get_meta_data($fp);
        if (!empty($meta['timed_out'])) {
            throw new RuntimeException("SMTP timeout during {$stage}.");
        }
        if ($response === '') {
            throw new RuntimeException("Empty SMTP response during {$stage}.");
        }
        if (!in_array($code, $expectedCodes, true)) {
            $brief = trim(preg_replace('/\s+/', ' ', $response));
            throw new RuntimeException("SMTP {$stage} rejected (HTTP/SMTP {$code}): {$brief}");
        }
        return $response;
    }

    private static function buildMimeMessage(array $m): string
    {
        $boundary = '=_zppsu_ipo_' . bin2hex(random_bytes(12));
        $headers = [
            'Date: ' . date('r'),
            'Message-ID: ' . $m['message_id'],
            'From: ' . self::formatAddressHeader($m['from_email'], $m['from_name']),
            'To: ' . self::formatAddressHeader($m['to_email'], $m['to_name']),
            'Subject: ' . self::encodeHeaderValue($m['subject']),
            'MIME-Version: 1.0',
            'X-Mailer: ZPPSU-IPO-Mailer/1.0',
            'Auto-Submitted: auto-generated',
        ];
        if (!empty($m['reply_to'])) {
            $headers[] = 'Reply-To: <' . $m['reply_to'] . '>';
        }

        if ($m['html'] !== '') {
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
            $parts = [
                'This is a multi-part message in MIME format.',
                '--' . $boundary,
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
                '',
                rtrim(chunk_split(base64_encode($m['text']), 76, "\r\n")),
                '--' . $boundary,
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
                '',
                rtrim(chunk_split(base64_encode($m['html']), 76, "\r\n")),
                '--' . $boundary . '--',
            ];
            return implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $parts);
        }

        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';
        return implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($m['text']), 76, "\r\n"));
    }

    private static function encodeHeaderValue(string $val): string
    {
        $val = self::stripHeaderBreaks($val);
        if ($val === '' || preg_match('/^[\x20-\x7E]+$/', $val)) {
            return $val;
        }
        return '=?UTF-8?B?' . base64_encode($val) . '?=';
    }

    private static function formatAddressHeader(string $email, string $name = ''): string
    {
        $cleanName = trim(str_replace(['"', '\\'], '', self::stripHeaderBreaks($name)));
        if ($cleanName === '') {
            return '<' . $email . '>';
        }
        if (preg_match('/^[\x20-\x7E]+$/', $cleanName)) {
            return '"' . $cleanName . '" <' . $email . '>';
        }
        return self::encodeHeaderValue($cleanName) . ' <' . $email . '>';
    }

    private static function stripHeaderBreaks(string $value): string
    {
        return trim((string) preg_replace('/[\r\n\0]+/', ' ', $value));
    }

    private static function cleanAddress(string $email): string
    {
        return trim((string) preg_replace('/[\r\n\0\s<>]+/', '', $email));
    }

    private static function hostRequiresAuth(string $host): bool
    {
        $h = strtolower(trim($host));
        if ($h === '' || in_array($h, ['localhost', '127.0.0.1', '::1'], true)) {
            return false;
        }
        foreach (self::AUTH_REQUIRED_DOMAINS as $domain) {
            if ($h === $domain || str_ends_with($h, '.' . $domain)) {
                return true;
            }
        }
        return false;
    }

    private static function htmlToPlainText(string $html): string
    {
        $s = preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $html);
        $s = preg_replace('/<(br|\/p|\/div|\/tr|\/li|\/h[1-6])\b[^>]*>/i', "\n", (string) $s);
        $s = strip_tags((string) $s);
        $s = html_entity_decode($s, ENT_QUOTES, 'UTF-8');
        $s = preg_replace("/[ \t]+\n/", "\n", $s);
        $s = preg_replace("/\n{3,}/", "\n\n", (string) $s);
        return trim((string) $s);
    }

    private static function sanitizeError(string $raw, array $cfg, array $extraRedact = []): string
    {
        $msg = trim((string) preg_replace('/[\r\n]+/', ' ', $raw));
        $secrets = $extraRedact;
        if (!empty($cfg['password'])) {
            $secrets[] = $cfg['password'];
            $secrets[] = base64_encode($cfg['password']);
            if (!empty($cfg['username'])) {
                $secrets[] = base64_encode("\0" . $cfg['username'] . "\0" . $cfg['password']);
            }
        }
        foreach ($secrets as $sec) {
            if (is_string($sec) && strlen($sec) >= 4) {
                $msg = str_replace($sec, '[REDACTED]', $msg);
            }
        }
        return substr($msg, 0, 480);
    }

    public static function maskEmail(string $email): string
    {
        $parts = explode('@', trim($email));
        if (count($parts) !== 2) {
            return '***';
        }
        $local = $parts[0];
        $keep = strlen($local) <= 2 ? 1 : 2;
        return substr($local, 0, $keep) . str_repeat('*', max(2, strlen($local) - $keep)) . '@' . $parts[1];
    }
}
