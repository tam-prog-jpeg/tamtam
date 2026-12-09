<?php
/**
 * includes/email_templates.php
 * -----------------------------------------------------------------
 * Official Philippine Government / State University Correspondence
 * HTML + Plain-Text Email Templates (GOVPH / USWDS / Official Gazette
 * restrained letterhead aesthetic — zero AI slop, zero decorative
 * accent bars, zero bubbly SaaS pill badges, WCAG AAA readability):
 *   - Archival paper canvas (#F2F3F0) & flat document sheet (#FFFFFF)
 *   - Official Republic of the Philippines / ZPPSU-IPO Masthead (#105430)
 *   - Hairline formal document reference strip & ledger table (#C8CFC9)
 *   - Authoritative serif headings (Georgia) + neutral civic body sans
 *   - Tabular monospace reference numbers & timestamps
 *
 * Templates provided:
 *  1. email_template_verification_otp      (6-digit OTP verification code)
 *  2. email_template_registration_welcome  (Legacy template kept for compatibility; dispatch disabled)
 *  3. email_template_submission_applicant  (Submission receipt for applicant)
 *  4. email_template_submission_admin      (New filing notice for administrators)
 *  5. email_template_assignment_staff      (Docket assignment for Technical Evaluator)
 *  5B. email_template_assignment_applicant (Evaluator assigned notice for applicant)
 *  6. email_template_status_accepted       (Application approved notice)
 *  7. email_template_status_rejected       (Application rejected notice)
 *  8. email_template_status_update         (General application status notice)
 *  9. email_template_test                  (Admin SMTP diagnostic notice)
 * 10. email_template_account_verified      (Account verification approved notice)
 * -----------------------------------------------------------------
 */

