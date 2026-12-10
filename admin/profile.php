<?php
/**
 * admin/profile.php
 * -----------------------------------------------------------------
 * Staff / Administrator Account Settings (v5.1 Master-Detail UI):
 * Adapted from Linear / GitHub settings structure — sticky identity
 * rail & vertical nav paired with hairline-divided setting sections.
 * Preserves profile photo, name/contact/recovery email, email
 * notification switch, and password update with live strength meter.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rate_limiter.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'My Profile';
$currentPage = 'profile';
$errors = [];

$activeTab = sanitize_input($_GET['tab'] ?? 'account');
if (!in_array($activeTab, ['account', 'security'], true)) {
    $activeTab = 'account';
}

// ---- Handle profile picture upload / removal ----
$avatarErrors = handle_profile_avatar_post($conn, (int) $_SESSION['user_id'], 'Staff / Administrator', 'admin/profile.php?tab=account');
if (!empty($avatarErrors)) {
    $errors = array_merge($errors, $avatarErrors);
    $activeTab = 'account';
}

// ---- Update profile info + recovery email ----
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
    if ($recovery_email !== '' && $recovery_email === ($_SESSION['email'] ?? '')) {
        $errors[] = 'Recovery email should be different from your login email.';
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

        log_audit($conn, $_SESSION['user_id'], 'update_profile', 'Staff / Administrator updated their profile');
        set_flash('success', 'Profile updated successfully.');
        redirect('admin/profile.php?tab=account');
    }
}

// ---- Change password ----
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

        log_audit($conn, $_SESSION['user_id'], 'change_password', 'Administrator changed their password');
        set_flash('success', 'Password changed successfully. Other active sessions have been signed out.');
        redirect('admin/profile.php?tab=security');
    }
}

$stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($stmt);
$me = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
$_SESSION['email'] = $me['email'];

$railInitials = person_initials($me['first_name'] ?? '', $me['last_name'] ?? '');
$railName     = format_user_row_name($me);
$railHasImg   = user_avatar_url($me['avatar'] ?? null) !== null;

require_once __DIR__ . '/../includes/header.php';
?>

<div class="pset-shell">
    <!-- Clean Hairline Page Header -->
    <div class="pset-head">
        <div>
            <div class="pset-eyebrow">Account Settings</div>
            <h1 class="pset-title">Profile &amp; Security</h1>
            <p class="pset-subtitle">Manage your administrator identity, profile picture, notifications, and password.</p>
        </div>
        <div class="pset-head-badges">
            <span class="badge badge-primary">Staff / Administrator</span>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" role="alert" style="margin-bottom:20px;">
            <i data-lucide="alert-circle" aria-hidden="true" style="width:16px;height:16px;flex-shrink:0;"></i>
            <ul style="margin:0;padding-left:18px;"><?php foreach ($errors as $e): ?><li><?= clean($e) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <!-- Two-Column Master-Detail Settings Grid -->
    <div class="pset-grid">
        <!-- LEFT RAIL: Identity Snapshot + Section Navigation -->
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

        <!-- RIGHT DETAIL PANE -->
        <div class="pset-main">
            <?php if ($activeTab === 'account'): ?>
            <div class="pset-panel">
                <?php require __DIR__ . '/../includes/profile_avatar_card.php'; ?>

                <form method="POST" id="adminProfileForm">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="form" value="profile">

                    <div class="pset-section">
                        <div class="pset-section-meta">
                            <h2 class="pset-section-title">Personal details</h2>
                            <p class="pset-section-desc">Standardized legal name format used on audit logs and official sign-offs.</p>
                        </div>
                        <div class="pset-section-body">
                            <div class="pset-name-grid">
                                <div class="form-group" style="margin-bottom:0;">
                                    <label class="form-label" for="adminProfLast">Family Name <span class="required-mark" aria-hidden="true">*</span></label>
                                    <input type="text" id="adminProfLast" name="last_name" data-uppercase class="form-control uppercase-input" value="<?= clean($me['last_name']) ?>" autocomplete="family-name" spellcheck="false" required>
                                </div>
                                <div class="form-group" style="margin-bottom:0;">
                                    <label class="form-label" for="adminProfFirst">First Name <span class="required-mark" aria-hidden="true">*</span></label>
                                    <input type="text" id="adminProfFirst" name="first_name" data-uppercase class="form-control uppercase-input" value="<?= clean($me['first_name']) ?>" autocomplete="given-name" spellcheck="false" required>
                                </div>
                                <div class="form-group" style="margin-bottom:0;">
                                    <label class="form-label" for="adminProfMI">M.I.</label>
                                    <input type="text" id="adminProfMI" name="middle_initial" data-uppercase class="form-control uppercase-input" maxlength="3" placeholder="S." value="<?= clean($me['middle_initial'] ?? '') ?>" autocomplete="additional-name" spellcheck="false">
                                </div>
                            </div>

                            <div class="form-group" style="margin-top:16px;">
                                <div class="form-label-row">
                                    <label class="form-label" for="adminProfEmail">Login Email</label>
                                    <span class="optional-badge">System Key</span>
                                </div>
                                <input type="email" id="adminProfEmail" class="form-control" value="<?= clean($me['email']) ?>" autocomplete="email" spellcheck="false" aria-describedby="adminProfEmailHint" disabled>
                                <div class="form-hint" id="adminProfEmailHint">
                                    <span>Primary authentication handle. Fixed for security auditing.</span>
                                </div>
                            </div>

                            <div class="pset-two-col">
                                <div class="form-group" style="margin-bottom:0;">
                                    <div class="form-label-row">
                                        <label class="form-label" for="adminProfRecovery">Recovery Email</label>
                                        <span class="optional-badge">Optional</span>
                                    </div>
                                    <input type="email" id="adminProfRecovery" name="recovery_email" class="form-control" value="<?= clean($me['recovery_email'] ?? '') ?>" placeholder="recovery@zppsu.edu.ph" autocomplete="email" spellcheck="false" autocapitalize="none" inputmode="email">
                                </div>
                                <div class="form-group" style="margin-bottom:0;">
                                    <div class="form-label-row">
                                        <label class="form-label" for="adminProfContact">Contact Number</label>
                                        <span class="optional-badge">Optional</span>
                                    </div>
                                    <input type="tel" id="adminProfContact" name="contact_number" class="form-control" value="<?= clean($me['contact_number']) ?>" placeholder="+63 917 000 0000" autocomplete="tel" inputmode="tel">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="pset-section">
                        <div class="pset-section-meta">
                            <h2 class="pset-section-title">Notifications</h2>
                            <p class="pset-section-desc">Control automated administrative alerts sent to your inbox.</p>
                        </div>
                        <div class="pset-section-body">
                            <div class="pset-toggle-row">
                                <div>
                                    <label for="adminProfEmailNotif" class="pset-toggle-title">Administrative email alerts</label>
                                    <p class="pset-toggle-desc">Receive emails for new IP filings, evaluator recommendations, and status updates at <strong><?= clean($me['email']) ?></strong>.</p>
                                </div>
                                <label class="ui-switch" for="adminProfEmailNotif" title="Toggle email alerts">
                                    <input type="checkbox" id="adminProfEmailNotif" name="email_notifications" value="1" <?= !isset($me['email_notifications']) || (int) $me['email_notifications'] === 1 ? 'checked' : '' ?>>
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
                            <p class="pset-section-desc">Use a strong, unique password with at least 8 characters to safeguard the IP registry.</p>
                        </div>
                        <div class="pset-section-body">
                            <div class="form-group">
                                <label class="form-label" for="currentPass">Current Password <span class="required-mark" aria-hidden="true">*</span></label>
                                <div class="input-icon-wrap has-right-icon">
                                    <input type="password" id="currentPass" name="current_password" class="form-control" autocomplete="current-password" spellcheck="false" required placeholder="Enter current password">
                                    <button type="button" class="password-toggle-btn" data-password-target="#currentPass" aria-label="Toggle current password visibility">
                                        <i data-lucide="eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="profileNewPass">New Password <span class="required-mark" aria-hidden="true">*</span></label>
                                <div class="input-icon-wrap has-right-icon">
                                    <input type="password" id="profileNewPass" name="new_password" class="form-control"
                                           minlength="8" autocomplete="new-password" spellcheck="false" required placeholder="Minimum 8 characters"
                                           data-strength-meter="#profileStrengthWrap" aria-describedby="profileStrengthWrap">
                                    <button type="button" class="password-toggle-btn" data-password-target="#profileNewPass" aria-label="Toggle new password visibility">
                                        <i data-lucide="eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="password-strength-wrap" id="profileStrengthWrap">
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
                                <label class="form-label" for="profileConfirmPass">Confirm New Password <span class="required-mark" aria-hidden="true">*</span></label>
                                <div class="input-icon-wrap has-right-icon">
                                    <input type="password" id="profileConfirmPass" name="confirm_password" class="form-control"
                                           minlength="8" autocomplete="new-password" spellcheck="false" required placeholder="Re-enter new password"
                                           data-match-target="#profileNewPass" aria-describedby="profileConfirmErr">
                                    <button type="button" class="password-toggle-btn" data-password-target="#profileConfirmPass" aria-label="Toggle confirm password visibility">
                                        <i data-lucide="eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="invalid-feedback" id="profileConfirmErr" role="alert">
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
                    <strong>Security reminder</strong>
                    <p>Active sessions expire automatically after inactivity. Always sign out from the account menu when using shared office terminals.</p>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
