<?php
/**
 * admin/export_csv.php
 * -----------------------------------------------------------------
 * Streams filtered application dataset as a CSV spreadsheet with
 * standardized UPPERCASE inventor names (FAMILY NAME, FIRST NAME M.I.).
 * Supports wildcard `q`, unified `unit` (`c:<id>`/`d:<id>`), status,
 * IP category, and filing date range.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rate_limiter.php';
require_role(['Staff / Administrator']);

// Sliding-window anti-scraping rate limit on CSV exports (20 exports / 10 min)
$expBucket = 'uid:' . (int) $_SESSION['user_id'];
$expCheck  = rl_check($conn, 'export_csv', $expBucket, env_int('EXPORT_CSV_MAX_PER_10M', 20, 5, 100), 600);
if (!$expCheck['allowed']) {
    http_response_code(429);
    header('Retry-After: ' . $expCheck['retry_after']);
    set_flash('error', 'Too many CSV exports in a short period. Please wait ' . rl_format_wait($expCheck['retry_after']) . '.');
    redirect('admin/reports.php');
}
rl_record($conn, 'export_csv', $expBucket);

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
    SELECT a.tracking_code, a.title, a.custom_category, a.co_authors, t.type_name, a.status, a.submitted_at,
           u.first_name, u.middle_initial, u.last_name, c.college_name, d.department_name
    FROM applications a
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    JOIN application_types t ON t.type_id = a.type_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    $whereSql
    ORDER BY a.submitted_at DESC
");
$result = bind_execute($stmt, $types, $params);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="zppsu_ipo_report_' . date('Ymd_His') . '.csv"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');

$out = fopen('php://output', 'w');
fputcsv($out, ['Tracking Code', 'Title of Invention', 'IP Category', 'Status', 'Primary Inventor (LAST, FIRST M.)', 'Co-Authors', 'Office / Department', 'Date Filed']);
while ($row = mysqli_fetch_assoc($result)) {
    $officeDept = ($row['department_name'] ?: ($row['college_name'] ?? ''));
    if ($row['department_name'] && $row['college_name']) {
        $officeDept .= ' · ' . $row['college_name'];
    }
    $coList = parse_co_authors($row['co_authors'] ?? '');
    fputcsv($out, csv_safe_row([
        $row['tracking_code'],
        $row['title'],
        get_application_category_label($row),
        status_label($row['status']),
        format_user_row_name($row),
        implode('; ', $coList),
        $officeDept,
        format_date($row['submitted_at'], 'Y-m-d H:i'),
    ]));
}
fclose($out);
log_audit($conn, $_SESSION['user_id'], 'export_report', 'Exported applications report as CSV');
exit;
