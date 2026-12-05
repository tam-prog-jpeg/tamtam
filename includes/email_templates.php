<?php
/**
 * includes/email_templates.php
 * -----------------------------------------------------------------
 * Responsive, inline-CSS HTML + Plain-Text email templates matching
 * ZPPSU-IPO's calm editorial 90/7/3 visual branding:
 *   - Warm paper canvas (#F7F7F5), crisp white card (#FFFFFF)
 *   - ZPPSU Green (#105430) institutional top bar & primary CTA
 *   - Warm Terracotta (#B84718) subtle eyebrow accent
 *   - Rounded neutral gray summary table (#F4F5F3 / #ECEEEB)
 *
 * Separate templates provided:
 *  1. email_template_verification_otp      (OTP verification code)
 *  2. email_template_registration_welcome  (Successful registration)
 *  3. email_template_submission_applicant  (Submission confirmation)
 *  4. email_template_submission_admin      (New filing alert for admins)
 *  5. email_template_assignment_staff      (Evaluator/staff assignment)
 *  6. email_template_status_accepted       (Application approved/accepted)
 *  7. email_template_status_rejected       (Application rejected/disqualified)
 *  8. email_template_status_update         (General status update)
 *  +  email_template_test                  (Admin SMTP diagnostic test)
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
        'approved'     => ['#E6EFE9', '#105430', '#C4DBC9'],
        'rejected'     => ['#FBF2F1', '#8A261D', '#EBCAC6'],
        'returned'     => ['#FDF5F1', '#9E3A17', '#F2D3C4'],
        'evaluated'    => ['#EDF4F0', '#1B5E3A', '#C9DDD1'],
        'under_review' => ['#ECEEEB', '#252926', '#D4D8D3'],
        default        => ['#F2F2EF', '#4A4F4B', '#DCDED9'],
    };
    return '<span style="display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;'
         . 'background-color:' . $palette[0] . ';color:' . $palette[1] . ';border:1px solid ' . $palette[2] . ';">'
         . email_esc($label) . '</span>';
}

function email_details_table_html(array $rows): string
{
    $html = '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" '
          . 'style="margin:18px 0;border-collapse:separate;border-spacing:0;background-color:#F4F5F3;border:1px solid #DCDED9;border-radius:10px;overflow:hidden;">';
    $total = count($rows);
    $i = 0;
    foreach ($rows as $row) {
        $i++;
        $border = ($i < $total) ? 'border-bottom:1px solid #E2E4E0;' : '';
        $label  = email_esc($row['label'] ?? '');
        $valHtml = !empty($row['raw_html']) ? (string) $row['value'] : email_esc($row['value'] ?? '—');
        $mono   = !empty($row['mono']) ? "font-family:'IBM Plex Mono',Consolas,Menlo,monospace;font-weight:700;letter-spacing:0.02em;" : '';
        $html .= '<tr>'
               . '<td class="kv-label" style="width:36%;padding:11px 14px;background-color:#ECEEEB;color:#484E4A;font-size:12px;font-weight:700;vertical-align:top;' . $border . 'border-right:1px solid #E2E4E0;">'
               . $label . '</td>'
               . '<td class="kv-val" style="padding:11px 14px;background-color:#FFFFFF;color:#161816;font-size:13px;line-height:1.5;vertical-align:top;' . $border . $mono . '">'
               . $valHtml . '</td>'
               . '</tr>';
    }
    $html .= '</table>';
    return $html;
}

function email_note_box_html(string $heading, string $body, string $tone = 'neutral'): string
{
    $styles = match ($tone) {
        'danger'  => ['bg' => '#FBF2F1', 'bd' => '#EBCAC6', 'hd' => '#8A261D', 'tx' => '#3B1915'],
        'warning' => ['bg' => '#FDF5F1', 'bd' => '#F0CEBE', 'hd' => '#8F3510', 'tx' => '#3D1E10'],
        'success' => ['bg' => '#F2F6F3', 'bd' => '#C9DDD0', 'hd' => '#105430', 'tx' => '#183324'],
        default   => ['bg' => '#F4F5F3', 'bd' => '#DCDED9', 'hd' => '#3F4541', 'tx' => '#252926'],
    };
    return '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" '
         . 'style="margin:16px 0;background-color:' . $styles['bg'] . ';border:1px solid ' . $styles['bd'] . ';border-radius:10px;">'
         . '<tr><td style="padding:14px 16px;">'
         . '<div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:' . $styles['hd'] . ';margin-bottom:6px;">'
         . email_esc($heading) . '</div>'
         . '<div style="font-size:13px;line-height:1.6;color:' . $styles['tx'] . ';white-space:pre-line;">'
         . nl2br(email_esc(trim($body)), false) . '</div>'
         . '</td></tr></table>';
}

function email_wrap_layout(array $opts, array $brand): string
{
    $preheader  = email_esc($opts['preheader'] ?? '');
    $eyebrow    = email_esc($opts['eyebrow'] ?? 'OFFICIAL NOTIFICATION');
    $heading    = email_esc($opts['heading'] ?? '');
    $greeting   = email_esc($opts['greeting'] ?? 'Hello,');
    $bodyHtml   = (string) ($opts['body_html'] ?? '');
    $ctaLabel   = trim((string) ($opts['cta_label'] ?? ''));
    $ctaUrl     = trim((string) ($opts['cta_url'] ?? ''));
    $ctaColor   = trim((string) ($opts['cta_color'] ?? '#105430'));
    $accentBar  = trim((string) ($opts['accent_bar'] ?? '#105430'));
    $footerNote = trim((string) ($opts['footer_note'] ?? 'This is an automated transactional message from the ZPPSU Intellectual Property Office Portal.'));
    $timestamp  = email_esc($opts['timestamp'] ?? ($brand['timestamp'] ?? date('F j, Y · g:i A')));

    $ctaBlock = '';
    if ($ctaLabel !== '' && $ctaUrl !== '') {
        $safeUrl = email_esc($ctaUrl);
        $ctaBlock = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 8px;">'
                  . '<tr><td align="left" style="border-radius:9px;background-color:' . $ctaColor . ';">'
                  . '<a href="' . $safeUrl . '" target="_blank" style="display:inline-block;padding:12px 24px;font-family:\'Public Sans\',Arial,Helvetica,sans-serif;font-size:14px;font-weight:700;color:#FFFFFF;text-decoration:none;border-radius:9px;">'
                  . email_esc($ctaLabel) . '</a>'
                  . '</td></tr></table>'
                  . '<p style="margin:8px 0 0;font-size:11.5px;line-height:1.5;color:#666C68;word-break:break-all;">'
                  . 'If the button does not open, copy and paste this link into your browser:<br>'
                  . '<a href="' . $safeUrl . '" style="color:#105430;text-decoration:underline;">' . $safeUrl . '</a></p>';
    }

    return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
         . '<meta name="viewport" content="width=device-width,initial-scale=1.0">'
         . '<title>' . $heading . '</title>'
         . '<style>'
         . '@media only screen and (max-width:620px){'
         . '.email-wrap{padding:14px 10px !important;}'
         . '.email-card-pad{padding:22px 18px !important;}'
         . '.kv-label,.kv-val{display:block !important;width:100% !important;box-sizing:border-box !important;border-right:none !important;}'
         . '.kv-label{padding-bottom:4px !important;}'
         . '.kv-val{padding-top:4px !important;}'
         . '.otp-digits{font-size:28px !important;letter-spacing:8px !important;}'
         . '}'
         . '</style></head>'
         . '<body style="margin:0;padding:0;background-color:#F7F7F5;font-family:\'Public Sans\',-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;color:#161816;">'
         . '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#F7F7F5;">' . $preheader . '</div>'
         . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background-color:#F7F7F5;">'
         . '<tr><td align="center" class="email-wrap" style="padding:28px 16px;">'
         . '<table role="presentation" cellpadding="0" cellspacing="0" width="600" style="max-width:600px;width:100%;background-color:#FFFFFF;border:1px solid #E2E4E0;border-radius:14px;overflow:hidden;">'
         // Top institutional bar
         . '<tr><td style="height:5px;background-color:' . $accentBar . ';font-size:0;line-height:0;">&nbsp;</td></tr>'
         // Brand header
         . '<tr><td style="padding:20px 28px;border-bottom:1px solid #ECEEEB;background-color:#FAFAF8;">'
         . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%"><tr>'
         . '<td style="vertical-align:middle;">'
         . '<span style="display:inline-block;padding:4px 9px;border-radius:7px;background-color:#105430;color:#FFFFFF;font-family:Consolas,Menlo,monospace;font-size:11px;font-weight:700;letter-spacing:0.06em;margin-right:8px;">'
         . email_esc($brand['site_acronym']) . '</span>'
         . '<span style="font-size:14px;font-weight:700;color:#161816;vertical-align:middle;">' . email_esc($brand['site_name']) . '</span>'
         . '<div style="font-size:11px;color:#5A605C;margin-top:4px;">Zamboanga Peninsula Polytechnic State University</div>'
         . '</td>'
         . '<td align="right" style="vertical-align:top;font-family:Consolas,Menlo,monospace;font-size:10.5px;color:#666C68;white-space:nowrap;">'
         . $timestamp
         . '</td></tr></table>'
         . '</td></tr>'
         // Main content
         . '<tr><td class="email-card-pad" style="padding:28px 28px 26px;">'
         . '<div style="font-family:Consolas,Menlo,monospace;font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#B84718;margin-bottom:8px;">'
         . $eyebrow . '</div>'
         . '<h1 style="margin:0 0 16px;font-size:21px;line-height:1.3;font-weight:700;color:#161816;letter-spacing:-0.02em;">'
         . $heading . '</h1>'
         . '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#252926;">' . $greeting . '</p>'
         . $bodyHtml
         . $ctaBlock
         . '</td></tr>'
         // Footer
         . '<tr><td style="padding:18px 28px;background-color:#F4F5F3;border-top:1px solid #E7E8E5;font-size:11.5px;line-height:1.6;color:#5A605C;">'
         . '<div style="font-weight:700;color:#252926;">' . email_esc($brand['site_name']) . '</div>'
         . '<div>' . email_esc($brand['site_address']) . ' &middot; ' . email_esc($brand['site_phone']) . ' &middot; '
         . '<a href="mailto:' . email_esc($brand['site_email']) . '" style="color:#105430;text-decoration:none;">' . email_esc($brand['site_email']) . '</a></div>'
         . '<div style="margin-top:6px;color:#6F7571;">' . email_esc($footerNote) . '</div>'
         . '<div style="margin-top:4px;color:#7B827D;">In compliance with Republic Act No. 8293 (IP Code) &amp; RA 10173 (Data Privacy Act).</div>'
         . '</td></tr>'
         . '</table>'
         . '</td></tr></table></body></html>';
}

/* =========================================================================
   1. EMAIL VERIFICATION CODE (OTP)
   ========================================================================= */
