<?php
/**
 * includes/profile_avatar_card.php
 * -----------------------------------------------------------------
 * Linear / GitHub-inspired Profile Picture section row rendered
 * inside `.pset-panel` across admin/profile.php, evaluator/profile.php,
 * and applicant/profile.php.
 *
 * Features clickable & drag-and-drop 84×84 circular avatar zone with
 * floating camera badge, instant preview synced to `#psetRailAvatar`,
 * inline Cancel revert, and WAI-ARIA confirm dialog for Remove.
 * -----------------------------------------------------------------
 */
$__avInitials = person_initials($me['first_name'] ?? '', $me['last_name'] ?? '');
$__avName     = format_user_row_name($me);
$__avUrl      = user_avatar_url($me['avatar'] ?? null);
$__avHasPhoto = ($__avUrl !== null);
?>
<div class="pset-section">
    <div class="pset-section-meta">
        <h2 class="pset-section-title">Profile picture</h2>
        <p class="pset-section-desc">Shown in your account menu, sidebar, and institutional directory records.</p>
    </div>

    <div class="pset-section-body">
        <div class="profile-avatar-layout">
            <label
                for="profileAvatarInput"
                class="profile-avatar-trigger"
                id="profileAvatarDropzone"
                title="<?= $__avHasPhoto ? 'Click or drop an image to change photo' : 'Click or drop an image to upload photo' ?>"
            >
                <span class="profile-avatar-preview<?= $__avHasPhoto ? ' has-avatar-img' : '' ?>" id="profileAvatarPreview" data-initials="<?= clean($__avInitials) ?>">
                    <?php if ($__avHasPhoto): ?>
                        <img src="<?= clean($__avUrl) ?>" alt="Profile picture of <?= clean($__avName) ?>" class="avatar-photo-img" id="profileAvatarImg" width="84" height="84" decoding="async">
                    <?php else: ?>
                        <span class="profile-avatar-initials" id="profileAvatarInitials"><?= clean($__avInitials) ?></span>
                    <?php endif; ?>
                </span>
                <span class="profile-avatar-cam-dot" aria-hidden="true">
                    <i data-lucide="camera" aria-hidden="true" style="width:13px;height:13px;"></i>
                </span>
            </label>

            <div class="profile-avatar-controls">
                <div class="profile-avatar-btn-row">
                    <form method="POST" enctype="multipart/form-data" id="avatarUploadForm" style="display:inline-flex;align-items:center;flex-wrap:wrap;gap:8px;margin:0;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="form" value="avatar_upload">

                        <label for="profileAvatarInput" class="btn btn-outline btn-sm profile-avatar-pick-btn">
                            <i data-lucide="upload" aria-hidden="true" style="width:14px;height:14px;"></i>
                            <span><?= $__avHasPhoto ? 'Change photo' : 'Upload photo' ?></span>
                        </label>
                        <input
                            type="file"
                            id="profileAvatarInput"
                            name="avatar"
                            accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                            class="sr-only-file-input"
                            aria-describedby="profileAvatarHint profileAvatarErr"
                        >
                        <button type="submit" class="btn btn-primary btn-sm" id="profileAvatarSaveBtn" disabled data-loading-text="Saving…">
                            <i data-lucide="check" aria-hidden="true" style="width:14px;height:14px;"></i>
                            Save photo
                        </button>
                        <button type="button" class="btn btn-outline btn-sm" id="profileAvatarCancelBtn" hidden>
                            Cancel
                        </button>
                    </form>

                    <?php if ($__avHasPhoto): ?>
                    <form method="POST" id="avatarRemoveForm" style="display:inline-flex;margin:0;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="form" value="avatar_remove">
                        <button
                            type="submit"
                            class="btn btn-outline btn-sm profile-avatar-remove-btn"
                            data-confirm="Remove your current profile picture and switch back to initials?"
                            data-confirm-title="Remove Profile Picture"
                            data-confirm-ok="Remove Photo"
                            data-confirm-loading="Removing…"
                            data-confirm-tone="danger"
                        >
                            Remove
                        </button>
                    </form>
                    <?php endif; ?>
                </div>

                <div class="profile-avatar-file-name" id="profileAvatarFileName" aria-live="polite"></div>
                <div class="modal-field-err" id="profileAvatarErr" role="alert"></div>
                <p class="profile-avatar-hint" id="profileAvatarHint">
                    Click or drag onto the circle &middot; JPG, PNG, or WebP up to <strong>2 MB</strong>.
                </p>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var input = document.getElementById('profileAvatarInput');
    var dropzone = document.getElementById('profileAvatarDropzone');
    var saveBtn = document.getElementById('profileAvatarSaveBtn');
    var cancelBtn = document.getElementById('profileAvatarCancelBtn');
    var preview = document.getElementById('profileAvatarPreview');
    var railAv = document.getElementById('psetRailAvatar');
    var nameOut = document.getElementById('profileAvatarFileName');
    var errOut = document.getElementById('profileAvatarErr');
    if (!input || !saveBtn || !preview) return;

    var origHTML = preview.innerHTML;
    var origHasImg = preview.classList.contains('has-avatar-img');
    var railOrigHTML = railAv ? railAv.innerHTML : '';
    var railOrigHasImg = railAv ? railAv.classList.contains('has-avatar-img') : false;
    var activeObjUrl = null;
    var allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    var maxBytes = 2 * 1024 * 1024;

    var resetPreview = function() {
        if (activeObjUrl) {
            URL.revokeObjectURL(activeObjUrl);
            activeObjUrl = null;
        }
        input.value = '';
        preview.innerHTML = origHTML;
        preview.classList.toggle('has-avatar-img', origHasImg);
        if (railAv) {
            railAv.innerHTML = railOrigHTML;
            railAv.classList.toggle('has-avatar-img', railOrigHasImg);
        }
        saveBtn.disabled = true;
        if (cancelBtn) cancelBtn.hidden = true;
        if (nameOut) nameOut.textContent = '';
    };

    var applyFile = function(file, syncInput) {
        if (errOut) errOut.textContent = '';
        if (!file) {
            resetPreview();
            return;
        }
        var lower = (file.name || '').toLowerCase();
        var extOk = /\.(jpe?g|png|webp)$/.test(lower);
        var typeOk = file.type === '' || allowedTypes.indexOf(file.type.toLowerCase()) !== -1;
        if (!extOk || !typeOk) {
            resetPreview();
            if (errOut) errOut.textContent = 'Please select a valid JPG, PNG, or WebP image file.';
            return;
        }
        if (file.size <= 0) {
            resetPreview();
            if (errOut) errOut.textContent = 'The selected file is empty.';
            return;
        }
        if (file.size > maxBytes) {
            resetPreview();
            if (errOut) errOut.textContent = 'Image exceeds the 2 MB size limit (' + (file.size / (1024 * 1024)).toFixed(2) + ' MB).';
            return;
        }

        if (syncInput && typeof DataTransfer !== 'undefined') {
            var dt = new DataTransfer();
            dt.items.add(file);
            input.files = dt.files;
        }

        if (activeObjUrl) URL.revokeObjectURL(activeObjUrl);
        activeObjUrl = URL.createObjectURL(file);

        var makeImg = function(sz) {
            var img = document.createElement('img');
            img.src = activeObjUrl;
            img.alt = 'Selected profile picture preview';
            img.className = 'avatar-photo-img';
            img.width = sz;
            img.height = sz;
            return img;
        };

        preview.innerHTML = '';
        preview.appendChild(makeImg(84));
        preview.classList.add('has-avatar-img');
        if (railAv) {
            railAv.innerHTML = '';
            railAv.appendChild(makeImg(56));
            railAv.classList.add('has-avatar-img');
        }

        var kb = file.size < 1024 * 1024
            ? Math.round(file.size / 1024) + ' KB'
            : (file.size / (1024 * 1024)).toFixed(2) + ' MB';
        if (nameOut) nameOut.textContent = 'Ready: ' + file.name + ' (' + kb + ')';
        saveBtn.disabled = false;
        if (cancelBtn) cancelBtn.hidden = false;
    };

    input.addEventListener('change', function() {
        applyFile(input.files && input.files[0], false);
    });

    if (cancelBtn) {
        cancelBtn.addEventListener('click', function() {
            if (errOut) errOut.textContent = '';
            resetPreview();
        });
    }

    if (dropzone) {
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
                applyFile(dt.files[0], true);
            }
        });
    }
});
</script>
