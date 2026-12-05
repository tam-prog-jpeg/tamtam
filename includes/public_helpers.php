<?php
/**
 * includes/public_helpers.php
 * -----------------------------------------------------------------
 * Shared data loaders and formatters for ZPPSU-IPO public pages:
 *  - index.php, about.php, services.php, announcements.php,
 *    announcement.php
 * Reuses the existing MariaDB schema without hardcoded announcements
 * or fabricated statistics.
 * -----------------------------------------------------------------
 */

/**
 * Allowed public announcement categories (IPOPHL-inspired campus labels).
 */
function announcement_allowed_categories(): array
{
    return [
        'Official Notice',
        'Advisory',
        'Event & Workshop',
        'Policy Memo',
        'Filing Schedule',
        'Press Release',
    ];
}

/**
 * Idempotently add an optional `category` column to `announcements`
 * while preserving every existing row unchanged.
 */
function ensure_announcement_schema(mysqli $conn): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $col = @mysqli_query($conn, "SHOW COLUMNS FROM `announcements` LIKE 'category'");
    if ($col && mysqli_num_rows($col) === 0) {
        @mysqli_query(
            $conn,
            "ALTER TABLE `announcements`
             ADD COLUMN `category` VARCHAR(60) NOT NULL DEFAULT 'Official Notice' AFTER `title`"
        );
    }
}

/**
 * Validate and resolve an uploaded announcement image path on disk.
 * Never returns a broken URL or allows directory traversal.
 */
function announcement_image_url(?string $imagePath): ?string
{
    $raw = trim((string) $imagePath);
    if ($raw === '') {
        return null;
    }
    $norm = str_replace('\\', '/', $raw);
    $norm = ltrim($norm, '/');
    if (str_contains($norm, '..') || str_contains($norm, "\0")) {
        return null;
    }
    // Only allow files residing inside uploads/ or assets/images/
    if (!str_starts_with($norm, 'uploads/') && !str_starts_with($norm, 'assets/images/')) {
        return null;
    }
    $abs = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $norm);
    if (!is_file($abs)) {
        return null;
    }
    return BASE_URL . $norm;
}

/**
 * Read intrinsic dimensions of a verified local relative asset path.
 */
function public_image_dimensions(?string $relPath, int $fallbackW = 1200, int $fallbackH = 675): array
{
    $raw = ltrim(str_replace('\\', '/', trim((string) $relPath)), '/');
    if ($raw === '' || str_contains($raw, '..')) {
        return [$fallbackW, $fallbackH];
    }
    $abs = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $raw);
    if (is_file($abs)) {
        $info = @getimagesize($abs);
        if (is_array($info) && !empty($info[0]) && !empty($info[1])) {
            return [(int) $info[0], (int) $info[1]];
        }
    }
    return [$fallbackW, $fallbackH];
}

/**
 * Normalize whitespace and produce a clean summary excerpt.
 */
function announcement_excerpt(string $content, int $maxChars = 170): string
{
    $plain = preg_replace('/\s+/u', ' ', trim(strip_tags($content)));
    if ($plain === null || $plain === '') {
        return '';
    }
    if (mb_strlen($plain) <= $maxChars) {
        return $plain;
    }
    $cut = mb_substr($plain, 0, $maxChars);
    $lastSpace = mb_strrpos($cut, ' ');
    if ($lastSpace !== false && $lastSpace > (int) ($maxChars * 0.6)) {
        $cut = mb_substr($cut, 0, $lastSpace);
    }
    return rtrim($cut, " \t\n\r\0\x0B.,;:-") . '…';
}

/**
 * Load active published announcements (`is_active = 1`), newest first.
 * Passing $limit = null loads EVERY eligible published announcement
 * (used by the hero announcement carousel so none are silently omitted).
 */
function get_published_announcements(
    mysqli $conn,
    ?int $limit = null,
    int $offset = 0,
    string $category = '',
    string $search = ''
): array {
    ensure_announcement_schema($conn);

    $where = ['a.is_active = 1'];
    $params = [];
    $types = '';

    if ($category !== '') {
        $where[] = 'a.category = ?';
        $params[] = $category;
        $types .= 's';
    }
    if ($search !== '') {
        $where[] = '(a.title LIKE ? OR a.content LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $types .= 'ss';
    }

    $sql = "
        SELECT a.announcement_id, a.title, a.category, a.content, a.image_path,
               a.posted_by, a.is_active, a.posted_at,
               u.first_name, u.middle_initial, u.last_name
        FROM announcements a
        LEFT JOIN users u ON u.user_id = a.posted_by
        WHERE " . implode(' AND ', $where) . "
        ORDER BY a.posted_at DESC, a.announcement_id DESC
    ";

    if ($limit !== null && $limit > 0) {
        $sql .= ' LIMIT ? OFFSET ?';
        $params[] = $limit;
        $params[] = max(0, $offset);
        $types .= 'ii';
    }

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return [];
    }
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $cat = trim((string) ($row['category'] ?? ''));
        $row['category'] = $cat !== '' ? $cat : 'Official Notice';
        $row['image_url'] = announcement_image_url($row['image_path'] ?? null);
        $row['author_name'] = !empty($row['last_name'])
            ? format_user_row_name($row)
            : 'ZPPSU-IPO Secretariat';
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Count active published announcements matching optional filters.
 */
