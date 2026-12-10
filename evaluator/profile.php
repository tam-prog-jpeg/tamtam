<?php
/**
 * evaluator/profile.php
 * -----------------------------------------------------------------
 * Technical Evaluator Account Settings (v5.1 Master-Detail UI):
 * Mirrors Linear / GitHub settings structure uniformly with Admin
 * and Applicant profiles, preserving all examiner fields, email
 * notification switch, and password update w/ live strength meter.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rate_limiter.php';
require_role(['Technical Evaluator']);

$pageTitle   = 'My Profile';
$currentPage = 'profile';
$errors = [];

$activeTab = sanitize_input($_GET['tab'] ?? 'account');
if (!in_array($activeTab, ['account', 'security'], true)) {
    $activeTab = 'account';
}

// ---- Handle profile picture upload / removal ----
$avatarErrors = handle_profile_avatar_post($conn, (int) $_SESSION['user_id'], 'Technical Evaluator', 'evaluator/profile.php?tab=account');
if (!empty($avatarErrors)) {
    $errors = array_merge($errors, $avatarErrors);
    $activeTab = 'account';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'profile') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $activeTab = 'account';

    $parts          = normalize_person_name_parts($_POST['last_name'] ?? '', $_POST['first_name'] ?? '', $_POST['middle_initial'] ?? '');
    $first_name     = $parts['first_name'];
    $middle_initial = $parts['middle_initial'];
    $last_name      = $parts['last_name'];
    $contact_number = sanitize_input($_POST['contact_number'] ?? '');
    $recovery_email = sanitize_input($_POST['recovery_email'] ?? '');

    if ($first_name === '' || $last_name === '') {
        $errors[] = 'Family name and first name are required.';
    }
    if ($recovery_email !== '' && !filter_var($recovery_email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid recovery email address.';
    }

    if (empty($errors)) {
        ensure_email_schema($conn);
        update_user_profile($conn, $_SESSION['user_id'], $first_name, $last_name, $contact_number, $recovery_email, $middle_initial);

        $emailNotifPref = isset($_POST['email_notifications']) ? 1 : 0;
        $enStmt = mysqli_prepare($conn, "UPDATE users SET email_notifications = ? WHERE user_id = ?");
        mysqli_stmt_bind_param($enStmt, 'ii', $emailNotifPref, $_SESSION['user_id']);
        mysqli_stmt_execute($enStmt);
        mysqli_stmt_close($enStmt);

        $_SESSION['first_name']     = $first_name;
        $_SESSION['middle_initial'] = $middle_initial ?? '';
        $_SESSION['last_name']      = $last_name;
        $_SESSION['full_name']      = format_person_name($last_name, $first_name, $middle_initial ?? '');

        log_audit($conn, $_SESSION['user_id'], 'update_profile', 'Evaluator updated their profile');
        set_flash('success', 'Profile updated successfully.');
        redirect('evaluator/profile.php?tab=account');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'password') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $activeTab = 'security';

    $pwBucket = 'uid:' . (int) $_SESSION['user_id'];
    $pwCheck  = rl_check($conn, 'change_password', $pwBucket, 5, 900);
    if (!$pwCheck['allowed']) {
        $errors[] = 'Too many password change attempts. Please wait ' . rl_format_wait($pwCheck['retry_after']) . ' before trying again.';
    } else {
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $stmt = mysqli_prepare($conn, "SELECT password_hash FROM users WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
        mysqli_stmt_execute($stmt);
        $hash = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['password_hash'] ?? '';
        mysqli_stmt_close($stmt);

        if (!password_verify($current, $hash)) {
            rl_record($conn, 'change_password', $pwBucket);
            $errors[] = 'Your current password is incorrect.';
        } else {
            $pwErrs = validate_strong_password($new);
            if (!empty($pwErrs)) {
                $errors = array_merge($errors, $pwErrs);
            } elseif ($new !== $confirm) {
                $errors[] = 'New password and confirmation do not match.';
            }
        }
    }

    if (empty($errors)) {
        rl_clear($conn, 'change_password', $pwBucket);
        $newHash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn, "UPDATE users SET password_hash = ? WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, 'si', $newHash, $_SESSION['user_id']);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $newVer = bump_user_session_version($conn, (int) $_SESSION['user_id']);
        session_regenerate_id(true);
        $_SESSION['session_version'] = $newVer;
        $_SESSION['last_regen'] = time();

        log_audit($conn, $_SESSION['user_id'], 'change_password', 'Evaluator changed their password');
        set_flash('success', 'Password changed successfully. Other active sessions have been signed out.');
        redirect('evaluator/profile.php?tab=security');
    }
}

$stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($stmt);
$me = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

$railInitials = person_initials($me['first_name'] ?? '', $me['last_name'] ?? '');
$railName     = format_user_row_name($me);
$railHasImg   = user_avatar_url($me['avatar'] ?? null) !== null;

require_once __DIR__ . '/../includes/header.php';
?>

<div class="pset-shell">
    <div class="pset-head">
        <div>
            <div class="pset-eyebrow">Account Settings</div>
            <h1 class="pset-title">Profile &amp; Credentials</h1>
            <p class="pset-subtitle">Manage your examiner identity, profile picture, evaluation email alerts, and password.</p>
        </div>
        <div class="pset-head-badges">
            <span class="badge badge-success">Technical Evaluator</span>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" role="alert" style="margin-bottom:20px;">
            <i data-lucide="alert-circle" aria-hidden="true" style="width:16px;height:16px;flex-shrink:0;"></i>
            <ul style="margin:0;padding-left:18px;"><?php foreach ($errors as $e): ?><li><?= clean($e) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="pset-grid">
        <aside class="pset-rail" aria-label="Account summary and navigation">
            <div class="pset-id-card">
                <div class="pset-id-top">
                    <div class="pset-rail-avatar<?= $railHasImg ? ' has-avatar-img' : '' ?>" id="psetRailAvatar">
                        <?= render_avatar_inner($me['avatar'] ?? null, $railInitials, 56, $railHasImg ? $railName : '') ?>
                    </div>
                    <div class="pset-id-text">
                        <div class="pset-id-name"><?= clean($railName) ?></div>
                        <div class="pset-id-email"><?= clean($me['email']) ?></div>
                    </div>
                </div>
                <div class="pset-id-meta">
                    <span class="pset-id-handle">@<?= clean($me['username']) ?></span>
                    <span class="verified-pill"><i data-lucide="check-circle-2" aria-hidden="true" style="width:11px;height:11px;"></i> Verified</span>
                </div>
                <div class="pset-id-foot">
                    <span>Member since</span>
                    <span class="tabular" style="font-family:var(--font-mono);"><?= format_date($me['created_at'], 'M Y') ?></span>
                </div>
            </div>

            <nav class="pset-nav" aria-label="Account sections">
                <a href="?tab=account" class="pset-nav-link<?= $activeTab === 'account' ? ' is-active' : '' ?>"<?= $activeTab === 'account' ? ' aria-current="page"' : '' ?>>
                    <i data-lucide="user" aria-hidden="true" style="width:16px;height:16px;"></i>
                    <span>Profile &amp; Photo</span>
                </a>
                <a href="?tab=security" class="pset-nav-link<?= $activeTab === 'security' ? ' is-active' : '' ?>"<?= $activeTab === 'security' ? ' aria-current="page"' : '' ?>>
                    <i data-lucide="key-round" aria-hidden="true" style="width:16px;height:16px;"></i>
                    <span>Password &amp; Security</span>
                </a>
            </nav>
        </aside>

        <div class="pset-main">
            <?php if ($activeTab === 'account'): ?>
            <div class="pset-panel">
                <?php require __DIR__ . '/../includes/profile_avatar_card.php'; ?>

                <form method="POST">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="form" value="profile">

                    <div class="pset-section">
                        <div class="pset-section-meta">
                            <h2 class="pset-section-title">Personal details</h2>
                            <p class="pset-section-desc">Displayed on recorded technical examination reports and audit history.</p>
                        </div>
                        <div class="pset-section-body">
                            <div class="pset-name-grid">
                                <div class="form-group" style="margin-bottom:0;">
                                    <label class="form-label" for="evalProfLast">Family Name <span class="required-mark" aria-hidden="true">*</span></label>
                                    <input type="text" id="evalProfLast" name="last_name" data-uppercase class="form-control uppercase-input" value="<?= clean($me['last_name']) ?>" autocomplete="family-name" spellcheck="false" required>
                                </div>
                                <div class="form-group" style="margin-bottom:0;">
                                    <label class="form-label" for="evalProfFirst">First Name <span class="required-mark" aria-hidden="true">*</span></label>
                                    <input type="text" id="evalProfFirst" name="first_name" data-uppercase class="form-control uppercase-input" value="<?= clean($me['first_name']) ?>" autocomplete="given-name" spellcheck="false" required>
                                </div>
                                <div class="form-group" style="margin-bottom:0;">
                                    <label class="form-label" for="evalProfMI">M.I.</label>
                                    <input type="text" id="evalProfMI" name="middle_initial" data-uppercase class="form-control uppercase-input" maxlength="3" placeholder="S." value="<?= clean($me['middle_initial'] ?? '') ?>" autocomplete="additional-name" spellcheck="false">
                                </div>
                            </div>

                            <div class="form-group" style="margin-top:16px;">
                                <div class="form-label-row">
                                    <label class="form-label" for="evalProfEmail">Login Email</label>
                                    <span class="optional-badge">System Key</span>
                                </div>
                                <input type="email" id="evalProfEmail" class="form-control" value="<?= clean($me['email']) ?>" autocomplete="email" spellcheck="false" aria-describedby="evalProfEmailHint" disabled>
                                <div class="form-hint" id="evalProfEmailHint">
                                    <span>Primary examiner login identity assigned by the ZPPSU IPO.</span>
                                </div>
                            </div>

                            <div class="pset-two-col">
                                <div class="form-group" style="margin-bottom:0;">
                                    <div class="form-label-row">
                                        <label class="form-label" for="evalProfRecovery">Recovery Email</label>
                                        <span class="optional-badge">Optional</span>
                                    </div>
                                    <input type="email" id="evalProfRecovery" name="recovery_email" class="form-control" value="<?= clean($me['recovery_email'] ?? '') ?>" placeholder="backup@zppsu.edu.ph" autocomplete="email" spellcheck="false" autocapitalize="none" inputmode="email">
                                </div>
                                <div class="form-group" style="margin-bottom:0;">
                                    <div class="form-label-row">
                                        <label class="form-label" for="evalProfContact">Contact Number</label>
                                        <span class="optional-badge">Optional</span>
                                    </div>
                                    <input type="tel" id="evalProfContact" name="contact_number" class="form-control" value="<?= clean($me['contact_number']) ?>" placeholder="+63 917 000 0000" autocomplete="tel" inputmode="tel">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="pset-section">
                        <div class="pset-section-meta">
                            <h2 class="pset-section-title">Notifications</h2>
                            <p class="pset-section-desc">Email notices for newly assigned technical reviews.</p>
                        </div>
                        <div class="pset-section-body">
                            <div class="pset-toggle-row">
                                <div>
                                    <label for="evalProfEmailNotif" class="pset-toggle-title">Evaluation assignment alerts</label>
                                    <p class="pset-toggle-desc">Receive automated emails when IP applications are assigned to you or updated at <strong><?= clean($me['email']) ?></strong>.</p>
                                </div>
                                <label class="ui-switch" for="evalProfEmailNotif" title="Toggle evaluation email alerts">
                                    <input type="checkbox" id="evalProfEmailNotif" name="email_notifications" value="1" <?= !isset($me['email_notifications']) || (int) $me['email_notifications'] === 1 ? 'checked' : '' ?>>
                                    <span class="ui-switch-slider"></span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="pset-foot">
                        <span class="pset-foot-meta">Last updated <?= format_date($me['updated_at'] ?? $me['created_at'], 'M d, Y') ?></span>
                        <button type="submit" class="btn btn-primary btn-sm" style="height:38px;padding:0 18px;">
                            <i data-lucide="check" aria-hidden="true" style="width:14px;height:14px;"></i>
                            Save changes
                        </button>
                    </div>
                </form>
            </div>

            <?php elseif ($activeTab === 'security'): ?>
            <div class="pset-panel" id="password">
                <form method="POST">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="form" value="password">

                    <div class="pset-section">
                        <div class="pset-section-meta">
                            <h2 class="pset-section-title">Change password</h2>
                            <p class="pset-section-desc">Protect confidential IP disclosures assigned to your examination queue.</p>
                        </div>
                        <div class="pset-section-body">
                            <div class="form-group">
                                <label class="form-label" for="evalCurrentPass">Current Password <span class="required-mark" aria-hidden="true">*</span></label>
                                <div class="input-icon-wrap has-right-icon">
                                    <input type="password" id="evalCurrentPass" name="current_password" class="form-control" autocomplete="current-password" spellcheck="false" required placeholder="Enter current password">
                                    <button type="button" class="password-toggle-btn" data-password-target="#evalCurrentPass" aria-label="Toggle current password visibility">
                                        <i data-lucide="eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="evalNewPass">New Password <span class="required-mark" aria-hidden="true">*</span></label>
                                <div class="input-icon-wrap has-right-icon">
                                    <input type="password" id="evalNewPass" name="new_password" class="form-control"
                                           minlength="8" autocomplete="new-password" spellcheck="false" required placeholder="Minimum 8 characters"
                                           data-strength-meter="#evalStrengthWrap" aria-describedby="evalStrengthWrap">
                                    <button type="button" class="password-toggle-btn" data-password-target="#evalNewPass" aria-label="Toggle new password visibility">
                                        <i data-lucide="eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="password-strength-wrap" id="evalStrengthWrap">
                                    <div class="password-strength-track">
                                        <span class="password-strength-segment"></span>
                                        <span class="password-strength-segment"></span>
                                        <span class="password-strength-segment"></span>
                                        <span class="password-strength-segment"></span>
                                    </div>
                                    <div class="password-strength-status">
                                        <span>Strength: <strong class="strength-text">Enter password</strong></span>
                                        <span>Min. 8 characters</span>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label" for="evalConfirmPass">Confirm New Password <span class="required-mark" aria-hidden="true">*</span></label>
                                <div class="input-icon-wrap has-right-icon">
                                    <input type="password" id="evalConfirmPass" name="confirm_password" class="form-control"
                                           minlength="8" autocomplete="new-password" spellcheck="false" required placeholder="Re-enter new password"
                                           data-match-target="#evalNewPass" aria-describedby="evalConfirmErr">
                                    <button type="button" class="password-toggle-btn" data-password-target="#evalConfirmPass" aria-label="Toggle confirm password visibility">
                                        <i data-lucide="eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="invalid-feedback" id="evalConfirmErr" role="alert">
                                    <i data-lucide="alert-circle" aria-hidden="true"></i>
                                    <span>Passwords do not match.</span>
                                </div>
                                <div class="valid-feedback">
                                    <i data-lucide="check-circle-2" aria-hidden="true"></i>
                                    <span>Passwords match.</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="pset-foot">
                        <span class="pset-foot-meta">Requires your current password to confirm</span>
                        <button type="submit" class="btn btn-primary btn-sm" style="height:38px;padding:0 18px;">
                            <i data-lucide="shield-check" aria-hidden="true" style="width:14px;height:14px;"></i>
                            Update password
                        </button>
                    </div>
                </form>
            </div>

            <div class="pset-note">
                <i data-lucide="shield" aria-hidden="true" style="width:16px;height:16px;flex-shrink:0;margin-top:2px;color:var(--color-primary-600);"></i>
                <div>
                    <strong>Confidentiality notice</strong>
                    <p>All unpublished invention disclosures viewed under your examiner account remain strictly confidential. Sign out after using shared university computers.</p>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
