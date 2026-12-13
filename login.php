<?php
/**
 * login.php
 * -----------------------------------------------------------------
 * ZPPSU-IPO Institutional Sign-In Portal (Side-by-Side Split Layout)
 *  - Left pane: Distraction-free single-column authentication panel
 *    aligned with USWDS / Login.gov accessibility & UX standards
 *  - Right pane: Full-height ZPPSU ICT Building architectural photo
 *  - Supports all 3 canonical roles: Applicant, Technical Evaluator,
 *    and Staff / Administrator (preserves v3.8 verification warning)
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    $homeDest = role_home($_SESSION['role_name'] ?? '');
    if ($homeDest !== 'login.php') {
        redirect($homeDest);
    }
    force_session_reset();
}

$flash = get_flash();

$siteEmail = 'ipo@zppsu.edu.ph';
$sRes = @mysqli_query($conn, "SELECT setting_value FROM system_settings WHERE setting_key = 'site_email' LIMIT 1");
if ($sRes && ($sr = mysqli_fetch_assoc($sRes)) && !empty($sr['setting_value'])) {
    $siteEmail = trim((string) $sr['setting_value']);
}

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
    <meta name="description" content="Sign in to the Zamboanga Peninsula Polytechnic State University Intellectual Property Office (ZPPSU-IPO) official online registry portal.">
    <title>Sign In — ZPPSU Intellectual Property Office</title>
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
    <link rel="preload" as="image" href="<?= BASE_URL ?>assets/images/landing_page.jpg" fetchpriority="high">

    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= $styleVer ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/theme.css?v=<?= $themeVer ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/auth.css?v=<?= $authVer ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/dark_theme.css?v=<?= $darkVer ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pwa.css?v=<?= $pwaVer ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ipophl_theme.css?v=<?= @filemtime(__DIR__ . '/assets/css/ipophl_theme.css') ?: time() ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/institutional_forms.css?v=<?= @filemtime(__DIR__ . '/assets/css/institutional_forms.css') ?: time() ?>">
    <script src="<?= BASE_URL ?>assets/vendor/lucide.min.js?v=<?= @filemtime(__DIR__ . '/assets/vendor/lucide.min.js') ?: '1' ?>" defer></script>
</head>
<body class="auth-split-body">
    <a class="auth-skip-link" href="#loginMain">Skip to sign in form</a>

    <div class="auth-split-shell">
        <!-- ============================================================
             LEFT PANE — CLEAN GOVERNMENT / UNIVERSITY SIGN-IN PANEL
             ============================================================ -->
        <div class="auth-split-left">
            <header class="auth-split-top">
                <a href="<?= BASE_URL ?>index.php" class="auth-split-back">
                    <i data-lucide="arrow-left" aria-hidden="true"></i>
                    <span>Back to Website</span>
                </a>
                <button type="button" class="auth-split-theme" id="themeToggleBtn" aria-label="Toggle color theme">
                    <span data-theme-icon-wrap style="display:inline-flex;align-items:center;"><i data-lucide="moon" aria-hidden="true"></i></span>
                    <span id="themeText">Dark</span>
                </button>
            </header>

            <main class="auth-split-main" id="loginMain" tabindex="-1">
                <!-- Institutional Identity Lockup -->
                <div class="auth-split-brand">
                    <img
                        src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png"
                        alt="ZPPSU Intellectual Property Office Official Seal"
                        width="46"
                        height="46"
                        class="auth-split-seal"
                        decoding="async"
                    >
                    <div class="auth-split-brand-copy">
                        <span class="auth-split-wordmark-wrap">
                            <img
                                src="<?= BASE_URL ?>assets/images/zppsu_wordmark.png"
                                alt="Zamboanga Peninsula Polytechnic State University"
                                width="146"
                                height="41"
                                class="auth-split-wordmark"
                                decoding="async"
                            >
                        </span>
                        <span class="auth-split-office">Intellectual Property Office</span>
                    </div>
                </div>

                <div class="auth-split-heading">
                    <h1>Sign in to your account</h1>
                    <p>Access the official ZPPSU-IPO filing, technical review, and registry portal.</p>
                </div>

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

                <form action="login_process.php" method="POST" class="auth-split-form" id="loginForm" novalidate>
                    <?php csrf_field(); ?>

                    <div class="auth-field">
                        <label class="auth-field-label" for="username">
                            Username or email address <span class="required-mark" aria-hidden="true">*</span>
                        </label>
                        <input
                            class="auth-field-input"
                            type="text"
                            id="username"
                            name="username"
                            placeholder="username or name@zppsu.edu.ph"
                            required
                            autofocus
                            autocomplete="username"
                            spellcheck="false"
                            autocapitalize="none"
                            aria-describedby="usernameErr"
                        >
                        <div class="auth-field-err" id="usernameErr" role="alert" aria-live="polite"></div>
                    </div>

                    <div class="auth-field">
                        <div class="auth-field-row">
                            <label class="auth-field-label" for="password">
                                Password <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <button type="button" class="auth-inline-link" id="openHelpBtn" aria-haspopup="dialog" aria-controls="helpModal">
                                Forgot password?
                            </button>
                        </div>
                        <div class="auth-pw-wrap">
                            <input
                                class="auth-field-input has-pw-toggle"
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Enter your password"
                                required
                                autocomplete="current-password"
                                spellcheck="false"
                                autocapitalize="none"
                                aria-describedby="passwordErr"
                            >
                            <button
                                type="button"
                                class="auth-pw-toggle"
                                id="togglePasswordBtn"
                                aria-label="Show password"
                                aria-pressed="false"
                            >
                                <span data-pw-eye style="display:inline-flex;align-items:center;"><i data-lucide="eye" aria-hidden="true"></i></span>
                                <span data-pw-eye-off hidden style="display:inline-flex;align-items:center;"><i data-lucide="eye-off" aria-hidden="true"></i></span>
                                <span class="auth-pw-toggle-txt" id="togglePasswordText">Show</span>
                            </button>
                        </div>
                        <div class="auth-field-err" id="passwordErr" role="alert" aria-live="polite"></div>
                    </div>

                    <button type="submit" class="auth-split-submit" id="loginSubmitBtn">
                        <span id="loginSubmitLabel">Sign in</span>
                        <i data-lucide="arrow-right" aria-hidden="true"></i>
                    </button>
                </form>

                <!-- Distinct Account Registration Block (Login.gov / GOV.UK pattern) -->
                <div class="auth-register-block">
                    <div class="auth-register-label">New applicant or inventor?</div>
                    <a href="<?= BASE_URL ?>register.php" class="auth-split-secondary">
                        Create an applicant account
                    </a>
                    <p class="auth-register-hint">
                        New registrations require email OTP verification and ZPPSU-IPO Administrator approval before signing in.
                    </p>
                </div>
            </main>

            <footer class="auth-split-foot">
                <span>&copy; <?= date('Y') ?> ZPPSU-IPO</span>
                <span aria-hidden="true">&middot;</span>
                <a href="mailto:<?= clean($siteEmail) ?>"><?= clean($siteEmail) ?></a>
                <span aria-hidden="true">&middot;</span>
                <span>RA 8293 &amp; RA 10173</span>
            </footer>
        </div>

        <!-- ============================================================
             RIGHT PANE — FULL-HEIGHT ZPPSU-IPO INSTITUTIONAL PHOTOGRAPH
             ============================================================ -->
        <aside class="auth-split-right" aria-label="ZPPSU Intellectual Property Office">
            <img
                src="<?= BASE_URL ?>assets/images/landing_page.jpg"
                alt=""
                aria-hidden="true"
                width="2048"
                height="1536"
                style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;filter:blur(24px) brightness(0.42) saturate(0.9);transform:scale(1.12);pointer-events:none;z-index:0;"
                loading="eager"
                decoding="async"
            >
            <img
                src="<?= BASE_URL ?>assets/images/landing_page.jpg"
                alt="ZPPSU Intellectual Property Office Seminar-Writeshop on the Application and Protection of Intellectual Property Rights"
                width="2048"
                height="1536"
                class="auth-split-photo"
                style="position:relative;z-index:1;object-fit:contain;object-position:center 46%;"
                fetchpriority="high"
                loading="eager"
                decoding="async"
            >
            <div class="auth-split-photo-scrim" aria-hidden="true" style="z-index:2;"></div>
            <div class="auth-split-caption" style="z-index:3;">
                <div>
                    <div class="auth-cap-rep">Republic of the Philippines</div>
                    <div class="auth-cap-title">Zamboanga Peninsula Polytechnic State University</div>
                    <div class="auth-cap-sub">Intellectual Property Office &middot; R.T. Lim Blvd., Baliwasan, Zamboanga City</div>
                </div>
                <span class="auth-cap-code">RA 8293</span>
            </div>
        </aside>
    </div>

    <!-- Accessible Account Recovery Dialog -->
    <div
        id="helpModal"
        class="auth-dialog-backdrop"
        role="dialog"
        aria-modal="true"
        aria-hidden="true"
        aria-labelledby="helpModalTitle"
        aria-describedby="helpModalDesc"
        hidden
    >
        <div class="auth-dialog-box" role="document">
            <div class="auth-dialog-head">
                <div>
                    <h2 id="helpModalTitle">Account recovery assistance</h2>
                    <p id="helpModalDesc">ZPPSU-IPO institutional credential policy</p>
                </div>
                <button type="button" class="auth-dialog-close" id="closeHelpX" aria-label="Close dialog">
                    <i data-lucide="x" aria-hidden="true"></i>
                </button>
            </div>
            <div class="auth-dialog-body">
                <p>
                    Accounts for <strong>Applicants</strong>, <strong>Technical Evaluators</strong>, and
                    <strong>Staff / Administrators</strong> are managed directly by the ZPPSU Intellectual Property Office.
                </p>
                <p>
                    If you forgot your password, need verification assistance, or require an account unlock,
                    please contact the <strong>IPO Administrator</strong> during office hours
                    (Mon &ndash; Fri, 8:00 AM &ndash; 5:00 PM) or email
                    <a href="mailto:<?= clean($siteEmail) ?>"><?= clean($siteEmail) ?></a>
                    with your university ID and registered name.
                </p>
            </div>
            <div class="auth-dialog-foot">
                <button type="button" class="auth-split-submit is-compact" id="closeHelpBtn">Understood</button>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            function renderIcons() {
                if (window.lucide && typeof window.lucide.createIcons === 'function') {
                    window.lucide.createIcons({ attrs: { 'stroke-width': 1.5 } });
                }
            }

            // 1. Theme toggle
            var themeBtn = document.getElementById('themeToggleBtn');
            var themeWrap = themeBtn ? themeBtn.querySelector('[data-theme-icon-wrap]') : null;
            var themeText = document.getElementById('themeText');

            function syncThemeUi() {
                var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
                if (themeWrap) {
                    themeWrap.innerHTML = '<i data-lucide="' + (isDark ? 'sun' : 'moon') + '" aria-hidden="true"></i>';
                }
                if (themeText) themeText.textContent = isDark ? 'Light' : 'Dark';
                if (themeBtn) themeBtn.setAttribute('aria-label', isDark ? 'Switch to light theme' : 'Switch to dark theme');
                renderIcons();
            }
            syncThemeUi();

            if (themeBtn) {
                themeBtn.addEventListener('click', function () {
                    var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
                    if (isDark) {
                        document.documentElement.removeAttribute('data-theme');
                        localStorage.setItem('theme', 'light');
                    } else {
                        document.documentElement.setAttribute('data-theme', 'dark');
                        localStorage.setItem('theme', 'dark');
                    }
                    syncThemeUi();
                });
            }

            // 2. Password show/hide toggle (USWDS clear unmasking)
            var pwInput = document.getElementById('password');
            var pwBtn = document.getElementById('togglePasswordBtn');
            var pwEye = pwBtn ? pwBtn.querySelector('[data-pw-eye]') : null;
            var pwEyeOff = pwBtn ? pwBtn.querySelector('[data-pw-eye-off]') : null;
            var pwTxt = document.getElementById('togglePasswordText');

            if (pwBtn && pwInput) {
                pwBtn.addEventListener('click', function () {
                    var reveal = pwInput.type === 'password';
                    pwInput.type = reveal ? 'text' : 'password';
                    pwBtn.setAttribute('aria-pressed', reveal ? 'true' : 'false');
                    pwBtn.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
                    if (pwEye) pwEye.hidden = reveal;
                    if (pwEyeOff) pwEyeOff.hidden = !reveal;
                    if (pwTxt) pwTxt.textContent = reveal ? 'Hide' : 'Show';
                });
            }

            // 3. Inline validation + loading label on submit
            var form = document.getElementById('loginForm');
            var userInput = document.getElementById('username');
            var userErr = document.getElementById('usernameErr');
            var pwErr = document.getElementById('passwordErr');
            var submitBtn = document.getElementById('loginSubmitBtn');
            var submitLbl = document.getElementById('loginSubmitLabel');

            function setFieldError(input, errEl, msg) {
                if (!input || !errEl) return;
                errEl.textContent = msg;
                input.setAttribute('aria-invalid', msg ? 'true' : 'false');
                input.classList.toggle('is-invalid', Boolean(msg));
            }

            if (userInput) {
                userInput.addEventListener('blur', function () {
                    setFieldError(userInput, userErr, userInput.value.trim() === '' ? 'Enter your username or email address.' : '');
                });
            }
            if (pwInput) {
                pwInput.addEventListener('blur', function () {
                    setFieldError(pwInput, pwErr, pwInput.value === '' ? 'Enter your account password.' : '');
                });
            }
            if (form) {
                form.addEventListener('submit', function (e) {
                    var uEmpty = !userInput || userInput.value.trim() === '';
                    var pEmpty = !pwInput || pwInput.value === '';
                    setFieldError(userInput, userErr, uEmpty ? 'Enter your username or email address.' : '');
                    setFieldError(pwInput, pwErr, pEmpty ? 'Enter your account password.' : '');
                    if (uEmpty || pEmpty) {
                        e.preventDefault();
                        (uEmpty ? userInput : pwInput).focus();
                        return;
                    }
                    if (submitBtn && submitLbl) {
                        submitBtn.disabled = true;
                        submitLbl.textContent = 'Signing in…';
                    }
                });
            }

            // 4. Accessible Account Recovery Dialog
            var modal = document.getElementById('helpModal');
            var openBtn = document.getElementById('openHelpBtn');
            var closeBtn = document.getElementById('closeHelpBtn');
            var closeX = document.getElementById('closeHelpX');

            function openModal() {
                if (!modal) return;
                modal.hidden = false;
                modal.setAttribute('aria-hidden', 'false');
                if (closeBtn) closeBtn.focus();
            }
            function closeModal() {
                if (!modal || modal.hidden) return;
                modal.hidden = true;
                modal.setAttribute('aria-hidden', 'true');
                if (openBtn) openBtn.focus();
            }

            if (openBtn) openBtn.addEventListener('click', openModal);
            if (closeBtn) closeBtn.addEventListener('click', closeModal);
            if (closeX) closeX.addEventListener('click', closeModal);
            if (modal) {
                modal.addEventListener('click', function (e) {
                    if (e.target === modal) closeModal();
                });
            }
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && modal && !modal.hidden) closeModal();
            });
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
