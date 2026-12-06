<?php
/**
 * includes/avatar_onboarding_modal.php
 * -----------------------------------------------------------------
 * Minimal, one-time first-login Profile Picture Onboarding Modal (v5.1).
 * Pattern adapted from Linear / Google / Notion / uxpatterns.dev:
 *   - Calm centered card (max-width 420px), zero decorative slop
 *   - Single clickable & drag-and-drop circular avatar zone
 *   - Progressive preview: button morphs "Upload Photo" -> "Save & Continue"
 *   - Prominent accessible "Skip for now" text button (never re-prompts)
 *   - Dismissing (× / Esc) persists skip so new users aren't nagged
 * -----------------------------------------------------------------
 */
$__obInitials = person_initials($_SESSION['first_name'] ?? '', $_SESSION['last_name'] ?? '');
$__obFirst    = trim((string) ($_SESSION['first_name'] ?? ''));
$__obRole     = normalize_role_name($_SESSION['role_name'] ?? '');
$__obBodyCopy = match ($__obRole) {
    ROLE_ADMIN     => 'Add a profile photo so applicants and evaluators can recognize your office account.',
    ROLE_EVALUATOR => 'Add a profile photo so IPO staff and colleagues can identify your examiner account.',
    default        => 'Add a profile photo so IPO staff and evaluators can easily recognize your account.',
};
?>
<div
    class="modal-overlay av-onboard-overlay open"
    id="avatarOnboardingModal"
    role="dialog"
    aria-modal="true"
    aria-hidden="false"
    aria-labelledby="avOnboardTitle"
    aria-describedby="avOnboardDesc"
    data-endpoint="<?= clean(BASE_URL . 'includes/avatar_onboarding.php') ?>"
    data-csrf="<?= clean(csrf_token()) ?>"
>
    <div class="av-onboard-dialog" role="document">
        <button
            type="button"
            class="av-onboard-close"
            id="avOnboardCloseBtn"
            aria-label="Skip and close dialog"
            title="Skip for now"
        >
            <i data-lucide="x" aria-hidden="true" style="width:17px;height:17px;"></i>
        </button>

        <div class="av-onboard-eyebrow">Welcome<?= $__obFirst !== '' ? ', ' . clean(ucwords(strtolower($__obFirst))) : '' ?></div>
        <h2 class="av-onboard-title" id="avOnboardTitle">Add a profile photo</h2>
        <p class="av-onboard-desc" id="avOnboardDesc"><?= clean($__obBodyCopy) ?></p>

        <form
            method="POST"
            action="<?= clean(BASE_URL . 'includes/avatar_onboarding.php') ?>"
            enctype="multipart/form-data"
            id="avOnboardForm"
            class="av-onboard-form"
        >
            <?php csrf_field(); ?>
            <input type="hidden" name="action" value="upload">

            <label
                for="avOnboardInput"
                class="av-onboard-dropzone"
                id="avOnboardDropzone"
                tabindex="0"
                role="button"
                aria-label="Choose or drop a profile photo (JPG, PNG, or WebP, max 2 MB)"
            >
                <span class="av-onboard-circle" id="avOnboardCircle">
                    <span class="av-onboard-initials" id="avOnboardInitials"><?= clean($__obInitials) ?></span>
                </span>
                <span class="av-onboard-cam-badge" aria-hidden="true">
                    <i data-lucide="camera" aria-hidden="true" style="width:14px;height:14px;"></i>
                </span>
            </label>

            <input
                type="file"
                id="avOnboardInput"
                name="avatar"
                accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                class="sr-only-file-input"
                aria-describedby="avOnboardHint avOnboardErr"
            >

            <div class="av-onboard-file-meta" id="avOnboardFileMeta" hidden>
                <span id="avOnboardFileName"></span>
                <button type="button" class="av-onboard-change-link" id="avOnboardChangeLink">Change</button>
            </div>

            <div class="av-onboard-err" id="avOnboardErr" role="alert"></div>

            <p class="av-onboard-hint" id="avOnboardHint">
                Click or drop an image &middot; JPG, PNG, or WebP up to 2 MB
            </p>

            <div class="av-onboard-actions">
                <button type="button" class="btn btn-primary av-onboard-primary" id="avOnboardPrimaryBtn">
                    <i data-lucide="upload" aria-hidden="true" style="width:15px;height:15px;"></i>
                    <span id="avOnboardPrimaryLabel">Upload Photo</span>
                </button>
            </div>
        </form>

        <form method="POST" action="<?= clean(BASE_URL . 'includes/avatar_onboarding.php') ?>" id="avOnboardSkipForm" style="margin:0;">
            <?php csrf_field(); ?>
            <input type="hidden" name="action" value="skip">
            <button type="submit" class="av-onboard-skip" id="avOnboardSkipBtn">
                Skip for now
            </button>
        </form>

        <p class="av-onboard-foot-note">You can add or update your photo anytime in <strong>My Profile</strong>.</p>
    </div>
