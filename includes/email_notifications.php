<?php
/**
 * includes/email_notifications.php
 * -----------------------------------------------------------------
 * Role- and Assignment-Aware Email Notification Dispatcher for
 * ZPPSU-IPO lifecycle events:
 *   - Registration welcome email
 *   - Application submitted (Applicant confirmation + Admin alert)
 *   - Evaluator / staff assignment (assigned reviewer only)
 *   - Application accepted / approved (Applicant + relevant staff)
 *   - Application rejected / disqualified (Applicant + relevant staff)
 *   - General status updates (Applicant + relevant staff when applicable)
 *
 * Design guarantees:
 *  - ZERO hardcoded personal email addresses
 *  - Respects `system_settings` routing controls & user `email_notifications`
 *  - Never emails unrelated staff members
 *  - Sends status-change emails ONLY when `previous_status !== new_status`
 *  - Deduplicates per recipient & per event via `email_logs`
 *  - Always safe to invoke after `mysqli_commit()` — never throws out
 * -----------------------------------------------------------------
 */

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/email_templates.php';

/**
 * Parse comma/semicolon/newline-separated email list into unique valid lowercase addresses.
 */
function email_parse_address_list(string $raw): array
{
    $parts = preg_split('/[,;\r\n]+/', $raw);
    $out = [];
    foreach ($parts as $p) {
        $addr = strtolower(trim($p));
        if ($addr !== '' && filter_var($addr, FILTER_VALIDATE_EMAIL)) {
            $out[$addr] = $addr;
        }
    }
    return array_values($out);
}

/**
 * Check whether an automated email trigger is enabled in `system_settings`.
 */
function email_trigger_enabled(mysqli $conn, string $settingKey): bool
{
    $settings = get_system_settings_map($conn);
    return ($settings[$settingKey] ?? '1') !== '0';
}

/**
 * Load a single active user's email details if eligible (optional opt-in check).
 */
