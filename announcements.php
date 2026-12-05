<?php
/**
 * announcements.php
 * -----------------------------------------------------------------
 * Public News, Announcements & Advisories Archive with category
 * filtering, keyword search, and accessible pagination.
 * Strictly serves published announcements (`is_active = 1`).
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/public_helpers.php';

$publicSiteCfg     = get_public_site_config($conn);
$publicNavServices = get_ip_service_catalog($conn);

$search   = trim(sanitize_input($_GET['q'] ?? ''));
$category = trim(sanitize_input($_GET['category'] ?? ''));
$allowedCats = announcement_allowed_categories();
if ($category !== '' && !in_array($category, $allowedCats, true)) {
    // Allow querying any custom category present in DB counts, otherwise reset
    $dbCatCheck = get_published_announcement_category_counts($conn);
    if (!isset($dbCatCheck[$category])) {
        $category = '';
    }
}

$catCounts  = get_published_announcement_category_counts($conn);
$totalAll   = array_sum($catCounts);
$totalMatch = count_published_announcements($conn, $category, $search);

$perPage    = 6;
$totalPages = max(1, (int) ceil($totalMatch / $perPage));
$page       = max(1, min($totalPages, (int) ($_GET['page'] ?? 1)));
$offset     = ($page - 1) * $perPage;

$records = get_published_announcements($conn, $perPage, $offset, $category, $search);

$buildAnnUrl = static function (array $overrides) use ($category, $search, $page): string {
    $q = array_merge([
        'category' => $category,
        'q'        => $search,
        'page'     => $page,
    ], $overrides);
    $cleanQ = [];
    foreach ($q as $k => $v) {
        if ($v === '' || $v === null || ($k === 'page' && (int) $v <= 1)) {
            continue;
        }
        $cleanQ[$k] = $v;
    }
    return BASE_URL . 'announcements.php' . (!empty($cleanQ) ? '?' . http_build_query($cleanQ) : '');
};

$publicNavActive = 'announcements';
$publicPageTitle = 'Announcements & Advisories';
$publicPageDesc  = 'Official public announcements, advisories, workshops, and policy memos issued by the ZPPSU Intellectual Property Office.';

$homeUrl = BASE_URL . 'index.php' . (is_logged_in() ? '?view=home' : '');

require_once __DIR__ . '/includes/public_head.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main id="main-content" tabindex="-1">
    <section class="pub-subhero">
        <div class="pub-container">
            <nav class="pub-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= $homeUrl ?>">Home</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page">Announcements &amp; Advisories</span>
            </nav>
            <h1 class="pub-subhero-title">News, Announcements &amp; Advisories</h1>
            <p class="pub-subhero-desc">
                Official public notices, filing schedules, events, and institutional memos published by the
                ZPPSU Intellectual Property Office.
            </p>
        </div>
    </section>

    <section class="pub-section pub-bg-paper" aria-label="Announcements directory">
        <div class="pub-container">
            <!-- Filter & Search Bar -->
            <div class="pub-filter-bar">
                <div class="pub-filter-tabs" role="navigation" aria-label="Filter announcements by category">
                    <a href="<?= clean($buildAnnUrl(['category' => '', 'page' => 1])) ?>" class="pub-filter-tab <?= $category === '' ? 'is-active' : '' ?>" <?= $category === '' ? 'aria-current="page"' : '' ?>>
                        All <span class="pub-tab-cnt"><?= (int) $totalAll ?></span>
                    </a>
                    <?php foreach ($catCounts as $catName => $cnt): ?>
                        <a href="<?= clean($buildAnnUrl(['category' => $catName, 'page' => 1])) ?>" class="pub-filter-tab <?= $category === $catName ? 'is-active' : '' ?>" <?= $category === $catName ? 'aria-current="page"' : '' ?>>
                            <?= clean($catName) ?> <span class="pub-tab-cnt"><?= (int) $cnt ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>

                <form method="GET" action="<?= BASE_URL ?>announcements.php" class="pub-search-form" role="search">
                    <?php if ($category !== ''): ?>
                        <input type="hidden" name="category" value="<?= clean($category) ?>">
                    <?php endif; ?>
                    <label for="annSearchInput" class="pub-sr-only">Search announcements</label>
                    <input
                        type="search"
                        id="annSearchInput"
                        name="q"
                        class="pub-input"
                        value="<?= clean($search) ?>"
                        placeholder="Search notice title or keyword…"
                        autocomplete="off"
                    >
                    <button type="submit" class="pub-btn pub-btn-primary pub-btn-sm">
                        <i data-lucide="search" aria-hidden="true"></i>
                        <span>Search</span>
                    </button>
                    <?php if ($search !== '' || $category !== ''): ?>
                        <a href="<?= BASE_URL ?>announcements.php" class="pub-btn pub-btn-outline pub-btn-sm">Reset</a>
                    <?php endif; ?>
                </form>
            </div>

            <div class="pub-results-meta">
                Showing <strong><?= count($records) ?></strong> of <strong><?= $totalMatch ?></strong>
                published announcement<?= $totalMatch === 1 ? '' : 's' ?>
                <?php if ($category !== ''): ?>in <strong><?= clean($category) ?></strong><?php endif; ?>
                <?php if ($search !== ''): ?>matching &ldquo;<?= clean($search) ?>&rdquo;<?php endif; ?>.
            </div>

            <?php if (empty($records)): ?>
                <div class="pub-empty-box">
                    <i data-lucide="newspaper" aria-hidden="true"></i>
                    <h2 style="margin:8px 0 6px;font-size:1.15rem;">No Matching Announcements</h2>
                    <p>
                        <?php if ($search !== '' || $category !== ''): ?>
                            No published notices matched your filter criteria. Try resetting your search.
                        <?php else: ?>
                            There are currently no active announcements published. Please check back later.
                        <?php endif; ?>
                    </p>
                    <?php if ($search !== '' || $category !== ''): ?>
                        <a href="<?= BASE_URL ?>announcements.php" class="pub-btn pub-btn-outline pub-btn-sm" style="margin-top:14px;">Show All Announcements</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="pub-archive-grid">
                    <?php foreach ($records as $ann): ?>
                        <article class="pub-archive-card">
                            <a href="<?= BASE_URL ?>announcement.php?id=<?= (int) $ann['announcement_id'] ?>" class="pub-archive-media" aria-label="Read full announcement: <?= clean($ann['title']) ?>">
                                <?php if (!empty($ann['image_url'])):
                                    [$iw, $ih] = public_image_dimensions($ann['image_path'], 640, 400);
                                ?>
                                    <img
                                        src="<?= clean($ann['image_url']) ?>"
                                        alt="<?= clean($ann['title']) ?>"
                                        width="<?= $iw ?>"
                                        height="<?= $ih ?>"
                                        loading="lazy"
                                        decoding="async"
                                    >
                                <?php else: ?>
                                    <div class="pub-notice-plaque is-card">
                                        <img src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png" alt="" width="48" height="48" loading="lazy" decoding="async">
                                        <span class="pub-plaque-office">ZPPSU-IPO Official Notice</span>
                                        <span class="pub-plaque-date"><?= clean(format_date($ann['posted_at'], 'M d, Y')) ?></span>
                                    </div>
                                <?php endif; ?>
                            </a>
                            <div class="pub-archive-body">
                                <div class="pub-news-meta">
                                    <span class="pub-tag"><?= clean($ann['category']) ?></span>
                                    <time datetime="<?= date('Y-m-d', strtotime((string) $ann['posted_at'])) ?>">
                                        <?= clean(format_date($ann['posted_at'], 'F d, Y')) ?>
                                    </time>
                                </div>
                                <h2 class="pub-archive-title">
                                    <a href="<?= BASE_URL ?>announcement.php?id=<?= (int) $ann['announcement_id'] ?>">
                                        <?= clean($ann['title']) ?>
                                    </a>
                                </h2>
                                <p class="pub-archive-excerpt"><?= clean(announcement_excerpt((string) $ann['content'], 165)) ?></p>
                                <div class="pub-archive-foot">
                                    <span class="pub-archive-author"><?= clean($ann['author_name']) ?></span>
                                    <a href="<?= BASE_URL ?>announcement.php?id=<?= (int) $ann['announcement_id'] ?>" class="pub-text-action pub-text-action-sm">
                                        <span>Read More</span>
                                        <i data-lucide="arrow-right" aria-hidden="true"></i>
                                    </a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <?php if ($totalPages > 1): ?>
                    <nav class="pub-pagination" aria-label="Announcements pagination">
                        <?php if ($page > 1): ?>
                            <a href="<?= clean($buildAnnUrl(['page' => $page - 1])) ?>" class="pub-page-link">Previous</a>
                        <?php else: ?>
                            <span class="pub-page-link is-disabled" aria-disabled="true">Previous</span>
                        <?php endif; ?>

                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <a
                                href="<?= clean($buildAnnUrl(['page' => $p])) ?>"
                                class="pub-page-link <?= $p === $page ? 'is-active' : '' ?>"
                                <?= $p === $page ? 'aria-current="page"' : '' ?>
                            ><?= $p ?></a>
                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="<?= clean($buildAnnUrl(['page' => $page + 1])) ?>" class="pub-page-link">Next</a>
                        <?php else: ?>
                            <span class="pub-page-link is-disabled" aria-disabled="true">Next</span>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
