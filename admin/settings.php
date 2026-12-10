<?php
/**
 * admin/settings.php
 * -----------------------------------------------------------------
 * Professional System Configuration & Policy Governance:
 *  - Institutional identity, office acronym, and physical location
 *  - Official communication channels (email, hotlines)
 *  - Intake quotas, allowed file extensions, and code prefix
 *  - System availability and maintenance lockout controls
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rate_limiter.php';
require_once __DIR__ . '/../includes/email_notifications.php';
require_role(['Staff / Administrator']);
ensure_email_schema($conn);

$pageTitle   = 'Settings';
$currentPage = 'settings';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');

    // Separate diagnostic test email action (Admin-only, CSRF-protected, rate-limited)
    if (($_POST['action'] ?? '') === 'send_test_email') {
        $smtpBucket = 'uid:' . (int) $_SESSION['user_id'];
        $smtpCheck  = rl_check($conn, 'smtp_test', $smtpBucket, 5, 600);
        if (!$smtpCheck['allowed']) {
            set_flash('error', 'Too many SMTP test emails. Please wait ' . rl_format_wait($smtpCheck['retry_after']) . ' before testing again.');
            redirect('admin/settings.php#email-settings');
        }
        rl_record($conn, 'smtp_test', $smtpBucket);

        $testTo = strtolower(sanitize_input($_POST['test_email_to'] ?? ''));
        if (!filter_var($testTo, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Please enter a valid recipient email address for the SMTP test.');
            redirect('admin/settings.php#email-settings');
        }
        $smtpStat = Mailer::getPublicStatus($conn);
        $brand    = email_get_brand($conn);
        $tpl      = email_template_test([
            'recipient_name'  => $_SESSION['full_name'] ?? 'Administrator',
            'smtp_host'       => $smtpStat['host'] ?: '(unset)',
            'smtp_port'       => $smtpStat['port'],
            'smtp_encryption' => $smtpStat['encryption'],
            'timestamp'       => date('F j, Y · g:i A'),
        ], $brand);

        $res = Mailer::sendLogged($conn, [
            'event_type'     => 'smtp_diagnostic_test',
            'event_key'      => null,
            'recipient_role' => ROLE_ADMIN,
            'triggered_by'   => (int) $_SESSION['user_id'],
            'to'             => $testTo,
            'subject'        => $tpl['subject'],
            'html'           => $tpl['html'],
            'text'           => $tpl['text'],
        ]);

        if (!empty($res['ok'])) {
            log_audit($conn, $_SESSION['user_id'], 'smtp_test_email', "Sent SMTP test email to {$testTo}");
            set_flash('success', "Test email delivered successfully to {$testTo}.");
        } else {
            set_flash('error', 'Test email failed: ' . ($res['error'] ?? 'Unknown SMTP error. Check .env credentials.'));
        }
        redirect('admin/settings.php#email-settings');
    }

    $fields = [
        'site_name',
        'site_acronym',
        'site_email',
        'site_phone',
        'site_address',
        'max_upload_mb',
    ];
    
    foreach ($fields as $key) {
        $value = sanitize_input($_POST[$key] ?? '');
        if ($key === 'max_upload_mb') {
            $value = (string) max(1, min(100, (int) $value));
        }
        $stmt = mysqli_prepare($conn, "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        mysqli_stmt_bind_param($stmt, 'sss', $key, $value, $value);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    // Email notification routing settings (zero hardcoded personal addresses)
    $rawAdminList   = (string) ($_POST['admin_notification_emails'] ?? '');
    $cleanAdminList = implode(', ', email_parse_address_list($rawAdminList));
    $adminMode      = sanitize_input($_POST['email_notify_admin_mode'] ?? 'designated_and_admins');
    if (!in_array($adminMode, ['designated_and_admins', 'all_admins', 'designated_only'], true)) {
        $adminMode = 'designated_and_admins';
    }
    $emailSettings = [
        'admin_notification_emails' => $cleanAdminList,
        'email_notify_admin_mode'   => $adminMode,
        'email_notify_on_submit'    => isset($_POST['email_notify_on_submit']) ? '1' : '0',
        'email_notify_on_status'    => isset($_POST['email_notify_on_status']) ? '1' : '0',
        'email_notify_on_assign'    => isset($_POST['email_notify_on_assign']) ? '1' : '0',
    ];
    foreach ($emailSettings as $ek => $ev) {
        $est = mysqli_prepare($conn, "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        mysqli_stmt_bind_param($est, 'sss', $ek, $ev, $ev);
        mysqli_stmt_execute($est);
        mysqli_stmt_close($est);
    }

    // Strict institutional policy: allowed_file_types locked to PDF only (§4.3)
    $pdfOnly = 'pdf';
    $stmtPdf = mysqli_prepare($conn, "INSERT INTO system_settings (setting_key, setting_value) VALUES ('allowed_file_types', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    mysqli_stmt_bind_param($stmtPdf, 'ss', $pdfOnly, $pdfOnly);
    mysqli_stmt_execute($stmtPdf);
    mysqli_stmt_close($stmtPdf);
    
    $maintenance = isset($_POST['maintenance_mode']) ? '1' : '0';
    $stmt = mysqli_prepare($conn, "INSERT INTO system_settings (setting_key, setting_value) VALUES ('maintenance_mode', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    mysqli_stmt_bind_param($stmt, 'ss', $maintenance, $maintenance);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    log_audit($conn, $_SESSION['user_id'], 'update_settings', 'System configuration, email routing, and policies updated');
    set_flash('success', 'System configuration saved successfully.');
    redirect('admin/settings.php');
}

$settings = get_system_settings_map($conn, true);

$isMaintenance   = ($settings['maintenance_mode'] ?? '0') === '1';
$adminNotifyMode = $settings['email_notify_admin_mode'] ?? 'designated_and_admins';
$adminNotifyList = $settings['admin_notification_emails'] ?? '';
$notifyOnSubmit  = ($settings['email_notify_on_submit'] ?? '1') !== '0';
$notifyOnStatus  = ($settings['email_notify_on_status'] ?? '1') !== '0';
$notifyOnAssign  = ($settings['email_notify_on_assign'] ?? '1') !== '0';

$smtpStatus      = Mailer::getPublicStatus($conn);
$resolvedAdmins  = email_get_admin_recipients($conn, 0);

// Fetch latest 15 email delivery log entries (sanitized — zero OTP/secrets)
$emailLogRows = [];
$logRes = @mysqli_query(
    $conn,
    "SELECT email_log_id, event_type, application_id, recipient_email, recipient_role, subject, status, error_summary, created_at
     FROM email_logs
     ORDER BY email_log_id DESC
     LIMIT 15"
);
if ($logRes) {
    while ($lr = mysqli_fetch_assoc($logRes)) {
        $emailLogRows[] = $lr;
    }
}

$myAdminEmail = '';
$meEmStmt = mysqli_prepare($conn, "SELECT email FROM users WHERE user_id = ? LIMIT 1");
mysqli_stmt_bind_param($meEmStmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($meEmStmt);
$myAdminEmail = (string) (mysqli_fetch_assoc(mysqli_stmt_get_result($meEmStmt))['email'] ?? '');
mysqli_stmt_close($meEmStmt);

$allowedTypesRaw = $settings['allowed_file_types'] ?? 'pdf';
$allowedTypesArr = array_filter(array_map('trim', explode(',', strtolower($allowedTypesRaw))));

require_once __DIR__ . '/../includes/header.php';
?>

<!-- =====================================================================
     SUB-HEADER BAR
     ===================================================================== -->
<div class="sub-header-bar">
    <div>
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:var(--color-primary-600);margin-bottom:2px;">Configuration Center</div>
        <h1 style="font-size:20px;margin:0 0 4px;font-weight:800;letter-spacing:-0.025em;">System Configuration &amp; Policies</h1>
        <div style="font-size:13px;color:var(--color-text-muted);">Manage institutional branding, intake quotas, file constraints, and maintenance access.</div>
    </div>
    <div class="action-controls-group">
        <?php if ($isMaintenance): ?>
            <span class="badge badge-warning" style="padding:6px 14px;font-size:12px;display:flex;align-items:center;gap:6px;">
                <i data-lucide="alert-triangle" style="width:14px;height:14px;"></i>
                Maintenance Mode Active
            </span>
        <?php else: ?>
            <span class="badge badge-success" style="padding:6px 14px;font-size:12px;display:flex;align-items:center;gap:6px;">
                <span style="width:7px;height:7px;border-radius:50%;background:currentColor;display:inline-block;"></span>
                All Systems Operational
            </span>
        <?php endif; ?>
    </div>
</div>

<form method="POST" id="settingsForm">
    <?php csrf_field(); ?>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px;">
        
        <!-- Card 1: Institutional Identity & Communication -->
        <div class="card" style="border-radius:var(--radius-lg);">
            <div class="card-header" style="padding:16px 20px;border-bottom:1px solid var(--color-border);display:flex;align-items:center;gap:10px;">
                <div style="width:34px;height:34px;border-radius:8px;background:var(--color-primary-50);color:var(--color-primary-600);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                    <i data-lucide="building-2" style="width:18px;height:18px;"></i>
                </div>
                <div>
                    <h3 style="margin:0;font-size:15px;font-weight:700;">Portal Identity &amp; Contact</h3>
                    <div style="font-size:12px;color:var(--color-text-muted);">Institutional title, acronym, and communication channels.</div>
                </div>
            </div>
            <div class="card-body" style="padding:20px;">
                
                <!-- Office Name -->
                <div class="form-group">
                    <div class="form-label-row">
                        <label class="form-label" for="site_name">
                            Office / System Title
                            <span class="required-mark" aria-hidden="true">*</span>
                        </label>
                        <span class="field-counter" id="siteNameCounter">0 / 80</span>
                    </div>
                    <div class="input-icon-wrap has-left-icon">
                        <i data-lucide="building" class="input-icon-left"></i>
                        <input type="text" id="site_name" name="site_name" class="form-control" 
                               value="<?= clean($settings['site_name'] ?? 'ZPPSU Intellectual Property Office') ?>" 
                               maxlength="80" data-char-counter="#siteNameCounter" required>
                    </div>
                    <div class="form-hint">
                        <i data-lucide="info"></i>
                        <span>Displayed across portal topbars, official certificates, and transactional receipts.</span>
                    </div>
                </div>

                <!-- Office Acronym & Code Prefix -->
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="site_acronym">Institutional Acronym</label>
                        <div class="input-icon-wrap has-left-icon">
                            <i data-lucide="shield" class="input-icon-left"></i>
                            <input type="text" id="site_acronym" name="site_acronym" class="form-control" 
                                   value="<?= clean($settings['site_acronym'] ?? 'ZPPSU-IPO') ?>" placeholder="e.g. ZPPSU-IPO">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="tracking_format_display">Tracking Code Format</label>
                        <div class="input-icon-wrap has-left-icon">
                            <i data-lucide="hash" class="input-icon-left"></i>
                            <input type="text" id="tracking_format_display" class="form-control" value="YYYY-NNN (e.g. <?= date('Y') ?>-001)" readonly style="font-family:var(--font-mono);font-weight:600;">
                        </div>
                        <div class="form-hint"><span>Sequential yearly format locked per institutional indexing policy.</span></div>
                    </div>
                </div>

                <!-- Official Email -->
                <div class="form-group">
                    <label class="form-label" for="site_email">
                        Official Contact Email
                        <span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <div class="input-icon-wrap has-left-icon">
                        <i data-lucide="mail" class="input-icon-left"></i>
                        <input type="email" id="site_email" name="site_email" class="form-control" autocomplete="email" spellcheck="false" autocapitalize="none" inputmode="email"
                               value="<?= clean($settings['site_email'] ?? 'ipo@zppsu.edu.ph') ?>" required>
                    </div>
                    <div class="form-hint">
                        <i data-lucide="info"></i>
                        <span>Primary mailbox for university inquiries and system notification dispatch headers.</span>
                    </div>
                </div>

                <!-- Official Phone -->
                <div class="form-group">
                    <div class="form-label-row">
                        <label class="form-label" for="site_phone">Contact Hotline / Phone</label>
                        <span class="optional-badge">Optional</span>
                    </div>
                    <div class="input-icon-wrap has-left-icon">
                        <i data-lucide="phone" class="input-icon-left"></i>
                        <input type="text" id="site_phone" name="site_phone" class="form-control" 
                               value="<?= clean($settings['site_phone'] ?? '(062) 991-3876') ?>" placeholder="+63 (062) ...">
                    </div>
                </div>

                <!-- Office Physical Address -->
                <div class="form-group" style="margin-bottom:0;">
                    <div class="form-label-row">
                        <label class="form-label" for="site_address">Office Physical Location</label>
                        <span class="optional-badge">Optional</span>
                    </div>
                    <div class="input-icon-wrap has-left-icon">
                        <i data-lucide="map-pin" class="input-icon-left"></i>
                        <input type="text" id="site_address" name="site_address" class="form-control" 
                               value="<?= clean($settings['site_address'] ?? 'R.T. Lim Boulevard, Baliwasan, Zamboanga City') ?>">
                    </div>
                </div>

            </div>
        </div>

        <!-- Card 2: Document Intake Quotas & Formats -->
        <div class="card" style="border-radius:var(--radius-lg);">
            <div class="card-header" style="padding:16px 20px;border-bottom:1px solid var(--color-border);display:flex;align-items:center;gap:10px;">
                <div style="width:34px;height:34px;border-radius:8px;background:var(--color-success-bg);color:var(--color-success);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                    <i data-lucide="file-check-2" style="width:18px;height:18px;"></i>
                </div>
                <div>
                    <h3 style="margin:0;font-size:15px;font-weight:700;">Document Intake Quota &amp; Formats</h3>
                    <div style="font-size:12px;color:var(--color-text-muted);">Manage physical file intake quotas, MIME limits, and accepted formats.</div>
                </div>
            </div>
            <div class="card-body" style="padding:20px;">
                
                <!-- Maximum File Upload Size -->
                <div class="form-group">
                    <label class="form-label" for="max_upload_mb">
                        Maximum Upload File Size
                        <span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <div class="input-group" style="max-width:280px;">
                        <input type="number" id="max_upload_mb" name="max_upload_mb" class="form-control" 
                               min="1" max="100" value="<?= clean($settings['max_upload_mb'] ?? '10') ?>" required style="font-family:var(--font-mono);font-weight:600;">
                        <span class="input-group-text">MB per file</span>
                    </div>
                    <div class="form-hint">
                        <i data-lucide="info"></i>
                        <span>Enforced on all applicant document uploads, specs, drawings, and supporting claims.</span>
                    </div>
                </div>

                <!-- Strict PDF-Only Policy (§4.3) -->
                <div class="form-group">
                    <div class="form-label" id="allowedDocFmtLabel">Allowed Document Format</div>
                    <div aria-labelledby="allowedDocFmtLabel" style="display:flex;align-items:center;gap:10px;padding:12px 14px;border-radius:10px;background:var(--color-primary-50);border:1px solid var(--color-primary-100);">
                        <span class="badge-pdf" style="font-size:12px;padding:4px 10px;">PDF ONLY</span>
                        <span style="font-size:13px;color:var(--color-text);font-weight:600;">Strict Portable Document Format (.pdf) Enforcement</span>
                    </div>
                    <div class="form-hint" style="margin-top:8px;">
                        <i data-lucide="shield-check"></i>
                        <span>All new application attachments are validated by extension, server <code>finfo</code> MIME check, and <code>%PDF-</code> binary header verification. Non-PDF files are blocked automatically.</span>
                    </div>
                </div>

                <div style="background:var(--color-surface-subtle);border:1px solid var(--color-border);border-radius:var(--radius-md);padding:14px;margin-top:20px;">
                    <div style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;color:var(--color-text);margin-bottom:4px;">
                        <i data-lucide="shield-check" style="width:15px;height:15px;color:var(--color-success);"></i>
                        Intake Security Architecture
                    </div>
                    <div style="font-size:12px;color:var(--color-text-muted);line-height:1.5;">
                        Executable files (<code>.exe, .sh, .php, .js</code>) are unconditionally rejected at the server level regardless of configured extension lists to protect university infrastructure.
                    </div>
                </div>

            </div>
        </div>

    </div>

    <!-- Card 3: Email Delivery & Automated Notification Routing -->
    <div class="card" id="email-settings" style="border-radius:var(--radius-lg);margin-bottom:20px;">
        <div class="card-header" style="padding:16px 20px;border-bottom:1px solid var(--color-border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
            <div style="display:flex;align-items:center;gap:10px;">
                <div style="width:34px;height:34px;border-radius:8px;background:var(--color-primary-50);color:var(--color-primary-600);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                    <i data-lucide="mail-check" style="width:18px;height:18px;"></i>
                </div>
                <div>
                    <h3 style="margin:0;font-size:15px;font-weight:700;">Email Delivery &amp; Notification Routing</h3>
                    <div style="font-size:12px;color:var(--color-text-muted);">SMTP transport reads credentials strictly from environment variables / <code>.env</code> (never exposed in browser).</div>
                </div>
            </div>
            <?php if ($smtpStatus['ready']): ?>
                <span class="badge badge-success">SMTP Ready</span>
            <?php elseif (!$smtpStatus['enabled']): ?>
                <span class="badge badge-secondary">Disabled in .env</span>
            <?php else: ?>
                <span class="badge badge-warning">Needs .env Setup</span>
            <?php endif; ?>
        </div>
        <div class="card-body" style="padding:20px;">
            <!-- Read-Only Non-Secret SMTP Diagnostics -->
            <div class="dossier-summary-box" style="margin-bottom:18px;">
                <dl class="dossier-summary-list">
                    <div class="dossier-summary-row">
                        <dt>Transport Status</dt>
                        <dd style="font-size:13px;"><?= clean($smtpStatus['reason']) ?></dd>
                    </div>
                    <div class="dossier-summary-row">
                        <dt>SMTP Endpoint</dt>
                        <dd style="font-family:var(--font-mono);font-size:12.5px;">
                            <?= $smtpStatus['host'] !== '' ? clean($smtpStatus['host'] . ':' . $smtpStatus['port'] . ' (' . $smtpStatus['encryption'] . ')') : 'Not configured (copy .env.example to .env)' ?>
                        </dd>
                    </div>
                    <div class="dossier-summary-row">
                        <dt>Sender Header</dt>
                        <dd style="font-size:13px;"><?= clean($smtpStatus['from_name']) ?> &lt;<code style="font-family:var(--font-mono);font-size:12px;"><?= clean($smtpStatus['from_address']) ?></code>&gt;</dd>
                    </div>
                    <div class="dossier-summary-row">
                        <dt>Authentication</dt>
                        <dd style="font-size:13px;"><?= $smtpStatus['has_auth'] ? 'Credentials configured via environment (hidden)' : 'No SMTP password set' ?></dd>
                    </div>
                </dl>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px;">
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="email_notify_admin_mode">Administrator Notification Recipients</label>
                    <select id="email_notify_admin_mode" name="email_notify_admin_mode" class="form-control">
                        <option value="designated_and_admins" <?= $adminNotifyMode === 'designated_and_admins' ? 'selected' : '' ?>>Designated mailbox(es) + opted-in Staff / Administrators</option>
                        <option value="all_admins" <?= $adminNotifyMode === 'all_admins' ? 'selected' : '' ?>>All active opted-in Staff / Administrator accounts</option>
                        <option value="designated_only" <?= $adminNotifyMode === 'designated_only' ? 'selected' : '' ?>>Designated mailbox(es) only (fallback to active admins if empty)</option>
                    </select>
                    <div class="form-hint">
                        <i data-lucide="info"></i>
                        <span>Internal status updates are always scoped strictly to assigned handlers &amp; relevant reviewers.</span>
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <div class="form-label-row">
                        <label class="form-label" for="admin_notification_emails">Designated Admin Mailbox(es)</label>
                        <span class="optional-badge">Optional</span>
                    </div>
                    <input type="text" id="admin_notification_emails" name="admin_notification_emails" class="form-control"
                           value="<?= clean($adminNotifyList) ?>"
                           autocomplete="off" spellcheck="false" autocapitalize="none"
                           placeholder="ipo@zppsu.edu.ph, director.ipo@zppsu.edu.ph">
                    <div class="form-hint">
                        <i data-lucide="info"></i>
                        <span>Comma-separated addresses. Merged with <code>MAIL_ADMIN_ADDRESS</code> in <code>.env</code>.</span>
                    </div>
                </div>
            </div>

            <!-- Event Toggles -->
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;padding:12px 14px;background:var(--color-surface-subtle);border:1px solid var(--color-border);border-radius:10px;margin-bottom:12px;">
                <label for="email_notify_on_submit" style="display:flex;align-items:center;gap:9px;font-size:13px;font-weight:500;cursor:pointer;margin:0;">
                    <input type="checkbox" id="email_notify_on_submit" name="email_notify_on_submit" value="1" <?= $notifyOnSubmit ? 'checked' : '' ?> style="width:16px;height:16px;accent-color:#105430;">
                    <span>New application submission emails</span>
                </label>
                <label for="email_notify_on_assign" style="display:flex;align-items:center;gap:9px;font-size:13px;font-weight:500;cursor:pointer;margin:0;">
                    <input type="checkbox" id="email_notify_on_assign" name="email_notify_on_assign" value="1" <?= $notifyOnAssign ? 'checked' : '' ?> style="width:16px;height:16px;accent-color:#105430;">
                    <span>Evaluator assignment emails</span>
                </label>
                <label for="email_notify_on_status" style="display:flex;align-items:center;gap:9px;font-size:13px;font-weight:500;cursor:pointer;margin:0;">
                    <input type="checkbox" id="email_notify_on_status" name="email_notify_on_status" value="1" <?= $notifyOnStatus ? 'checked' : '' ?> style="width:16px;height:16px;accent-color:#105430;">
                    <span>Application status update emails</span>
                </label>
            </div>

            <div style="font-size:12px;color:var(--color-text-muted);">
                <strong>Active intake alert recipients (<?= count($resolvedAdmins) ?>):</strong>
                <?php if (empty($resolvedAdmins)): ?>
                    <span>None currently opted in.</span>
                <?php else: ?>
                    <?= clean(implode(', ', array_map(static fn($r) => $r['email'], $resolvedAdmins))) ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Card 4: System Availability & Emergency Maintenance Mode -->
    <div class="card" style="border-radius:var(--radius-lg);margin-bottom:24px;">
        <div class="card-header" style="padding:16px 20px;border-bottom:1px solid var(--color-border);display:flex;align-items:center;gap:10px;">
            <div style="width:34px;height:34px;border-radius:8px;background:var(--color-warning-bg);color:var(--color-warning);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <i data-lucide="shield-alert" style="width:18px;height:18px;"></i>
            </div>
            <div>
                <h3 style="margin:0;font-size:15px;font-weight:700;">System Availability &amp; Maintenance Lockout</h3>
                <div style="font-size:12px;color:var(--color-text-muted);">Control platform access for scheduled maintenance, database upgrades, or emergencies.</div>
            </div>
        </div>
        <div class="card-body" style="padding:20px;">
            
            <div style="display:flex;align-items:center;justify-content:space-between;padding:18px;background:var(--color-bg);border:1px solid var(--color-border);border-radius:var(--radius-md);gap:16px;">
                <div style="max-width:700px;">
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;">
                        <span style="font-weight:700;font-size:14px;color:var(--color-text);">Emergency Maintenance Lockout</span>
                        <?php if ($isMaintenance): ?>
                            <span class="badge badge-warning" style="font-size:11px;padding:2px 8px;">Active</span>
                        <?php else: ?>
                            <span class="badge badge-secondary" style="font-size:11px;padding:2px 8px;">Inactive</span>
                        <?php endif; ?>
                    </div>
                    <div style="font-size:12.5px;color:var(--color-text-muted);line-height:1.55;">
                        When active, only users with the <strong>Staff / Administrator</strong> role can log in. Applicants and Technical Evaluators will receive a maintenance notice during sign in.
                    </div>
                </div>
                <div>
                    <label class="form-switch form-switch-warning" for="maintenance_mode" aria-label="Toggle emergency maintenance lockout">
                        <input type="checkbox" role="switch" name="maintenance_mode" id="maintenance_mode" value="1" <?= $isMaintenance ? 'checked' : '' ?>>
                        <span class="form-switch-track">
                            <span class="form-switch-thumb"></span>
                        </span>
                    </label>
                </div>
            </div>

            <?php if ($isMaintenance): ?>
                <div style="margin-top:16px;background:var(--color-warning-bg);border:1px solid var(--color-warning);border-radius:var(--radius-md);padding:14px 18px;display:flex;align-items:flex-start;gap:12px;">
                    <i data-lucide="alert-triangle" style="width:20px;height:20px;color:var(--color-warning);flex-shrink:0;margin-top:2px;"></i>
                    <div style="font-size:12.5px;color:var(--color-warning-text);line-height:1.55;">
                        <strong>Warning: Maintenance lockout is currently ACTIVE.</strong> Public access and applicant submissions are paused. Only administrators can use the system. Toggle the switch above to <strong>OFF</strong> and save changes to restore public operation.
                    </div>
                </div>
            <?php endif; ?>

        </div>
        <div class="card-footer" style="padding:16px 20px;border-top:1px solid var(--color-border);background:var(--color-surface-subtle);display:flex;align-items:center;justify-content:space-between;border-bottom-left-radius:var(--radius-lg);border-bottom-right-radius:var(--radius-lg);">
            <div style="font-size:12px;color:var(--color-text-muted);display:flex;align-items:center;gap:6px;">
                <i data-lucide="clock" style="width:14px;height:14px;"></i>
                <span>Changes are written immediately to active production configurations.</span>
            </div>
            <div style="display:flex;gap:10px;">
                <a href="<?= BASE_URL ?>admin/settings.php" class="btn btn-outline btn-sm">Discard Changes</a>
                <button type="submit" class="btn btn-primary" style="padding:9px 24px;">
                    <i data-lucide="save" style="width:15px;height:15px;"></i>
                    Save Configuration
                </button>
            </div>
        </div>
    </div>
</form>

<!-- Standalone SMTP Test Email + Recent Delivery Logs (outside settingsForm) -->
<div class="card" style="border-radius:var(--radius-lg);margin-bottom:24px;">
    <div class="card-header" style="padding:14px 20px;">
        <div class="dossier-section-head" style="width:100%;margin-bottom:0;">
            <div class="dossier-section-title-group">
                <span class="dossier-section-num"><i data-lucide="send" style="width:14px;height:14px;"></i></span>
                <h3 class="dossier-section-title" style="font-size:14.5px;">SMTP Test &amp; Recent Email Delivery Log</h3>
            </div>
            <span class="badge badge-secondary tabular">Last <?= count($emailLogRows) ?> events</span>
        </div>
    </div>
    <div class="card-body" style="padding:18px 20px 20px;">
        <form method="POST" style="display:flex;align-items:flex-end;flex-wrap:wrap;gap:10px;margin-bottom:18px;">
            <?php csrf_field(); ?>
            <input type="hidden" name="action" value="send_test_email">
            <div style="flex:1;min-width:240px;max-width:380px;">
                <label class="form-label" for="test_email_to" style="font-size:12.5px;">Send Diagnostic Test Email To</label>
                <input type="email" id="test_email_to" name="test_email_to" class="form-control" value="<?= clean($myAdminEmail) ?>" placeholder="admin@zppsu.edu.ph" autocomplete="email" spellcheck="false" autocapitalize="none" inputmode="email" required>
            </div>
            <button type="submit" class="btn btn-outline" style="height:40px;">
                <i data-lucide="mail" style="width:14px;height:14px;"></i>
                Send Test Email
            </button>
        </form>

        <div class="dossier-table-box">
            <div class="table-wrap">
                <?php if (empty($emailLogRows)): ?>
                    <div style="padding:26px 16px;text-align:center;color:var(--color-text-muted);font-size:13px;">
                        No email delivery events have been logged yet.
                    </div>
                <?php else: ?>
                <table class="data-table" aria-label="Recent transactional email logs">
                    <thead>
                        <tr>
                            <th scope="col">Date / Time</th>
                            <th scope="col">Event</th>
                            <th scope="col">Recipient</th>
                            <th scope="col">Subject</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($emailLogRows as $el):
                            $badgeCls = $el['status'] === 'sent' ? 'badge-success' : ($el['status'] === 'skipped' ? 'badge-secondary' : 'badge-danger');
                        ?>
                        <tr>
                            <td class="tabular" style="font-family:var(--font-mono);font-size:11.5px;white-space:nowrap;color:var(--color-text-muted);">
                                <?= format_date($el['created_at'], 'M d, Y · h:i A') ?>
                            </td>
                            <td style="font-size:12px;font-family:var(--font-mono);"><?= clean($el['event_type']) ?></td>
                            <td>
                                <div style="font-size:12.5px;font-weight:600;"><?= clean($el['recipient_email']) ?></div>
                                <?php if (!empty($el['recipient_role'])): ?>
                                    <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($el['recipient_role']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12.5px;max-width:260px;">
                                <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= clean($el['subject']) ?>"><?= clean($el['subject']) ?></div>
                                <?php if (!empty($el['error_summary'])): ?>
                                    <div style="font-size:11px;color:#9E3A17;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= clean($el['error_summary']) ?>"><?= clean($el['error_summary']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?= $badgeCls ?>"><?= ucfirst(clean($el['status'])) ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Format chips dynamic synchronization with allowed_file_types input
    const inputField = document.getElementById('allowed_file_types');
    const chipButtons = document.querySelectorAll('#formatChipGroup .form-chip');

    chipButtons.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const format = this.dataset.format.toLowerCase();
            let current = inputField.value.split(',').map(s => s.trim().toLowerCase()).filter(Boolean);

            if (current.includes(format)) {
                current = current.filter(f => f !== format);
                this.classList.remove('active');
                const icon = this.querySelector('i, svg');
                if (icon) {
                    icon.setAttribute('data-lucide', 'plus');
                    if (typeof lucide !== 'undefined') lucide.createIcons();
                }
            } else {
                current.push(format);
                this.classList.add('active');
                const icon = this.querySelector('i, svg');
                if (icon) {
                    icon.setAttribute('data-lucide', 'check');
                    if (typeof lucide !== 'undefined') lucide.createIcons();
                }
            }
            inputField.value = current.join(',');
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