function email_fetch_user_recipient(mysqli $conn, int $userId, bool $requireOptIn = true): ?array
{
    static $cache = [];
    if ($userId <= 0) {
        return null;
    }
    if (!array_key_exists($userId, $cache)) {
        ensure_email_schema($conn);
        $softDel = (function_exists('ensure_user_soft_delete_columns') && ensure_user_soft_delete_columns($conn))
            ? ' AND u.deleted_at IS NULL'
            : '';
        $stmt = mysqli_prepare(
            $conn,
            "SELECT u.user_id, u.email, u.first_name, u.middle_initial, u.last_name,
                    u.status, u.email_notifications, r.role_name
             FROM users u
             JOIN roles r ON r.role_id = u.role_id
             WHERE u.user_id = ?{$softDel}
             LIMIT 1"
        );
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $cache[$userId] = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
        mysqli_stmt_close($stmt);
    }

    $row = $cache[$userId];
    if (!$row || $row['status'] !== 'active') {
        return null;
    }
    if ($requireOptIn && isset($row['email_notifications']) && (int) $row['email_notifications'] === 0) {
        return null;
    }
    $email = strtolower(trim((string) ($row['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    return [
        'user_id'             => (int) $row['user_id'],
        'email'               => $email,
        'name'                => format_user_row_name($row),
        'role'                => normalize_role_name($row['role_name']),
        'email_notifications' => !isset($row['email_notifications']) || (int) $row['email_notifications'] !== 0,
    ];
}

/**
 * Resolve configured administrative notification recipients dynamically from:
 *  - `system_settings.email_notify_admin_mode`:
 *      * 'designated_only'        -> admin_notification_emails / MAIL_ADMIN_ADDRESS (fallback to active admins if empty)
 *      * 'all_admins'             -> all active Staff / Administrator accounts with email_notifications = 1
 *      * 'designated_and_admins'  -> both (default, deduplicated by email)
 *  - Zero hardcoded personal staff addresses.
 */
function email_get_admin_recipients(mysqli $conn, int $excludeUserId = 0): array
{
    ensure_email_schema($conn);
    $settings = get_system_settings_map($conn);
    $mode     = trim((string) ($settings['email_notify_admin_mode'] ?? 'designated_and_admins'));
    if (!in_array($mode, ['designated_only', 'all_admins', 'designated_and_admins'], true)) {
        $mode = 'designated_and_admins';
    }

    $byEmail = [];

    // 1. Designated mailboxes from Admin Settings or MAIL_ADMIN_ADDRESS env
    $designated = array_unique(array_merge(
        email_parse_address_list((string) ($settings['admin_notification_emails'] ?? '')),
        email_parse_address_list((string) env_get('MAIL_ADMIN_ADDRESS', ''))
    ));

    if ($mode === 'designated_only' || $mode === 'designated_and_admins') {
        foreach ($designated as $addr) {
            $byEmail[$addr] = [
                'user_id' => null,
                'email'   => $addr,
                'name'    => 'IPO Administrator',
                'role'    => 'Admin Mailbox',
            ];
        }
    }

    // 2. Active opted-in Staff / Administrator accounts
    $includeAdmins = ($mode === 'all_admins' || $mode === 'designated_and_admins')
        || ($mode === 'designated_only' && empty($byEmail));

    if ($includeAdmins) {
        $adminRoleId = get_role_id($conn, ROLE_ADMIN);
        if ($adminRoleId > 0) {
            $softDelSql = (function_exists('ensure_user_soft_delete_columns') && ensure_user_soft_delete_columns($conn))
                ? ' AND deleted_at IS NULL'
                : '';
            $stmt = mysqli_prepare(
                $conn,
                "SELECT user_id, email, first_name, middle_initial, last_name
                 FROM users
                 WHERE role_id = ? AND status = 'active' AND email_notifications = 1{$softDelSql}"
            );
            mysqli_stmt_bind_param($stmt, 'i', $adminRoleId);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($res && ($row = mysqli_fetch_assoc($res))) {
                $uid = (int) $row['user_id'];
                $addr = strtolower(trim((string) $row['email']));
                if (!filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                if ($excludeUserId > 0 && $uid === $excludeUserId) {
                    // Also avoid notifying the actor via a matching designated mailbox
                    unset($byEmail[$addr]);
                    continue;
                }
                $byEmail[$addr] = [
                    'user_id' => $uid,
                    'email'   => $addr,
                    'name'    => format_user_row_name($row),
                    'role'    => ROLE_ADMIN,
                ];
            }
            mysqli_stmt_close($stmt);
        }
    } elseif ($excludeUserId > 0) {
        $actor = email_fetch_user_recipient($conn, $excludeUserId, false);
        if ($actor) {
            unset($byEmail[$actor['email']]);
        }
    }

    return array_values($byEmail);
}

/**
 * Resolve ONLY the relevant assigned staff/evaluator recipients for a specific
 * application (never unrelated staff accounts).
 */
function email_get_assigned_staff_recipients(
    mysqli $conn,
    array $app,
    int $excludeUserId = 0,
    bool $includeAssignedStaff = true,
    bool $includeAssignedEvaluator = true
): array {
    $byEmail = [];
    $actorEmail = '';
    if ($excludeUserId > 0) {
        $actor = email_fetch_user_recipient($conn, $excludeUserId, false);
        $actorEmail = $actor['email'] ?? '';
    }

    $ids = [];
    if ($includeAssignedStaff && !empty($app['assigned_staff_id'])) {
        $ids[] = (int) $app['assigned_staff_id'];
    }
    if ($includeAssignedEvaluator && !empty($app['assigned_evaluator_id'])) {
        $ids[] = (int) $app['assigned_evaluator_id'];
    }

    foreach (array_unique($ids) as $uid) {
        if ($uid <= 0 || $uid === $excludeUserId) {
            continue;
        }
        $rec = email_fetch_user_recipient($conn, $uid, true);
        if ($rec && $rec['email'] !== $actorEmail) {
            $byEmail[$rec['email']] = $rec;
        }
    }

    return array_values($byEmail);
}

/**
 * Load full application context needed by email templates.
 */
function email_load_application_context(mysqli $conn, int $applicationId): ?array
{
    $stmt = mysqli_prepare(
        $conn,
        "SELECT a.application_id, a.tracking_code, a.title, a.status, a.custom_category,
                a.assigned_staff_id, a.assigned_evaluator_id, a.submitted_at, a.updated_at,
                t.type_name,
                ap.applicant_type,
                u.user_id AS applicant_user_id, u.email AS applicant_email,
                u.first_name, u.middle_initial, u.last_name,
                c.college_name, d.department_name,
                (SELECT COUNT(*) FROM documents dm WHERE dm.application_id = a.application_id) AS doc_count
         FROM applications a
         JOIN applicants ap ON ap.applicant_id = a.applicant_id
         JOIN users u ON u.user_id = ap.user_id
         JOIN application_types t ON t.type_id = a.type_id
         LEFT JOIN colleges c ON c.college_id = a.college_id
         LEFT JOIN departments d ON d.department_id = a.department_id
         WHERE a.application_id = ?
         LIMIT 1"
    );
    mysqli_stmt_bind_param($stmt, 'i', $applicationId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    $row['applicant_name'] = format_user_row_name($row);
    $row['category_label'] = get_application_category_label($row);
    $unitParts = array_filter([trim((string) ($row['college_name'] ?? '')), trim((string) ($row['department_name'] ?? ''))]);
    $row['academic_unit'] = !empty($unitParts) ? implode(' · ', $unitParts) : '—';
    return $row;
}

function email_actor_display_name(mysqli $conn, int $actorUserId, string $fallback = 'ZPPSU-IPO'): string
{
    if ($actorUserId <= 0) {
        return $fallback;
    }
    $rec = email_fetch_user_recipient($conn, $actorUserId, false);
    if (!$rec) {
        return $fallback;
    }
    return $rec['name'] . ' (' . $rec['role'] . ')';
}

function email_record_summary(array &$summary, array $res): void
{
    if (!empty($res['duplicate'])) {
        $summary['duplicates']++;
    } elseif (!empty($res['ok'])) {
        $summary['sent']++;
    } elseif (($res['status'] ?? '') === 'skipped') {
        $summary['skipped']++;
    } else {
        $summary['failed']++;
    }
}

/* =========================================================================
   1. REGISTRATION WELCOME EMAIL
   ========================================================================= */
function dispatch_welcome_email(mysqli $conn, int $userId, array $info): array
{
    $summary = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'duplicates' => 0];
    try {
        $email = strtolower(trim((string) ($info['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $summary;
        }
        $brand = email_get_brand($conn);
        $tpl = email_template_registration_welcome([
            'applicant_name' => $info['applicant_name'] ?? 'Applicant',
            'username'       => $info['username'] ?? '',
            'email'          => $email,
            'applicant_type' => $info['applicant_type'] ?? 'Applicant',
            'college_name'   => $info['college_name'] ?? '—',
            'login_url'      => app_absolute_url('login.php'),
            'timestamp'      => date('F j, Y · g:i A'),
        ], $brand);

        $res = Mailer::sendLogged($conn, [
            'event_type'        => 'registration_welcome',
            'event_key'         => "reg_welcome_{$userId}",
            'recipient_user_id' => $userId > 0 ? $userId : null,
            'recipient_role'    => ROLE_APPLICANT,
            'triggered_by'      => $userId > 0 ? $userId : null,
            'to'                => $email,
            'to_name'           => $info['applicant_name'] ?? '',
            'subject'           => $tpl['subject'],
            'html'              => $tpl['html'],
            'text'              => $tpl['text'],
        ]);
        email_record_summary($summary, $res);
    } catch (Throwable $e) {
        error_log('[ZPPSU-IPO Email] dispatch_welcome_email error: ' . $e->getMessage());
        $summary['failed']++;
    }
    return $summary;
}

/* =========================================================================
   2. APPLICATION SUBMITTED (Rule A: Applicant confirmation + Admin alert)
   ========================================================================= */
function dispatch_application_submitted_emails(mysqli $conn, int $applicationId, int $actorUserId = 0): array
{
    $summary = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'duplicates' => 0];
    if (!email_trigger_enabled($conn, 'email_notify_on_submit')) {
        return $summary;
    }

    Mailer::beginBatch();
    try {
        $app = email_load_application_context($conn, $applicationId);
        if (!$app) {
            return $summary;
        }
        $brand = email_get_brand($conn);
        $submittedFmt = !empty($app['submitted_at']) ? date('F j, Y · g:i A', strtotime($app['submitted_at'])) : date('F j, Y · g:i A');

        // A1. Confirmation email to Applicant
        $appEmail = strtolower(trim((string) ($app['applicant_email'] ?? '')));
        if (filter_var($appEmail, FILTER_VALIDATE_EMAIL)) {
            $tplApp = email_template_submission_applicant([
                'tracking_code'  => $app['tracking_code'],
                'title'          => $app['title'],
                'applicant_name' => $app['applicant_name'],
                'category'       => $app['category_label'],
                'status'         => $app['status'],
                'submitted_at'   => $submittedFmt,
                'doc_count'      => (int) $app['doc_count'],
                'view_url'       => app_absolute_url('applicant/application_view.php?id=' . $applicationId),
            ], $brand);

            $res = Mailer::sendLogged($conn, [
                'event_type'        => 'application_submitted_applicant',
                'event_key'         => "app_submitted_{$applicationId}_applicant",
                'application_id'    => $applicationId,
                'recipient_user_id' => (int) $app['applicant_user_id'],
                'recipient_role'    => ROLE_APPLICANT,
                'triggered_by'      => $actorUserId ?: (int) $app['applicant_user_id'],
                'to'                => $appEmail,
                'to_name'           => $app['applicant_name'],
                'subject'           => $tplApp['subject'],
                'html'              => $tplApp['html'],
                'text'              => $tplApp['text'],
            ]);
            email_record_summary($summary, $res);
        }

        // A2. New submission alert to designated Administrator recipients
        $admins = email_get_admin_recipients($conn, 0);
        foreach ($admins as $adm) {
            // Avoid sending admin email to applicant's own address if they share one in test data
            if ($adm['email'] === $appEmail && !empty($adm['user_id']) && (int) $adm['user_id'] === (int) $app['applicant_user_id']) {
                continue;
            }
            $tplAdm = email_template_submission_admin([
                'tracking_code'   => $app['tracking_code'],
                'title'           => $app['title'],
                'applicant_name'  => $app['applicant_name'],
                'applicant_email' => $appEmail,
                'applicant_type'  => $app['applicant_type'],
                'academic_unit'   => $app['academic_unit'],
                'category'        => $app['category_label'],
                'status'          => $app['status'],
                'submitted_at'    => $submittedFmt,
                'doc_count'       => (int) $app['doc_count'],
                'recipient_name'  => $adm['name'],
                'admin_url'       => app_absolute_url('admin/application_view.php?id=' . $applicationId),
            ], $brand);

            $res = Mailer::sendLogged($conn, [
                'event_type'        => 'application_submitted_admin',
                'event_key'         => "app_submitted_{$applicationId}_admin",
                'application_id'    => $applicationId,
                'recipient_user_id' => $adm['user_id'],
                'recipient_role'    => $adm['role'],
                'triggered_by'      => $actorUserId ?: (int) $app['applicant_user_id'],
                'to'                => $adm['email'],
                'to_name'           => $adm['name'],
                'subject'           => $tplAdm['subject'],
                'html'              => $tplAdm['html'],
                'text'              => $tplAdm['text'],
            ]);
            email_record_summary($summary, $res);
        }
    } catch (Throwable $e) {
        error_log('[ZPPSU-IPO Email] dispatch_application_submitted_emails error: ' . $e->getMessage());
        $summary['failed']++;
    } finally {
        Mailer::endBatch();
    }
    return $summary;
}

/* =========================================================================
   3. EVALUATOR / STAFF ASSIGNMENT NOTIFICATION (EVALUATOR + APPLICANT)
   ========================================================================= */
function dispatch_application_assigned_email(
    mysqli $conn,
    int $applicationId,
    int $evaluatorId,
    int $actorUserId,
    ?string $assignEventSuffix = null,
    string $remarks = '',
    bool $notifyApplicant = true
): array {
    $summary = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'duplicates' => 0, 'evaluator_sent' => false, 'applicant_sent' => false];
    if ($evaluatorId <= 0 || !email_trigger_enabled($conn, 'email_notify_on_assign')) {
        return $summary;
    }

    Mailer::beginBatch();
    try {
        $app = email_load_application_context($conn, $applicationId);
        if (!$app) {
            return $summary;
        }
        $evalInfo = email_fetch_user_recipient($conn, $evaluatorId, false);
        if (!$evalInfo) {
            return $summary;
        }
        $evalOptIn = !empty($evalInfo['email_notifications']) ? $evalInfo : null;

        $brand = email_get_brand($conn);
        $assignedBy = email_actor_display_name($conn, $actorUserId, 'IPO Administrator');
        $timestamp = date('F j, Y · g:i A');
        $suffix = $assignEventSuffix ?: date('YmdHi');

        // 3A. Email to assigned Technical Evaluator
        if ($evalOptIn) {
            $tplEval = email_template_assignment_staff([
                'tracking_code'  => $app['tracking_code'],
                'title'          => $app['title'],
                'category'       => $app['category_label'],
                'status'         => $app['status'],
                'applicant_name' => $app['applicant_name'],
                'academic_unit'  => $app['academic_unit'],
                'assigned_by'    => $assignedBy,
                'recipient_name' => $evalOptIn['name'],
                'remarks'        => $remarks,
                'timestamp'      => $timestamp,
                'view_url'       => app_absolute_url('evaluator/evaluation_view.php?id=' . $applicationId),
            ], $brand);

            $resEval = Mailer::sendLogged($conn, [
                'event_type'        => 'application_assigned',
                'event_key'         => "app_assigned_{$applicationId}_to_{$evaluatorId}_{$suffix}",
                'application_id'    => $applicationId,
                'recipient_user_id' => $evalOptIn['user_id'],
                'recipient_role'    => $evalOptIn['role'],
                'triggered_by'      => $actorUserId > 0 ? $actorUserId : null,
                'to'                => $evalOptIn['email'],
                'to_name'           => $evalOptIn['name'],
                'subject'           => $tplEval['subject'],
                'html'              => $tplEval['html'],
                'text'              => $tplEval['text'],
            ]);
            email_record_summary($summary, $resEval);
            if (!empty($resEval['ok']) && empty($resEval['skipped']) && empty($resEval['duplicate'])) {
                $summary['evaluator_sent'] = true;
            }
        } else {
            $summary['skipped']++;
        }

        // 3B. Dedicated assignment confirmation email to Applicant
        if ($notifyApplicant) {
            $appEmail = strtolower(trim((string) ($app['applicant_email'] ?? '')));
            if (filter_var($appEmail, FILTER_VALIDATE_EMAIL)) {
                $tplApp = email_template_assignment_applicant([
                    'tracking_code'  => $app['tracking_code'],
                    'title'          => $app['title'],
                    'category'       => $app['category_label'],
                    'status'         => $app['status'],
                    'applicant_name' => $app['applicant_name'],
                    'evaluator_name' => $evalInfo['name'],
                    'assigned_by'    => $assignedBy,
                    'remarks'        => $remarks,
                    'timestamp'      => $timestamp,
                    'view_url'       => app_absolute_url('applicant/application_view.php?id=' . $applicationId),
                ], $brand);

                $resApp = Mailer::sendLogged($conn, [
                    'event_type'        => 'application_assigned_applicant',
                    'event_key'         => "app_assigned_{$applicationId}_to_{$evaluatorId}_{$suffix}_applicant",
                    'application_id'    => $applicationId,
                    'recipient_user_id' => (int) $app['applicant_user_id'],
                    'recipient_role'    => ROLE_APPLICANT,
                    'triggered_by'      => $actorUserId > 0 ? $actorUserId : null,
                    'to'                => $appEmail,
                    'to_name'           => $app['applicant_name'],
                    'subject'           => $tplApp['subject'],
                    'html'              => $tplApp['html'],
                    'text'              => $tplApp['text'],
                ]);
                email_record_summary($summary, $resApp);
                if (!empty($resApp['ok']) && empty($resApp['skipped']) && empty($resApp['duplicate'])) {
                    $summary['applicant_sent'] = true;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[ZPPSU-IPO Email] dispatch_application_assigned_email error: ' . $e->getMessage());
        $summary['failed']++;
    } finally {
        Mailer::endBatch();
    }
    return $summary;
}

/* =========================================================================
   3B. ACCOUNT VERIFICATION APPROVED EMAIL (USER MANAGEMENT / APPLICANTS)
   ========================================================================= */
function dispatch_account_verified_email(
    mysqli $conn,
    int $targetUserId,
    int $actorUserId,
    ?string $eventSuffix = null
): array {
    $summary = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'duplicates' => 0];
    if ($targetUserId <= 0) {
        return $summary;
    }

    try {
        ensure_email_schema($conn);
        $stmt = mysqli_prepare(
            $conn,
            "SELECT u.user_id, u.username, u.email, u.first_name, u.middle_initial, u.last_name,
                    u.status, r.role_name
             FROM users u
             JOIN roles r ON r.role_id = u.role_id
             WHERE u.user_id = ?
             LIMIT 1"
        );
        mysqli_stmt_bind_param($stmt, 'i', $targetUserId);
        mysqli_stmt_execute($stmt);
        $uRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$uRow) {
            return $summary;
        }
        $email = strtolower(trim((string) ($uRow['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $summary;
        }

        $brand = email_get_brand($conn);
        $name = format_user_row_name($uRow);
        $role = normalize_role_name($uRow['role_name']);
        $approvedBy = email_actor_display_name($conn, $actorUserId, 'IPO Administrator');
        $timestamp = date('F j, Y · g:i A');
        $suffix = $eventSuffix ?: (date('YmdHis') . '_' . bin2hex(random_bytes(3)));

        $tpl = email_template_account_verified([
            'recipient_name' => $name,
            'username'       => (string) ($uRow['username'] ?? ''),
            'email'          => $email,
            'role_name'      => $role,
            'approved_by'    => $approvedBy,
            'timestamp'      => $timestamp,
            'login_url'      => app_absolute_url('login.php'),
        ], $brand);

        $res = Mailer::sendLogged($conn, [
            'event_type'        => 'account_verified',
            'event_key'         => "account_verified_{$targetUserId}_{$suffix}",
            'application_id'    => null,
            'recipient_user_id' => $targetUserId,
            'recipient_role'    => $role,
            'triggered_by'      => $actorUserId > 0 ? $actorUserId : null,
            'to'                => $email,
            'to_name'           => $name,
            'subject'           => $tpl['subject'],
            'html'              => $tpl['html'],
            'text'              => $tpl['text'],
        ]);
        email_record_summary($summary, $res);
    } catch (Throwable $e) {
        error_log('[ZPPSU-IPO Email] dispatch_account_verified_email error: ' . $e->getMessage());
        $summary['failed']++;
    }
    return $summary;
}

/* =========================================================================
   4. APPLICATION STATUS CHANGED (Rules B, C, D — strict change guard!)
   ========================================================================= */
function dispatch_application_status_changed_emails(
    mysqli $conn,
    int $applicationId,
    string $previousStatus,
    string $newStatus,
    string $remarks,
    int $actorUserId,
    int $historyId = 0,
    bool $skipEvaluatorInternal = false
): array {
    $summary = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'duplicates' => 0];

    $prev = strtolower(trim($previousStatus));
    $next = strtolower(trim($newStatus));

    // STRICT GUARD: never send emails when application status did NOT change
    if ($prev === $next || $next === '') {
        return $summary;
    }
    if (!email_trigger_enabled($conn, 'email_notify_on_status')) {
        return $summary;
    }

    Mailer::beginBatch();
    try {
        $app = email_load_application_context($conn, $applicationId);
        if (!$app) {
            return $summary;
        }

        $brand      = email_get_brand($conn);
        $actorRec   = $actorUserId > 0 ? email_fetch_user_recipient($conn, $actorUserId, false) : null;
        $actorName  = $actorRec ? ($actorRec['name'] . ' (' . $actorRec['role'] . ')') : 'ZPPSU-IPO';
        $actorRole  = $actorRec['role'] ?? '';
        $timestamp  = date('F j, Y · g:i A');
        $evBase     = 'status_' . $applicationId . '_' . ($historyId > 0 ? $historyId : time()) . '_' . $next;
        $appEmail   = strtolower(trim((string) ($app['applicant_email'] ?? '')));

        $basePayload = [
            'tracking_code'   => $app['tracking_code'],
            'title'           => $app['title'],
            'category'        => $app['category_label'],
            'previous_status' => $prev,
            'status'          => $next,
            'applicant_name'  => $app['applicant_name'],
            'updated_by'      => $actorName,
            'remarks'         => $remarks,
            'timestamp'       => $timestamp,
        ];

        // ---- 4A. Email the Applicant ----
        if (filter_var($appEmail, FILTER_VALIDATE_EMAIL)) {
            $appPayload = $basePayload + [
                'is_internal'     => false,
                'recipient_name'  => $app['applicant_name'],
                'view_url'        => app_absolute_url('applicant/application_view.php?id=' . $applicationId),
                'certificate_url' => app_absolute_url('applicant/certificate.php?id=' . $applicationId),
            ];

            if ($next === 'approved') {
                $tpl = email_template_status_accepted($appPayload, $brand);
                $evType = 'application_approved_applicant';
            } elseif ($next === 'rejected') {
                $tpl = email_template_status_rejected($appPayload, $brand);
                $evType = 'application_rejected_applicant';
            } else {
                $tpl = email_template_status_update($appPayload, $brand);
                $evType = 'application_status_update_applicant';
            }

            $res = Mailer::sendLogged($conn, [
                'event_type'        => $evType,
                'event_key'         => $evBase . '_applicant',
                'application_id'    => $applicationId,
                'recipient_user_id' => (int) $app['applicant_user_id'],
                'recipient_role'    => ROLE_APPLICANT,
                'triggered_by'      => $actorUserId > 0 ? $actorUserId : null,
                'to'                => $appEmail,
                'to_name'           => $app['applicant_name'],
                'subject'           => $tpl['subject'],
                'html'              => $tpl['html'],
                'text'              => $tpl['text'],
            ]);
            email_record_summary($summary, $res);
        }

        // ---- 4B. Resolve RELEVANT Internal Staff Recipients (no unrelated spam) ----
        $internalMap = [];
        $addRecs = static function (array $list) use (&$internalMap, $appEmail, $app) {
            foreach ($list as $rec) {
                // Don't double-send internal copy to the applicant's own address
                if ($rec['email'] === $appEmail) {
                    continue;
                }
                $internalMap[$rec['email']] = $rec;
            }
        };

        if ($next === 'approved') {
            // Rule B: notify relevant assigned staff/evaluator + designated admin inbox(es) (excluding actor)
            $addRecs(email_get_assigned_staff_recipients($conn, $app, $actorUserId, true, !$skipEvaluatorInternal));
            // Also notify configured designated admin mailbox (from settings/env) for official registry records
            $settings = get_system_settings_map($conn);
            $designated = array_unique(array_merge(
                email_parse_address_list((string) ($settings['admin_notification_emails'] ?? '')),
                email_parse_address_list((string) env_get('MAIL_ADMIN_ADDRESS', ''))
            ));
            $actorEmail = $actorRec['email'] ?? '';
            foreach ($designated as $addr) {
                if ($addr !== $actorEmail && $addr !== $appEmail && !isset($internalMap[$addr])) {
                    $internalMap[$addr] = [
                        'user_id' => null,
                        'email'   => $addr,
                        'name'    => 'IPO Administrator',
                        'role'    => 'Admin Mailbox',
                    ];
                }
            }
        } elseif ($next === 'rejected') {
            // Rule C: if evaluator disqualified, notify assigned staff & admin recipients for oversight;
            // if admin rejected, notify assigned evaluator (if any) so they know the docket closed.
            if ($actorRole === ROLE_EVALUATOR) {
                $addRecs(email_get_assigned_staff_recipients($conn, $app, $actorUserId, true, false));
                $addRecs(email_get_admin_recipients($conn, $actorUserId));
            } else {
                $addRecs(email_get_assigned_staff_recipients($conn, $app, $actorUserId, true, !$skipEvaluatorInternal));
            }
        } elseif ($next === 'evaluated') {
            // Recommended for approval -> notify handling staff + admin recipients for final sign-off
            $addRecs(email_get_assigned_staff_recipients($conn, $app, $actorUserId, true, false));
            $addRecs(email_get_admin_recipients($conn, $actorUserId));
        } elseif ($next === 'pending' && $prev === 'returned') {
            // Applicant resubmitted after revision -> notify assigned staff/evaluator, or admins if unassigned
            $assigned = email_get_assigned_staff_recipients($conn, $app, $actorUserId, true, !$skipEvaluatorInternal);
            if (!empty($assigned)) {
                $addRecs($assigned);
            } else {
                $addRecs(email_get_admin_recipients($conn, $actorUserId));
            }
        } elseif ($next === 'returned') {
            // Revision requested -> notify the other assigned handler (not unrelated staff)
            $addRecs(email_get_assigned_staff_recipients($conn, $app, $actorUserId, true, !$skipEvaluatorInternal));
        } elseif ($next === 'under_review') {
            // Moved to review manually without fresh assignment email -> notify assigned evaluator
            if (!$skipEvaluatorInternal) {
                $addRecs(email_get_assigned_staff_recipients($conn, $app, $actorUserId, false, true));
            }
        } else {
            // Any future/custom status -> notify assigned handlers
            $addRecs(email_get_assigned_staff_recipients($conn, $app, $actorUserId, true, !$skipEvaluatorInternal));
        }

        foreach ($internalMap as $rec) {
            $isEvalRec = ($rec['role'] === ROLE_EVALUATOR);
            $destUrl = $isEvalRec
                ? app_absolute_url('evaluator/evaluation_view.php?id=' . $applicationId)
                : app_absolute_url('admin/application_view.php?id=' . $applicationId);

            $intPayload = $basePayload + [
                'is_internal'    => true,
                'recipient_name' => $rec['name'],
                'view_url'       => $destUrl,
            ];

            if ($next === 'approved') {
                $tpl = email_template_status_accepted($intPayload, $brand);
                $evType = 'application_approved_staff';
            } elseif ($next === 'rejected') {
                $tpl = email_template_status_rejected($intPayload, $brand);
                $evType = 'application_rejected_staff';
            } else {
                $tpl = email_template_status_update($intPayload, $brand);
                $evType = 'application_status_update_staff';
            }

            $res = Mailer::sendLogged($conn, [
                'event_type'        => $evType,
                'event_key'         => $evBase . '_internal',
                'application_id'    => $applicationId,
                'recipient_user_id' => $rec['user_id'],
                'recipient_role'    => $rec['role'],
                'triggered_by'      => $actorUserId > 0 ? $actorUserId : null,
                'to'                => $rec['email'],
                'to_name'           => $rec['name'],
                'subject'           => $tpl['subject'],
                'html'              => $tpl['html'],
                'text'              => $tpl['text'],
            ]);
            email_record_summary($summary, $res);
        }
    } catch (Throwable $e) {
        error_log('[ZPPSU-IPO Email] dispatch_application_status_changed_emails error: ' . $e->getMessage());
        $summary['failed']++;
    } finally {
        Mailer::endBatch();
    }

    return $summary;
}