</div>

<script>
(function() {
    var overlay = document.getElementById('avatarOnboardingModal');
    if (!overlay) return;

    var endpoint = overlay.getAttribute('data-endpoint') || '';
    var csrf = overlay.getAttribute('data-csrf') || '';
    var form = document.getElementById('avOnboardForm');
    var skipForm = document.getElementById('avOnboardSkipForm');
    var input = document.getElementById('avOnboardInput');
    var dropzone = document.getElementById('avOnboardDropzone');
    var circle = document.getElementById('avOnboardCircle');
    var metaWrap = document.getElementById('avOnboardFileMeta');
    var fileNameEl = document.getElementById('avOnboardFileName');
    var changeLink = document.getElementById('avOnboardChangeLink');
    var errEl = document.getElementById('avOnboardErr');
    var primaryBtn = document.getElementById('avOnboardPrimaryBtn');
    var primaryLabel = document.getElementById('avOnboardPrimaryLabel');
    var skipBtn = document.getElementById('avOnboardSkipBtn');
    var closeBtn = document.getElementById('avOnboardCloseBtn');

    var selectedFile = null;
    var activeObjUrl = null;
    var busy = false;
    var origCircleHtml = circle ? circle.innerHTML : '';
    var allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    var maxBytes = 2 * 1024 * 1024;

    document.body.style.overflow = 'hidden';

    var showError = function(msg) {
        if (errEl) errEl.textContent = msg || '';
    };

    var closeModal = function() {
        if (activeObjUrl) {
            URL.revokeObjectURL(activeObjUrl);
            activeObjUrl = null;
        }
        overlay.classList.remove('open');
        overlay.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        setTimeout(function() {
            if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
        }, 180);
    };

    var applyAvatarAcrossShell = function(url) {
        if (!url) return;
        var targets = [
            { sel: '.topbar-user .avatar', size: 38 },
            { sel: '.account-menu-header .avatar-lg', size: 44 },
            { sel: '.sidebar-profile-avatar', size: 32 },
            { sel: '#psetRailAvatar', size: 56 },
            { sel: '#profileAvatarPreview', size: 84 }
        ];
        targets.forEach(function(t) {
            var el = document.querySelector(t.sel);
            if (!el) return;
            el.classList.add('has-avatar-img');
            var img = document.createElement('img');
            img.src = url;
            img.alt = '';
            img.className = 'avatar-photo-img';
            img.width = t.size;
            img.height = t.size;
            el.innerHTML = '';
            el.appendChild(img);
        });
    };

    var setSelectedFile = function(file) {
        showError('');
        if (!file) return;

        var lower = (file.name || '').toLowerCase();
        var extOk = /\.(jpe?g|png|webp)$/.test(lower);
        var typeOk = file.type === '' || allowedTypes.indexOf(file.type.toLowerCase()) !== -1;
        if (!extOk || !typeOk) {
            showError('Use a JPG, PNG, or WebP image file.');
            return;
        }
        if (file.size <= 0) {
            showError('The selected file is empty.');
            return;
        }
        if (file.size > maxBytes) {
            showError('Image must be 2 MB or smaller (' + (file.size / (1024 * 1024)).toFixed(2) + ' MB selected).');
            return;
        }

        selectedFile = file;
        if (activeObjUrl) URL.revokeObjectURL(activeObjUrl);
        activeObjUrl = URL.createObjectURL(file);

        if (circle) {
            var img = document.createElement('img');
            img.src = activeObjUrl;
            img.alt = 'Profile photo preview';
            img.className = 'avatar-photo-img';
            img.width = 112;
            img.height = 112;
            circle.innerHTML = '';
            circle.appendChild(img);
            circle.classList.add('has-photo');
        }
        var sizeStr = file.size < 1024 * 1024
            ? Math.round(file.size / 1024) + ' KB'
            : (file.size / (1024 * 1024)).toFixed(1) + ' MB';
        if (fileNameEl) fileNameEl.textContent = file.name + ' (' + sizeStr + ')';
        if (metaWrap) metaWrap.hidden = false;
        if (primaryLabel) primaryLabel.textContent = 'Save & Continue';
    };

    var persistSkip = function() {
        if (busy) return;
        busy = true;
        if (skipBtn) skipBtn.disabled = true;
        if (primaryBtn) primaryBtn.disabled = true;

        var fd = new FormData();
        fd.append('csrf_token', csrf);
        fd.append('action', 'skip');
        fd.append('ajax', '1');

        if (window.fetch && endpoint) {
            fetch(endpoint, {
                method: 'POST',
                body: fd,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            }).finally(function() {
                closeModal();
            });
        } else if (skipForm) {
            skipForm.submit();
        } else {
            closeModal();
        }
    };

    var submitUpload = function() {
        if (busy || !selectedFile) return;
        busy = true;
        showError('');
        if (primaryBtn) primaryBtn.disabled = true;
        if (skipBtn) skipBtn.disabled = true;
        if (primaryLabel) primaryLabel.textContent = 'Saving…';

        var fd = new FormData();
        fd.append('csrf_token', csrf);
        fd.append('action', 'upload');
        fd.append('ajax', '1');
        fd.append('avatar', selectedFile, selectedFile.name);

        if (!window.fetch || !endpoint) {
            if (form) form.submit();
            return;
        }

        fetch(endpoint, {
            method: 'POST',
            body: fd,
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
        .then(function(res) { return res.json().catch(function() { return { ok: false, message: 'Unexpected server response.' }; }); })
        .then(function(data) {
            if (data && data.ok) {
                applyAvatarAcrossShell(data.avatar_url || '');
                closeModal();
                if (typeof window.showToast === 'function') {
                    window.showToast('success', data.message || 'Profile picture saved.');
                }
            } else {
                busy = false;
                if (primaryBtn) primaryBtn.disabled = false;
                if (skipBtn) skipBtn.disabled = false;
                if (primaryLabel) primaryLabel.textContent = 'Save & Continue';
                showError((data && data.message) ? data.message : 'Unable to save profile picture.');
            }
        })
        .catch(function() {
            busy = false;
            if (primaryBtn) primaryBtn.disabled = false;
            if (skipBtn) skipBtn.disabled = false;
            if (primaryLabel) primaryLabel.textContent = 'Save & Continue';
            showError('Network error while uploading. Please try again.');
        });
    };

    if (input) {
        input.addEventListener('change', function() {
            var file = input.files && input.files[0];
            if (file) {
                setSelectedFile(file);
            } else if (!selectedFile && circle) {
                circle.innerHTML = origCircleHtml;
                circle.classList.remove('has-photo');
            }
        });
    }

    if (dropzone) {
        dropzone.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                if (input) input.click();
            }
        });
        ['dragenter', 'dragover'].forEach(function(evt) {
            dropzone.addEventListener(evt, function(e) {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach(function(evt) {
            dropzone.addEventListener(evt, function(e) {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.remove('is-dragover');
            });
        });
        dropzone.addEventListener('drop', function(e) {
            var dt = e.dataTransfer;
            if (dt && dt.files && dt.files[0]) {
                setSelectedFile(dt.files[0]);
            }
        });
    }

    if (changeLink) {
        changeLink.addEventListener('click', function() {
            if (input) input.click();
        });
    }

    if (primaryBtn) {
        primaryBtn.addEventListener('click', function() {
            if (!selectedFile) {
                if (input) input.click();
            } else {
                submitUpload();
            }
        });
    }

    if (skipForm) {
        skipForm.addEventListener('submit', function(e) {
            e.preventDefault();
            persistSkip();
        });
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', function() {
            persistSkip();
        });
    }

    document.addEventListener('keydown', function onKey(e) {
        if (!document.getElementById('avatarOnboardingModal')) {
            document.removeEventListener('keydown', onKey);
            return;
        }
        if (e.key === 'Escape') {
            e.preventDefault();
            document.removeEventListener('keydown', onKey);
            persistSkip();
        }
    });

    if (primaryBtn) {
        setTimeout(function() { primaryBtn.focus(); }, 60);
    }
})();
</script>
