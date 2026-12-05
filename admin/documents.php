<?php
/**
 * admin/documents.php
 * -----------------------------------------------------------------
 * System-wide document registry: every file uploaded against any
 * application. Supports search (file name / tracking code / applicant),
 * filter by file type, download, and delete (removes the DB row and
 * the physical file, logs an audit entry).
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'Documents';
$currentPage = 'documents';

// ---- Handle delete ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $docId = (int) ($_POST['document_id'] ?? 0);

    $stmt = mysqli_prepare($conn, "SELECT file_path FROM documents WHERE document_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $docId);
    mysqli_stmt_execute($stmt);
    $doc = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($doc) {
        $fullPath = __DIR__ . '/../' . $doc['file_path'];
        if (is_file($fullPath)) { @unlink($fullPath); }

        $del = mysqli_prepare($conn, "DELETE FROM documents WHERE document_id = ?");
        mysqli_stmt_bind_param($del, 'i', $docId);
        mysqli_stmt_execute($del);
        mysqli_stmt_close($del);

        log_audit($conn, $_SESSION['user_id'], 'delete_document', "Deleted document #$docId");
        set_flash('success', 'Document deleted successfully.');
    } else {
        set_flash('error', 'Document not found.');
    }
    redirect('admin/documents.php');
}

// ---- Filters ----
$search   = sanitize_input($_GET['q'] ?? '');
$fileType = sanitize_input($_GET['file_type'] ?? '');
$page     = max(1, (int) ($_GET['page'] ?? 1));
$perPage  = 12;

// ---- Overall Stats for KPI cards ----
$kpiRes = mysqli_query($conn, "
    SELECT 
        COUNT(*) AS total_all,
        COALESCE(SUM(file_type = 'pdf'), 0) AS total_pdf,
        COALESCE(SUM(file_type IN ('docx', 'doc')), 0) AS total_docx,
        COALESCE(SUM(file_type IN ('jpg', 'jpeg', 'png')), 0) AS total_images
    FROM documents
");
$kpiStats = mysqli_fetch_assoc($kpiRes) ?: [
    'total_all' => 0,
    'total_pdf' => 0,
    'total_docx' => 0,
    'total_images' => 0
];

$where = []; $types = ''; $params = [];
if ($search !== '') {
    $where[] = "(doc.file_name LIKE ? OR a.tracking_code LIKE ? OR a.title LIKE ? OR u.last_name LIKE ? OR u.first_name LIKE ? OR CONCAT(u.last_name, ', ', u.first_name) LIKE ?)";
    $like = "%$search%";
    $types .= 'ssssss'; array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($fileType !== '') {
    $where[] = "doc.file_type = ?";
    $types .= 's'; $params[] = $fileType;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS total
    FROM documents doc
    JOIN applications a ON a.application_id = doc.application_id
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    $whereSql
");
$countResult = bind_execute($countStmt, $types, $params);
$totalRows = mysqli_fetch_assoc($countResult)['total'] ?? 0;
mysqli_stmt_close($countStmt);

$p = paginate($totalRows, $perPage, $page);

$listStmt = mysqli_prepare($conn, "
    SELECT doc.*, a.tracking_code, a.title, u.first_name, u.middle_initial, u.last_name
    FROM documents doc
    JOIN applications a ON a.application_id = doc.application_id
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    $whereSql
    ORDER BY doc.uploaded_at DESC
    LIMIT {$p['perPage']} OFFSET {$p['offset']}
");
$documents = bind_execute($listStmt, $types, $params);

function qs3($overrides = [])
{
    $current = $_GET;
    foreach ($overrides as $k => $v) { $current[$k] = $v; }
    return '?' . http_build_query($current);
}

require_once __DIR__ . '/../includes/header.php';
?>

<!-- 1. Sub-Header Bar -->
<div class="sub-header-bar">
    <div class="sub-header-left">
        <h1>Document Repository &amp; Files</h1>
        <p>Central archive of all specifications, claims, technical drawings, and supporting attachments.</p>
    </div>
    <div class="sub-header-actions">
        <a href="<?= BASE_URL ?>admin/applications.php" class="btn btn-outline btn-sm">
            <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/></svg>
            View Applications
        </a>
    </div>
</div>

<!-- 2. KPI Summary Grid with Sparklines -->
<div class="kpi-grid" style="margin-bottom:20px;">
    <!-- Total Documents -->
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Total Documents</span>
            <span class="kpi-info-tip" title="All uploaded technical descriptions, drafts, and attachments">i</span>
        </div>
        <div class="kpi-middle">
            <div class="kpi-value"><?= number_format((int)$kpiStats['total_all']) ?></div>
            <div class="kpi-spark">
                <?= render_kpi_sparkline((int)$kpiStats['total_all'], 'primary', null, 'sparkline-svg') ?>
            </div>
        </div>
        <div class="kpi-bottom">
            <span class="kpi-trend trend-neutral">Master file registry</span>
        </div>
    </div>

    <!-- PDF Documents -->
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">PDF Specifications</span>
            <span class="kpi-info-tip" title="Patent claims, descriptions, and formal documentation in PDF format">i</span>
        </div>
        <div class="kpi-middle">
            <div class="kpi-value"><?= number_format((int)$kpiStats['total_pdf']) ?></div>
            <div class="kpi-spark">
                <?= render_kpi_sparkline((int)$kpiStats['total_pdf'], 'accent', null, 'sparkline-svg') ?>
            </div>
        </div>
        <div class="kpi-bottom">
            <span class="kpi-trend trend-neutral">Formal documents</span>
        </div>
    </div>

    <!-- Images & Drawings -->
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Drawings & Images</span>
            <span class="kpi-info-tip" title="Technical diagrams, schematics, and prototype photos">i</span>
        </div>
        <div class="kpi-middle">
            <div class="kpi-value"><?= number_format((int)$kpiStats['total_images']) ?></div>
            <div class="kpi-spark">
                <?= render_kpi_sparkline((int)$kpiStats['total_images'], 'green', null, 'sparkline-svg') ?>
            </div>
        </div>
        <div class="kpi-bottom">
            <span class="kpi-trend trend-neutral">Visual assets</span>
        </div>
    </div>

    <!-- Word Documents -->
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Word Drafts (DOCX)</span>
            <span class="kpi-info-tip" title="Editable drafts and descriptions">i</span>
        </div>
        <div class="kpi-middle">
            <div class="kpi-value"><?= number_format((int)$kpiStats['total_docx']) ?></div>
            <div class="kpi-spark">
                <?= render_kpi_sparkline((int)$kpiStats['total_docx'], 'teal', null, 'sparkline-svg') ?>
            </div>
        </div>
        <div class="kpi-bottom">
            <span class="kpi-trend trend-neutral">Editable drafts</span>
        </div>
    </div>
</div>

<!-- 3. Category Filter Tabs -->
<div class="category-tabs" style="margin-bottom:16px;">
    <a href="<?= qs3(['file_type' => '', 'page' => 1]) ?>" class="tab-pill <?= empty($fileType) ? 'active' : '' ?>">
        All Formats
        <span class="tab-count"><?= (int)$kpiStats['total_all'] ?></span>
    </a>
    <a href="<?= qs3(['file_type' => 'pdf', 'page' => 1]) ?>" class="tab-pill <?= $fileType === 'pdf' ? 'active' : '' ?>">
        PDF
        <span class="tab-count"><?= (int)$kpiStats['total_pdf'] ?></span>
    </a>
    <a href="<?= qs3(['file_type' => 'docx', 'page' => 1]) ?>" class="tab-pill <?= $fileType === 'docx' ? 'active' : '' ?>">
        DOCX
    </a>
    <a href="<?= qs3(['file_type' => 'png', 'page' => 1]) ?>" class="tab-pill <?= $fileType === 'png' ? 'active' : '' ?>">
        PNG
    </a>
    <a href="<?= qs3(['file_type' => 'jpg', 'page' => 1]) ?>" class="tab-pill <?= $fileType === 'jpg' ? 'active' : '' ?>">
        JPG / JPEG
    </a>
</div>

<!-- 4. Search Filter Bar Card -->
<div class="card" style="margin-bottom:20px;border-radius:var(--radius-lg);">
    <div class="card-body" style="padding:16px 20px;">
        <form method="GET" id="docsFilterForm" data-no-loading style="display:grid;grid-template-columns:2fr 1fr auto;gap:12px;align-items:end;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label-eyebrow" for="docsSearchInput">Search Documents</label>
                <div class="input-icon-wrap has-left-icon">
                    <i data-lucide="search" class="input-icon-left"></i>
                    <input type="text" name="q" id="docsSearchInput" class="form-control" placeholder="File name, 2026-001, invention title, family name…" value="<?= clean($search) ?>" autocomplete="off">
                </div>
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label-eyebrow" for="docsTypeSelect">File Format</label>
                <select name="file_type" id="docsTypeSelect" class="form-control form-select">
                    <option value="">All Formats (PDF + Legacy)</option>
                    <option value="pdf" <?= $fileType === 'pdf' ? 'selected' : '' ?>>PDF (Standard)</option>
                    <option value="docx" <?= $fileType === 'docx' ? 'selected' : '' ?>>DOCX (Legacy)</option>
                    <option value="jpg" <?= $fileType === 'jpg' ? 'selected' : '' ?>>JPG (Legacy)</option>
                    <option value="png" <?= $fileType === 'png' ? 'selected' : '' ?>>PNG (Legacy)</option>
                </select>
            </div>

            <div>
                <?php if ($search !== '' || $fileType !== ''): ?>
                    <a href="<?= BASE_URL ?>admin/documents.php" class="btn btn-outline btn-sm" style="height:42px;display:inline-flex;align-items:center;padding:0 14px;">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var frm = document.getElementById('docsFilterForm');
    var inp = document.getElementById('docsSearchInput');
    if (inp && frm) {
        var t;
        inp.addEventListener('input', function() { clearTimeout(t); t = setTimeout(function() { frm.submit(); }, 300); });
    }
    document.getElementById('docsTypeSelect')?.addEventListener('change', function() { frm?.submit(); });
});
</script>

<!-- 5. Documents Data Table -->
<div class="card">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
        <div style="display:flex;align-items:center;gap:10px;">
            <h3>Document Archive</h3>
            <span class="badge badge-secondary" style="font-size:11px;"><?= (int) $totalRows ?> Files</span>
        </div>
        <div style="font-size:12px;color:var(--color-text-muted);">
            Page <?= (int)$p['currentPage'] ?> of <?= (int)$p['totalPages'] ?>
        </div>
    </div>
    <div class="table-wrap">
        <?php if (mysqli_num_rows($documents) === 0): ?>
            <div class="empty-state">
                <div class="empty-state-icon">
                    <svg class="lucide-icon" aria-hidden="true" style="width:32px;height:32px;stroke-width:1.5;" viewBox="0 0 24 24"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                </div>
                <h4>No documents found</h4>
                <p>No documents match your specified search keywords or active format filter.</p>
                <a href="<?= BASE_URL ?>admin/documents.php" class="btn btn-outline btn-sm" style="margin-top:10px;">Reset Filter</a>
            </div>
        <?php else: ?>
        <table class="data-table" aria-label="Document repository">
            <thead>
                <tr>
                    <th scope="col">File Details</th>
                    <th scope="col">Linked Application</th>
                    <th scope="col">Applicant</th>
                    <th scope="col">Format</th>
                    <th scope="col">Version</th>
                    <th scope="col">Uploaded</th>
                    <th scope="col" style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($d = mysqli_fetch_assoc($documents)):
                    $fExt = strtolower($d['file_type']);
                    $isPdf = is_pdf_document($fExt);
                    $viewUrl = document_view_url($d['document_id'], false);
                    $dlUrl   = document_view_url($d['document_id'], true);
                ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div style="width:34px;height:34px;border-radius:var(--radius-sm);background:var(--color-primary-50);border:1px solid var(--color-primary-100);display:flex;align-items:center;justify-content:center;color:var(--color-primary-600);flex-shrink:0;">
                                <i data-lucide="<?= $isPdf ? 'file-text' : 'file-warning' ?>" style="width:16px;height:16px;"></i>
                            </div>
                            <div>
                                <button type="button" class="doc-preview-link" data-doc-preview data-doc-group="doc_archive" data-doc-url="<?= clean($viewUrl) ?>" data-doc-download="<?= clean($dlUrl) ?>" data-doc-type="<?= clean($fExt) ?>" data-doc-name="<?= clean($d['file_name']) ?>" style="max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="Click to preview <?= clean($d['file_name']) ?>">
                                    <?= clean($d['file_name']) ?>
                                </button>
                                <div style="font-size:11px;color:var(--color-text-muted);font-family:var(--font-mono);">
                                    <?= format_file_size($d['file_size'] ?? 0) ?>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <a class="tracking-chip" style="text-decoration:none;" href="<?= BASE_URL ?>admin/application_view.php?id=<?= $d['application_id'] ?>" title="<?= clean($d['title']) ?>">
                            <?= clean($d['tracking_code']) ?>
                        </a>
                        <div style="font-size:11.5px;color:var(--color-text-muted);max-width:200px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:2px;">
                            <?= clean($d['title']) ?>
                        </div>
                    </td>
                    <td>
                        <span style="font-weight:600;font-family:var(--font-mono);font-size:12px;color:var(--color-text);"><?= clean(format_user_row_name($d)) ?></span>
                    </td>
                    <td>
                        <?php if ($isPdf): ?>
                            <span class="badge-pdf">PDF</span>
                        <?php else: ?>
                            <span class="badge-legacy"><?= strtoupper(clean($fExt)) ?> · Legacy</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span style="font-family:var(--font-mono);font-size:11.5px;background:var(--color-bg);padding:2px 6px;border-radius:4px;border:1px solid var(--color-border);">
                            v<?= (int) $d['version'] ?>
                        </span>
                    </td>
                    <td style="font-family:var(--font-mono);font-size:12px;color:var(--color-text-muted);white-space:nowrap;">
                        <?= format_date($d['uploaded_at'], 'M d, Y') ?>
                    </td>
                    <td style="text-align:right;">
                        <div style="display:inline-flex;gap:6px;justify-content:flex-end;align-items:center;">
                            <button type="button" class="btn btn-primary btn-sm" data-doc-preview data-doc-group="doc_archive" data-doc-url="<?= clean($viewUrl) ?>" data-doc-download="<?= clean($dlUrl) ?>" data-doc-type="<?= clean($fExt) ?>" data-doc-name="<?= clean($d['file_name']) ?>" title="Preview Document Inline">
                                <i data-lucide="eye" style="width:14px;height:14px;"></i>
                                Preview
                            </button>
                            <a class="btn btn-outline btn-sm" href="<?= clean($dlUrl) ?>" download title="Download File">
                                <i data-lucide="download" style="width:14px;height:14px;"></i>
                                Download
                            </a>
                            <form method="POST" data-confirm="Permanently delete this document from the repository? This action cannot be undone." data-confirm-title="Delete Document" data-confirm-ok="Delete" data-confirm-loading="Deleting…" data-confirm-tone="danger" style="margin:0;display:inline-flex;">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="document_id" value="<?= $d['document_id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete File">
                                    <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
                                    Delete
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<!-- 6. Pagination -->
<?php if ($p['totalPages'] > 1): ?>
<nav class="pagination" style="margin-top:20px;" aria-label="Pagination">
    <?php if ($p['currentPage'] > 1): ?>
        <a href="<?= qs3(['page' => $p['currentPage'] - 1]) ?>" class="page-link" title="Previous Page" aria-label="Previous page">&laquo;</a>
    <?php endif; ?>
    <?php for ($i = 1; $i <= $p['totalPages']; $i++): ?>
        <a href="<?= qs3(['page' => $i]) ?>" class="<?= $i === $p['currentPage'] ? 'active' : '' ?>"<?= $i === $p['currentPage'] ? ' aria-current="page"' : '' ?>><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($p['currentPage'] < $p['totalPages']): ?>
        <a href="<?= qs3(['page' => $p['currentPage'] + 1]) ?>" class="page-link" title="Next Page" aria-label="Next page">&raquo;</a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
