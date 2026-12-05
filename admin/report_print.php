<?php
/**
 * admin/report_print.php
 * -----------------------------------------------------------------
 * Print-friendly official ZPPSU-IPO Master Registry Report styled
 * in the calm neutral v3.0 theme with ZPPSU Green (#105430) &
 * warm terracotta (#B84718) accents and the official circular seal.
 * Supports identical filters as admin/reports.php.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['Staff / Administrator']);

$search    = sanitize_input($_GET['q'] ?? '');
$status    = sanitize_input($_GET['status'] ?? '');
$typeId    = (int) ($_GET['type_id'] ?? 0);
$unitParam = sanitize_input($_GET['unit'] ?? '');
if ($unitParam === '' && !empty($_GET['department_id'])) {
    $unitParam = 'd:' . (int) $_GET['department_id'];
}
$dateFrom  = sanitize_input($_GET['date_from'] ?? '');
$dateTo    = sanitize_input($_GET['date_to'] ?? '');

if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}

$where = []; $types = ''; $params = [];
if ($search !== '') {
    $where[] = "(a.tracking_code LIKE ? OR a.title LIKE ? OR u.last_name LIKE ? OR u.first_name LIKE ? OR CONCAT(u.last_name, ', ', u.first_name) LIKE ? OR c.college_name LIKE ? OR c.college_code LIKE ? OR d.department_name LIKE ?)";
    $like = "%$search%";
    $types .= 'ssssssss';
    for ($i = 0; $i < 8; $i++) $params[] = $like;
}
if ($status !== '')   { $where[] = "a.status = ?"; $types .= 's'; $params[] = $status; }
if ($typeId > 0)      { $where[] = "a.type_id = ?"; $types .= 'i'; $params[] = $typeId; }
apply_unit_filter($unitParam, 'a', $where, $types, $params);
if ($dateFrom !== '') { $where[] = "DATE(a.submitted_at) >= ?"; $types .= 's'; $params[] = $dateFrom; }
if ($dateTo !== '')   { $where[] = "DATE(a.submitted_at) <= ?"; $types .= 's'; $params[] = $dateTo; }
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmt = mysqli_prepare($conn, "
    SELECT a.tracking_code, a.title, a.custom_category, t.type_name, a.status, a.submitted_at,
           ap.applicant_type, u.first_name, u.middle_initial, u.last_name,
           c.college_code, c.college_name, d.department_name,
           eu.first_name AS eval_first_name, eu.middle_initial AS eval_middle_initial, eu.last_name AS eval_last_name
    FROM applications a
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    JOIN application_types t ON t.type_id = a.type_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    LEFT JOIN users eu ON eu.user_id = a.assigned_evaluator_id
    $whereSql
    ORDER BY a.submitted_at DESC
");
$result = bind_execute($stmt, $types, $params);
$rows = [];
while ($r = mysqli_fetch_assoc($result)) {
    $rows[] = $r;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ZPPSU IPO — Official IP Applications Report</title>
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@700&family=Public+Sans:ital,wght@0,400;0,500;0,600;0,700;1,400&family=IBM+Plex+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Public Sans', system-ui, -apple-system, 'Segoe UI', Arial, sans-serif; padding: 32px 40px; color: #161816; background: #FFFFFF; margin: 0; font-size: 12.5px; }
        .header-print { background: #F9F9F8; border: 1px solid #E7E8E5; border-bottom: 2.5px solid #105430; border-radius: 10px 10px 0 0; padding: 18px 20px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; gap: 16px; position: relative; }
        .header-print::after { content: ""; position: absolute; left: 0; bottom: -2.5px; width: 120px; height: 2.5px; background: #B84718; }
        .header-brand { display: flex; align-items: center; gap: 14px; }
        .header-logo { width: 50px; height: 50px; border-radius: 50%; object-fit: contain; flex-shrink: 0; }
        .univ { font-family: 'IBM Plex Mono', monospace; font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.08em; color: #B84718; margin-bottom: 3px; }
        h1 { font-family: 'Merriweather', Georgia, 'Times New Roman', serif; color: #161816; font-size: 20px; margin: 0 0 2px 0; font-weight: 700; letter-spacing: -0.012em; line-height: 1.28; }
        .sub { color: #5A605C; font-size: 12px; margin: 0; }
        .meta-pill { font-family: 'IBM Plex Mono', monospace; font-size: 11px; color: #161816; font-weight: 600; background: #FFFFFF; padding: 4px 10px; border-radius: 999px; display: inline-block; border: 1px solid #D4D6D2; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 8px; border: 1px solid #D4D6D2; }
        th { background: #F4F5F3; color: #161816; font-family: 'IBM Plex Mono', monospace; font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 0.05em; padding: 9px 10px; text-align: left; border: 1px solid #D4D6D2; border-bottom: 1.5px solid #105430; }
        td { border: 1px solid #E7E8E5; padding: 8px 10px; text-align: left; color: #161816; vertical-align: top; }
        tr:nth-child(even) td { background: #FAFAF8; }
        .tracking { font-family: 'IBM Plex Mono', monospace; font-weight: 600; color: #161816; white-space: nowrap; }
        .inventor { font-family: 'IBM Plex Mono', monospace; font-size: 11px; font-weight: 600; }
        .status-badge { display: inline-block; padding: 2px 8px; border-radius: 9999px; font-size: 10.5px; font-weight: 600; background: #F9F9F8; color: #161816; border: 1px solid #D4D6D2; white-space: nowrap; }
        .print-btn-bar { margin-bottom: 18px; display: flex; gap: 10px; }
        .btn-print { background: #105430; color: #FFFFFF; border: none; padding: 8.5px 18px; border-radius: 999px; font-weight: 600; cursor: pointer; font-size: 13px; }
        .btn-close { background: #FFFFFF; border: 1px solid #D4D6D2; color: #161816; padding: 8.5px 16px; border-radius: 999px; cursor: pointer; font-size: 13px; font-weight: 600; }
        .footer-note { margin-top: 24px; font-size: 11px; color: #5A605C; display: flex; justify-content: space-between; border-top: 1px solid #E7E8E5; padding-top: 10px; }
        @media print { .print-btn-bar { display: none !important; } body { padding: 0; } .header-print, th { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
    <div class="print-btn-bar">
        <button class="btn-print" onclick="window.print()">Print / Save as PDF</button>
        <button class="btn-close" onclick="window.close()">Close Window</button>
    </div>

    <div class="header-print">
        <div class="header-brand">
            <img src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png" alt="ZPPSU-IPO Official Seal" class="header-logo" width="50" height="50">
            <div>
                <div class="univ">Zamboanga Peninsula Polytechnic State University</div>
                <h1>Intellectual Property Office &mdash; Master Report</h1>
                <p class="sub">Official Applications Registry Summary (RA 8293)</p>
            </div>
        </div>
        <div style="text-align:right;">
            <div class="meta-pill"><?= count($rows) ?> Total Record(s)</div>
            <div class="sub" style="font-size:11px;margin-top:4px;">Generated <?= date('M d, Y · h:i A') ?></div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Tracking Code</th>
                <th>Last Name / First M.I.</th>
                <th>Office / Department</th>
                <th>Role</th>
                <th>Category</th>
                <th>Evaluator</th>
                <th>Status</th>
                <th>Filed</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="8" style="text-align:center;color:#5A605C;padding:24px;">No applications match the active filter criteria.</td></tr>
            <?php else: foreach ($rows as $row): ?>
            <tr>
                <td class="tracking"><?= clean($row['tracking_code']) ?></td>
                <td class="inventor"><?= clean(format_user_row_name($row)) ?></td>
                <td style="color:#5A605C;"><?= clean($row['department_name'] ?: ($row['college_code'] ?: '—')) ?><?= ($row['department_name'] && $row['college_code']) ? ' · ' . clean($row['college_code']) : '' ?></td>
                <td><?= clean($row['applicant_type'] ?: 'Applicant') ?></td>
                <td>
                    <strong><?= clean(get_application_category_label($row)) ?></strong>
                    <div style="font-size:10.5px;color:#5A605C;margin-top:2px;"><?= clean($row['title']) ?></div>
                </td>
                <td class="inventor" style="color:#5A605C;"><?= !empty($row['eval_last_name']) ? clean(format_user_row_name($row, 'eval_')) : 'Unassigned' ?></td>
                <td><span class="status-badge"><?= status_label($row['status']) ?></span></td>
                <td style="font-family:'IBM Plex Mono',monospace;font-size:11px;white-space:nowrap;"><?= format_date($row['submitted_at'], 'M d, Y') ?></td>
            </tr>
            <?php endforeach; endif; ?>
        </tbody>
    </table>

    <div class="footer-note">
        <span>Prepared by: <?= clean(format_person_name($_SESSION['last_name'] ?? '', $_SESSION['first_name'] ?? '', $_SESSION['middle_initial'] ?? '')) ?> (Staff / Administrator)</span>
        <span>ZPPSU-IPO Management Portal &middot; Sequential Index Standard</span>
    </div>
</body>
</html>