function email_template_verification_otp(array $data, array $brand): array
{
    $code       = (string) ($data['code'] ?? '');
    $expiryMins = (int) ($data['expiry_minutes'] ?? 10);
    $email      = (string) ($data['email'] ?? '');
    $timestamp  = (string) ($data['timestamp'] ?? $brand['timestamp']);

    $subject = "[{$brand['site_acronym']}] Your Email Verification Code: {$code}";

    $bodyHtml = '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#252926;">'
              . 'Use the 6-digit verification code below to verify your email address and continue creating your applicant account on the <strong>'
              . email_esc($brand['site_name']) . '</strong> portal.</p>'
              . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="margin:20px 0;background-color:#ECEEEB;border:1px solid #D4D8D3;border-radius:12px;">'
              . '<tr><td align="center" style="padding:22px 16px;">'
              . '<div style="font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:0.1em;color:#484E4A;margin-bottom:8px;">One-Time Verification Code</div>'
              . '<div class="otp-digits" style="font-family:\'IBM Plex Mono\',Consolas,Menlo,monospace;font-size:34px;font-weight:700;letter-spacing:10px;color:#105430;background-color:#FFFFFF;display:inline-block;padding:12px 24px 12px 32px;border-radius:10px;border:1px solid #C9DDD0;">'
              . email_esc($code) . '</div>'
              . '<div style="font-size:12px;color:#5A605C;margin-top:10px;">This code expires in <strong>' . $expiryMins . ' minutes</strong>.</div>'
              . '</td></tr></table>'
              . email_note_box_html(
                  'Security Notice',
                  "Never share this code with anyone. ZPPSU-IPO staff will never ask for your verification code. If you did not request account registration for {$email}, you may safely ignore this email.",
                  'neutral'
              );

    $html = email_wrap_layout([
        'preheader'   => "Your verification code is {$code}. It expires in {$expiryMins} minutes.",
        'eyebrow'     => 'Step 1 · Email Verification',
        'heading'     => 'Verify your email address',
        'greeting'    => 'Hello,',
        'body_html'   => $bodyHtml,
        'timestamp'   => $timestamp,
        'footer_note' => 'Do not reply directly to this message. If you need assistance, contact the ZPPSU-IPO office using the email above.',
    ], $brand);

    $text = "{$brand['site_name']} — Email Verification\n"
          . "Date: {$timestamp}\n\n"
          . "Hello,\n\n"
          . "Use this 6-digit verification code to continue creating your applicant account:\n\n"
          . "    {$code}\n\n"
          . "This code expires in {$expiryMins} minutes.\n"
          . "Never share this code with anyone. If you did not request registration for {$email}, please ignore this message.\n\n"
          . "— {$brand['site_name']} ({$brand['site_email']})";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   2. SUCCESSFUL REGISTRATION (WELCOME)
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

    $subject = "[{$brand['site_acronym']}] Welcome — Applicant Account Created";

    $rows = [
        ['label' => 'Indexed Author Name', 'value' => $name, 'mono' => true],
        ['label' => 'Username',            'value' => $username, 'mono' => true],
        ['label' => 'Verified Email',      'value' => $email],
        ['label' => 'Affiliation Role',    'value' => $type],
        ['label' => 'College / Office',    'value' => $college],
        ['label' => 'Registered On',       'value' => $timestamp],
    ];

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#252926;">'
              . 'Your email address has been verified and your applicant registration on the <strong>' . email_esc($brand['site_name']) . '</strong> portal has been received.</p>'
              . email_details_table_html($rows)
              . email_note_box_html(
                  'Pending Account Verification',
                  "Your account is currently awaiting legitimacy verification and approval by an IPO Staff / Administrator. You cannot sign in until your account is approved. Once approved, we will automatically send a confirmation email to {$email}.",
                  'warning'
              );

    $html = email_wrap_layout([
        'preheader' => "Welcome {$name}! Your registration is pending IPO administrator approval.",
        'eyebrow'   => 'Registration Received · Pending Approval',
        'heading'   => 'Registration awaiting verification',
        'greeting'  => "Dear {$name},",
        'body_html' => $bodyHtml,
        'cta_label' => 'Go to Sign-In Page',
        'cta_url'   => $loginUrl,
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Registration Received (Pending Verification)\n"
          . "Date: {$timestamp}\n\n"
          . "Dear {$name},\n\n"
          . "Your email address has been verified and your applicant registration has been submitted.\n\n"
          . "Indexed Name: {$name}\n"
          . "Username: {$username}\n"
          . "Verified Email: {$email}\n"
          . "Affiliation: {$type}\n"
          . "College / Office: {$college}\n\n"
          . "IMPORTANT: Your account requires approval and verification by an IPO Administrator before you can sign in. You will receive another email as soon as your account is approved.\n\n"
          . "Portal Sign-In URL:\n{$loginUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   3. APPLICATION SUBMISSION CONFIRMATION (APPLICANT)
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

    $subject = "[{$brand['site_acronym']}] Submission Confirmed — Ref. {$code}";

    $rows = [
        ['label' => 'Reference Number',  'value' => $code, 'mono' => true],
        ['label' => 'Application Title', 'value' => $title],
        ['label' => 'Application Type',  'value' => $category],
        ['label' => 'Current Status',    'value' => email_status_pill_html($status), 'raw_html' => true],
        ['label' => 'Submitted On',      'value' => $submitted],
        ['label' => 'PDF Attachments',   'value' => $docCount . ' file(s) attached'],
    ];

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#252926;">'
              . 'Thank you for submitting your intellectual property disclosure. Your application has been formally recorded under reference number '
              . '<strong style="font-family:Consolas,Menlo,monospace;">' . email_esc($code) . '</strong>.</p>'
              . email_details_table_html($rows)
              . email_note_box_html(
                  'What Happens Next',
                  "1. Formality Screening: IPO Staff / Administrator will verify completeness of your disclosure and PDF attachments.\n"
                  . "2. Technical Evaluation: An assigned Technical Evaluator will examine the merits of your filing.\n"
                  . "3. Status Alerts: You will automatically receive email updates whenever your application status changes.",
                  'neutral'
              );

    $html = email_wrap_layout([
        'preheader' => "We received your {$category} application ({$code}).",
        'eyebrow'   => 'Submission Confirmation',
        'heading'   => 'Application successfully submitted',
        'greeting'  => "Dear {$name},",
        'body_html' => $bodyHtml,
        'cta_label' => 'View Application Dossier',
        'cta_url'   => $viewUrl,
        'timestamp' => $submitted,
    ], $brand);

    $text = "{$brand['site_name']} — Application Submission Confirmation\n\n"
          . "Dear {$name},\n\n"
          . "Your IP application has been recorded.\n\n"
          . "Reference Number: {$code}\n"
          . "Title: {$title}\n"
          . "Application Type: {$category}\n"
          . "Current Status: {$statusTxt}\n"
          . "Submitted On: {$submitted}\n"
          . "PDF Attachments: {$docCount} file(s)\n\n"
          . "Track your application dossier:\n{$viewUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   4. NEW APPLICATION NOTIFICATION (ADMINISTRATORS)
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

    $subject = "[{$brand['site_acronym']}] New {$category} Application — {$code}";

    $rows = [
        ['label' => 'Reference Number',  'value' => $code, 'mono' => true],
        ['label' => 'Application Title', 'value' => $title],
        ['label' => 'Application Type',  'value' => $category],
        ['label' => 'Current Status',    'value' => email_status_pill_html($status), 'raw_html' => true],
        ['label' => 'Applicant Name',    'value' => $appName . ($appType !== '' ? " ({$appType})" : '')],
        ['label' => 'Applicant Email',   'value' => $appEmail],
        ['label' => 'Office / College',  'value' => $unit],
        ['label' => 'Submission Date',   'value' => $submitted],
        ['label' => 'PDF Attachments',   'value' => $docCount . ' file(s) uploaded'],
    ];

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#252926;">'
              . 'A new intellectual property application has been submitted and is awaiting intake formality verification and Technical Evaluator assignment.</p>'
              . email_details_table_html($rows)
              . '<p style="margin:0;font-size:13px;line-height:1.6;color:#484E4A;">'
              . 'Open the dossier in the Admin Dashboard to inspect attached PDF files, verify applicant details, and assign a Technical Evaluator.</p>';

    $html = email_wrap_layout([
        'preheader'  => "New {$category} filing ({$code}) submitted by {$appName}.",
        'eyebrow'    => 'New Intake Filing · Action Needed',
        'heading'    => "New application received ({$code})",
        'greeting'   => "Hello {$adminName},",
        'body_html'  => $bodyHtml,
        'cta_label'  => 'Review in Admin Dashboard',
        'cta_url'    => $adminUrl,
        'accent_bar' => '#B84718',
        'timestamp'  => $submitted,
    ], $brand);

    $text = "{$brand['site_name']} — New Application Submitted\n\n"
          . "Hello {$adminName},\n\n"
          . "A new application has been submitted and awaits verification.\n\n"
          . "Reference Number: {$code}\n"
          . "Title: {$title}\n"
          . "Application Type: {$category}\n"
          . "Current Status: {$statusTxt}\n"
          . "Applicant: {$appName} ({$appType})\n"
          . "Applicant Email: {$appEmail}\n"
          . "Office / College: {$unit}\n"
          . "Submission Date: {$submitted}\n"
          . "PDF Attachments: {$docCount}\n\n"
          . "Open in Admin Dashboard:\n{$adminUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   5. APPLICATION ASSIGNMENT NOTIFICATION (STAFF / TECHNICAL EVALUATOR)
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

    $subject = "[{$brand['site_acronym']}] Evaluation Assigned — Ref. {$code}";

    $rows = [
        ['label' => 'Reference Number',  'value' => $code, 'mono' => true],
        ['label' => 'Application Title', 'value' => $title],
        ['label' => 'Application Type',  'value' => $category],
        ['label' => 'Current Status',    'value' => email_status_pill_html($status), 'raw_html' => true],
        ['label' => 'Applicant',         'value' => $appName],
        ['label' => 'Office / College',  'value' => $unit],
        ['label' => 'Assigned By',       'value' => $assignedBy],
        ['label' => 'Assigned On',       'value' => $timestamp],
    ];

    $remarksHtml = $remarks !== '' ? email_note_box_html('Screening & Assignment Notes', $remarks, 'neutral') : '';

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#252926;">'
              . 'You have been assigned to examine the following intellectual property disclosure and record your formal technical recommendation.</p>'
              . email_details_table_html($rows)
              . $remarksHtml
              . '<p style="margin:0;font-size:13px;line-height:1.6;color:#484E4A;">'
              . 'You can preview attached PDF specifications directly inside the portal and issue one of three determinations: Recommending Approval, Return for Revision, or Disqualify / Reject.</p>';

    $html = email_wrap_layout([
        'preheader' => "Application {$code} ({$category}) has been assigned to you for review.",
        'eyebrow'   => 'Docket Assignment',
        'heading'   => "New application assigned ({$code})",
        'greeting'  => "Hello {$staffName},",
        'body_html' => $bodyHtml,
        'cta_label' => 'Open Evaluation Docket',
        'cta_url'   => $docketUrl,
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Evaluation Assigned\n\n"
          . "Hello {$staffName},\n\n"
          . "You have been assigned to technically evaluate an IP application.\n\n"
          . "Reference Number: {$code}\n"
          . "Title: {$title}\n"
          . "Application Type: {$category}\n"
          . "Applicant: {$appName}\n"
          . "Office / College: {$unit}\n"
          . "Assigned By: {$assignedBy}\n"
          . "Assigned On: {$timestamp}\n"
          . ($remarks !== '' ? "\nScreening & Assignment Notes:\n{$remarks}\n" : '')
          . "\nOpen Evaluation Docket:\n{$docketUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   5B. APPLICATION ASSIGNMENT NOTIFICATION (APPLICANT)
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

    $subject = "[{$brand['site_acronym']}] Evaluator Assigned ({$code}) — Under Technical Review";

    $rows = [
        ['label' => 'Reference Number',    'value' => $code, 'mono' => true],
        ['label' => 'Application Title',   'value' => $title],
        ['label' => 'Application Type',    'value' => $category],
        ['label' => 'Current Status',      'value' => email_status_pill_html($status), 'raw_html' => true],
        ['label' => 'Technical Evaluator', 'value' => $evalName, 'mono' => true],
        ['label' => 'Screened By',         'value' => $assignedBy],
        ['label' => 'Assigned On',         'value' => $timestamp],
    ];

    $noteText = $remarks !== ''
        ? $remarks
        : 'Your submitted disclosure and PDF documents passed initial completeness screening and are now under substantive technical review. You will be notified automatically once the examination is concluded.';

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#252926;">'
              . 'Good news — your intellectual property application '
              . '<strong style="font-family:Consolas,Menlo,monospace;">' . email_esc($code) . '</strong> '
              . 'has been assigned to a certified <strong>Technical Evaluator</strong> for substantive review.</p>'
              . email_details_table_html($rows)
              . email_note_box_html('Screening Note & Next Step', $noteText, 'neutral');

    $html = email_wrap_layout([
        'preheader' => "Your application {$code} has been assigned to a Technical Evaluator ({$statusTxt}).",
        'eyebrow'   => 'Application Update · Evaluator Assigned',
        'heading'   => "Your application is now under review ({$code})",
        'greeting'  => "Dear {$appName},",
        'body_html' => $bodyHtml,
        'cta_label' => 'Track Application Dossier',
        'cta_url'   => $viewUrl,
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Evaluator Assigned\n\n"
          . "Dear {$appName},\n\n"
          . "Your intellectual property application ({$code}) has been assigned to a Technical Evaluator and is now {$statusTxt}.\n\n"
          . "Reference Number: {$code}\n"
          . "Title: {$title}\n"
          . "Application Type: {$category}\n"
          . "Current Status: {$statusTxt}\n"
          . "Assigned Technical Evaluator: {$evalName}\n"
          . "Screened By: {$assignedBy}\n"
          . "Assigned On: {$timestamp}\n\n"
          . "Note:\n{$noteText}\n\n"
          . "Track your application dossier:\n{$viewUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   6. APPLICATION ACCEPTED / APPROVED NOTIFICATION
   ========================================================================= */
function email_template_status_accepted(array $data, array $brand): array
{
    $isInternal = !empty($data['is_internal']);
    $code       = (string) ($data['tracking_code'] ?? '');
    $title      = (string) ($data['title'] ?? '');
    $category   = (string) ($data['category'] ?? '');
    $appName    = (string) ($data['applicant_name'] ?? 'Applicant');
    $recName    = (string) ($data['recipient_name'] ?? $appName);
    $actorName  = (string) ($data['updated_by'] ?? 'IPO Staff / Administrator');
    $remarks    = trim((string) ($data['remarks'] ?? ''));
    $timestamp  = (string) ($data['timestamp'] ?? $brand['timestamp']);
    $prevStatus = (string) ($data['previous_status'] ?? '');
    $viewUrl    = (string) ($data['view_url'] ?? app_absolute_url('applicant/my_applications.php'));
    $certUrl    = (string) ($data['certificate_url'] ?? '');

    $subject = $isInternal
        ? "[{$brand['site_acronym']}] Application Approved — Ref. {$code}"
        : "[{$brand['site_acronym']}] Congratulations! Application Approved — Ref. {$code}";

    $rows = [
        ['label' => 'Reference Number',  'value' => $code, 'mono' => true],
        ['label' => 'Application Title', 'value' => $title],
        ['label' => 'Application Type',  'value' => $category],
        ['label' => 'Status',            'value' => email_status_pill_html('approved', 'Approved & Accepted'), 'raw_html' => true],
    ];
    if ($prevStatus !== '') {
        $prevLbl = function_exists('status_label') ? status_label($prevStatus) : ucfirst($prevStatus);
        $rows[] = ['label' => 'Previous Status', 'value' => $prevLbl];
    }
    if ($isInternal) {
        $rows[] = ['label' => 'Applicant', 'value' => $appName];
    }
    $rows[] = ['label' => 'Approved By', 'value' => $actorName];
    $rows[] = ['label' => 'Date & Time', 'value' => $timestamp];

    if ($isInternal) {
        $lead = 'The following intellectual property application has been <strong>accepted and granted final approval</strong>. The record is now locked in read-only mode in the Approved Registry.';
        $nextBox = '';
        $ctaLabel = 'View Approved Record';
        $ctaUrl = $viewUrl;
        $heading = "Application accepted & approved ({$code})";
        $greeting = "Hello {$recName},";
    } else {
        $lead = 'We are pleased to inform you that your intellectual property application has been <strong>accepted and granted final approval</strong> by the ' . email_esc($brand['site_name']) . '.';
        $nextBox = email_note_box_html(
            'Next Steps & Certificate',
            "• Your official record ({$code}) is now finalized and archived in the ZPPSU-IPO Approved Registry.\n"
            . "• You may view or print your Certificate of Approval directly from your portal dossier.\n"
            . "• Coordinate with the IPO office ({$brand['site_email']}) for external IPOPHL filing assistance or commercialization guidance.",
            'success'
        );
        $ctaLabel = $certUrl !== '' ? 'View Certificate of Approval' : 'View Approved Dossier';
        $ctaUrl = $certUrl !== '' ? $certUrl : $viewUrl;
        $heading = 'Your IP application has been accepted';
        $greeting = "Dear {$recName},";
    }

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#252926;">' . $lead . '</p>'
              . email_details_table_html($rows)
              . ($remarks !== '' ? email_note_box_html('Official Remarks', $remarks, 'neutral') : '')
              . $nextBox;

    $html = email_wrap_layout([
        'preheader'  => "Application {$code} ({$title}) has been accepted and approved.",
        'eyebrow'    => 'Application Accepted · Approved',
        'heading'    => $heading,
        'greeting'   => $greeting,
        'body_html'  => $bodyHtml,
        'cta_label'  => $ctaLabel,
        'cta_url'    => $ctaUrl,
        'accent_bar' => '#105430',
        'timestamp'  => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Application Accepted & Approved\n\n"
          . ($isInternal ? "Hello {$recName},\n\n" : "Dear {$recName},\n\n")
          . "Application {$code} (\"{$title}\") has been accepted and granted final approval.\n\n"
          . "Reference Number: {$code}\n"
          . "Application Type: {$category}\n"
          . "Status: Approved & Accepted\n"
          . ($isInternal ? "Applicant: {$appName}\n" : '')
          . "Approved By: {$actorName}\n"
          . "Date & Time: {$timestamp}\n"
          . ($remarks !== '' ? "\nRemarks:\n{$remarks}\n" : '')
          . "\nOpen in portal:\n{$ctaUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   7. APPLICATION REJECTED / DISQUALIFIED NOTIFICATION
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

    $subject = "[{$brand['site_acronym']}] Application Status: Rejected — Ref. {$code}";

    $rows = [
        ['label' => 'Reference Number',  'value' => $code, 'mono' => true],
        ['label' => 'Application Title', 'value' => $title],
        ['label' => 'Application Type',  'value' => $category],
        ['label' => 'Updated Status',    'value' => email_status_pill_html('rejected'), 'raw_html' => true],
    ];
    if ($prevStatus !== '') {
        $prevLbl = function_exists('status_label') ? status_label($prevStatus) : ucfirst($prevStatus);
        $rows[] = ['label' => 'Previous Status', 'value' => $prevLbl];
    }
    if ($isInternal) {
        $rows[] = ['label' => 'Applicant', 'value' => $appName];
    }
    $rows[] = ['label' => 'Updated By',  'value' => $actorName];
    $rows[] = ['label' => 'Date & Time', 'value' => $timestamp];

    $lead = $isInternal
        ? 'The following intellectual property application has been marked as <strong>Disqualified / Rejected</strong>.'
        : 'After formal review by the ' . email_esc($brand['site_name']) . ', we regret to inform you that your intellectual property application has been marked as <strong>Disqualified / Rejected</strong>.';

    $reasonBlock = $reason !== ''
        ? email_note_box_html('Reason / Evaluation Findings', $reason, 'danger')
        : '';

    $afterNote = $isInternal
        ? ''
        : '<p style="margin:12px 0 0;font-size:13px;line-height:1.6;color:#484E4A;">'
          . 'If you have questions regarding this determination or wish to consult on submitting a substantially revised disclosure, please contact our office at '
          . '<a href="mailto:' . email_esc($brand['site_email']) . '" style="color:#105430;">' . email_esc($brand['site_email']) . '</a>.</p>';

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#252926;">' . $lead . '</p>'
              . email_details_table_html($rows)
              . $reasonBlock
              . $afterNote;

    $html = email_wrap_layout([
        'preheader'  => "Update on application {$code}: Status changed to Disqualified / Rejected.",
        'eyebrow'    => 'Application Determination',
        'heading'    => $isInternal ? "Application rejected ({$code})" : 'Update regarding your application',
        'greeting'   => $isInternal ? "Hello {$recName}," : "Dear {$recName},",
        'body_html'  => $bodyHtml,
        'cta_label'  => 'View Application Dossier',
        'cta_url'    => $viewUrl,
        'accent_bar' => '#8A261D',
        'timestamp'  => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Application Status: Disqualified / Rejected\n\n"
          . ($isInternal ? "Hello {$recName},\n\n" : "Dear {$recName},\n\n")
          . "Application {$code} (\"{$title}\") has been marked as Disqualified / Rejected.\n\n"
          . "Reference Number: {$code}\n"
          . "Application Type: {$category}\n"
          . "Updated Status: Disqualified / Rejected\n"
          . ($isInternal ? "Applicant: {$appName}\n" : '')
          . "Updated By: {$actorName}\n"
          . "Date & Time: {$timestamp}\n"
          . ($reason !== '' ? "\nReason / Findings:\n{$reason}\n" : '')
          . "\nView Dossier:\n{$viewUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   8. GENERAL APPLICATION STATUS UPDATE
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

    $subject = "[{$brand['site_acronym']}] Status Update: {$newLbl} — Ref. {$code}";

    $transitionHtml = '<span style="font-size:12.5px;color:#5A605C;">' . email_esc($prevLbl) . '</span>'
                    . ' &nbsp;&rarr;&nbsp; ' . email_status_pill_html($newStatus);

    $rows = [
        ['label' => 'Reference Number',  'value' => $code, 'mono' => true],
        ['label' => 'Application Title', 'value' => $title],
        ['label' => 'Application Type',  'value' => $category],
        ['label' => 'Status Transition', 'value' => $transitionHtml, 'raw_html' => true],
    ];
    if ($isInternal) {
        $rows[] = ['label' => 'Applicant', 'value' => $appName];
    }
    $rows[] = ['label' => 'Updated By',  'value' => $actorName];
    $rows[] = ['label' => 'Date & Time', 'value' => $timestamp];

    $actionHint = '';
    if ($newStatus === 'returned' && !$isInternal) {
        $actionHint = 'Please sign in to review the feedback below, update your disclosure or PDF attachments, and resubmit your application.';
    } elseif ($newStatus === 'evaluated' && $isInternal) {
        $actionHint = 'A Technical Evaluator has recommended this filing for approval. It is now ready for final administrative sign-off.';
    } elseif ($newStatus === 'pending' && $prevStatus === 'returned' && $isInternal) {
        $actionHint = 'The applicant has submitted revisions. Please inspect the updated disclosure and PDF files for re-verification.';
    } elseif ($newStatus === 'under_review' && !$isInternal) {
        $actionHint = 'Your application passed initial screening and is currently under substantive technical review.';
    } else {
        $actionHint = 'The status of this intellectual property application has been updated in the ZPPSU-IPO portal.';
    }

    $noteTone = $newStatus === 'returned' ? 'warning' : ($newStatus === 'evaluated' ? 'success' : 'neutral');
    $accentBar = $newStatus === 'returned' ? '#B84718' : '#105430';

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#252926;">' . email_esc($actionHint) . '</p>'
              . email_details_table_html($rows)
              . ($remarks !== '' ? email_note_box_html('Remarks / Instructions', $remarks, $noteTone) : '');

    $html = email_wrap_layout([
        'preheader'  => "Application {$code} moved from {$prevLbl} to {$newLbl}.",
        'eyebrow'    => 'Application Status Update',
        'heading'    => "Status updated to {$newLbl}",
        'greeting'   => $isInternal ? "Hello {$recName}," : "Dear {$recName},",
        'body_html'  => $bodyHtml,
        'cta_label'  => $newStatus === 'returned' && !$isInternal ? 'Revise & Resubmit' : 'Open Application Dossier',
        'cta_url'    => $viewUrl,
        'accent_bar' => $accentBar,
        'timestamp'  => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Application Status Update\n\n"
          . ($isInternal ? "Hello {$recName},\n\n" : "Dear {$recName},\n\n")
          . "{$actionHint}\n\n"
          . "Reference Number: {$code}\n"
          . "Title: {$title}\n"
          . "Application Type: {$category}\n"
          . "Status Change: {$prevLbl} -> {$newLbl}\n"
          . ($isInternal ? "Applicant: {$appName}\n" : '')
          . "Updated By: {$actorName}\n"
          . "Date & Time: {$timestamp}\n"
          . ($remarks !== '' ? "\nRemarks / Instructions:\n{$remarks}\n" : '')
          . "\nOpen in portal:\n{$viewUrl}\n\n"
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

    $subject = "[{$brand['site_acronym']}] SMTP Configuration Test Successful";

    $rows = [
        ['label' => 'SMTP Host',   'value' => $host . ':' . $port, 'mono' => true],
        ['label' => 'Encryption',  'value' => $enc, 'mono' => true],
        ['label' => 'From Header', 'value' => $brand['site_email']],
        ['label' => 'Sent At',     'value' => $timestamp],
    ];

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#252926;">'
              . 'This diagnostic message confirms that outbound SMTP email delivery for the <strong>' . email_esc($brand['site_name']) . '</strong> portal is working properly.</p>'
              . email_details_table_html($rows);

    $html = email_wrap_layout([
        'preheader' => 'Your ZPPSU-IPO SMTP email configuration is working.',
        'eyebrow'   => 'System Diagnostics',
        'heading'   => 'SMTP test email delivered',
        'greeting'  => "Hello {$adminName},",
        'body_html' => $bodyHtml,
        'cta_label' => 'Open System Settings',
        'cta_url'   => app_absolute_url('admin/settings.php'),
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — SMTP Test\n\n"
          . "Hello {$adminName},\n\n"
          . "Outbound SMTP email delivery is working properly.\n"
          . "Host: {$host}:{$port} ({$enc})\nSent At: {$timestamp}\n";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* =========================================================================
   10. ACCOUNT VERIFICATION APPROVED NOTIFICATION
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

    $subject = "[{$brand['site_acronym']}] Account Verified & Approved — You May Now Sign In";

    $statusPill = '<span style="display:inline-block;padding:4px 10px;border-radius:999px;font-size:11.5px;font-weight:700;background:#E6EFE9;color:#105430;border:1px solid #CBE0D2;">Verified &amp; Approved</span>';

    $rows = [
        ['label' => 'Indexed Name',   'value' => $name, 'mono' => true],
        ['label' => 'Username',       'value' => $username, 'mono' => true],
        ['label' => 'Email Address',  'value' => $email],
        ['label' => 'Account Role',   'value' => $role],
        ['label' => 'Account Status', 'value' => $statusPill, 'raw_html' => true],
        ['label' => 'Approved By',    'value' => $approvedBy],
        ['label' => 'Approved On',    'value' => $timestamp],
    ];

    $bodyHtml = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#252926;">'
              . 'Congratulations! Your account on the <strong>' . email_esc($brand['site_name']) . '</strong> portal has been verified and approved by our office.</p>'
              . email_details_table_html($rows)
              . email_note_box_html(
                  'Ready to Sign In',
                  'You may now log in using your registered username or email address and password to access your portal dashboard.',
                  'success'
              );

    $html = email_wrap_layout([
        'preheader' => "Your ZPPSU-IPO account ({$username}) has been verified and approved. You can now sign in.",
        'eyebrow'   => 'Account Approved · Ready to Access',
        'heading'   => 'Your account verification is approved',
        'greeting'  => "Dear {$name},",
        'body_html' => $bodyHtml,
        'cta_label' => 'Sign In to Portal',
        'cta_url'   => $loginUrl,
        'timestamp' => $timestamp,
    ], $brand);

    $text = "{$brand['site_name']} — Account Verified & Approved\n\n"
          . "Dear {$name},\n\n"
          . "Your account on the {$brand['site_name']} portal has been verified and approved.\n\n"
          . "Indexed Name: {$name}\n"
          . "Username: {$username}\n"
          . "Email: {$email}\n"
          . "Role: {$role}\n"
          . "Approved By: {$approvedBy}\n"
          . "Approved On: {$timestamp}\n\n"
          . "You may now sign in to your account:\n{$loginUrl}\n\n"
          . "— {$brand['site_name']}";

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}