function count_published_announcements(mysqli $conn, string $category = '', string $search = ''): int
{
    ensure_announcement_schema($conn);

    $where = ['a.is_active = 1'];
    $params = [];
    $types = '';

    if ($category !== '') {
        $where[] = 'a.category = ?';
        $params[] = $category;
        $types .= 's';
    }
    if ($search !== '') {
        $where[] = '(a.title LIKE ? OR a.content LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $types .= 'ss';
    }

    $sql = 'SELECT COUNT(*) AS c FROM announcements a WHERE ' . implode(' AND ', $where);
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return 0;
    }
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return (int) ($row['c'] ?? 0);
}

/**
 * Category counts for active published announcements.
 */
function get_published_announcement_category_counts(mysqli $conn): array
{
    ensure_announcement_schema($conn);
    $counts = [];
    $res = @mysqli_query(
        $conn,
        "SELECT COALESCE(NULLIF(TRIM(category), ''), 'Official Notice') AS cat, COUNT(*) AS cnt
         FROM announcements
         WHERE is_active = 1
         GROUP BY cat
         ORDER BY cnt DESC, cat ASC"
    );
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $counts[$r['cat']] = (int) $r['cnt'];
    }
    return $counts;
}

/**
 * Fetch a single active published announcement (`is_active = 1`).
 * Unpublished/hidden announcements strictly return null on public routes.
 */
function get_published_announcement_by_id(mysqli $conn, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    ensure_announcement_schema($conn);
    $stmt = mysqli_prepare(
        $conn,
        "SELECT a.announcement_id, a.title, a.category, a.content, a.image_path,
                a.posted_by, a.is_active, a.posted_at,
                u.first_name, u.middle_initial, u.last_name
         FROM announcements a
         LEFT JOIN users u ON u.user_id = a.posted_by
         WHERE a.announcement_id = ? AND a.is_active = 1
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$row) {
        return null;
    }
    $cat = trim((string) ($row['category'] ?? ''));
    $row['category'] = $cat !== '' ? $cat : 'Official Notice';
    $row['image_url'] = announcement_image_url($row['image_path'] ?? null);
    $row['author_name'] = !empty($row['last_name'])
        ? format_user_row_name($row)
        : 'ZPPSU-IPO Secretariat';
    return $row;
}

/**
 * Fetch real institutional configuration & live DB counts (zero fabricated data).
 */
