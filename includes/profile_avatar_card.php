<?php
/**
 * includes/profile_avatar_card.php
 * -----------------------------------------------------------------
 * Reusable Profile Picture settings card for all 3 user roles
 * (admin/profile.php, evaluator/profile.php, applicant/profile.php).
 *
 * Expects `$me` array (`first_name`, `last_name`, `middle_initial`,
 * `avatar`, `email`) from the parent profile script.
 * -----------------------------------------------------------------
 */
$__avInitials = person_initials($me['first_name'] ?? '', $me['last_name'] ?? '');
$__avName     = format_user_row_name($me);
$__avUrl      = user_avatar_url($me['avatar'] ?? null);
$__avHasPhoto = ($__avUrl !== null);
?>
<div class="card profile-avatar-card" style="margin-bottom:20px;">
    <div class="card-header" style="padding:15px 20px;display:flex;align-items:center;justify-content:space-between;gap:10px;">
        <div style="display:flex;align-items:center;gap:10px;">
            <div style="width:34px;height:34px;border-radius:9px;background:var(--color-primary-50);color:var(--color-primary-600);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <i data-lucide="camera" aria-hidden="true" style="width:17px;height:17px;"></i>
            </div>
            <div>
                <h3 style="font-size:15px;margin:0;">Profile Picture</h3>
                <div style="font-size:12px;color:var(--color-text-muted);">Shown on your account menu and navigation sidebar across the portal.</div>
            </div>
        </div>
        <span class="badge badge-secondary" style="font-size:11px;"><?= $__avHasPhoto ? 'Photo Set' : 'Initials' ?></span>
    </div>

    <div class="card-body" style="padding:20px 24px;">
        <div class="profile-avatar-layout">
            <div class="profile-avatar-preview<?= $__avHasPhoto ? ' has-avatar-img' : '' ?>" id="profileAvatarPreview" data-initials="<?= clean($__avInitials) ?>">
                <?php if ($__avHasPhoto): ?>
                    <img src="<?= clean($__avUrl) ?>" alt="Profile picture of <?= clean($__avName) ?>" class="avatar-photo-img" id="profileAvatarImg" width="76" height="76" decoding="async">
                <?php else: ?>
                    <span class="profile-avatar-initials" id="profileAvatarInitials"><?= clean($__avInitials) ?></span>
                <?php endif; ?>
            </div>

            <div class="profile-avatar-controls">
                <div class="profile-avatar-btn-row">
                    <form method="POST" enctype="multipart/form-data" id="avatarUploadForm" style="display:inline-flex;align-items:center;flex-wrap:wrap;gap:8px;margin:0;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="form" value="avatar_upload">

                        <label for="profileAvatarInput" class="btn btn-outline btn-sm profile-avatar-pick-btn">
                            <i data-lucide="upload" aria-hidden="true" style="width:14px;height:14px;"></i>
                            <span><?= $__avHasPhoto ? 'Change Photo' : 'Choose Photo' ?></span>
                        </label>
                        <input
                            type="file"
                            id="profileAvatarInput"
                            name="avatar"
                            accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                            class="sr-only-file-input"
                            aria-describedby="profileAvatarHint profileAvatarErr"
                        >
                        <button type="submit" class="btn btn-primary btn-sm" id="profileAvatarSaveBtn" disabled data-loading-text="Uploading…">
                            <i data-lucide="check" aria-hidden="true" style="width:14px;height:14px;"></i>
                            Save Photo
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
                            <i data-lucide="trash-2" aria-hidden="true" style="width:14px;height:14px;"></i>
                            Remove
                        </button>
                    </form>
                    <?php endif; ?>
                </div>

                <div class="profile-avatar-file-name" id="profileAvatarFileName" aria-live="polite"></div>
                <div class="modal-field-err" id="profileAvatarErr" role="alert"></div>
                <p class="profile-avatar-hint" id="profileAvatarHint">
                    Accepted formats: <strong>JPG, PNG, or WebP</strong> &middot; Maximum size: <strong>2 MB</strong> &middot; Square photos crop best.
                </p>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var input = document.getElementById('profileAvatarInput');
    var saveBtn = document.getElementById('profileAvatarSaveBtn');
    var preview = document.getElementById('profileAvatarPreview');
    var nameOut = document.getElementById('profileAvatarFileName');
    var errOut = document.getElementById('profileAvatarErr');
    if (!input || !saveBtn || !preview) return;

    var origHTML = preview.innerHTML;
    var origHasImg = preview.classList.contains('has-avatar-img');
    var activeObjUrl = null;
    var allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    var maxBytes = 2 * 1024 * 1024;

    var resetPreview = function() {
        if (activeObjUrl) {
            URL.revokeObjectURL(activeObjUrl);
            activeObjUrl = null;
        }
        preview.innerHTML = origHTML;
        preview.classList.toggle('has-avatar-img', origHasImg);
        saveBtn.disabled = true;
        if (nameOut) nameOut.textContent = '';
    };

    input.addEventListener('change', function() {
        if (errOut) errOut.textContent = '';
        var file = input.files && input.files[0];
        if (!file) {
            resetPreview();
            return;
        }
        var lower = (file.name || '').toLowerCase();
        var extOk = /\.(jpe?g|png|webp)$/.test(lower);
        var typeOk = file.type === '' || allowedTypes.indexOf(file.type.toLowerCase()) !== -1;
        if (!extOk || !typeOk) {
            input.value = '';
            resetPreview();
            if (errOut) errOut.textContent = 'Please select a valid JPG, PNG, or WebP image file.';
            return;
        }
        if (file.size <= 0) {
            input.value = '';
            resetPreview();
            if (errOut) errOut.textContent = 'The selected file is empty.';
            return;
        }
        if (file.size > maxBytes) {
            input.value = '';
            resetPreview();
            if (errOut) errOut.textContent = 'Image exceeds the 2 MB size limit (' + (file.size / (1024 * 1024)).toFixed(2) + ' MB).';
            return;
        }

        if (activeObjUrl) URL.revokeObjectURL(activeObjUrl);
        activeObjUrl = URL.createObjectURL(file);

        var img = document.createElement('img');
        img.src = activeObjUrl;
        img.alt = 'Selected profile picture preview';
        img.className = 'avatar-photo-img';
        img.width = 76;
        img.height = 76;
        preview.innerHTML = '';
        preview.appendChild(img);
        preview.classList.add('has-avatar-img');

        var kb = file.size < 1024 * 1024
            ? Math.round(file.size / 1024) + ' KB'
            : (file.size / (1024 * 1024)).toFixed(2) + ' MB';
        if (nameOut) nameOut.textContent = 'Selected: ' + file.name + ' (' + kb + ') — click Save Photo to apply.';
        saveBtn.disabled = false;
    });
});
</script>
