<?php
/**
 * applicant/profile.php
 * -----------------------------------------------------------------
 * Applicant Account Settings (v5.1 Master-Detail UI):
 * Combines Linear / GitHub two-column settings structure with a
 * clean GOV.UK Summary List for RA 8293 locked legal identity fields,
 * interactive profile picture dropzone, editable contact details,
 * and unified password strength / match validation.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rate_limiter.php';
require_role(['Applicant']);

$pageTitle   = 'My Profile';
$currentPage = 'profile';
$errors = [];

$activeTab = sanitize_input($_GET['tab'] ?? 'account');
if (!in_array($activeTab, ['account', 'security'], true)) {
    $activeTab = 'account';
}

// ---- Handle profile picture upload / removal ----
$avatarErrors = handle_profile_avatar_post($conn, (int) $_SESSION['user_id'], 'Applicant', 'applicant/profile.php?tab=account');
if (!empty($avatarErrors)) {
    $errors = array_merge($errors, $avatarErrors);
    $activeTab = 'account';
}

// ---- Handle profile contact update (legal name/affiliation locked under RA 8293) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'profile') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $activeTab = 'account';

    $contact_number = sanitize_input($_POST['contact_number'] ?? '');

    $u = mysqli_prepare($conn, "UPDATE users SET contact_number = ? WHERE user_id = ?");
    mysqli_stmt_bind_param($u, 'si', $contact_number, $_SESSION['user_id']);
    mysqli_stmt_execute($u);
    mysqli_stmt_close($u);

    log_audit($conn, $_SESSION['user_id'], 'update_contact', 'Applicant updated their contact telephone/mobile number');
    set_flash('success', 'Contact details updated successfully.');
    redirect('applicant/profile.php?tab=account');
}

// ---- Handle password change ----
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
        $u = mysqli_prepare($conn, "UPDATE users SET password_hash = ? WHERE user_id = ?");
        mysqli_stmt_bind_param($u, 'si', $newHash, $_SESSION['user_id']);
        mysqli_stmt_execute($u);
        mysqli_stmt_close($u);

        $newVer = bump_user_session_version($conn, (int) $_SESSION['user_id']);
        session_regenerate_id(true);
        $_SESSION['session_version'] = $newVer;
        $_SESSION['last_regen'] = time();

        log_audit($conn, $_SESSION['user_id'], 'change_password', 'Applicant changed their account password');
        set_flash('success', 'Security password updated successfully. Other active sessions have been signed out.');
        redirect('applicant/profile.php?tab=security');
    }
}

// ---- Load current profile ----
$stmt = mysqli_prepare($conn, "
    SELECT u.*, ap.applicant_id, ap.applicant_type, ap.college_id, ap.address,
           c.college_name, c.college_code, d.department_name
    FROM users u
    JOIN applicants ap ON ap.user_id = u.user_id
    LEFT JOIN colleges c ON c.college_id = ap.college_id
    LEFT JOIN departments d ON d.department_id = ap.department_id
    WHERE u.user_id = ?
");
mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($stmt);
$me = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

$railInitials = person_initials($me['first_name'] ?? '', $me['last_name'] ?? '');
$railName     = format_user_row_name($me);
$railHasImg   = user_avatar_url($me['avatar'] ?? null) !== null;
$unitLabel    = ($me['college_name'] ?: 'Not Specified') . (!empty($me['department_name']) ? ' · ' . $me['department_name'] : '');

require_once __DIR__ . '/../includes/header.php';
?>

<div class="pset-shell">
    <!-- Clean Hairline Page Header -->
    <div class="pset-head">
        <div>
            <div class="pset-eyebrow">Account Settings</div>
            <h1 class="pset-title">Profile &amp; Security</h1>
            <p class="pset-subtitle">Manage your profile picture, contact reachability, verified attribution record, and password.</p>
        </div>
        <div class="pset-head-badges">
            <span class="badge badge-secondary"><?= clean($me['applicant_type']) ?> Account</span>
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
                    <?php if (!empty($me['is_verified'])): ?>
                        <span class="verified-pill"><i data-lucide="check-circle-2" aria-hidden="true" style="width:11px;height:11px;"></i> Verified</span>
                    <?php else: ?>
                        <span class="unverified-pill"><i data-lucide="clock" aria-hidden="true" style="width:11px;height:11px;"></i> Pending</span>
                    <?php endif; ?>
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

                <!-- GOV.UK-Style Summary List for RA 8293 Locked Legal Identity -->
                <div class="pset-section">
                    <div class="pset-section-meta">
                        <h2 class="pset-section-title">Official identity</h2>
                        <p class="pset-section-desc">Locked legal attribution printed on IP dossiers and issued certificates.</p>
                        <span class="optional-badge" style="margin-top:8px;display:inline-flex;align-items:center;gap:4px;">
                            <i data-lucide="lock" aria-hidden="true" style="width:10px;height:10px;"></i>
                            RA 8293 Protected
                        </span>
                    </div>
                    <div class="pset-section-body">
                        <div class="dossier-summary-box" style="margin:0;">
                            <dl class="dossier-summary-list pset-dl">
                                <div class="dossier-summary-row">
                                    <dt>Indexed Author Name</dt>
                                    <dd style="font-family:var(--font-mono);font-weight:700;"><?= clean($railName) ?></dd>
                                </div>
                                <div class="dossier-summary-row">
                                    <dt>Name Parts</dt>
                                    <dd style="font-family:var(--font-mono);font-size:12.5px;">
                                        <?= clean($me['last_name']) ?> &middot; <?= clean($me['first_name']) ?><?= !empty($me['middle_initial']) ? ' &middot; ' . clean($me['middle_initial']) : '' ?>
                                    </dd>
                                </div>
                                <div class="dossier-summary-row">
                                    <dt>Portal Username</dt>
                                    <dd style="font-family:var(--font-mono);font-size:12.5px;">@<?= clean($me['username']) ?></dd>
                                </div>
                                <div class="dossier-summary-row">
                                    <dt>Institutional Email</dt>
                                    <dd style="font-size:13px;"><?= clean($me['email']) ?></dd>
                                </div>
                                <div class="dossier-summary-row">
                                    <dt>Classification</dt>
                                    <dd><span class="badge badge-secondary"><?= clean($me['applicant_type']) ?></span></dd>
                                </div>
                                <div class="dossier-summary-row">
                                    <dt>College / Office</dt>
                                    <dd style="font-size:13px;"><?= clean($unitLabel) ?></dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </div>

                <!-- Editable Contact Details Form -->
                <form method="POST">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="form" value="profile">

                    <div class="pset-section">
                        <div class="pset-section-meta">
                            <h2 class="pset-section-title">Contact details</h2>
                            <p class="pset-section-desc">Used by examiners and IPO staff for urgent filing or revision queries.</p>
                        </div>
                        <div class="pset-section-body">
                            <div class="form-group" style="margin-bottom:0;">
                                <div class="form-label-row">
                                    <label for="contact_number" class="form-label">Telephone / Mobile Number</label>
                                    <span class="badge badge-success" style="font-size:10.5px;padding:2px 8px;">Editable</span>
                                </div>
                                <input
                                    type="tel"
                                    id="contact_number"
                                    name="contact_number"
                                    class="form-control"
                                    value="<?= clean($me['contact_number']) ?>"
                                    placeholder="e.g. 0917-123-4567"
                                    autocomplete="tel"
                                    inputmode="tel"
                                >
                            </div>
                        </div>
                    </div>

                    <div class="pset-foot">
                        <span class="pset-foot-meta">Last updated <?= format_date($me['updated_at'] ?? $me['created_at'], 'M d, Y') ?></span>
                        <button type="submit" class="btn btn-primary btn-sm" style="height:38px;padding:0 18px;">
                            <i data-lucide="check" aria-hidden="true" style="width:14px;height:14px;"></i>
                            Save contact details
                        </button>
                    </div>
                </form>
            </div>

            <div class="pset-note">
                <i data-lucide="shield-check" aria-hidden="true" style="width:16px;height:16px;flex-shrink:0;margin-top:2px;color:var(--color-primary-600);"></i>
                <div>
                    <strong>Legal attribution &amp; record integrity (RA 8293)</strong>
                    <p>Legal name, username, classification, and college/office affiliation are locked on active applicant accounts to protect authorship integrity on issued certificates. Submit a formal request to the <strong>ZPPSU Intellectual Property Office</strong> for official corrections.</p>
                </div>
            </div>

            <?php elseif ($activeTab === 'security'): ?>
            <div class="pset-panel" id="password">
                <form method="POST">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="form" value="password">

                    <div class="pset-section">
                        <div class="pset-section-meta">
                            <h2 class="pset-section-title">Change password</h2>
                            <p class="pset-section-desc">Keep your account protected to safeguard confidential invention disclosures.</p>
                        </div>
                        <div class="pset-section-body">
                            <div class="form-group">
                                <label for="current_password" class="form-label">Current Password <span class="required-mark" aria-hidden="true">*</span></label>
                                <div class="input-icon-wrap has-right-icon">
                                    <input type="password" id="current_password" name="current_password" class="form-control" autocomplete="current-password" spellcheck="false" required placeholder="Enter current password">
                                    <button type="button" class="password-toggle-btn" data-password-target="#current_password" aria-label="Toggle current password visibility">
                                        <i data-lucide="eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="new_password" class="form-label">New Password <span class="required-mark" aria-hidden="true">*</span></label>
                                <div class="input-icon-wrap has-right-icon">
                                    <input type="password" id="new_password" name="new_password" class="form-control"
                                           minlength="8" autocomplete="new-password" spellcheck="false" required placeholder="Minimum 8 characters"
                                           data-strength-meter="#appStrengthWrap" aria-describedby="appStrengthWrap">
                                    <button type="button" class="password-toggle-btn" data-password-target="#new_password" aria-label="Toggle new password visibility">
                                        <i data-lucide="eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="password-strength-wrap" id="appStrengthWrap">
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
                                <label for="confirm_password" class="form-label">Confirm New Password <span class="required-mark" aria-hidden="true">*</span></label>
                                <div class="input-icon-wrap has-right-icon">
                                    <input type="password" id="confirm_password" name="confirm_password" class="form-control"
                                           minlength="8" autocomplete="new-password" spellcheck="false" required placeholder="Re-enter new password"
                                           data-match-target="#new_password" aria-describedby="appConfirmErr">
                                    <button type="button" class="password-toggle-btn" data-password-target="#confirm_password" aria-label="Toggle confirm password visibility">
                                        <i data-lucide="eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="invalid-feedback" id="appConfirmErr" role="alert">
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
                    <strong>Security guidelines</strong>
                    <ul>
                        <li>Do not share your credentials with co-authors or third parties.</li>
                        <li>Your account holds confidential invention disclosures prior to public release.</li>
                        <li>Always sign out when using shared university laboratory computers.</li>
                    </ul>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