function get_public_site_config(mysqli $conn): array
{
    $cfg = [
        'site_name'          => 'ZPPSU Intellectual Property Office',
        'university_name'    => 'Zamboanga Peninsula Polytechnic State University',
        'site_email'         => 'ipo@zppsu.edu.ph',
        'allowed_file_types' => 'PDF',
        'max_upload_mb'      => 10,
        'office_hours'       => 'Monday – Friday, 8:00 AM – 5:00 PM',
        'address'            => 'R.T. Lim Boulevard, Baliwasan, Zamboanga City 7000, Philippines',
        'stat_total_apps'    => 0,
        'stat_approved_apps' => 0,
        'stat_categories'    => 0,
        'stat_colleges'      => 0,
        'stat_announcements' => 0,
    ];

    $sRes = @mysqli_query(
        $conn,
        "SELECT setting_key, setting_value FROM system_settings
         WHERE setting_key IN ('site_name', 'site_email', 'allowed_file_types', 'max_upload_mb')"
    );
    while ($sRes && ($r = mysqli_fetch_assoc($sRes))) {
        $v = trim((string) ($r['setting_value'] ?? ''));
        if ($v === '') {
            continue;
        }
        if ($r['setting_key'] === 'site_name') {
            $cfg['site_name'] = $v;
        } elseif ($r['setting_key'] === 'site_email') {
            $cfg['site_email'] = $v;
        } elseif ($r['setting_key'] === 'allowed_file_types') {
            $cfg['allowed_file_types'] = strtoupper($v);
        } elseif ($r['setting_key'] === 'max_upload_mb') {
            $cfg['max_upload_mb'] = max(1, (int) $v);
        }
    }

    $q = @mysqli_query($conn, "
        SELECT
            (SELECT COUNT(*) FROM applications) AS total_apps,
            (SELECT COUNT(*) FROM applications WHERE status = 'approved') AS approved_apps,
            (SELECT COUNT(*) FROM application_types WHERE is_active = 1) AS active_types,
            (SELECT COUNT(*) FROM colleges) AS total_colleges,
            (SELECT COUNT(*) FROM announcements WHERE is_active = 1) AS active_ann
    ");
    if ($q && ($row = mysqli_fetch_assoc($q))) {
        $cfg['stat_total_apps']    = (int) ($row['total_apps'] ?? 0);
        $cfg['stat_approved_apps'] = (int) ($row['approved_apps'] ?? 0);
        $cfg['stat_categories']    = (int) ($row['active_types'] ?? 0);
        $cfg['stat_colleges']      = (int) ($row['total_colleges'] ?? 0);
        $cfg['stat_announcements'] = (int) ($row['active_ann'] ?? 0);
    }

    return $cfg;
}

/**
 * Load all active IP application categories from `application_types`
 * enriched strictly with actual ZPPSU-IPO filing rules from `applicant/submit_application.php`.
 */
function get_ip_service_catalog(mysqli $conn): array
{
    $detailsMap = [
        'Patent' => [
            'icon'          => 'scroll-text',
            'code'          => 'RA 8293 · Part II',
            'short_summary' => 'Institutional registration and technical examination of new, inventive, and industrially applicable technical solutions, machines, processes, or compositions.',
            'purpose'       => 'Protects novel engineering breakthroughs, technical devices, chemical/material compositions, and original research processes developed within ZPPSU.',
            'eligibility'   => 'ZPPSU Students (thesis/capstone inventors), Faculty Researchers, and University Staff, with optional co-authors.',
            'questionnaire' => [
                'Technical Field & Discipline',
                'Background of the Invention & Prior Art Deficiencies',
                'Technical Solution & Inventive Step (Non-Obviousness)',
                'Primary Claims & Novel Technical Features',
                'Industrial & Commercial Applicability',
                'Prior Public Disclosure Status (date & venue if previously presented)',
            ],
            'checklist' => [
                'Standardized PDF specification package (technical description, abstract, and claims)',
                'Labeled engineering/technical drawings or schematics in PDF format',
                'Complete list of primary inventor and co-authors in standardized surname-first format',
            ],
        ],
        'Utility Model' => [
            'icon'          => 'file-cog',
            'code'          => 'RA 8293 · Part II Ch. XII',
            'short_summary' => 'Registration of practical technical innovations, functional devices, tools, or process improvements that demonstrate novelty and industrial applicability.',
            'purpose'       => 'Ideal for practical campus prototypes, mechanical jigs, laboratory apparatus, and incremental improvements that provide direct functional utility.',
            'eligibility'   => 'ZPPSU Students, Faculty Members, and Technical/University Staff.',
            'questionnaire' => [
                'Technical Field & Problem Solved',
                'Existing State of the Art / Current Alternatives',
                'Detailed Description of Functional Improvement',
                'Specific Utility Claims & Key Components',
                'Practical & Industrial Applicability',
            ],
            'checklist' => [
                'Technical description and functional claims compiled as PDF',
                'Diagrams, component drawings, or prototype figures in PDF format',
                'Creator and co-author attribution details',
            ],
        ],
        'Industrial Design' => [
            'icon'          => 'ruler',
            'code'          => 'RA 8293 · Part II Ch. XIII',
            'short_summary' => 'Protection for original ornamental or aesthetic features—lines, colors, shapes, or surface textures—applied to an article of manufacture or handicraft.',
            'purpose'       => 'Safeguards the distinct visual appearance of products, packaging, furniture, hardware enclosures, textiles, and industrial objects created at ZPPSU.',
            'eligibility'   => 'ZPPSU Students, Faculty Designers/Researchers, and University Staff.',
            'questionnaire' => [
                'Title & Classification of the Article of Manufacture',
                'Characteristic Ornamental & Visual Features',
                'Distinctive Elements (shape, pattern, configuration, or color)',
                'Indication of Reproduction Views Attached',
            ],
            'checklist' => [
                'Clear orthographic/perspective drawings or photographs of the design compiled in PDF',
                'Brief description of visual and ornamental aspects',
                'Designer and co-designer attribution record',
            ],
        ],
        'Trademark' => [
            'icon'          => 'stamp',
            'code'          => 'RA 8293 · Part III',
            'short_summary' => 'Filing for distinctive signs, brand names, institutional marks, logos, slogans, or emblems that identify goods, programs, or services.',
            'purpose'       => 'Records and screens original names, wordmarks, device logos, and combined marks developed for university products, innovations, spin-off prototypes, and campus offices.',
            'eligibility'   => 'ZPPSU Students, Faculty Project Leads, and University Offices / Staff.',
            'questionnaire' => [
                'Mark Type (Word Mark, Figurative/Logo, or Combined Mark)',
                'Exact Representation & Description of the Mark',
                'Translation / Transliteration (if non-English terms are used)',
                'Specific Goods, Programs, or Services Covered',
                'Color Claims or Disclaimed Generic Elements',
            ],
            'checklist' => [
                'High-resolution specimen of the mark/logo exported as PDF',
                'List of goods or services associated with the mark',
                'Applicant ownership and institutional affiliation details',
            ],
        ],
        'Copyright' => [
            'icon'          => 'book-text',
            'code'          => 'RA 8293 · Part IV',
            'short_summary' => 'Deposit and institutional recording of original literary, scholarly, scientific, artistic works, instructional modules, and computer software.',
            'purpose'       => 'Establishes an institutional timestamp and verified archive for manuscripts, research modules, theses, syllabi, source code documentation, audiovisual media, and artworks.',
            'eligibility'   => 'ZPPSU Students, Faculty Authors, Instructional Developers, and University Staff.',
            'questionnaire' => [
                'Class / Nature of Work (literary, software, audiovisual, instructional, etc.)',
                'Year of Creation (4-digit year)',
                'Publication Status (published date & place if already released)',
                'Originality Statement & Brief Synopsis of the Work',
            ],
            'checklist' => [
                'Deposit copy or representative documentation of the work in PDF format',
                'Proof of authorship and declaration of originality',
                'Author and co-author attribution details',
            ],
        ],
        'Others' => [
            'icon'          => 'folder',
            'code'          => 'Custom Classification',
            'short_summary' => 'Flexible filing track for custom, emerging, or multidisciplinary intellectual property disclosures that do not fall strictly under the five standard tracks.',
            'purpose'       => 'Accommodates specialized campus outputs such as layout-designs, trade-secret documentation, multimedia systems, or hybrid research assets pending classification.',
            'eligibility'   => 'ZPPSU Students, Faculty Researchers, and University Staff.',
            'questionnaire' => [
                'Proposed Custom IP Category Name',
                'Overview & Purpose of the Creation',
                'Distinctive / Original Characteristics',
                'Intended Use & Institutional Relevance',
            ],
            'checklist' => [
                'General technical or creative disclosure statement in PDF format',
                'Supporting diagrams, manuscripts, or exhibits compiled as PDF',
                'Creator and co-author attribution record',
            ],
        ],
    ];

    $res = @mysqli_query($conn, "
        SELECT type_id, type_name, description, requirements, is_active
        FROM application_types
        WHERE is_active = 1
        ORDER BY FIELD(type_name, 'Patent', 'Utility Model', 'Industrial Design', 'Trademark', 'Copyright', 'Others'), type_name ASC
    ");

    $catalog = [];
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $name = (string) $row['type_name'];
        $meta = $detailsMap[$name] ?? [
            'icon'          => 'file-text',
            'code'          => 'RA 8293 Registry',
            'short_summary' => $row['description'] ?: 'Submit and track this intellectual property category online through ZPPSU-IPO.',
            'purpose'       => $row['description'] ?: 'Institutional disclosure, screening, and evaluation through the ZPPSU-IPO portal.',
            'eligibility'   => 'Verified ZPPSU Students, Faculty, and University Staff.',
            'questionnaire' => [
                'General Disclosure Title & Abstract',
                'Detailed Description of the Work',
            ],
            'checklist' => [
                trim((string) ($row['requirements'] ?? '')) ?: 'Supporting technical disclosure package in PDF format',
            ],
        ];

        $catalog[] = [
            'type_id'       => (int) $row['type_id'],
            'type_name'     => $name,
            'description'   => trim((string) ($row['description'] ?? '')),
            'requirements'  => trim((string) ($row['requirements'] ?? '')),
            'icon'          => $meta['icon'],
            'code'          => $meta['code'],
            'short_summary' => $meta['short_summary'],
            'purpose'       => $meta['purpose'],
            'eligibility'   => $meta['eligibility'],
            'questionnaire' => $meta['questionnaire'],
            'checklist'     => $meta['checklist'],
        ];
    }

    return $catalog;
}

/**
 * Fetch all colleges & university offices recorded in `colleges`.
 */
function get_active_colleges(mysqli $conn): array
{
    $rows = [];
    $res = @mysqli_query($conn, "SELECT college_id, college_code, college_name FROM colleges ORDER BY college_name ASC");
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $rows[] = $r;
    }
    return $rows;
}