if (!function_exists('email_esc')) {
    function email_esc($value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

function email_get_brand(?mysqli $conn = null): array
{
    $settings = ($conn && function_exists('get_system_settings_map'))
        ? get_system_settings_map($conn)
        : [];
    return [
        'site_name'    => trim((string) ($settings['site_name'] ?? 'ZPPSU Intellectual Property Office')),
        'site_acronym' => trim((string) ($settings['site_acronym'] ?? 'ZPPSU-IPO')),
        'site_email'   => trim((string) ($settings['site_email'] ?? 'ipo@zppsu.edu.ph')),
        'site_phone'   => trim((string) ($settings['site_phone'] ?? '(062) 991-3876')),
        'site_address' => trim((string) ($settings['site_address'] ?? 'R.T. Lim Boulevard, Baliwasan, Zamboanga City')),
        'portal_url'   => function_exists('app_absolute_url') ? app_absolute_url('') : '',
        'timestamp'    => date('F j, Y · g:i A'),
    ];
}

function email_status_pill_html(string $status, ?string $labelOverride = null): string
{
    $label = $labelOverride ?? (function_exists('status_label') ? status_label($status) : ucwords(str_replace('_', ' ', $status)));
    $palette = match ($status) {
        'approved'     => ['#EDF4EF', '#0E4A2A', '#B8D1C0'],
        'rejected'     => ['#FAF1F0', '#7D2018', '#DFBEBA'],
        'returned'     => ['#FBF4EE', '#85320E', '#E3C3B0'],
        'evaluated'    => ['#EDF4EF', '#145232', '#C0D6C7'],
        'under_review' => ['#F1F3F1', '#1F2622', '#C8CFC9'],
        default        => ['#F3F4F2', '#343D38', '#CFD5D0'],
    };
    return '<span style="display:inline-block;padding:3px 9px;border-radius:2px;font-family:\'IBM Plex Mono\',Consolas,Menlo,monospace;font-size:11px;font-weight:700;letter-spacing:0.04em;text-transform:uppercase;'
         . 'background-color:' . $palette[0] . ';color:' . $palette[1] . ';border:1px solid ' . $palette[2] . ';">'
         . email_esc($label) . '</span>';
}

function email_details_table_html(array $rows): string
{
    $html = '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" '
          . 'style="margin:18px 0;border-collapse:collapse;border:1px solid #C8CFC9;background-color:#FFFFFF;">';
    $total = count($rows);
    $i = 0;
    foreach ($rows as $row) {
        $i++;
        $border  = ($i < $total) ? 'border-bottom:1px solid #D8DDD8;' : '';
        $label   = email_esc($row['label'] ?? '');
        $valHtml = !empty($row['raw_html']) ? (string) $row['value'] : email_esc($row['value'] ?? '—');
        $mono    = !empty($row['mono']) ? "font-family:'IBM Plex Mono',Consolas,Menlo,monospace;font-weight:600;letter-spacing:0.01em;" : '';
        $html .= '<tr>'
               . '<td class="kv-label" style="width:36%;padding:10px 14px;background-color:#F5F6F4;color:#2F3833;font-size:12px;font-weight:700;vertical-align:top;' . $border . 'border-right:1px solid #D8DDD8;">'
               . $label . '</td>'
               . '<td class="kv-val" style="padding:10px 14px;background-color:#FFFFFF;color:#141916;font-size:13.5px;line-height:1.5;vertical-align:top;' . $border . $mono . '">'
               . $valHtml . '</td>'
               . '</tr>';
    }
    $html .= '</table>';
    return $html;
}

function email_note_box_html(string $heading, string $body, string $tone = 'neutral'): string
{
    $styles = match ($tone) {
        'danger'  => ['bg' => '#FAF2F1', 'bd' => '#DFBEBA', 'hd' => '#7D2018', 'tx' => '#2F1512'],
        'warning' => ['bg' => '#FBF5F0', 'bd' => '#E3C3B0', 'hd' => '#85320E', 'tx' => '#331A0D'],
        'success' => ['bg' => '#F2F7F3', 'bd' => '#BFD5C6', 'hd' => '#0E4A2A', 'tx' => '#162B1F'],
        default   => ['bg' => '#F5F6F4', 'bd' => '#CFD5D0', 'hd' => '#2F3833', 'tx' => '#1F2622'],
    };
    return '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" '
         . 'style="margin:16px 0;border-collapse:collapse;background-color:' . $styles['bg'] . ';border:1px solid ' . $styles['bd'] . ';">'
         . '<tr><td style="padding:14px 16px;">'
         . '<div style="font-family:\'IBM Plex Mono\',Consolas,Menlo,monospace;font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:0.08em;color:' . $styles['hd'] . ';margin-bottom:6px;">'
         . email_esc($heading) . '</div>'
         . '<div style="font-size:13.5px;line-height:1.6;color:' . $styles['tx'] . ';white-space:pre-line;">'
         . nl2br(email_esc(trim($body)), false) . '</div>'
         . '</td></tr></table>';
}

function email_wrap_layout(array $opts, array $brand): string
{
    $preheader  = email_esc($opts['preheader'] ?? '');
    $eyebrow    = email_esc($opts['eyebrow'] ?? 'OFFICIAL NOTICE');
    $heading    = email_esc($opts['heading'] ?? '');
    $greeting   = email_esc($opts['greeting'] ?? 'Sir / Madam,');
    $bodyHtml   = (string) ($opts['body_html'] ?? '');
    $ctaLabel   = trim((string) ($opts['cta_label'] ?? ''));
    $ctaUrl     = trim((string) ($opts['cta_url'] ?? ''));
    $ctaColor   = trim((string) ($opts['cta_color'] ?? '#105430'));
    $footerNote = trim((string) ($opts['footer_note'] ?? 'This is an official system-generated notice from the ZPPSU Intellectual Property Office. Please do not reply directly to this email.'));
    $timestamp  = email_esc($opts['timestamp'] ?? ($brand['timestamp'] ?? date('F j, Y · g:i A')));

    $ctaBlock = '';
    if ($ctaLabel !== '' && $ctaUrl !== '') {
        $safeUrl = email_esc($ctaUrl);
        $ctaBlock = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:22px 0 8px;">'
                  . '<tr><td align="left" style="border-radius:3px;background-color:' . $ctaColor . ';">'
                  . '<a href="' . $safeUrl . '" target="_blank" style="display:inline-block;padding:11px 22px;font-family:\'Public Sans\',Arial,Helvetica,sans-serif;font-size:13.5px;font-weight:700;color:#FFFFFF;text-decoration:none;border-radius:3px;letter-spacing:0.01em;">'
                  . email_esc($ctaLabel) . '</a>'
                  . '</td></tr></table>'
                  . '<p style="margin:8px 0 0;font-size:11.5px;line-height:1.5;color:#4B5550;word-break:break-all;">'
                  . 'Portal link: <a href="' . $safeUrl . '" style="color:#105430;text-decoration:underline;">' . $safeUrl . '</a></p>';
    }

    return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
         . '<meta name="viewport" content="width=device-width,initial-scale=1.0">'
         . '<title>' . $heading . '</title>'
         . '<style>'
         . '@media only screen and (max-width:620px){'
         . '.email-wrap{padding:12px 8px !important;}'
         . '.email-pad{padding:20px 18px !important;}'
         . '.email-meta-td{display:block !important;width:100% !important;text-align:left !important;padding-top:2px !important;}'
         . '.kv-label,.kv-val{display:block !important;width:100% !important;box-sizing:border-box !important;border-right:none !important;}'
         . '.kv-label{padding-bottom:4px !important;border-bottom:none !important;}'
         . '.kv-val{padding-top:2px !important;}'
         . '.otp-digits{font-size:28px !important;letter-spacing:8px !important;}'
         . '}'
         . '</style></head>'
         . '<body style="margin:0;padding:0;background-color:#F2F3F0;font-family:\'Public Sans\',-apple-system,BlinkMacSystemFont,\'Segoe UI\',Arial,sans-serif;color:#141916;">'
         . '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#F2F3F0;">' . $preheader . '</div>'
         . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background-color:#F2F3F0;">'
         . '<tr><td align="center" class="email-wrap" style="padding:24px 16px;">'
         . '<table role="presentation" cellpadding="0" cellspacing="0" width="600" style="max-width:600px;width:100%;background-color:#FFFFFF;border:1px solid #C8CFC9;border-collapse:collapse;">'
         // Official Philippine State University Letterhead Masthead
         . '<tr><td class="email-pad" style="padding:20px 28px;background-color:#105430;color:#FFFFFF;">'
         . '<div style="font-family:\'Public Sans\',Arial,Helvetica,sans-serif;font-size:10px;font-weight:700;letter-spacing:0.14em;text-transform:uppercase;color:#DCEAE1;margin-bottom:4px;">Republic of the Philippines</div>'
         . '<div style="font-family:Georgia,\'Times New Roman\',serif;font-size:16.5px;font-weight:700;line-height:1.25;color:#FFFFFF;">Zamboanga Peninsula Polytechnic State University</div>'
         . '<div style="font-family:\'Public Sans\',Arial,Helvetica,sans-serif;font-size:12.5px;font-weight:500;color:#E7F1EB;margin-top:3px;">Intellectual Property Office (' . email_esc($brand['site_acronym']) . ')</div>'
         . '</td></tr>'
         // Formal Notice Classification & Date Bar
         . '<tr><td style="padding:9px 28px;background-color:#F5F6F4;border-bottom:1px solid #D2D8D3;">'
         . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%"><tr>'
         . '<td class="email-meta-td" style="font-family:\'IBM Plex Mono\',Consolas,Menlo,monospace;font-size:10.5px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#2F3833;">'
         . $eyebrow . '</td>'
         . '<td class="email-meta-td" align="right" style="font-family:\'IBM Plex Mono\',Consolas,Menlo,monospace;font-size:10.5px;color:#46504A;white-space:nowrap;">'
         . $timestamp . '</td>'
         . '</tr></table>'
         . '</td></tr>'
         // Main Notice Body
         . '<tr><td class="email-pad" style="padding:26px 28px 24px;">'
         . '<h1 style="margin:0 0 18px;padding-bottom:12px;border-bottom:1px solid #E1E5E2;font-family:Georgia,\'Times New Roman\',serif;font-size:20px;line-height:1.32;font-weight:700;color:#141916;">'
         . $heading . '</h1>'
         . '<p style="margin:0 0 14px;font-size:14px;line-height:1.62;color:#1F2622;">' . $greeting . '</p>'
         . $bodyHtml
         . $ctaBlock
         . '</td></tr>'
         // Official Government Footer
         . '<tr><td class="email-pad" style="padding:16px 28px;background-color:#F5F6F4;border-top:1px solid #C8CFC9;font-size:11.5px;line-height:1.6;color:#46504A;">'
         . '<div style="font-weight:700;color:#141916;">' . email_esc($brand['site_name']) . '</div>'
         . '<div>' . email_esc($brand['site_address']) . ' &middot; Tel. ' . email_esc($brand['site_phone']) . ' &middot; '
         . '<a href="mailto:' . email_esc($brand['site_email']) . '" style="color:#105430;text-decoration:underline;">' . email_esc($brand['site_email']) . '</a></div>'
         . '<div style="margin-top:6px;color:#4B5550;">' . email_esc($footerNote) . '</div>'
         . '<div style="margin-top:4px;color:#5A645E;">Issued in compliance with Republic Act No. 8293 (Intellectual Property Code of the Philippines) and Republic Act No. 10173 (Data Privacy Act of 2012).</div>'
         . '</td></tr>'
         . '</table>'
         . '</td></tr></table></body></html>';
}

/* =========================================================================
   1. EMAIL VERIFICATION CODE (OTP — GitHub-Inspired Copy Code Layout)
   ========================================================================= */
function email_template_verification_otp(array $data, array $brand): array
{
    $code       = (string) ($data['code'] ?? '');
    $expiryMins = (int) ($data['expiry_minutes'] ?? 10);
    $email      = (string) ($data['email'] ?? '');
    $timestamp  = (string) ($data['timestamp'] ?? $brand['timestamp']);
    $copyUrl    = function_exists('app_absolute_url')
        ? app_absolute_url('copy_code.html#' . rawurlencode($code))
        : '';

    $subject = "[{$brand['site_acronym']}] Email Verification Code: {$code}";

    $copyBtnHtml = '';
    if ($copyUrl !== '') {
        $safeCopyUrl = email_esc($copyUrl);
        $copyBtnHtml = '<table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:14px auto 10px;">'
                     . '<tr><td align="center" style="border-radius:6px;background-color:#105430;">'
                     . '<a href="' . $safeCopyUrl . '" target="_blank" style="display:inline-block;padding:10px 22px;font-family:\'Public Sans\',-apple-system,BlinkMacSystemFont,\'Segoe UI\',Arial,sans-serif;font-size:13.5px;font-weight:600;color:#FFFFFF;text-decoration:none;border-radius:6px;border:1px solid #0C4326;">'
                     . 'Copy Code</a>'
                     . '</td></tr></table>';
    }

    $bodyHtml = '<p style="margin:0 0 16px;font-size:14px;line-height:1.62;color:#1F2622;">'
              . 'Please verify your email address to continue your applicant registration on the <strong>'
              . email_esc($brand['site_name']) . '</strong> portal.</p>'
              . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="margin:18px 0;border-collapse:separate;border-spacing:0;background-color:#F6F8FA;border:1px solid #D0D7DE;border-radius:6px;">'
              . '<tr><td align="center" style="padding:24px 18px 20px;">'
              . '<div style="font-family:\'Public Sans\',-apple-system,BlinkMacSystemFont,\'Segoe UI\',Arial,sans-serif;font-size:12.5px;font-weight:600;color:#46504A;margin-bottom:10px;">Your verification code</div>'
              . '<div class="otp-digits" style="font-family:\'IBM Plex Mono\',ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:34px;font-weight:700;letter-spacing:8px;color:#141916;background-color:#FFFFFF;display:inline-block;padding:12px 22px 12px 30px;border:1px solid #D0D7DE;border-radius:6px;user-select:all;-webkit-user-select:all;-moz-user-select:all;cursor:text;">'
              . email_esc($code) . '</div>'
              . $copyBtnHtml
              . '<div style="font-size:12px;line-height:1.5;color:#46504A;margin-top:6px;">Select the code above or click <strong>Copy Code</strong> to copy it. Expires in <strong>' . $expiryMins . ' minutes</strong>.</div>'
              . '</td></tr></table>'
              . email_note_box_html(
                  'Security Advisory',
                  "Do not share this verification code with anyone. ZPPSU-IPO personnel will never ask for this code. If you did not request registration for {$email}, you may safely ignore this notice.",
                  'neutral'
              );

    $html = email_wrap_layout([
        'preheader' => "Your ZPPSU-IPO verification code is {$code}. Valid for {$expiryMins} minutes.",
        'eyebrow'   => 'Official Notice · Email Verification',
        'heading'   => 'Verify Your Email Address',
        'greeting'  => 'Dear Applicant,',
        'body_html' => $bodyHtml,
        'timestamp' => $timestamp,
    ], $brand);

    $text = "REPUBLIC OF THE PHILIPPINES\n"
          . "Zamboanga Peninsula Polytechnic State University\n"
          . "{$brand['site_name']} — Email Verification\n"
          . "Issued: {$timestamp}\n\n"
          . "Dear Applicant,\n\n"
          . "Your 6-digit verification code is:\n\n"
          . "{$code}\n\n"
          . ($copyUrl !== '' ? "One-click Copy Code link:\n{$copyUrl}\n\n" : '')
          . "This code expires in {$expiryMins} minutes.\n"
          . "Do not share this code with anyone. If you did not request registration for {$email}, disregard this notice.\n\n"
          . "— {$brand['site_name']} ({$brand['site_email']})";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   2. REGISTRATION RECEIVED (LEGACY TEMPLATE — DISPATCH DISABLED BY POLICY)
   ========================================================================= */
function email_template_registration_welcome(array $data, array $brand): array
{
    $name      = (string) ($data['applicant_name'] ?? 'Applicant');
    $username  = (string) ($data['username'] ?? '');
    $email     = (string) ($data['email'] ?? '');
    $type      = (string) ($data['applicant_type'] ?? 'Applicant');
    $college   = (string) ($data['college_name'] ?? '—');
    $loginUrl  = (string) ($data['login_url'] ?? app_absolute_url('login.php'));
    $timestamp = (string) ($data['timestamp'] ?? $brand['timestamp']);

    $subject = "[{$brand['site_acronym']}] Applicant Registration Received";

    $rows = [
        ['label' => 'Indexed Author Name', 'value' => $name, 'mono' => true],
        ['label' => 'Username',            'value' => $username, 'mono' => true],
        ['label' => 'Verified Email',      'value' => $email],
        ['label' => 'Affiliation',         'value' => $type],
        ['label' => 'College / Office',    'value' => $college],
        ['label' => 'Date Recorded',       'value' => $timestamp],
    ];

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.62;color:#1F2622;">'
              . 'Your applicant registration has been recorded in the <strong>' . email_esc($brand['site_name']) . '</strong> registry system.</p>'
              . email_details_table_html($rows)
              . email_note_box_html(
                  'Pending Administrative Approval',
                  "Your account requires verification by an IPO Administrator before portal sign-in is enabled. An official notice will be sent to {$email} once approved.",
                  'warning'
              );

    $html = email_wrap_layout([
        'preheader' => "Applicant registration recorded for {$name} — pending IPO administrator approval.",
        'eyebrow'   => 'Official Notice · Registration Record',
        'heading'   => 'Applicant Registration Pending Verification',
        'greeting'  => "Dear {$name},",
        'body_html' => $bodyHtml,
        'cta_label' => 'Portal Sign-In Page',
        'cta_url'   => $loginUrl,
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Applicant Registration Pending Verification\n"
          . "Issued: {$timestamp}\n\n"
          . "Dear {$name},\n\n"
          . "Your applicant registration has been recorded and is awaiting IPO Administrator approval.\n\n"
          . "Indexed Name: {$name}\nUsername: {$username}\nVerified Email: {$email}\nAffiliation: {$type}\nCollege / Office: {$college}\n\n"
          . "Portal Sign-In: {$loginUrl}\n\n— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   3. APPLICATION SUBMISSION RECEIPT (APPLICANT)
   ========================================================================= */
function email_template_submission_applicant(array $data, array $brand): array
{
    $code      = (string) ($data['tracking_code'] ?? '');
    $title     = (string) ($data['title'] ?? '');
    $name      = (string) ($data['applicant_name'] ?? 'Applicant');
    $category  = (string) ($data['category'] ?? '');
    $status    = (string) ($data['status'] ?? 'pending');
    $statusTxt = function_exists('status_label') ? status_label($status) : ucfirst($status);
    $submitted = (string) ($data['submitted_at'] ?? $brand['timestamp']);
    $docCount  = (int) ($data['doc_count'] ?? 0);
    $viewUrl   = (string) ($data['view_url'] ?? app_absolute_url('applicant/my_applications.php'));

    $subject = "[{$brand['site_acronym']}] Filing Receipt — Ref. {$code}";

    $rows = [
        ['label' => 'Reference Number',  'value' => $code, 'mono' => true],
        ['label' => 'Application Title', 'value' => $title],
        ['label' => 'IP Classification', 'value' => $category],
        ['label' => 'Current Status',    'value' => email_status_pill_html($status), 'raw_html' => true],
        ['label' => 'Date Filed',        'value' => $submitted],
        ['label' => 'Attached Files',    'value' => $docCount . ' PDF document(s)'],
    ];

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.62;color:#1F2622;">'
              . 'Please be informed that your intellectual property disclosure has been formally recorded by the ' . email_esc($brand['site_name'])
              . ' under reference number <strong style="font-family:\'IBM Plex Mono\',Consolas,Menlo,monospace;">' . email_esc($code) . '</strong>.</p>'
              . email_details_table_html($rows)
              . email_note_box_html(
                  'Processing Stages',
                  "1. Formality Screening: IPO personnel verify the completeness of your disclosure and PDF attachments.\n"
                  . "2. Technical Examination: An assigned Technical Evaluator reviews the substantive merits of the filing.\n"
                  . "3. Official Updates: Subsequent notices will be sent to your registered email whenever your filing status changes.",
                  'neutral'
              );

    $html = email_wrap_layout([
        'preheader' => "Official receipt for your {$category} filing ({$code}).",
        'eyebrow'   => 'Official Receipt · Application Filed',
        'heading'   => 'Acknowledgement of IP Application Filing',
        'greeting'  => "Dear {$name},",
        'body_html' => $bodyHtml,
        'cta_label' => 'View Application Dossier',
        'cta_url'   => $viewUrl,
        'timestamp' => $submitted,
    ], $brand);

    $text = "{$brand['site_name']} — Acknowledgement of IP Application Filing\n\n"
          . "Dear {$name},\n\n"
          . "Your intellectual property application has been formally recorded.\n\n"
          . "Reference Number: {$code}\n"
          . "Application Title: {$title}\n"
          . "IP Classification: {$category}\n"
          . "Current Status: {$statusTxt}\n"
          . "Date Filed: {$submitted}\n"
          . "Attached Files: {$docCount} PDF document(s)\n\n"
          . "View Application Dossier:\n{$viewUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   4. NEW APPLICATION NOTICE (ADMINISTRATORS)
   ========================================================================= */
function email_template_submission_admin(array $data, array $brand): array
{
    $code       = (string) ($data['tracking_code'] ?? '');
    $title      = (string) ($data['title'] ?? '');
    $appName    = (string) ($data['applicant_name'] ?? '');
    $appEmail   = (string) ($data['applicant_email'] ?? '');
    $appType    = (string) ($data['applicant_type'] ?? '');
    $unit       = (string) ($data['academic_unit'] ?? '—');
    $category   = (string) ($data['category'] ?? '');
    $status     = (string) ($data['status'] ?? 'pending');
    $statusTxt  = function_exists('status_label') ? status_label($status) : ucfirst($status);
    $submitted  = (string) ($data['submitted_at'] ?? $brand['timestamp']);
    $docCount   = (int) ($data['doc_count'] ?? 0);
    $adminName  = (string) ($data['recipient_name'] ?? 'Administrator');
    $adminUrl   = (string) ($data['admin_url'] ?? app_absolute_url('admin/applications.php'));

    $subject = "[{$brand['site_acronym']}] New {$category} Filing — Ref. {$code}";

    $rows = [
        ['label' => 'Reference Number',  'value' => $code, 'mono' => true],
        ['label' => 'Application Title', 'value' => $title],
        ['label' => 'IP Classification', 'value' => $category],
        ['label' => 'Current Status',    'value' => email_status_pill_html($status), 'raw_html' => true],
        ['label' => 'Applicant',         'value' => $appName . ($appType !== '' ? " ({$appType})" : '')],
        ['label' => 'Applicant Email',   'value' => $appEmail],
        ['label' => 'College / Office',  'value' => $unit],
        ['label' => 'Date Filed',        'value' => $submitted],
        ['label' => 'Attached Files',    'value' => $docCount . ' PDF document(s)'],
    ];

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.62;color:#1F2622;">'
              . 'A new intellectual property filing has been submitted and is queued for intake screening and Technical Evaluator assignment.</p>'
              . email_details_table_html($rows)
              . '<p style="margin:0;font-size:13.5px;line-height:1.6;color:#343D38;">'
              . 'Access the administrative registry to review attached PDF specifications and assign a Technical Evaluator.</p>';

    $html = email_wrap_layout([
        'preheader' => "New {$category} filing ({$code}) submitted by {$appName}.",
        'eyebrow'   => 'Intake Queue · Action Required',
        'heading'   => "New IP Filing Received ({$code})",
        'greeting'  => "Dear {$adminName},",
        'body_html' => $bodyHtml,
        'cta_label' => 'Open Administrative Dossier',
        'cta_url'   => $adminUrl,
        'timestamp' => $submitted,
    ], $brand);

    $text = "{$brand['site_name']} — New IP Filing Received\n\n"
          . "Dear {$adminName},\n\n"
          . "A new application has been filed and awaits intake screening.\n\n"
          . "Reference Number: {$code}\n"
          . "Application Title: {$title}\n"
          . "IP Classification: {$category}\n"
          . "Current Status: {$statusTxt}\n"
          . "Applicant: {$appName} ({$appType})\n"
          . "Applicant Email: {$appEmail}\n"
          . "College / Office: {$unit}\n"
          . "Date Filed: {$submitted}\n"
          . "Attached Files: {$docCount}\n\n"
          . "Open Administrative Dossier:\n{$adminUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   5. APPLICATION ASSIGNMENT NOTICE (TECHNICAL EVALUATOR)
   ========================================================================= */
function email_template_assignment_staff(array $data, array $brand): array
{
    $code       = (string) ($data['tracking_code'] ?? '');
    $title      = (string) ($data['title'] ?? '');
    $category   = (string) ($data['category'] ?? '');
    $status     = (string) ($data['status'] ?? 'under_review');
    $appName    = (string) ($data['applicant_name'] ?? '');
    $unit       = (string) ($data['academic_unit'] ?? '—');
    $assignedBy = (string) ($data['assigned_by'] ?? 'IPO Administrator');
    $staffName  = (string) ($data['recipient_name'] ?? 'Technical Evaluator');
    $timestamp  = (string) ($data['timestamp'] ?? $brand['timestamp']);
    $docketUrl  = (string) ($data['view_url'] ?? app_absolute_url('evaluator/evaluations.php'));
    $remarks    = trim((string) ($data['remarks'] ?? ''));

    $subject = "[{$brand['site_acronym']}] Evaluation Docket Assigned — Ref. {$code}";

    $rows = [
        ['label' => 'Reference Number',  'value' => $code, 'mono' => true],
        ['label' => 'Application Title', 'value' => $title],
        ['label' => 'IP Classification', 'value' => $category],
        ['label' => 'Current Status',    'value' => email_status_pill_html($status), 'raw_html' => true],
        ['label' => 'Applicant',         'value' => $appName],
        ['label' => 'College / Office',  'value' => $unit],
        ['label' => 'Assigned By',       'value' => $assignedBy],
        ['label' => 'Date Assigned',     'value' => $timestamp],
    ];

    $remarksHtml = $remarks !== '' ? email_note_box_html('Screening & Assignment Notes', $remarks, 'neutral') : '';

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.62;color:#1F2622;">'
              . 'You have been designated to conduct the technical examination of the following intellectual property disclosure and record your formal recommendation.</p>'
              . email_details_table_html($rows)
              . $remarksHtml
              . '<p style="margin:0;font-size:13.5px;line-height:1.6;color:#343D38;">'
              . 'Review the full disclosure and attached PDF files inside the portal to submit your determination: Recommend Approval, Return for Revision, or Disqualify / Reject.</p>';

    $html = email_wrap_layout([
        'preheader' => "Docket {$code} ({$category}) has been assigned to you for technical review.",
        'eyebrow'   => 'Official Assignment · Technical Examination',
        'heading'   => "Evaluation Docket Assigned ({$code})",
        'greeting'  => "Dear {$staffName},",
        'body_html' => $bodyHtml,
        'cta_label' => 'Open Evaluation Docket',
        'cta_url'   => $docketUrl,
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Evaluation Docket Assigned\n\n"
          . "Dear {$staffName},\n\n"
          . "You have been assigned to examine an intellectual property filing.\n\n"
          . "Reference Number: {$code}\n"
          . "Application Title: {$title}\n"
          . "IP Classification: {$category}\n"
          . "Applicant: {$appName}\n"
          . "College / Office: {$unit}\n"
          . "Assigned By: {$assignedBy}\n"
          . "Date Assigned: {$timestamp}\n"
          . ($remarks !== '' ? "\nScreening Notes:\n{$remarks}\n" : '')
          . "\nOpen Evaluation Docket:\n{$docketUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   5B. APPLICATION ASSIGNMENT NOTICE (APPLICANT)
   ========================================================================= */
function email_template_assignment_applicant(array $data, array $brand): array
{
    $code       = (string) ($data['tracking_code'] ?? '');
    $title      = (string) ($data['title'] ?? '');
    $category   = (string) ($data['category'] ?? '');
    $status     = (string) ($data['status'] ?? 'under_review');
    $statusTxt  = function_exists('status_label') ? status_label($status) : 'Under Technical Review';
    $appName    = (string) ($data['applicant_name'] ?? 'Applicant');
    $evalName   = (string) ($data['evaluator_name'] ?? 'Assigned Technical Evaluator');
    $assignedBy = (string) ($data['assigned_by'] ?? 'IPO Administrator');
    $remarks    = trim((string) ($data['remarks'] ?? ''));
    $timestamp  = (string) ($data['timestamp'] ?? $brand['timestamp']);
    $viewUrl    = (string) ($data['view_url'] ?? app_absolute_url('applicant/my_applications.php'));

    $subject = "[{$brand['site_acronym']}] Evaluator Assigned — Ref. {$code}";

    $rows = [
        ['label' => 'Reference Number',    'value' => $code, 'mono' => true],
        ['label' => 'Application Title',   'value' => $title],
        ['label' => 'IP Classification',   'value' => $category],
        ['label' => 'Current Status',      'value' => email_status_pill_html($status), 'raw_html' => true],
        ['label' => 'Technical Evaluator', 'value' => $evalName, 'mono' => true],
        ['label' => 'Screened By',         'value' => $assignedBy],
        ['label' => 'Date Assigned',       'value' => $timestamp],
    ];

    $noteText = $remarks !== ''
        ? $remarks
        : 'Your disclosure and attached PDF specifications have passed formality screening and are now undergoing substantive technical review. You will be notified once the evaluation is completed.';

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.62;color:#1F2622;">'
              . 'Please be informed that your intellectual property application '
              . '<strong style="font-family:\'IBM Plex Mono\',Consolas,Menlo,monospace;">' . email_esc($code) . '</strong> '
              . 'has been assigned to a Technical Evaluator for substantive examination.</p>'
              . email_details_table_html($rows)
              . email_note_box_html('Screening Note', $noteText, 'neutral');

    $html = email_wrap_layout([
        'preheader' => "Application {$code} has been assigned to a Technical Evaluator ({$statusTxt}).",
        'eyebrow'   => 'Official Notice · Technical Examination',
        'heading'   => "Application Under Technical Review ({$code})",
        'greeting'  => "Dear {$appName},",
        'body_html' => $bodyHtml,
        'cta_label' => 'View Application Dossier',
        'cta_url'   => $viewUrl,
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Evaluator Assigned\n\n"
          . "Dear {$appName},\n\n"
          . "Your intellectual property application ({$code}) has been assigned to a Technical Evaluator and is now {$statusTxt}.\n\n"
          . "Reference Number: {$code}\n"
          . "Application Title: {$title}\n"
          . "IP Classification: {$category}\n"
          . "Current Status: {$statusTxt}\n"
          . "Technical Evaluator: {$evalName}\n"
          . "Screened By: {$assignedBy}\n"
          . "Date Assigned: {$timestamp}\n\n"
          . "Note:\n{$noteText}\n\n"
          . "View Application Dossier:\n{$viewUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   6. APPLICATION APPROVED NOTICE
   ========================================================================= */
function email_template_status_accepted(array $data, array $brand): array
{
    $isInternal = !empty($data['is_internal']);
    $code       = (string) ($data['tracking_code'] ?? '');
    $title      = (string) ($data['title'] ?? '');
    $category   = (string) ($data['category'] ?? '');
    $appName    = (string) ($data['applicant_name'] ?? 'Applicant');
    $recName    = (string) ($data['recipient_name'] ?? $appName);
    $actorName  = (string) ($data['updated_by'] ?? 'IPO Administrator');
    $remarks    = trim((string) ($data['remarks'] ?? ''));
    $timestamp  = (string) ($data['timestamp'] ?? $brand['timestamp']);
    $prevStatus = (string) ($data['previous_status'] ?? '');
    $viewUrl    = (string) ($data['view_url'] ?? app_absolute_url('applicant/my_applications.php'));
    $certUrl    = (string) ($data['certificate_url'] ?? '');

    $subject = "[{$brand['site_acronym']}] Notice of Approval — Ref. {$code}";

    $rows = [
        ['label' => 'Reference Number',  'value' => $code, 'mono' => true],
        ['label' => 'Application Title', 'value' => $title],
        ['label' => 'IP Classification', 'value' => $category],
        ['label' => 'Final Status',      'value' => email_status_pill_html('approved', 'Approved'), 'raw_html' => true],
    ];
    if ($prevStatus !== '') {
        $prevLbl = function_exists('status_label') ? status_label($prevStatus) : ucfirst($prevStatus);
        $rows[] = ['label' => 'Previous Status', 'value' => $prevLbl];
    }
    if ($isInternal) {
        $rows[] = ['label' => 'Applicant', 'value' => $appName];
    }
    $rows[] = ['label' => 'Approved By', 'value' => $actorName];
    $rows[] = ['label' => 'Date Issued', 'value' => $timestamp];

    if ($isInternal) {
        $lead     = 'The intellectual property filing below has been granted final approval and archived in the ZPPSU-IPO Approved Registry.';
        $nextBox  = '';
        $ctaLabel = 'View Registry Record';
        $ctaUrl   = $viewUrl;
        $heading  = "Notice of Final Approval ({$code})";
    } else {
        $lead    = 'Please be informed that your intellectual property application has been granted final approval by the ' . email_esc($brand['site_name']) . '.';
        $nextBox = email_note_box_html(
            'Registry Record & Certificate',
            "• Record {$code} is now finalized in the ZPPSU-IPO Approved Registry.\n"
            . "• You may download or print your official Certificate of Approval from your portal dossier.\n"
            . "• Contact the IPO office ({$brand['site_email']}) for external IPOPHL filing assistance.",
            'success'
        );
        $ctaLabel = $certUrl !== '' ? 'View Certificate of Approval' : 'View Approved Dossier';
        $ctaUrl   = $certUrl !== '' ? $certUrl : $viewUrl;
        $heading  = 'Notice of Application Approval';
    }

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.62;color:#1F2622;">' . $lead . '</p>'
              . email_details_table_html($rows)
              . ($remarks !== '' ? email_note_box_html('Official Remarks', $remarks, 'neutral') : '')
              . $nextBox;

    $html = email_wrap_layout([
        'preheader' => "Official Notice of Approval for application {$code} ({$title}).",
        'eyebrow'   => 'Official Determination · Approved',
        'heading'   => $heading,
        'greeting'  => "Dear {$recName},",
        'body_html' => $bodyHtml,
        'cta_label' => $ctaLabel,
        'cta_url'   => $ctaUrl,
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Notice of Application Approval\n\n"
          . "Dear {$recName},\n\n"
          . "Application {$code} (\"{$title}\") has been granted final approval.\n\n"
          . "Reference Number: {$code}\n"
          . "IP Classification: {$category}\n"
          . "Final Status: Approved\n"
          . ($isInternal ? "Applicant: {$appName}\n" : '')
          . "Approved By: {$actorName}\n"
          . "Date Issued: {$timestamp}\n"
          . ($remarks !== '' ? "\nOfficial Remarks:\n{$remarks}\n" : '')
          . "\nPortal Link:\n{$ctaUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   7. APPLICATION REJECTED / DISQUALIFIED NOTICE
   ========================================================================= */
function email_template_status_rejected(array $data, array $brand): array
{
    $isInternal = !empty($data['is_internal']);
    $code       = (string) ($data['tracking_code'] ?? '');
    $title      = (string) ($data['title'] ?? '');
    $category   = (string) ($data['category'] ?? '');
    $appName    = (string) ($data['applicant_name'] ?? 'Applicant');
    $recName    = (string) ($data['recipient_name'] ?? $appName);
    $actorName  = (string) ($data['updated_by'] ?? 'IPO Reviewer');
    $reason     = trim((string) ($data['remarks'] ?? ''));
    $timestamp  = (string) ($data['timestamp'] ?? $brand['timestamp']);
    $prevStatus = (string) ($data['previous_status'] ?? '');
    $viewUrl    = (string) ($data['view_url'] ?? app_absolute_url('applicant/my_applications.php'));

    $subject = "[{$brand['site_acronym']}] Notice of Determination: Rejected — Ref. {$code}";

    $rows = [
        ['label' => 'Reference Number',  'value' => $code, 'mono' => true],
        ['label' => 'Application Title', 'value' => $title],
        ['label' => 'IP Classification', 'value' => $category],
        ['label' => 'Determination',     'value' => email_status_pill_html('rejected'), 'raw_html' => true],
    ];
    if ($prevStatus !== '') {
        $prevLbl = function_exists('status_label') ? status_label($prevStatus) : ucfirst($prevStatus);
        $rows[] = ['label' => 'Previous Status', 'value' => $prevLbl];
    }
    if ($isInternal) {
        $rows[] = ['label' => 'Applicant', 'value' => $appName];
    }
    $rows[] = ['label' => 'Updated By',  'value' => $actorName];
    $rows[] = ['label' => 'Date Issued', 'value' => $timestamp];

    $lead = $isInternal
        ? 'The intellectual property filing below has been recorded as Disqualified / Rejected.'
        : 'Following formal review by the ' . email_esc($brand['site_name']) . ', your intellectual property application has been determined as Disqualified / Rejected.';

    $reasonBlock = $reason !== ''
        ? email_note_box_html('Evaluation Findings / Grounds', $reason, 'danger')
        : '';

    $afterNote = $isInternal
        ? ''
        : '<p style="margin:12px 0 0;font-size:13.5px;line-height:1.6;color:#343D38;">'
          . 'For clarification regarding this determination or guidance on a revised filing, contact our office at '
          . '<a href="mailto:' . email_esc($brand['site_email']) . '" style="color:#105430;text-decoration:underline;">' . email_esc($brand['site_email']) . '</a>.</p>';

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.62;color:#1F2622;">' . $lead . '</p>'
              . email_details_table_html($rows)
              . $reasonBlock
              . $afterNote;

    $html = email_wrap_layout([
        'preheader' => "Official determination for application {$code}: Disqualified / Rejected.",
        'eyebrow'   => 'Official Determination · Closed',
        'heading'   => $isInternal ? "Application Disqualified / Rejected ({$code})" : 'Notice of Application Determination',
        'greeting'  => "Dear {$recName},",
        'body_html' => $bodyHtml,
        'cta_label' => 'View Application Dossier',
        'cta_url'   => $viewUrl,
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Notice of Application Determination\n\n"
          . "Dear {$recName},\n\n"
          . "Application {$code} (\"{$title}\") has been determined as Disqualified / Rejected.\n\n"
          . "Reference Number: {$code}\n"
          . "IP Classification: {$category}\n"
          . "Determination: Disqualified / Rejected\n"
          . ($isInternal ? "Applicant: {$appName}\n" : '')
          . "Updated By: {$actorName}\n"
          . "Date Issued: {$timestamp}\n"
          . ($reason !== '' ? "\nEvaluation Findings:\n{$reason}\n" : '')
          . "\nView Dossier:\n{$viewUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   8. GENERAL APPLICATION STATUS UPDATE NOTICE
   ========================================================================= */
function email_template_status_update(array $data, array $brand): array
{
    $isInternal = !empty($data['is_internal']);
    $code       = (string) ($data['tracking_code'] ?? '');
    $title      = (string) ($data['title'] ?? '');
    $category   = (string) ($data['category'] ?? '');
    $prevStatus = (string) ($data['previous_status'] ?? '');
    $newStatus  = (string) ($data['status'] ?? 'pending');
    $prevLbl    = $prevStatus !== '' ? (function_exists('status_label') ? status_label($prevStatus) : ucfirst($prevStatus)) : 'Initial';
    $newLbl     = function_exists('status_label') ? status_label($newStatus) : ucfirst($newStatus);
    $appName    = (string) ($data['applicant_name'] ?? 'Applicant');
    $recName    = (string) ($data['recipient_name'] ?? $appName);
    $actorName  = (string) ($data['updated_by'] ?? 'ZPPSU-IPO');
    $remarks    = trim((string) ($data['remarks'] ?? ''));
    $timestamp  = (string) ($data['timestamp'] ?? $brand['timestamp']);
    $viewUrl    = (string) ($data['view_url'] ?? app_absolute_url('applicant/my_applications.php'));

    $subject = "[{$brand['site_acronym']}] Status Notice: {$newLbl} — Ref. {$code}";

    $transitionHtml = '<span style="font-size:12.5px;color:#46504A;">' . email_esc($prevLbl) . '</span>'
                    . ' &nbsp;&rarr;&nbsp; ' . email_status_pill_html($newStatus);

    $rows = [
        ['label' => 'Reference Number',  'value' => $code, 'mono' => true],
        ['label' => 'Application Title', 'value' => $title],
        ['label' => 'IP Classification', 'value' => $category],
        ['label' => 'Status Change',     'value' => $transitionHtml, 'raw_html' => true],
    ];
    if ($isInternal) {
        $rows[] = ['label' => 'Applicant', 'value' => $appName];
    }
    $rows[] = ['label' => 'Updated By',  'value' => $actorName];
    $rows[] = ['label' => 'Date Issued', 'value' => $timestamp];

    if ($newStatus === 'returned' && !$isInternal) {
        $actionHint = 'Your application has been returned for revision. Review the remarks below, update your disclosure or PDF documents, and resubmit through the portal.';
    } elseif ($newStatus === 'evaluated' && $isInternal) {
        $actionHint = 'A Technical Evaluator has recommended this application for approval. The dossier is ready for final administrative sign-off.';
    } elseif ($newStatus === 'pending' && $prevStatus === 'returned' && $isInternal) {
        $actionHint = 'The applicant has submitted a revised filing. Review the updated disclosure and attached PDF files for verification.';
    } elseif ($newStatus === 'under_review' && !$isInternal) {
        $actionHint = 'Your application passed formality screening and is currently undergoing substantive technical review.';
    } else {
        $actionHint = 'The status of this intellectual property filing has been updated in the ZPPSU-IPO registry.';
    }

    $noteTone = $newStatus === 'returned' ? 'warning' : ($newStatus === 'evaluated' ? 'success' : 'neutral');

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.62;color:#1F2622;">' . email_esc($actionHint) . '</p>'
              . email_details_table_html($rows)
              . ($remarks !== '' ? email_note_box_html('Official Remarks / Directives', $remarks, $noteTone) : '');

    $html = email_wrap_layout([
        'preheader' => "Status update for application {$code}: {$prevLbl} to {$newLbl}.",
        'eyebrow'   => 'Official Notice · Status Update',
        'heading'   => "Application Status Updated to {$newLbl}",
        'greeting'  => "Dear {$recName},",
        'body_html' => $bodyHtml,
        'cta_label' => $newStatus === 'returned' && !$isInternal ? 'Revise & Resubmit Filing' : 'Open Application Dossier',
        'cta_url'   => $viewUrl,
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Application Status Notice\n\n"
          . "Dear {$recName},\n\n"
          . "{$actionHint}\n\n"
          . "Reference Number: {$code}\n"
          . "Application Title: {$title}\n"
          . "IP Classification: {$category}\n"
          . "Status Change: {$prevLbl} -> {$newLbl}\n"
          . ($isInternal ? "Applicant: {$appName}\n" : '')
          . "Updated By: {$actorName}\n"
          . "Date Issued: {$timestamp}\n"
          . ($remarks !== '' ? "\nOfficial Remarks:\n{$remarks}\n" : '')
          . "\nPortal Link:\n{$viewUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   9. DIAGNOSTIC TEST EMAIL (ADMIN SETTINGS)
   ========================================================================= */
function email_template_test(array $data, array $brand): array
{
    $adminName = (string) ($data['recipient_name'] ?? 'Administrator');
    $host      = (string) ($data['smtp_host'] ?? '');
    $port      = (string) ($data['smtp_port'] ?? '');
    $enc       = (string) ($data['smtp_encryption'] ?? '');
    $timestamp = (string) ($data['timestamp'] ?? $brand['timestamp']);

    $subject = "[{$brand['site_acronym']}] SMTP Configuration Test";

    $rows = [
        ['label' => 'SMTP Server', 'value' => $host . ':' . $port, 'mono' => true],
        ['label' => 'Encryption',  'value' => $enc, 'mono' => true],
        ['label' => 'Sender',      'value' => $brand['site_email']],
        ['label' => 'Date Issued', 'value' => $timestamp],
    ];

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.62;color:#1F2622;">'
              . 'This diagnostic notice confirms that outbound SMTP mail delivery for the <strong>' . email_esc($brand['site_name']) . '</strong> portal is operational.</p>'
              . email_details_table_html($rows);

    $html = email_wrap_layout([
        'preheader' => 'ZPPSU-IPO SMTP outbound mail diagnostic confirmation.',
        'eyebrow'   => 'System Administration · Mail Diagnostic',
        'heading'   => 'SMTP Delivery Test Confirmed',
        'greeting'  => "Dear {$adminName},",
        'body_html' => $bodyHtml,
        'cta_label' => 'Open System Settings',
        'cta_url'   => app_absolute_url('admin/settings.php'),
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — SMTP Delivery Test\n\n"
          . "Dear {$adminName},\n\n"
          . "Outbound SMTP mail delivery is operational.\n"
          . "Server: {$host}:{$port} ({$enc})\nIssued: {$timestamp}\n";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   10. ACCOUNT VERIFICATION APPROVED NOTICE
   ========================================================================= */
function email_template_account_verified(array $data, array $brand): array
{
    $name       = (string) ($data['recipient_name'] ?? 'User');
    $username   = (string) ($data['username'] ?? '');
    $email      = (string) ($data['email'] ?? '');
    $role       = (string) ($data['role_name'] ?? 'Applicant');
    $approvedBy = (string) ($data['approved_by'] ?? 'IPO Administrator');
    $timestamp  = (string) ($data['timestamp'] ?? $brand['timestamp']);
    $loginUrl   = (string) ($data['login_url'] ?? app_absolute_url('login.php'));

    $subject = "[{$brand['site_acronym']}] Notice of Account Approval — Portal Access Granted";

    $rows = [
        ['label' => 'Indexed Name',   'value' => $name, 'mono' => true],
        ['label' => 'Username',       'value' => $username, 'mono' => true],
        ['label' => 'Email Address',  'value' => $email],
        ['label' => 'Portal Role',    'value' => $role],
        ['label' => 'Account Status', 'value' => email_status_pill_html('approved', 'Verified & Approved'), 'raw_html' => true],
        ['label' => 'Approved By',    'value' => $approvedBy],
        ['label' => 'Date Approved',  'value' => $timestamp],
    ];

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.62;color:#1F2622;">'
              . 'Please be informed that your account on the <strong>' . email_esc($brand['site_name']) . '</strong> portal has been verified and approved by the IPO Administrator.</p>'
              . email_details_table_html($rows)
              . email_note_box_html(
                  'Portal Access',
                  'You may now sign in using your registered username or email address and password to access your ZPPSU-IPO portal dashboard.',
                  'success'
              );

    $html = email_wrap_layout([
        'preheader' => "Your ZPPSU-IPO account ({$username}) has been approved for portal sign-in.",
        'eyebrow'   => 'Official Notice · Account Approval',
        'heading'   => 'Account Verification Approved',
        'greeting'  => "Dear {$name},",
        'body_html' => $bodyHtml,
        'cta_label' => 'Sign In to Portal',
        'cta_url'   => $loginUrl,
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Account Verification Approved\n\n"
          . "Dear {$name},\n\n"
          . "Your account on the {$brand['site_name']} portal has been verified and approved.\n\n"
          . "Indexed Name: {$name}\n"
          . "Username: {$username}\n"
          . "Email Address: {$email}\n"
          . "Portal Role: {$role}\n"
          . "Approved By: {$approvedBy}\n"
          . "Date Approved: {$timestamp}\n\n"
          . "Sign In to Portal:\n{$loginUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}
