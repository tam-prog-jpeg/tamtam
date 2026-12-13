<?php
/**
 * register.php
 * -----------------------------------------------------------------
 * ZPPSU-IPO Multi-Step Public Applicant Registration (v4.4)
 * Centered single-column institutional layout aligned with GOV.UK
 * One Login / USWDS standards & ZPPSU government typography
 * (Merriweather + Public Sans + IBM Plex Mono).
 *
 * Email-First OTP Flow:
 *   Step 1: Email Verification (6-digit server-side OTP + timers)
 *   Step 2: Personal Information (UPPERCASE indexing + affiliation)
 *   Step 3: Password Setup, Review & Admin Approval Notice
 *
 * Security:
 *  - Server-side OTP verification token required in register_process.php
 *  - Preserves entered non-password info across steps via sessionStorage
 *  - Account created with is_verified = 0 pending IPO Admin approval
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/otp_service.php';

if (is_logged_in()) {
    $homeDest = role_home($_SESSION['role_name'] ?? '');
    if ($homeDest !== 'login.php') {
        redirect($homeDest);
    }
    force_session_reset();
}

$flash = get_flash();
$old   = $_SESSION['old_input'] ?? [];
$returnStep = (int) ($_SESSION['reg_return_step'] ?? 0);
unset($_SESSION['old_input'], $_SESSION['reg_return_step']);

// Check current server-verified session email (cannot be forged from client)
$verifiedEmail = '';
if (!empty($_SESSION['reg_verified']['email'])) {
    $candEmail = (string) $_SESSION['reg_verified']['email'];
    if (otp_validate_verified_session($conn, $candEmail) !== null) {
        $verifiedEmail = $candEmail;
    } else {
        unset($_SESSION['reg_verified']);
    }
}

// Check pending OTP timers so refreshing the page preserves countdown state
$pendingState = $_SESSION['reg_pending_email'] ?? null;
$pendingEmail = '';
$resendRemaining = 0;
$expiryRemaining = 0;
if ($verifiedEmail === '' && is_array($pendingState) && !empty($pendingState['email'])) {
    $exp = (int) ($pendingState['expires_at'] ?? 0);
    if ($exp > time()) {
        $pendingEmail    = (string) $pendingState['email'];
        $expiryRemaining = max(0, $exp - time());
        $resendRemaining = max(0, (int) ($pendingState['resend_available_at'] ?? 0) - time());
    } else {
        unset($_SESSION['reg_pending_email']);
    }
}

$initialEmail = $verifiedEmail !== '' ? $verifiedEmail : ($pendingEmail !== '' ? $pendingEmail : ($old['email'] ?? ''));
$initialStep  = 1;
if ($verifiedEmail !== '') {
    $initialStep = in_array($returnStep, [2, 3], true) ? $returnStep : 2;
}

// Default Faculty & Staff; include Student when deep-linked (?type=Student) or in prior input
$preselectedType = sanitize_input($_GET['type'] ?? '');
$typeOptions = ['Faculty', 'Staff'];
if ($preselectedType === 'Student' || ($old['applicant_type'] ?? '') === 'Student') {
    array_unshift($typeOptions, 'Student');
}
$selectedType = $old['applicant_type'] ?? (in_array($preselectedType, $typeOptions, true) ? $preselectedType : $typeOptions[0]);

$colleges = [];
$cRes = mysqli_query($conn, "SELECT college_id, college_code, college_name FROM colleges ORDER BY college_name ASC");
while ($cRes && ($row = mysqli_fetch_assoc($cRes))) {
    $colleges[] = $row;
}

$siteEmail = 'ipo@zppsu.edu.ph';
$sRes = @mysqli_query($conn, "SELECT setting_value FROM system_settings WHERE setting_key = 'site_email' LIMIT 1");
if ($sRes && ($sr = mysqli_fetch_assoc($sRes)) && !empty($sr['setting_value'])) {
    $siteEmail = trim((string) $sr['setting_value']);
}

$otpCfg = otp_get_settings();
$csrf   = csrf_token();

$styleVer = @filemtime(__DIR__ . '/assets/css/style.css') ?: time();
$themeVer = @filemtime(__DIR__ . '/assets/css/theme.css') ?: time();
$authVer  = @filemtime(__DIR__ . '/assets/css/auth.css') ?: time();
$darkVer  = @filemtime(__DIR__ . '/assets/css/dark_theme.css') ?: time();
$pwaVer   = @filemtime(__DIR__ . '/assets/css/pwa.css') ?: time();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#105430">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="ZPPSU-IPO">
    <meta name="description" content="Register an official ZPPSU Intellectual Property Office applicant account via email OTP verification to submit and track IP applications.">
    <title>Register — ZPPSU Intellectual Property Office</title>
    <link rel="manifest" href="<?= BASE_URL ?>manifest.webmanifest">
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= BASE_URL ?>assets/images/icons/apple-touch-icon-180.png">

    <script>
        (function () {
            var theme = localStorage.getItem('theme');
            if (theme === 'dark' || (!theme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.setAttribute('data-theme', 'dark');
                var tc = document.querySelector('meta[name="theme-color"]');
                if (tc) tc.setAttribute('content', '#0D1117');
            }
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@700&family=Public+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= $styleVer ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/theme.css?v=<?= $themeVer ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/auth.css?v=<?= $authVer ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/dark_theme.css?v=<?= $darkVer ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pwa.css?v=<?= $pwaVer ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ipophl_theme.css?v=<?= @filemtime(__DIR__ . '/assets/css/ipophl_theme.css') ?: time() ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/institutional_forms.css?v=<?= @filemtime(__DIR__ . '/assets/css/institutional_forms.css') ?: time() ?>">
    <script src="<?= BASE_URL ?>assets/vendor/lucide.min.js?v=<?= @filemtime(__DIR__ . '/assets/vendor/lucide.min.js') ?: '1' ?>" defer></script>
</head>
<body class="auth-body auth-reg-gov">
    <a class="auth-skip-link" href="#regMain">Skip to registration form</a>

    <!-- Slim Top Navigation Row -->
    <header class="reg-gov-topbar">
        <div class="reg-gov-topbar-inner">
            <a href="<?= BASE_URL ?>index.php" class="auth-split-back">
                <i data-lucide="arrow-left" aria-hidden="true"></i>
                <span>Back to Website</span>
            </a>
            <div class="reg-gov-topbar-right">
                <a href="<?= BASE_URL ?>login.php" class="reg-gov-signin-link">Sign in</a>
                <button type="button" class="auth-split-theme" id="themeToggleBtn" aria-label="Toggle color theme">
                    <span data-theme-icon-wrap style="display:inline-flex;align-items:center;"><i data-lucide="moon" aria-hidden="true"></i></span>
                    <span id="themeText">Dark</span>
                </button>
            </div>
        </div>
    </header>

    <main class="reg-gov-shell" id="regMain" tabindex="-1">
        <!-- Institutional Brand Header -->
        <div class="reg-gov-header">
            <div class="reg-gov-crest-row">
                <img
                    src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png"
                    alt="ZPPSU Intellectual Property Office Official Seal"
                    width="50"
                    height="50"
                    class="auth-split-seal"
                    decoding="async"
                >
                <div class="reg-gov-crest-text">
                    <span class="auth-split-wordmark-wrap">
                        <img
                            src="<?= BASE_URL ?>assets/images/zppsu_wordmark.png"
                            alt="Zamboanga Peninsula Polytechnic State University"
                            width="168"
                            height="47"
                            class="reg-gov-wordmark"
                            decoding="async"
                        >
                    </span>
                    <span class="auth-split-office">Intellectual Property Office</span>
                </div>
            </div>
            <h1>Create an applicant account</h1>
            <p>Complete 3 steps to request ZPPSU-IPO portal access.</p>
        </div>

        <!-- Centered Institutional Registration Card -->
        <div
            class="reg-gov-card"
            id="regWizardRoot"
            data-otp-url="<?= clean(BASE_URL . 'register_otp.php') ?>"
            data-csrf="<?= clean($csrf) ?>"
            data-initial-step="<?= (int) $initialStep ?>"
            data-verified-email="<?= clean($verifiedEmail) ?>"
            data-pending-email="<?= clean($pendingEmail) ?>"
            data-resend-remaining="<?= (int) $resendRemaining ?>"
            data-expiry-remaining="<?= (int) $expiryRemaining ?>"
            data-cooldown-secs="<?= (int) $otpCfg['resend_cooldown_seconds'] ?>"
            data-expiry-mins="<?= (int) $otpCfg['expiry_minutes'] ?>"
        >
            <?php if ($flash):
                $flType = $flash['type'] ?? 'error';
                $flCls  = $flType === 'success' ? 'auth-success' : ($flType === 'warning' ? 'auth-warning' : 'auth-error');
                $flIcon = $flType === 'success' ? 'check-circle-2' : ($flType === 'warning' ? 'clock' : 'alert-circle');
            ?>
                <div class="auth-alert <?= $flCls ?>" role="alert">
                    <i data-lucide="<?= $flIcon ?>" aria-hidden="true"></i>
                    <div><?= clean($flash['message']) ?></div>
                </div>
            <?php endif; ?>

            <!-- Clean 3-Step Institutional Progress Tracker -->
            <div class="reg-progress-head">
                <div class="reg-progress-meta">
                    <span class="reg-step-pill" id="regStepCounter">STEP <?= (int) $initialStep ?> OF 3</span>
                    <span class="required-legend"><span class="required-mark" aria-hidden="true">*</span> Required field</span>
                </div>
                <nav aria-label="Registration progress">
                    <ol class="reg-stepper">
                        <li class="reg-step-item<?= $initialStep === 1 ? ' is-active' : ($verifiedEmail !== '' ? ' is-completed' : '') ?>" data-reg-ind="1">
                            <button type="button" class="reg-step-btn" data-reg-goto="1" <?= $initialStep === 1 ? 'aria-current="step"' : '' ?>>
                                <span class="reg-step-dot" aria-hidden="true">
                                    <span class="reg-step-num">1</span>
                                    <i data-lucide="check" class="reg-step-check" aria-hidden="true"></i>
                                </span>
                                <span class="reg-step-text">
                                    <span class="reg-step-title">Verify email</span>
                                    <span class="reg-step-sub">OTP code</span>
                                </span>
                            </button>
                        </li>
                        <li class="reg-step-item<?= $initialStep === 2 ? ' is-active' : ($initialStep > 2 ? ' is-completed' : '') ?>" data-reg-ind="2">
                            <button type="button" class="reg-step-btn" data-reg-goto="2" <?= $verifiedEmail === '' ? 'disabled' : '' ?> <?= $initialStep === 2 ? 'aria-current="step"' : '' ?>>
                                <span class="reg-step-dot" aria-hidden="true">
                                    <span class="reg-step-num">2</span>
                                    <i data-lucide="check" class="reg-step-check" aria-hidden="true"></i>
                                </span>
                                <span class="reg-step-text">
                                    <span class="reg-step-title">Personal info</span>
                                    <span class="reg-step-sub">Profile</span>
                                </span>
                            </button>
                        </li>
                        <li class="reg-step-item<?= $initialStep === 3 ? ' is-active' : '' ?>" data-reg-ind="3">
                            <button type="button" class="reg-step-btn" data-reg-goto="3" <?= $initialStep < 3 ? 'disabled' : '' ?> <?= $initialStep === 3 ? 'aria-current="step"' : '' ?>>
                                <span class="reg-step-dot" aria-hidden="true">
                                    <span class="reg-step-num">3</span>
                                    <i data-lucide="check" class="reg-step-check" aria-hidden="true"></i>
                                </span>
                                <span class="reg-step-text">
                                    <span class="reg-step-title">Password</span>
                                    <span class="reg-step-sub">Submit</span>
                                </span>
                            </button>
                        </li>
                    </ol>
                </nav>
                <div class="reg-progress-track" role="progressbar" aria-valuemin="1" aria-valuemax="3" aria-valuenow="<?= (int) $initialStep ?>" aria-label="Registration step progress" id="regProgressBar">
                    <div class="reg-progress-fill" id="regProgressFill" style="width:<?= round(($initialStep / 3) * 100, 1) ?>%;"></div>
                </div>
                <div class="reg-after-note">
                    <i data-lucide="clock" aria-hidden="true"></i>
                    <span>New accounts require IPO Administrator approval before sign-in.</span>
                </div>
            </div>

            <div class="sr-only" aria-live="polite" aria-atomic="true" id="regLiveRegion"></div>

            <form action="register_process.php" method="POST" class="reg-gov-form" id="registerForm" novalidate>
                <input type="hidden" name="csrf_token" value="<?= clean($csrf) ?>">

                <!-- =========================================================
                     STEP 1: EMAIL VERIFICATION (OTP)
                     ========================================================= -->
                <section class="reg-pane" data-reg-step="1" <?= $initialStep !== 1 ? 'hidden' : '' ?> aria-label="Step 1: Email Verification">
                    <div class="reg-pane-head">
                        <h2>Verify your email</h2>
                        <p>We will send a 6-digit verification code to your email.</p>
                    </div>

                    <div class="reg-inline-alert" id="step1Alert" role="alert" hidden></div>

                    <!-- Shown once email is verified -->
                    <div class="reg-verified-banner" id="step1VerifiedBox" <?= $verifiedEmail === '' ? 'hidden' : '' ?>>
                        <div class="reg-verified-left">
                            <span class="reg-verified-icon" aria-hidden="true"><i data-lucide="check"></i></span>
                            <div>
                                <div class="reg-verified-email" id="step1VerifiedEmailText"><?= clean($verifiedEmail) ?></div>
                                <div class="reg-verified-tag">Email verified</div>
                            </div>
                        </div>
                        <button type="button" class="reg-link-btn" data-change-email>Change</button>
                    </div>

                    <!-- Email Entry Area -->
                    <div id="step1EmailInputArea" <?= $verifiedEmail !== '' ? 'hidden' : '' ?>>
                        <div class="auth-field">
                            <label class="auth-field-label" for="email">
                                Email address <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <div class="reg-email-row">
                                <input
                                    class="auth-field-input"
                                    type="email"
                                    id="email"
                                    name="email"
                                    placeholder="name@gmail.com"
                                    value="<?= clean($initialEmail) ?>"
                                    maxlength="150"
                                    inputmode="email"
                                    autocomplete="email"
                                    spellcheck="false"
                                    autocapitalize="none"
                                    aria-describedby="emailHelp emailErr"
                                    required
                                >
                                <button type="button" class="auth-split-submit is-inline-btn" id="sendOtpBtn">
                                    <span class="reg-btn-spinner" aria-hidden="true"></span>
                                    <i data-lucide="mail" class="reg-btn-icon" aria-hidden="true"></i>
                                    <span id="sendOtpBtnText">Send code</span>
                                </button>
                            </div>
                            <div class="reg-field-err" id="emailErr" data-reg-err="email" role="alert"></div>
                            <p class="reg-field-help" id="emailHelp">
                                Used for account approval and application notices. Expires in <?= (int) $otpCfg['expiry_minutes'] ?> minutes.
                            </p>
                        </div>
                    </div>

                    <!-- Dedicated 6-Digit OTP Verification Interface (GOV.UK One Login / USWDS pattern) -->
                    <div class="reg-otp-panel" id="otpVerifyPanel" <?= ($pendingEmail === '' || $verifiedEmail !== '') ? 'hidden' : '' ?>>
                        <div class="reg-otp-target">
                            <span>Code sent to <strong id="otpTargetEmail"><?= clean($pendingEmail) ?></strong></span>
                            <button type="button" class="reg-link-btn" data-change-email>Change email</button>
                        </div>

                        <label class="auth-field-label reg-otp-label" for="otpDigit0">
                            6-digit verification code <span class="required-mark" aria-hidden="true">*</span>
                        </label>
                        <div class="reg-otp-boxes" id="otpBoxes" role="group" aria-label="6-digit verification code">
                            <?php for ($d = 0; $d < 6; $d++): ?>
                                <input
                                    type="text"
                                    id="otpDigit<?= $d ?>"
                                    class="reg-otp-digit"
                                    inputmode="numeric"
                                    pattern="[0-9]*"
                                    maxlength="1"
                                    autocomplete="<?= $d === 0 ? 'one-time-code' : 'off' ?>"
                                    aria-label="Digit <?= $d + 1 ?> of 6"
                                >
                            <?php endfor; ?>
                        </div>
                        <div class="reg-field-err reg-err-center" data-reg-err="otp" role="alert"></div>

                        <div class="reg-otp-timers">
                            <span class="reg-otp-expiry" id="otpExpiryText">
                                <i data-lucide="clock" aria-hidden="true"></i>
                                <span id="otpExpiryCountdown">Expires in <?= sprintf('%02d:00', (int) $otpCfg['expiry_minutes']) ?></span>
                            </span>
                            <button type="button" class="reg-link-btn" id="resendOtpBtn" disabled>
                                Resend code (<span id="resendCountdown"><?= (int) $otpCfg['resend_cooldown_seconds'] ?></span>s)
                            </button>
                        </div>

                        <button type="button" class="auth-split-submit" id="verifyOtpBtn">
                            <span class="reg-btn-spinner" aria-hidden="true"></span>
                            <span>Verify code</span>
                            <i data-lucide="check" class="reg-btn-icon" aria-hidden="true"></i>
                        </button>

                        <p class="reg-otp-help">
                            No email? Check your <strong>spam folder</strong>, or paste all 6 digits above.
                        </p>
                    </div>

                    <div class="reg-actions is-end" id="step1ContinueWrap" <?= $verifiedEmail === '' ? 'hidden aria-hidden="true"' : '' ?>>
                        <button type="button" class="auth-split-submit is-compact-lg" id="step1NextBtn" <?= $verifiedEmail === '' ? 'disabled' : '' ?>>
                            <span>Continue</span>
                            <i data-lucide="arrow-right" aria-hidden="true"></i>
                        </button>
                    </div>
                </section>

                <!-- =========================================================
                     STEP 2: PERSONAL & AFFILIATION INFORMATION
                     ========================================================= -->
                <section class="reg-pane" data-reg-step="2" <?= $initialStep !== 2 ? 'hidden' : '' ?> aria-label="Step 2: Personal Information">
                    <div class="reg-pane-head">
                        <h2>Personal information</h2>
                        <p>Enter your legal name, university office, and username.</p>
                    </div>

                    <div class="reg-inline-alert" id="step2Alert" role="alert" hidden></div>

                    <div class="reg-verified-banner">
                        <div class="reg-verified-left">
                            <span class="reg-verified-icon" aria-hidden="true"><i data-lucide="check"></i></span>
                            <div>
                                <div class="reg-verified-email" id="step2VerifiedEmailText"><?= clean($verifiedEmail) ?></div>
                                <div class="reg-verified-tag">Verified email</div>
                            </div>
                        </div>
                        <button type="button" class="reg-link-btn" data-change-email>Change</button>
                    </div>

                    <div class="auth-section-title">
                        <span>Author / Inventor Name</span>
                        <span class="reg-mono-tag">UPPERCASE</span>
                    </div>

                    <div class="auth-name-grid">
                        <div class="auth-field">
                            <label class="auth-field-label" for="last_name">
                                Family name <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <input
                                class="auth-field-input uppercase-input"
                                type="text"
                                id="last_name"
                                name="last_name"
                                data-uppercase
                                placeholder="e.g. ALVAREZ"
                                value="<?= clean($old['last_name'] ?? '') ?>"
                                required
                                maxlength="100"
                                autocomplete="family-name"
                            >
                            <div class="reg-field-err" data-reg-err="last_name" role="alert"></div>
                        </div>
                        <div class="auth-field">
                            <label class="auth-field-label" for="first_name">
                                First name <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <input
                                class="auth-field-input uppercase-input"
                                type="text"
                                id="first_name"
                                name="first_name"
                                data-uppercase
                                placeholder="e.g. ANGELYN"
                                value="<?= clean($old['first_name'] ?? '') ?>"
                                required
                                maxlength="100"
                                autocomplete="given-name"
                            >
                            <div class="reg-field-err" data-reg-err="first_name" role="alert"></div>
                        </div>
                        <div class="auth-field">
                            <label class="auth-field-label" for="middle_initial">Middle initial</label>
                            <input
                                class="auth-field-input uppercase-input"
                                type="text"
                                id="middle_initial"
                                name="middle_initial"
                                data-uppercase
                                placeholder="e.g. S."
                                value="<?= clean($old['middle_initial'] ?? '') ?>"
                                maxlength="3"
                                autocomplete="additional-name"
                            >
                        </div>
                    </div>

                    <div class="reg-name-preview">
                        <span class="reg-name-preview-lbl">Indexed as:</span>
                        <strong id="nameIndexPreview">FAMILY NAME, FIRST NAME M.I.</strong>
                    </div>

                    <div class="auth-section-title">
                        <span>Affiliation &amp; Username</span>
                    </div>

                    <div class="auth-two-col">
                        <div class="auth-field">
                            <label class="auth-field-label" for="applicant_type">
                                Account role <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <select class="auth-field-input" id="applicant_type" name="applicant_type" required>
                                <option value="Applicant" selected>Applicant</option>
                            </select>
                            <div class="reg-field-err" data-reg-err="applicant_type" role="alert"></div>
                        </div>
                        <div class="auth-field">
                            <label class="auth-field-label" for="contact_number">Contact number</label>
                            <input
                                class="auth-field-input"
                                type="tel"
                                id="contact_number"
                                name="contact_number"
                                placeholder="e.g. 0917-123-4567"
                                value="<?= clean($old['contact_number'] ?? '') ?>"
                                maxlength="30"
                                inputmode="tel"
                                autocomplete="tel"
                            >
                        </div>
                    </div>

                    <div class="auth-two-col">
                        <div class="auth-field">
                            <label class="auth-field-label" for="college_id">
                                College / Office <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <select class="auth-field-input" id="college_id" name="college_id" required>
                                <option value="">— Select college or office —</option>
                                <?php foreach ($colleges as $c): ?>
                                    <option value="<?= (int) $c['college_id'] ?>" <?= ((int) ($old['college_id'] ?? 0) === (int) $c['college_id']) ? 'selected' : '' ?>>
                                        <?= clean($c['college_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="reg-field-err" data-reg-err="college_id" role="alert"></div>
                        </div>
                        <div class="auth-field">
                            <label class="auth-field-label" for="username">
                                Username <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <input
                                class="auth-field-input"
                                type="text"
                                id="username"
                                name="username"
                                placeholder="Minimum 4 characters"
                                value="<?= clean($old['username'] ?? '') ?>"
                                required
                                minlength="4"
                                maxlength="50"
                                autocomplete="username"
                                spellcheck="false"
                                autocapitalize="none"
                            >
                            <div class="reg-field-err" data-reg-err="username" role="alert"></div>
                        </div>
                    </div>

                    <div class="reg-actions">
                        <button type="button" class="reg-btn-back" id="step2BackBtn">
                            <i data-lucide="arrow-left" aria-hidden="true"></i>
                            <span>Back</span>
                        </button>
                        <button type="button" class="auth-split-submit is-compact-lg" id="step2NextBtn">
                            <span class="reg-btn-spinner" aria-hidden="true"></span>
                            <span>Continue</span>
                            <i data-lucide="arrow-right" class="reg-btn-icon" aria-hidden="true"></i>
                        </button>
                    </div>
                </section>

                <!-- =========================================================
                     STEP 3: PASSWORD SETUP & REVIEW
                     ========================================================= -->
                <section class="reg-pane" data-reg-step="3" <?= $initialStep !== 3 ? 'hidden' : '' ?> aria-label="Step 3: Password Setup">
                    <div class="reg-pane-head">
                        <h2>Set password &amp; submit</h2>
                        <p>Create a password and confirm your details below.</p>
                    </div>

                    <div class="reg-inline-alert" id="step3Alert" role="alert" hidden></div>

                    <div class="auth-two-col">
                        <div class="auth-field">
                            <label class="auth-field-label" for="password">
                                Password <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <div class="auth-pw-wrap">
                                <input
                                    class="auth-field-input has-pw-toggle"
                                    type="password"
                                    id="password"
                                    name="password"
                                    placeholder="Minimum 8 characters"
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                    spellcheck="false"
                                    autocapitalize="none"
                                >
                                <button type="button" class="auth-pw-toggle" data-pw-toggle="password" aria-label="Show password" aria-pressed="false">
                                    <span data-pw-eye style="display:inline-flex;align-items:center;"><i data-lucide="eye" aria-hidden="true"></i></span>
                                    <span data-pw-eye-off hidden style="display:inline-flex;align-items:center;"><i data-lucide="eye-off" aria-hidden="true"></i></span>
                                    <span class="auth-pw-toggle-txt" data-pw-txt>Show</span>
                                </button>
                            </div>
                            <div class="reg-field-err" data-reg-err="password" role="alert"></div>
                        </div>
                        <div class="auth-field">
                            <label class="auth-field-label" for="confirm_password">
                                Confirm password <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <div class="auth-pw-wrap">
                                <input
                                    class="auth-field-input has-pw-toggle"
                                    type="password"
                                    id="confirm_password"
                                    name="confirm_password"
                                    placeholder="Re-enter password"
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                    spellcheck="false"
                                    autocapitalize="none"
                                >
                                <button type="button" class="auth-pw-toggle" data-pw-toggle="confirm_password" aria-label="Show confirm password" aria-pressed="false">
                                    <span data-pw-eye style="display:inline-flex;align-items:center;"><i data-lucide="eye" aria-hidden="true"></i></span>
                                    <span data-pw-eye-off hidden style="display:inline-flex;align-items:center;"><i data-lucide="eye-off" aria-hidden="true"></i></span>
                                    <span class="auth-pw-toggle-txt" data-pw-txt>Show</span>
                                </button>
                            </div>
                            <div class="reg-field-err" data-reg-err="confirm_password" role="alert"></div>
                        </div>
                    </div>

                    <!-- Password Strength Bar & Requirements Checklist -->
                    <div class="reg-pw-meter" aria-hidden="true">
                        <div class="reg-pw-seg" data-pw-seg="0"></div>
                        <div class="reg-pw-seg" data-pw-seg="1"></div>
                        <div class="reg-pw-seg" data-pw-seg="2"></div>
                        <div class="reg-pw-seg" data-pw-seg="3"></div>
                    </div>
                    <div class="reg-pw-meta">
                        <span>Password strength</span>
                        <strong id="pwStrengthLabel" aria-live="polite">Enter a password</strong>
                    </div>
                    <ul class="reg-pw-rules" id="pwRulesList" aria-label="Password requirements">
                        <li data-rule="len"><span class="rule-dot" aria-hidden="true"></span>8+ characters</li>
                        <li data-rule="upper"><span class="rule-dot" aria-hidden="true"></span>Uppercase (A&ndash;Z)</li>
                        <li data-rule="lower"><span class="rule-dot" aria-hidden="true"></span>Lowercase (a&ndash;z)</li>
                        <li data-rule="num"><span class="rule-dot" aria-hidden="true"></span>Number (0&ndash;9)</li>
                        <li data-rule="special"><span class="rule-dot" aria-hidden="true"></span>Symbol (optional)</li>
                        <li data-rule="match"><span class="rule-dot" aria-hidden="true"></span>Passwords match</li>
                    </ul>

                    <!-- Check Your Details Summary (GOV.UK pattern) -->
                    <div class="reg-summary-box">
                        <div class="reg-summary-head">
                            <span>Review details</span>
                            <button type="button" class="reg-link-btn" data-reg-goto="2">Edit</button>
                        </div>
                        <dl class="reg-summary-grid">
                            <div>
                                <dt>Email</dt>
                                <dd id="sumEmail" class="reg-mono-val">&mdash;</dd>
                            </div>
                            <div>
                                <dt>Username</dt>
                                <dd id="sumUsername" class="reg-mono-val">&mdash;</dd>
                            </div>
                            <div>
                                <dt>Author name</dt>
                                <dd id="sumName" class="reg-mono-val">&mdash;</dd>
                            </div>
                            <div>
                                <dt>Affiliation</dt>
                                <dd id="sumUnit">&mdash;</dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Admin Approval Gate Notice -->
                    <div class="reg-approval-notice">
                        <i data-lucide="info" aria-hidden="true"></i>
                        <div>
                            <strong>Pending IPO Approval:</strong> You will receive an email once an administrator approves your account for sign-in.
                        </div>
                    </div>

                    <div class="reg-actions">
                        <button type="button" class="reg-btn-back" id="step3BackBtn">
                            <i data-lucide="arrow-left" aria-hidden="true"></i>
                            <span>Back</span>
                        </button>
                        <button type="submit" class="auth-split-submit is-compact-lg" id="completeRegBtn">
                            <span class="reg-btn-spinner" aria-hidden="true"></span>
                            <span>Submit registration</span>
                            <i data-lucide="check" class="reg-btn-icon" aria-hidden="true"></i>
                        </button>
                    </div>
                </section>
            </form>

            <div class="reg-gov-card-foot">
                <span>Already registered?</span>
                <a href="<?= BASE_URL ?>login.php">Sign in</a>
            </div>
        </div>

       
    </main>

    <footer class="reg-gov-footer">
        <div>&copy; <?= date('Y') ?> ZPPSU Intellectual Property Office</div>
        <div class="reg-gov-footer-sub">
            RA 8293 &amp; RA 10173 &middot;
            <a href="mailto:<?= clean($siteEmail) ?>"><?= clean($siteEmail) ?></a>
        </div>
    </footer>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        function renderIcons() {
            if (window.lucide && typeof window.lucide.createIcons === 'function') {
                window.lucide.createIcons({ attrs: { 'stroke-width': 1.5 } });
            }
        }

        // ---- Theme toggle ----
        var themeToggleBtn = document.getElementById('themeToggleBtn');
        var themeWrap = themeToggleBtn ? themeToggleBtn.querySelector('[data-theme-icon-wrap]') : null;
        var themeText = document.getElementById('themeText');
        function updateThemeIcon() {
            var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            if (themeWrap) {
                themeWrap.innerHTML = '<i data-lucide="' + (isDark ? 'sun' : 'moon') + '" aria-hidden="true"></i>';
            }
            if (themeText) themeText.textContent = isDark ? 'Light' : 'Dark';
            if (themeToggleBtn) themeToggleBtn.setAttribute('aria-label', isDark ? 'Switch to light theme' : 'Switch to dark theme');
            renderIcons();
        }
        updateThemeIcon();
        if (themeToggleBtn) {
            themeToggleBtn.addEventListener('click', function () {
                var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
                if (!isDark) {
                    document.documentElement.setAttribute('data-theme', 'dark');
                    localStorage.setItem('theme', 'dark');
                } else {
                    document.documentElement.removeAttribute('data-theme');
                    localStorage.setItem('theme', 'light');
                }
                updateThemeIcon();
            });
        }

        // ---- Multi-step registration controller ----
        var root = document.getElementById('regWizardRoot');
        var form = document.getElementById('registerForm');
        if (!root || !form) return;

        var otpUrl = root.dataset.otpUrl;
        var csrfToken = root.dataset.csrf;
        var verifiedEmail = (root.dataset.verifiedEmail || '').trim().toLowerCase();
        var pendingEmail = (root.dataset.pendingEmail || '').trim().toLowerCase();
        var resendLeft = parseInt(root.dataset.resendRemaining || '0', 10) || 0;
        var expiryLeft = parseInt(root.dataset.expiryRemaining || '0', 10) || 0;
        var currentStep = parseInt(root.dataset.initialStep || '1', 10) || 1;
        var highestUnlocked = verifiedEmail ? Math.max(2, currentStep) : 1;
        var draftKey = 'zppsu_ipo_reg_step2_draft';

        var panes = Array.from(root.querySelectorAll('.reg-pane'));
        var indicators = Array.from(root.querySelectorAll('.reg-step-item'));
        var stepCounterEl = document.getElementById('regStepCounter');
        var progressBar = document.getElementById('regProgressBar');
        var progressFill = document.getElementById('regProgressFill');
        var liveRegion = document.getElementById('regLiveRegion');

        var emailEl = document.getElementById('email');
        var sendOtpBtn = document.getElementById('sendOtpBtn');
        var sendOtpBtnText = document.getElementById('sendOtpBtnText');
        var step1EmailInputArea = document.getElementById('step1EmailInputArea');
        var step1VerifiedBox = document.getElementById('step1VerifiedBox');
        var step1VerifiedEmailText = document.getElementById('step1VerifiedEmailText');
        var step2VerifiedEmailText = document.getElementById('step2VerifiedEmailText');
        var step1ContinueWrap = document.getElementById('step1ContinueWrap');
        var step1NextBtn = document.getElementById('step1NextBtn');
        var otpVerifyPanel = document.getElementById('otpVerifyPanel');
        var otpTargetEmail = document.getElementById('otpTargetEmail');
        var otpInputs = Array.from(document.querySelectorAll('.reg-otp-digit'));
        var verifyOtpBtn = document.getElementById('verifyOtpBtn');
        var resendOtpBtn = document.getElementById('resendOtpBtn');
        var otpExpiryText = document.getElementById('otpExpiryText');
        var otpExpiryCountdown = document.getElementById('otpExpiryCountdown');

        var lastEl = document.getElementById('last_name');
        var firstEl = document.getElementById('first_name');
        var miEl = document.getElementById('middle_initial');
        var prevEl = document.getElementById('nameIndexPreview');
        var typeEl = document.getElementById('applicant_type');
        var contactEl = document.getElementById('contact_number');
        var collegeEl = document.getElementById('college_id');
        var usernameEl = document.getElementById('username');
        var step2BackBtn = document.getElementById('step2BackBtn');
        var step2NextBtn = document.getElementById('step2NextBtn');

        var pwEl = document.getElementById('password');
        var pwConfEl = document.getElementById('confirm_password');
        var pwLabelEl = document.getElementById('pwStrengthLabel');
        var pwSegs = Array.from(document.querySelectorAll('[data-pw-seg]'));
        var step3BackBtn = document.getElementById('step3BackBtn');
        var completeRegBtn = document.getElementById('completeRegBtn');

        var stepNames = { 1: 'Email Verification', 2: 'Personal Information', 3: 'Password Setup' };
        var timerInterval = null;

        function showAlert(id, type, msg) {
            var el = document.getElementById(id);
            if (!el) return;
            if (!msg) { el.hidden = true; el.textContent = ''; return; }
            el.className = 'reg-inline-alert is-' + type;
            el.textContent = msg;
            el.hidden = false;
        }

        function setErr(key, msg, inputEl) {
            var el = root.querySelector('[data-reg-err="' + key + '"]');
            if (el) el.textContent = msg || '';
            if (inputEl) {
                inputEl.classList.toggle('is-invalid', Boolean(msg));
                inputEl.setAttribute('aria-invalid', msg ? 'true' : 'false');
            }
        }

        function setLoading(btn, loading) {
            if (!btn) return;
            btn.disabled = loading;
            btn.classList.toggle('is-loading', loading);
        }

        function formatMMSS(secs) {
            var s = Math.max(0, Math.floor(secs));
            var m = Math.floor(s / 60);
            var r = s % 60;
            return (m < 10 ? '0' : '') + m + ':' + (r < 10 ? '0' : '') + r;
        }

        function startTimers() {
            if (timerInterval) clearInterval(timerInterval);
            function renderTick() {
                if (otpExpiryCountdown) {
                    if (expiryLeft > 0) {
                        otpExpiryCountdown.textContent = 'Expires in ' + formatMMSS(expiryLeft);
                        if (otpExpiryText) otpExpiryText.classList.remove('is-expired');
                    } else {
                        otpExpiryCountdown.textContent = 'Code expired';
                        if (otpExpiryText) otpExpiryText.classList.add('is-expired');
                    }
                }
                if (resendOtpBtn) {
                    if (resendLeft > 0) {
                        resendOtpBtn.disabled = true;
                        resendOtpBtn.textContent = 'Resend code (' + resendLeft + 's)';
                    } else {
                        resendOtpBtn.disabled = false;
                        resendOtpBtn.textContent = 'Resend code';
                    }
                }
            }
            renderTick();
            timerInterval = setInterval(function () {
                if (resendLeft > 0) resendLeft--;
                if (expiryLeft > 0) expiryLeft--;
                renderTick();
                if (resendLeft <= 0 && expiryLeft <= 0) {
                    clearInterval(timerInterval);
                    timerInterval = null;
                }
            }, 1000);
        }

        function postOtp(payload) {
            payload.csrf_token = csrfToken;
            return fetch(otpUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken,
                    'Accept': 'application/json'
                },
                credentials: 'same-origin',
                body: JSON.stringify(payload)
            }).then(function (resp) {
                return resp.json().catch(function () {
                    return { ok: false, message: 'Unexpected server response. Please try again.' };
                });
            });
        }

        function getOtpCode() {
            return otpInputs.map(function (i) { return (i.value || '').replace(/\D/g, ''); }).join('');
        }

        function clearOtpBoxes() {
            otpInputs.forEach(function (i) {
                i.value = '';
                i.classList.remove('is-filled', 'is-error');
            });
        }

        function applyVerifiedState(email) {
            verifiedEmail = email.toLowerCase();
            pendingEmail = '';
            if (timerInterval) { clearInterval(timerInterval); timerInterval = null; }
            if (emailEl) emailEl.value = verifiedEmail;
            if (step1VerifiedEmailText) step1VerifiedEmailText.textContent = verifiedEmail;
            if (step2VerifiedEmailText) step2VerifiedEmailText.textContent = verifiedEmail;
            if (step1EmailInputArea) step1EmailInputArea.hidden = true;
            if (otpVerifyPanel) otpVerifyPanel.hidden = true;
            if (step1VerifiedBox) step1VerifiedBox.hidden = false;
            if (step1ContinueWrap) {
                step1ContinueWrap.hidden = false;
                step1ContinueWrap.removeAttribute('aria-hidden');
            }
            if (step1NextBtn) step1NextBtn.disabled = false;
            if (highestUnlocked < 2) highestUnlocked = 2;
        }

        function applyUnverifiedState() {
            verifiedEmail = '';
            pendingEmail = '';
            resendLeft = 0;
            expiryLeft = 0;
            highestUnlocked = 1;
            if (timerInterval) { clearInterval(timerInterval); timerInterval = null; }
            clearOtpBoxes();
            if (step1VerifiedBox) step1VerifiedBox.hidden = true;
            if (step1ContinueWrap) {
                step1ContinueWrap.hidden = true;
                step1ContinueWrap.setAttribute('aria-hidden', 'true');
            }
            if (step1NextBtn) step1NextBtn.disabled = true;
            if (otpVerifyPanel) otpVerifyPanel.hidden = true;
            if (step1EmailInputArea) step1EmailInputArea.hidden = false;
            if (sendOtpBtnText) sendOtpBtnText.textContent = 'Send code';
        }

        function getFormattedName() {
            var ln = (lastEl.value || '').trim().replace(/\s+/g, ' ').toUpperCase();
            var fn = (firstEl.value || '').trim().replace(/\s+/g, ' ').toUpperCase();
            var miLetters = (miEl.value || '').replace(/[^A-Za-z]/g, '').toUpperCase().slice(0, 2);
            var mi = miLetters ? miLetters + '.' : '';
            if (!ln && !fn) return 'FAMILY NAME, FIRST NAME M.I.';
            return (ln || 'FAMILY NAME') + ', ' + (fn || 'FIRST NAME') + (mi ? ' ' + mi : '');
        }

        function updateNamePreview() {
            if (prevEl) prevEl.textContent = getFormattedName();
        }

        function saveStep2Draft() {
            try {
                sessionStorage.setItem(draftKey, JSON.stringify({
                    last_name: lastEl.value || '',
                    first_name: firstEl.value || '',
                    middle_initial: miEl.value || '',
                    applicant_type: typeEl.value || '',
                    contact_number: contactEl.value || '',
                    college_id: collegeEl.value || '',
                    username: usernameEl.value || ''
                }));
            } catch (_) {}
        }

        function restoreStep2Draft() {
            try {
                var raw = sessionStorage.getItem(draftKey);
                if (!raw) return;
                var d = JSON.parse(raw);
                if (!d) return;
                if (!lastEl.value && d.last_name) lastEl.value = d.last_name;
                if (!firstEl.value && d.first_name) firstEl.value = d.first_name;
                if (!miEl.value && d.middle_initial) miEl.value = d.middle_initial;
                if (!contactEl.value && d.contact_number) contactEl.value = d.contact_number;
                if (!collegeEl.value && d.college_id) collegeEl.value = d.college_id;
                if (!usernameEl.value && d.username) usernameEl.value = d.username;
                if (d.applicant_type && Array.from(typeEl.options).some(function (o) { return o.value === d.applicant_type; })) {
                    typeEl.value = d.applicant_type;
                }
            } catch (_) {}
        }

        function populateSummary() {
            var se = document.getElementById('sumEmail');
            var su = document.getElementById('sumUsername');
            var sn = document.getElementById('sumName');
            var so = document.getElementById('sumUnit');
            if (se) se.textContent = verifiedEmail || '—';
            if (su) su.textContent = (usernameEl.value || '').trim() || '—';
            if (sn) sn.textContent = getFormattedName();
            if (so) {
                var colTxt = collegeEl.options[collegeEl.selectedIndex] ? collegeEl.options[collegeEl.selectedIndex].text.trim() : '';
                so.textContent = (typeEl.value || '') + (collegeEl.value ? ' · ' + colTxt : '');
            }
        }

        function goToStep(step, announce) {
            if (step > 1 && !verifiedEmail) {
                step = 1;
                showAlert('step1Alert', 'error', 'Please verify your email address before proceeding.');
            }
            currentStep = Math.max(1, Math.min(3, step));
            if (currentStep > highestUnlocked) highestUnlocked = currentStep;
            if (currentStep === 3) populateSummary();

            panes.forEach(function (p) {
                p.hidden = parseInt(p.dataset.regStep, 10) !== currentStep;
            });

            indicators.forEach(function (li) {
                var idx = parseInt(li.dataset.regInd, 10);
                var btn = li.querySelector('.reg-step-btn');
                var isCurr = idx === currentStep;
                var isDone = (idx === 1 && Boolean(verifiedEmail) && !isCurr)
                    || (idx === 2 && currentStep === 3);
                li.classList.toggle('is-active', isCurr);
                li.classList.toggle('is-completed', isDone);
                if (btn) {
                    if (isCurr) btn.setAttribute('aria-current', 'step');
                    else btn.removeAttribute('aria-current');
                    btn.disabled = idx > highestUnlocked;
                }
            });

            if (stepCounterEl) stepCounterEl.textContent = 'STEP ' + currentStep + ' OF 3';
            var pct = currentStep === 1 ? 33.3 : (currentStep === 2 ? 66.7 : 100);
            if (progressFill) progressFill.style.width = pct + '%';
            if (progressBar) progressBar.setAttribute('aria-valuenow', String(currentStep));
            document.title = 'Step ' + currentStep + ' of 3: ' + stepNames[currentStep] + ' — ZPPSU-IPO';
            if (announce && liveRegion) {
                liveRegion.textContent = 'Step ' + currentStep + ' of 3: ' + stepNames[currentStep];
            }
            renderIcons();
        }

        // ---- Step 1: Send / Resend OTP ----
        function handleSendOtp(isResend) {
            var targetEmail = (isResend && pendingEmail ? pendingEmail : (emailEl.value || '')).trim().toLowerCase();
            setErr('email', '', emailEl);
            setErr('otp', '', null);
            showAlert('step1Alert', '', '');

            if (!targetEmail || !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(targetEmail)) {
                setErr('email', 'Please enter a valid email address.', emailEl);
                emailEl.focus();
                return;
            }

            setLoading(sendOtpBtn, true);
            if (resendOtpBtn) resendOtpBtn.disabled = true;

            postOtp({ action: 'send_otp', email: targetEmail }).then(function (data) {
                setLoading(sendOtpBtn, false);
                if (data.already_verified) {
                    applyVerifiedState(data.email || targetEmail);
                    showAlert('step1Alert', 'success', 'Email already verified. Click Continue to proceed.');
                    if (step1NextBtn) step1NextBtn.focus();
                    return;
                }
                if (!data.ok) {
                    showAlert('step1Alert', 'error', data.message || 'Unable to send verification code.');
                    if (data.retry_after && data.retry_after > 0) {
                        resendLeft = data.retry_after;
                        startTimers();
                    } else if (resendOtpBtn && pendingEmail) {
                        resendOtpBtn.disabled = false;
                    }
                    return;
                }

                pendingEmail = data.email || targetEmail;
                emailEl.value = pendingEmail;
                if (otpTargetEmail) otpTargetEmail.textContent = pendingEmail;
                if (otpVerifyPanel) otpVerifyPanel.hidden = false;
                if (sendOtpBtnText) sendOtpBtnText.textContent = 'Sent';
                clearOtpBoxes();
                resendLeft = parseInt(data.retry_after || root.dataset.cooldownSecs || '60', 10);
                expiryLeft = parseInt(data.expires_in || '600', 10);
                startTimers();
                showAlert('step1Alert', 'success', data.message || 'Verification code sent.');
                if (otpInputs[0]) otpInputs[0].focus();
            }).catch(function () {
                setLoading(sendOtpBtn, false);
                showAlert('step1Alert', 'error', 'Network error while sending code. Please try again.');
                if (resendOtpBtn && resendLeft <= 0) resendOtpBtn.disabled = false;
            });
        }

        if (sendOtpBtn) sendOtpBtn.addEventListener('click', function () { handleSendOtp(false); });
        if (resendOtpBtn) resendOtpBtn.addEventListener('click', function () { handleSendOtp(true); });
        if (emailEl) {
            emailEl.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); handleSendOtp(false); }
            });
            emailEl.addEventListener('input', function () {
                setErr('email', '', emailEl);
                if (pendingEmail && emailEl.value.trim().toLowerCase() !== pendingEmail) {
                    if (sendOtpBtnText) sendOtpBtnText.textContent = 'Send code';
                }
            });
        }

        // ---- 6-Digit OTP box keyboard UX ----
        otpInputs.forEach(function (box, idx) {
            box.addEventListener('input', function () {
                var val = (box.value || '').replace(/\D/g, '');
                setErr('otp', '', null);
                otpInputs.forEach(function (b) { b.classList.remove('is-error'); });
                if (val.length > 1) {
                    val.slice(0, 6).split('').forEach(function (ch, j) {
                        if (otpInputs[j]) {
                            otpInputs[j].value = ch;
                            otpInputs[j].classList.add('is-filled');
                        }
                    });
                    var focusAt = Math.min(5, val.length);
                    otpInputs[focusAt].focus();
                    return;
                }
                box.value = val;
                box.classList.toggle('is-filled', val !== '');
                if (val && idx < 5) otpInputs[idx + 1].focus();
            });
            box.addEventListener('keydown', function (e) {
                if (e.key === 'Backspace' && !box.value && idx > 0) {
                    otpInputs[idx - 1].value = '';
                    otpInputs[idx - 1].classList.remove('is-filled');
                    otpInputs[idx - 1].focus();
                } else if (e.key === 'ArrowLeft' && idx > 0) {
                    otpInputs[idx - 1].focus();
                } else if (e.key === 'ArrowRight' && idx < 5) {
                    otpInputs[idx + 1].focus();
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    handleVerifyOtp();
                }
            });
            box.addEventListener('paste', function (e) {
                var clip = (e.clipboardData || window.clipboardData).getData('text') || '';
                var digits = clip.replace(/\D/g, '').slice(0, 6);
                if (!digits) return;
                e.preventDefault();
                digits.split('').forEach(function (ch, j) {
                    if (otpInputs[j]) {
                        otpInputs[j].value = ch;
                        otpInputs[j].classList.add('is-filled');
                        otpInputs[j].classList.remove('is-error');
                    }
                });
                otpInputs[Math.min(5, digits.length - 1)].focus();
                setErr('otp', '', null);
            });
        });

        function handleVerifyOtp() {
            var code = getOtpCode();
            var target = (pendingEmail || emailEl.value || '').trim().toLowerCase();
            setErr('otp', '', null);
            showAlert('step1Alert', '', '');

            if (code.length !== 6) {
                setErr('otp', 'Please enter all 6 digits from your verification email.', null);
                otpInputs.forEach(function (b) { if (!b.value) b.classList.add('is-error'); });
                var firstEmpty = otpInputs.find(function (b) { return !b.value; }) || otpInputs[0];
                if (firstEmpty) firstEmpty.focus();
                return;
            }

            setLoading(verifyOtpBtn, true);
            postOtp({ action: 'verify_otp', email: target, code: code }).then(function (data) {
                setLoading(verifyOtpBtn, false);
                if (!data.ok) {
                    setErr('otp', data.message || 'Invalid verification code.', null);
                    otpInputs.forEach(function (b) { b.classList.add('is-error'); });
                    if (data.code === 'expired' || data.code === 'max_attempts') {
                        clearOtpBoxes();
                    }
                    if (otpInputs[0]) otpInputs[0].focus();
                    return;
                }
                applyVerifiedState(data.email || target);
                showAlert('step1Alert', 'success', 'Email verified. Click Continue to complete your profile.');
                if (liveRegion) liveRegion.textContent = 'Email verified. Continue button is now available.';
                renderIcons();
                if (step1NextBtn) step1NextBtn.focus();
            }).catch(function () {
                setLoading(verifyOtpBtn, false);
                showAlert('step1Alert', 'error', 'Network error while verifying code. Please try again.');
            });
        }
        if (verifyOtpBtn) verifyOtpBtn.addEventListener('click', handleVerifyOtp);
        if (step1NextBtn) {
            step1NextBtn.addEventListener('click', function () {
                if (!verifiedEmail) {
                    showAlert('step1Alert', 'error', 'Please verify your email address before continuing.');
                    if (emailEl) emailEl.focus();
                    return;
                }
                goToStep(2, true);
                if (lastEl) lastEl.focus();
            });
        }

        root.querySelectorAll('[data-change-email]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                postOtp({ action: 'change_email' }).finally(function () {
                    applyUnverifiedState();
                    showAlert('step1Alert', 'info', 'Enter your preferred email address and request a new verification code.');
                    goToStep(1, true);
                    if (emailEl) { emailEl.focus(); emailEl.select(); }
                });
            });
        });

        // ---- Step 2: UPPERCASE indexing & validation ----
        [lastEl, firstEl, miEl].forEach(function (el) {
            if (!el) return;
            el.addEventListener('input', function () {
                var pos = el.selectionStart;
                el.value = el.value.toUpperCase();
                if (pos !== null) { try { el.setSelectionRange(pos, pos); } catch (_) {} }
                updateNamePreview();
                setErr(el.id, '', el);
                saveStep2Draft();
            });
            el.addEventListener('blur', function () {
                if (el === miEl) {
                    var letters = el.value.replace(/[^A-Za-z]/g, '').toUpperCase().slice(0, 2);
                    el.value = letters ? letters + '.' : '';
                } else {
                    el.value = el.value.trim().replace(/\s+/g, ' ').toUpperCase();
                }
                updateNamePreview();
                saveStep2Draft();
            });
        });
        [typeEl, contactEl, collegeEl, usernameEl].forEach(function (el) {
            if (!el) return;
            el.addEventListener('input', function () { setErr(el.id, '', el); saveStep2Draft(); });
            el.addEventListener('change', function () { setErr(el.id, '', el); saveStep2Draft(); });
        });

        function validateStep2Sync() {
            showAlert('step2Alert', '', '');
            var firstBad = null;
            function fail(key, msg, el) {
                setErr(key, msg, el);
                if (!firstBad) firstBad = el;
            }
            ['last_name', 'first_name', 'applicant_type', 'college_id', 'username'].forEach(function (k) {
                setErr(k, '', document.getElementById(k));
            });
            if (!lastEl.value.trim()) fail('last_name', 'Family name is required.', lastEl);
            if (!firstEl.value.trim()) fail('first_name', 'First name is required.', firstEl);
            if (!typeEl.value) fail('applicant_type', 'Please select your affiliation.', typeEl);
            if (!collegeEl.value) fail('college_id', 'Please select your college or university office.', collegeEl);
            var u = (usernameEl.value || '').trim();
            if (u.length < 4) fail('username', 'Username must be at least 4 characters.', usernameEl);
            else if (!/^[A-Za-z0-9._@-]+$/.test(u)) fail('username', 'Use letters, numbers, dots, underscores, @, or hyphens only.', usernameEl);

            if (firstBad) {
                firstBad.focus();
                showAlert('step2Alert', 'error', 'Please complete the highlighted fields before continuing.');
                return false;
            }
            return true;
        }

        if (step2BackBtn) step2BackBtn.addEventListener('click', function () { goToStep(1, true); });
        if (step2NextBtn) {
            step2NextBtn.addEventListener('click', function () {
                if (!validateStep2Sync()) return;
                saveStep2Draft();
                setLoading(step2NextBtn, true);
                postOtp({ action: 'check_username', username: usernameEl.value.trim() }).then(function (data) {
                    setLoading(step2NextBtn, false);
                    if (!data.ok && data.available === false) {
                        setErr('username', data.message || 'Username is already taken.', usernameEl);
                        usernameEl.focus();
                        return;
                    }
                    highestUnlocked = 3;
                    goToStep(3, true);
                    if (pwEl) pwEl.focus();
                }).catch(function () {
                    setLoading(step2NextBtn, false);
                    highestUnlocked = 3;
                    goToStep(3, true);
                });
            });
        }

        // ---- Step 3: USWDS Show/Hide password toggles & strength rules ----
        root.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = document.getElementById(btn.dataset.pwToggle);
                if (!target) return;
                var reveal = target.type === 'password';
                target.type = reveal ? 'text' : 'password';
                btn.setAttribute('aria-pressed', reveal ? 'true' : 'false');
                btn.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
                var eye = btn.querySelector('[data-pw-eye]');
                var eyeOff = btn.querySelector('[data-pw-eye-off]');
                var txt = btn.querySelector('[data-pw-txt]');
                if (eye) eye.hidden = reveal;
                if (eyeOff) eyeOff.hidden = !reveal;
                if (txt) txt.textContent = reveal ? 'Hide' : 'Show';
            });
        });

        function evalPassword() {
            var p = pwEl.value || '';
            var c = pwConfEl.value || '';
            var checks = {
                len: p.length >= 8,
                upper: /[A-Z]/.test(p),
                lower: /[a-z]/.test(p),
                num: /\d/.test(p),
                special: /[^A-Za-z0-9]/.test(p),
                match: p.length > 0 && p === c
            };
            Object.keys(checks).forEach(function (key) {
                var li = root.querySelector('#pwRulesList [data-rule="' + key + '"]');
                if (!li) return;
                li.classList.toggle('is-met', checks[key]);
                var dot = li.querySelector('.rule-dot');
                if (dot) dot.textContent = checks[key] ? '✓' : '';
            });
            var score = 0;
            if (checks.len) score++;
            if (checks.upper && checks.lower) score++;
            if (checks.num) score++;
            if (checks.special) score++;
            var colors = ['#8A261D', '#B84718', '#3F7D5C', '#105430'];
            var labels = ['Weak', 'Fair', 'Good', 'Strong'];
            pwSegs.forEach(function (seg, i) {
                seg.style.backgroundColor = (p.length > 0 && i < score) ? colors[score - 1] : '';
            });
            if (pwLabelEl) pwLabelEl.textContent = p.length ? labels[Math.max(0, score - 1)] : 'Enter a password';
            return checks;
        }
        if (pwEl) pwEl.addEventListener('input', function () { setErr('password', '', pwEl); evalPassword(); });
        if (pwConfEl) pwConfEl.addEventListener('input', function () { setErr('confirm_password', '', pwConfEl); evalPassword(); });
        if (step3BackBtn) step3BackBtn.addEventListener('click', function () { goToStep(2, true); });

        // Stepper header jumps
        root.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-reg-goto]');
            if (!btn || btn.disabled) return;
            var target = parseInt(btn.dataset.regGoto, 10);
            if (target === 3 && currentStep === 2 && !validateStep2Sync()) return;
            if (target >= 1 && target <= 3) goToStep(target, true);
        });

        // Final submit guard
        form.addEventListener('submit', function (e) {
            if (!verifiedEmail) {
                e.preventDefault();
                goToStep(1, true);
                showAlert('step1Alert', 'error', 'You must verify your email address before completing registration.');
                return;
            }
            if (currentStep === 2) {
                e.preventDefault();
                if (step2NextBtn) step2NextBtn.click();
                return;
            }
            if (!validateStep2Sync()) {
                e.preventDefault();
                goToStep(2, true);
                return;
            }
            var checks = evalPassword();
            setErr('password', '', pwEl);
            setErr('confirm_password', '', pwConfEl);
            showAlert('step3Alert', '', '');

            if (!checks.len || !checks.upper || !checks.lower || !checks.num) {
                e.preventDefault();
                setErr('password', 'Password must be at least 8 characters and include uppercase, lowercase, and a number.', pwEl);
                pwEl.focus();
                showAlert('step3Alert', 'error', 'Please satisfy all required password criteria.');
                return;
            }
            if (!checks.match) {
                e.preventDefault();
                setErr('confirm_password', 'Passwords do not match.', pwConfEl);
                pwConfEl.focus();
                showAlert('step3Alert', 'error', 'Both password fields must match.');
                return;
            }

            if (emailEl) emailEl.value = verifiedEmail;
            try { sessionStorage.removeItem(draftKey); } catch (_) {}
            setLoading(completeRegBtn, true);
        });

        // Initial hydration — enforce Continue hidden/disabled until OTP verified
        if (verifiedEmail) {
            applyVerifiedState(verifiedEmail);
        } else {
            if (step1ContinueWrap) {
                step1ContinueWrap.hidden = true;
                step1ContinueWrap.setAttribute('aria-hidden', 'true');
            }
            if (step1NextBtn) step1NextBtn.disabled = true;
        }
        restoreStep2Draft();
        updateNamePreview();
        evalPassword();
        if (pendingEmail && !verifiedEmail && expiryLeft > 0) {
            startTimers();
        }
        goToStep(currentStep, false);
    });
    </script>
    <script>
        window.ZPPSU_PWA = <?= json_encode([
            'baseUrl'         => BASE_URL,
            'swUrl'           => BASE_URL . 'sw.js',
            'iconUrl'         => BASE_URL . 'assets/images/icons/icon-192.png',
            'isAuthenticated' => false,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    </script>
    <script src="<?= BASE_URL ?>assets/js/pwa.js?v=<?= @filemtime(__DIR__ . '/assets/js/pwa.js') ?: time() ?>" defer></script>
</body>
</html>
