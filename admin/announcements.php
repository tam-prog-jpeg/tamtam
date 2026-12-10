<?php
/**
 * admin/announcements.php
 * -----------------------------------------------------------------
 * Create, edit, attach picture/media, activate/deactivate, and delete
 * announcements shown to applicants and on the public Landing Page.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/public_helpers.php';
require_role(['Staff / Administrator']);
ensure_announcement_schema($conn);
$allowedAnnCategories = announcement_allowed_categories();

$pageTitle   = 'Announcements';
$currentPage = 'announcements';

// Hardened announcement image upload validator (v8.5):
// is_uploaded_file + finfo + getimagesize + dimension bounds + GD re-encode + CSPRNG filename
function handle_announcement_image_upload($file) {
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return false;
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        return false;
    }
    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_file($tmpPath) || (PHP_SAPI !== 'cli' && !is_uploaded_file($tmpPath))) {
        return false;
    }
    $rawName = (string) ($file['name'] ?? '');
    if ($rawName === '' || str_contains($rawName, "\0") || strlen($rawName) > 255) {
        return false;
    }
    $ext = strtolower(pathinfo($rawName, PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowedExts, true)) {
        return false;
    }

    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    $detectedMime = '';
    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detectedMime = strtolower((string) @finfo_file($finfo, $tmpPath));
            @finfo_close($finfo);
        }
    }
    $imgInfo = @getimagesize($tmpPath);
    if (!is_array($imgInfo) || empty($imgInfo[0]) || empty($imgInfo[1])) {
        return false;
    }
    $infoMime = strtolower((string) ($imgInfo['mime'] ?? ''));
    $mimeToCheck = $detectedMime !== '' ? $detectedMime : $infoMime;
    if (!isset($mimeMap[$mimeToCheck]) || ($infoMime !== '' && !isset($mimeMap[$infoMime]))) {
        return false;
    }
    if ((int) $imgInfo[0] < 64 || (int) $imgInfo[1] < 64 || (int) $imgInfo[0] > 6000 || (int) $imgInfo[1] > 6000) {
        return false;
    }

    $canonicalExt = $mimeMap[$mimeToCheck];
    $uploadDir = UPLOAD_DIR . 'announcements/';
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true)) {
        return false;
    }
    $filename = 'ann_' . bin2hex(random_bytes(16)) . '.' . $canonicalExt;
    $destination = $uploadDir . $filename;
    if (!reencode_safe_image($tmpPath, $destination, $canonicalExt)) {
        return false;
    }
    return 'uploads/announcements/' . $filename;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $title = sanitize_input($_POST['title'] ?? '');
        $category = sanitize_input($_POST['category'] ?? 'Official Notice');
        if (!in_array($category, $allowedAnnCategories, true)) {
            $category = 'Official Notice';
        }
        $content = sanitize_input($_POST['content'] ?? '');
        
        $imagePath = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $uploaded = handle_announcement_image_upload($_FILES['image']);
            if ($uploaded === false) {
                set_flash('error', 'Invalid image file. Please upload JPG, PNG, or WEBP up to 5MB.');
                redirect('admin/announcements.php');
            }
            $imagePath = $uploaded;
        }

        if ($title !== '' && $content !== '') {
            $stmt = mysqli_prepare($conn, "INSERT INTO announcements (title, category, content, image_path, posted_by) VALUES (?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, 'ssssi', $title, $category, $content, $imagePath, $_SESSION['user_id']);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            log_audit($conn, $_SESSION['user_id'], 'create_announcement', "[{$category}] {$title}");
            set_flash('success', 'Announcement published to the public landing carousel, news archive, and applicant portal.');
        } else {
            set_flash('error', 'Title and content are required.');
        }
    }

    if ($action === 'edit') {
        $id = (int) ($_POST['announcement_id'] ?? 0);
        $title = sanitize_input($_POST['title'] ?? '');
        $category = sanitize_input($_POST['category'] ?? 'Official Notice');
        if (!in_array($category, $allowedAnnCategories, true)) {
            $category = 'Official Notice';
        }
        $content = sanitize_input($_POST['content'] ?? '');
        $removeImage = isset($_POST['remove_image']) && $_POST['remove_image'] === '1';

        $curStmt = mysqli_prepare($conn, "SELECT image_path FROM announcements WHERE announcement_id = ?");
        mysqli_stmt_bind_param($curStmt, 'i', $id);
        mysqli_stmt_execute($curStmt);
        $cur = mysqli_fetch_assoc(mysqli_stmt_get_result($curStmt));
        mysqli_stmt_close($curStmt);

        $imagePath = $cur['image_path'] ?? null;

        if ($removeImage && $imagePath) {
            safe_unlink_in_uploads($imagePath, 'announcements');
            $imagePath = null;
        }

        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $uploaded = handle_announcement_image_upload($_FILES['image']);
            if ($uploaded === false) {
                set_flash('error', 'Invalid image file. Please upload a genuine JPG, PNG, or WebP image (64×64 to 6000×6000 px, up to 5MB).');
                redirect('admin/announcements.php');
            }
            if ($imagePath) {
                safe_unlink_in_uploads($imagePath, 'announcements');
            }
            $imagePath = $uploaded;
        }

        $stmt = mysqli_prepare($conn, "UPDATE announcements SET title = ?, category = ?, content = ?, image_path = ? WHERE announcement_id = ?");
        mysqli_stmt_bind_param($stmt, 'ssssi', $title, $category, $content, $imagePath, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        log_audit($conn, $_SESSION['user_id'], 'update_announcement', "Updated announcement #$id");
        set_flash('success', 'Announcement updated successfully.');
    }

    if ($action === 'toggle') {
        $id = (int) ($_POST['announcement_id'] ?? 0);
        $newVal = (int) ($_POST['new_active'] ?? 1);
        $stmt = mysqli_prepare($conn, "UPDATE announcements SET is_active = ? WHERE announcement_id = ?");
        mysqli_stmt_bind_param($stmt, 'ii', $newVal, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        set_flash('success', 'Announcement visibility updated.');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['announcement_id'] ?? 0);
        $curStmt = mysqli_prepare($conn, "SELECT image_path FROM announcements WHERE announcement_id = ?");
        mysqli_stmt_bind_param($curStmt, 'i', $id);
        mysqli_stmt_execute($curStmt);
        $cur = mysqli_fetch_assoc(mysqli_stmt_get_result($curStmt));
        mysqli_stmt_close($curStmt);
        if (!empty($cur['image_path'])) {
            safe_unlink_in_uploads($cur['image_path'], 'announcements');
        }

        $stmt = mysqli_prepare($conn, "DELETE FROM announcements WHERE announcement_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        log_audit($conn, $_SESSION['user_id'], 'delete_announcement', "Deleted announcement #$id");
        set_flash('success', 'Announcement deleted.');
    }
    redirect('admin/announcements.php');
}

$query = mysqli_query($conn, "
    SELECT a.*, u.first_name, u.last_name
    FROM announcements a JOIN users u ON u.user_id = a.posted_by
    ORDER BY a.posted_at DESC
");

$items = [];
$activeCount = 0;
$hiddenCount = 0;
while ($row = mysqli_fetch_assoc($query)) {
    $items[] = $row;
    if ($row['is_active']) { $activeCount++; } else { $hiddenCount++; }
}
$totalCount = count($items);

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Sub-Header Bar -->
<div class="sub-header-bar">
    <div>
        <h1 style="font-size:20px;margin:0 0 4px;font-weight:800;letter-spacing:-0.025em;">System Announcements &amp; Broadcasts</h1>
        <div style="font-size:13px;color:var(--color-text-muted);">
            Publish notices, photo broadcasts, and application deadlines to applicant dashboards and the system's Landing Page.
        </div>
    </div>
    <div class="action-controls-group">
        <button type="button" class="btn btn-primary" data-modal-target="#addAnnouncementModal" aria-haspopup="dialog" title="Create a new system announcement">
            <i data-lucide="plus" style="width:16px;height:16px;"></i>
            New Announcement
        </button>
    </div>
</div>

<!-- KPI Summary Grid -->
<div class="kpi-grid" style="grid-template-columns: repeat(3, 1fr);margin-bottom:20px;">
    <!-- Total Announcements -->
    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Total Announcements</span>
            <span class="info-icon" title="Total notices created across system lifetime">
                <i data-lucide="info" style="width:14px;height:14px;"></i>
            </span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($totalCount) ?></div>
            <?= render_kpi_sparkline($totalCount, 'primary') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="megaphone" style="width:13px;height:13px;color:var(--color-primary-600);"></i>
            <span>Institutional broadcasts</span>
        </div>
    </div>

    <!-- Active Broadcasts -->
    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Published on Landing &amp; Portal</span>
            <span class="info-icon" title="Notices currently live on Landing Page and applicant dashboards">
                <i data-lucide="info" style="width:14px;height:14px;"></i>
            </span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular" style="color:var(--color-success);"><?= number_format($activeCount) ?></div>
            <?= render_kpi_sparkline($activeCount, 'green') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="globe" style="width:13px;height:13px;color:var(--color-success);"></i>
            <span>Live on public Landing Page</span>
        </div>
    </div>

    <!-- Hidden Notices -->
    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Hidden / Draft Notices</span>
            <span class="info-icon" title="Draft or expired notices hidden from public view">
                <i data-lucide="info" style="width:14px;height:14px;"></i>
            </span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular" style="color:var(--color-text-muted);"><?= number_format($hiddenCount) ?></div>
            <?= render_kpi_sparkline($hiddenCount, 'gray') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="eye-off" style="width:13px;height:13px;color:var(--color-text-subtle);"></i>
            <span>Archived or hidden</span>
        </div>
    </div>
</div>

<!-- Announcements Table Card -->
<div class="card">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
        <div style="display:flex;align-items:center;gap:10px;">
            <h3>Institutional Announcements Registry</h3>
            <span class="badge badge-secondary" style="font-size:11px;"><?= $totalCount ?> Notices</span>
        </div>
    </div>
    <div class="table-wrap">
        <?php if ($totalCount === 0): ?>
            <div class="empty-state" style="padding:48px 24px;text-align:center;">
                <i data-lucide="megaphone-off" style="width:40px;height:40px;color:var(--color-text-subtle);margin-bottom:12px;"></i>
                <h4 style="margin:0 0 6px;font-size:16px;">No announcements published yet</h4>
                <p style="margin:0;font-size:13px;color:var(--color-text-muted);">Create your first university broadcast with optional image attachment.</p>
                <button type="button" class="btn btn-primary btn-sm" data-modal-target="#addAnnouncementModal" aria-haspopup="dialog" style="margin-top:14px;">
                    <i data-lucide="plus" style="width:13px;height:13px;"></i>
                    Create Announcement
                </button>
            </div>
        <?php else: ?>
        <table class="data-table" aria-label="System announcements">
            <thead>
                <tr>
                    <th scope="col" style="width:60px;">Image</th>
                    <th scope="col">Title &amp; Announcement Content</th>
                    <th scope="col" style="width:170px;">Author</th>
                    <th scope="col" style="width:130px;">Date Posted</th>
                    <th scope="col" style="width:110px;">Visibility</th>
                    <th scope="col" style="text-align:right;width:180px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $a): ?>
                <tr>
                    <td>
                        <?php if (!empty($a['image_path'])): ?>
                            <img src="<?= BASE_URL . clean($a['image_path']) ?>" alt="" width="52" height="40" loading="lazy"
                                 style="width:52px;height:40px;object-fit:cover;border-radius:6px;border:1px solid var(--color-border);display:block;">
                        <?php else: ?>
                            <div style="width:52px;height:40px;border-radius:6px;background:var(--color-surface);border:1px dashed var(--color-border);display:flex;align-items:center;justify-content:center;color:var(--color-text-subtle);">
                                <i data-lucide="image" style="width:16px;height:16px;opacity:0.6;"></i>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px;">
                            <span style="font-weight:700;color:var(--color-text);font-size:14px;"><?= clean($a['title']) ?></span>
                            <span class="badge badge-secondary" style="font-size:10.5px;padding:1.5px 8px;"><?= clean($a['category'] ?: 'Official Notice') ?></span>
                        </div>
                        <div style="font-size:12.5px;color:var(--color-text-muted);line-height:1.5;max-width:520px;">
                            <?= clean(mb_strimwidth($a['content'], 0, 140, '…')) ?>
                        </div>
                    </td>
                    <td>
                        <div style="display:flex;align-items:center;gap:6px;">
                            <i data-lucide="user" style="width:13px;height:13px;color:var(--color-text-subtle);"></i>
                            <span style="font-size:13px;color:var(--color-text);"><?= clean($a['first_name'] . ' ' . $a['last_name']) ?></span>
                        </div>
                    </td>
                    <td class="tabular" style="font-size:12.5px;color:var(--color-text-muted);white-space:nowrap;">
                        <?= format_date($a['posted_at'], 'M d, Y') ?>
                        <div style="font-size:11px;color:var(--color-text-subtle);"><?= format_date($a['posted_at'], 'h:i A') ?></div>
                    </td>
                    <td>
                        <span class="badge <?= $a['is_active'] ? 'badge-success' : 'badge-secondary' ?>" style="display:inline-flex;align-items:center;gap:5px;font-size:11.5px;padding:3px 10px;">
                            <span style="width:6px;height:6px;border-radius:50%;background:currentColor;display:inline-block;"></span>
                            <?= $a['is_active'] ? 'Active (Live)' : 'Hidden' ?>
                        </span>
                    </td>
                    <td style="text-align:right;white-space:nowrap;">
                        <div style="display:inline-flex;gap:6px;align-items:center;">
                            <button type="button" class="btn btn-outline btn-sm" data-modal-target="#editAnnouncement<?= (int)$a['announcement_id'] ?>" aria-haspopup="dialog" title="Edit Announcement">
                                <i data-lucide="edit-3" style="width:13px;height:13px;"></i>
                                Edit
                            </button>
                            <form method="POST" style="display:inline;margin:0;">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="announcement_id" value="<?= (int)$a['announcement_id'] ?>">
                                <input type="hidden" name="new_active" value="<?= $a['is_active'] ? 0 : 1 ?>">
                                <button type="submit" class="btn btn-outline btn-sm" title="<?= $a['is_active'] ? 'Hide from landing page & portal' : 'Publish to landing page & portal' ?>">
                                    <i data-lucide="<?= $a['is_active'] ? 'eye-off' : 'eye' ?>" style="width:13px;height:13px;"></i>
                                    <?= $a['is_active'] ? 'Hide' : 'Show' ?>
                                </button>
                            </form>
                            <form method="POST" style="display:inline;margin:0;" data-confirm="Permanently delete this announcement and its attached image? This action cannot be undone." data-confirm-title="Delete Announcement" data-confirm-ok="Delete" data-confirm-loading="Deleting…" data-confirm-tone="danger">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="announcement_id" value="<?= (int)$a['announcement_id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete Announcement">
                                    <i data-lucide="trash-2" style="width:13px;height:13px;"></i>
                                    Delete
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<!-- =====================================================================
     MODALS WITH MULTIPART FILE UPLOAD
     ===================================================================== -->

<!-- Add Announcement Modal -->
<div class="modal-overlay" id="addAnnouncementModal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="addAnnModalTitle" aria-describedby="addAnnModalDesc">
    <div class="modal-box modal-lg" role="document">
        <form method="POST" enctype="multipart/form-data" data-guard-dirty>
            <div class="modal-head">
                <div class="modal-head-brand">
                    <div class="modal-icon-tile" aria-hidden="true">
                        <i data-lucide="megaphone" aria-hidden="true" style="width:18px;height:18px;"></i>
                    </div>
                    <div>
                        <div class="modal-eyebrow">Public Broadcast</div>
                        <h3 id="addAnnModalTitle">New System Broadcast</h3>
                        <p class="modal-subtitle" id="addAnnModalDesc">Publish announcements to the landing page and applicant dashboards.</p>
                    </div>
                </div>
                <button type="button" class="modal-close" data-modal-close aria-label="Close modal">
                    <i data-lucide="x" aria-hidden="true" style="width:16px;height:16px;"></i>
                </button>
            </div>
            <div class="modal-body">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="create">

                <div class="modal-section">
                    <div class="modal-section-label">1. Headline &amp; Media</div>
                    <div class="form-group">
                        <div class="form-label-row">
                            <label class="form-label" for="addAnnTitle">
                                Announcement Headline / Title
                                <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <span class="field-counter" id="addAnnTitleCount" aria-live="polite">0 / 120</span>
                        </div>
                        <div class="input-icon-wrap has-left-icon">
                            <i data-lucide="heading" aria-hidden="true" class="input-icon-left"></i>
                            <input type="text" id="addAnnTitle" name="title" class="form-control"
                                   placeholder="e.g. Intellectual Property Registration Workshop"
                                   maxlength="120" autocomplete="off" data-char-counter="#addAnnTitleCount"
                                   aria-describedby="addAnnTitleCount" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="addAnnCategory">Category</label>
                        <select id="addAnnCategory" name="category" class="form-control form-select">
                            <?php foreach ($allowedAnnCategories as $catOpt): ?>
                                <option value="<?= clean($catOpt) ?>"><?= clean($catOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="addAnnImage">
                            Attach Announcement Picture / Media (Optional)
                        </label>
                        <input type="file" id="addAnnImage" name="image" class="form-control"
                               accept="image/jpeg,image/png,image/webp"
                               data-img-preview="#addAnnImgPreview" data-err-target="#addAnnImgErr" data-max-mb="5"
                               aria-describedby="addAnnImgHint addAnnImgErr">
                        <div class="modal-field-err" id="addAnnImgErr" role="alert"></div>
                        <div class="modal-img-preview" id="addAnnImgPreview" hidden>
                            <img src="" alt="Selected broadcast banner preview" width="64" height="48">
                            <div>
                                <strong style="display:block;">New image selected</strong>
                                <span data-preview-meta></span>
                            </div>
                        </div>
                        <div class="form-hint" id="addAnnImgHint">
                            <i data-lucide="info" aria-hidden="true"></i>
                            <span>Showcased on the system landing page and dashboard banners (JPG, PNG, WEBP, max 5MB).</span>
                        </div>
                    </div>
                </div>

                <div class="modal-section">
                    <div class="modal-section-label">2. Broadcast Content</div>
                    <div class="form-group" style="margin-bottom:0;">
                        <div class="form-label-row">
                            <label class="form-label" for="addAnnContent">
                                Announcement Body Text
                                <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <span class="field-counter" id="addAnnContentCount" aria-live="polite">0 / 1000</span>
                        </div>
                        <textarea id="addAnnContent" name="content" class="form-control" rows="5"
                                  placeholder="Enter complete details, schedule, venue, or application guidelines…"
                                  maxlength="1000" data-char-counter="#addAnnContentCount"
                                  aria-describedby="addAnnContentCount" required></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <span class="modal-kbd-hint" aria-hidden="true"><kbd>Esc</kbd> close</span>
                <div class="modal-foot-actions">
                    <button type="button" class="btn btn-outline btn-sm" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Publishing…">
                        <i data-lucide="send" aria-hidden="true" style="width:14px;height:14px;"></i>
                        Publish Broadcast
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Edit Announcement Modals -->
<?php foreach ($items as $a): $aid = (int)$a['announcement_id']; ?>
<div class="modal-overlay" id="editAnnouncement<?= $aid ?>" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="editAnnModalTitle<?= $aid ?>" aria-describedby="editAnnModalDesc<?= $aid ?>">
    <div class="modal-box modal-lg" role="document">
        <form method="POST" enctype="multipart/form-data" data-guard-dirty>
            <div class="modal-head">
                <div class="modal-head-brand">
                    <div class="modal-icon-tile" aria-hidden="true">
                        <i data-lucide="edit-3" aria-hidden="true" style="width:18px;height:18px;"></i>
                    </div>
                    <div>
                        <div class="modal-eyebrow">Edit Record</div>
                        <h3 id="editAnnModalTitle<?= $aid ?>">Edit Announcement #<?= $aid ?></h3>
                        <p class="modal-subtitle" id="editAnnModalDesc<?= $aid ?>">Posted on <?= format_date($a['posted_at'], 'M d, Y') ?> by <?= clean($a['first_name'] . ' ' . $a['last_name']) ?></p>
                    </div>
                </div>
                <button type="button" class="modal-close" data-modal-close aria-label="Close modal">
                    <i data-lucide="x" aria-hidden="true" style="width:16px;height:16px;"></i>
                </button>
            </div>
            <div class="modal-body">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="announcement_id" value="<?= $aid ?>">

                <div class="modal-section">
                    <div class="modal-section-label">1. Headline &amp; Media</div>
                    <div class="form-group">
                        <div class="form-label-row">
                            <label class="form-label" for="editAnnTitle<?= $aid ?>">
                                Announcement Headline
                                <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <span class="field-counter" id="editAnnTitleCount<?= $aid ?>" aria-live="polite">0 / 120</span>
                        </div>
                        <div class="input-icon-wrap has-left-icon">
                            <i data-lucide="heading" aria-hidden="true" class="input-icon-left"></i>
                            <input type="text" id="editAnnTitle<?= $aid ?>" name="title" class="form-control"
                                   value="<?= clean($a['title']) ?>" maxlength="120" autocomplete="off"
                                   data-char-counter="#editAnnTitleCount<?= $aid ?>"
                                   aria-describedby="editAnnTitleCount<?= $aid ?>" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="editAnnCategory<?= $aid ?>">Category</label>
                        <select id="editAnnCategory<?= $aid ?>" name="category" class="form-control form-select">
                            <?php $curCat = trim((string) ($a['category'] ?? '')) ?: 'Official Notice'; ?>
                            <?php foreach ($allowedAnnCategories as $catOpt): ?>
                                <option value="<?= clean($catOpt) ?>" <?= $curCat === $catOpt ? 'selected' : '' ?>><?= clean($catOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="editAnnImage<?= $aid ?>">Announcement Picture (Optional)</label>
                        <?php if (!empty($a['image_path'])): ?>
                            <div class="modal-callout" style="display:flex;align-items:center;gap:12px;margin-bottom:10px;padding:10px 12px;">
                                <img src="<?= BASE_URL . clean($a['image_path']) ?>" alt="Current broadcast banner" width="64" height="48" loading="lazy" style="width:64px;height:48px;object-fit:cover;border-radius:6px;border:1px solid var(--color-border);flex-shrink:0;">
                                <div style="flex:1;font-size:12.5px;color:var(--color-text-muted);">Currently attached media banner</div>
                                <label for="editAnnRemoveImg<?= $aid ?>" style="font-size:12.5px;font-weight:600;color:var(--color-danger);cursor:pointer;display:inline-flex;align-items:center;gap:6px;margin:0;white-space:nowrap;">
                                    <input type="checkbox" id="editAnnRemoveImg<?= $aid ?>" name="remove_image" value="1"> Remove
                                </label>
                            </div>
                        <?php endif; ?>
                        <input type="file" id="editAnnImage<?= $aid ?>" name="image" class="form-control"
                               accept="image/jpeg,image/png,image/webp"
                               data-img-preview="#editAnnImgPreview<?= $aid ?>" data-err-target="#editAnnImgErr<?= $aid ?>" data-max-mb="5"
                               aria-describedby="editAnnImgHint<?= $aid ?> editAnnImgErr<?= $aid ?>">
                        <div class="modal-field-err" id="editAnnImgErr<?= $aid ?>" role="alert"></div>
                        <div class="modal-img-preview" id="editAnnImgPreview<?= $aid ?>" hidden>
                            <img src="" alt="Replacement broadcast banner preview" width="64" height="48">
                            <div>
                                <strong style="display:block;">Replacement image ready</strong>
                                <span data-preview-meta></span>
                            </div>
                        </div>
                        <div class="form-hint" id="editAnnImgHint<?= $aid ?>">
                            <i data-lucide="info" aria-hidden="true"></i>
                            <span>Choose a new file to replace the existing image (JPG, PNG, WEBP, max 5MB).</span>
                        </div>
                    </div>
                </div>

                <div class="modal-section">
                    <div class="modal-section-label">2. Broadcast Content</div>
                    <div class="form-group" style="margin-bottom:0;">
                        <div class="form-label-row">
                            <label class="form-label" for="editAnnContent<?= $aid ?>">
                                Announcement Content
                                <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <span class="field-counter" id="editAnnContentCount<?= $aid ?>" aria-live="polite">0 / 1000</span>
                        </div>
                        <textarea id="editAnnContent<?= $aid ?>" name="content" class="form-control" rows="5"
                                  maxlength="1000" data-char-counter="#editAnnContentCount<?= $aid ?>"
                                  aria-describedby="editAnnContentCount<?= $aid ?>" required><?= clean($a['content']) ?></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <span class="modal-kbd-hint" aria-hidden="true"><kbd>Esc</kbd> close</span>
                <div class="modal-foot-actions">
                    <button type="button" class="btn btn-outline btn-sm" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Saving…">
                        <i data-lucide="check" aria-hidden="true" style="width:14px;height:14px;"></i>
                        Save Changes
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
