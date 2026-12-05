<?php
/**
 * announcement.php
 * -----------------------------------------------------------------
 * Individual Public Announcement Detail Page (`announcement.php?id=X`).
 * Strictly serves active published records (`is_active = 1`); returns
 * HTTP 404 with a clean institutional notice for hidden/missing IDs.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/public_helpers.php';

$publicSiteCfg     = get_public_site_config($conn);
$publicNavServices = get_ip_service_catalog($conn);

$annId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$announcement = get_published_announcement_by_id($conn, $annId);

$allActive = get_published_announcements($conn, null);
$prevAnn = null;
$nextAnn = null;
$otherRecent = [];

if ($announcement !== null) {
    foreach ($allActive as $i => $row) {
        if ((int) $row['announcement_id'] === $annId) {
            // Ordered newest -> oldest
            $nextAnn = ($i > 0) ? $allActive[$i - 1] : null;
            $prevAnn = ($i + 1 < count($allActive)) ? $allActive[$i + 1] : null;
        } elseif (count($otherRecent) < 4) {
            $otherRecent[] = $row;
        }
    }
} else {
    http_response_code(404);
    $otherRecent = array_slice($allActive, 0, 4);
}

$publicNavActive = 'announcements';
$publicPageTitle = $announcement ? $announcement['title'] : 'Announcement Not Found';
$publicPageDesc  = $announcement
    ? announcement_excerpt((string) $announcement['content'], 160)
    : 'The requested official announcement could not be found or is no longer published.';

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
                <a href="<?= BASE_URL ?>announcements.php">Announcements</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page"><?= $announcement ? 'Notice #' . (int) $announcement['announcement_id'] : 'Not Found' ?></span>
            </nav>

            <?php if ($announcement): ?>
                <div class="pub-article-head-meta">
                    <span class="pub-subhero-tag"><?= clean($announcement['category']) ?></span>
                    <time datetime="<?= date('Y-m-d', strtotime((string) $announcement['posted_at'])) ?>">
                        Published <?= clean(format_date($announcement['posted_at'], 'F d, Y · g:i A')) ?>
                    </time>
                    <span aria-hidden="true">&middot;</span>
                    <span>Issued by <?= clean($announcement['author_name']) ?></span>
                </div>
                <h1 class="pub-subhero-title"><?= clean($announcement['title']) ?></h1>
            <?php else: ?>
                <h1 class="pub-subhero-title">Announcement Not Available</h1>
                <p class="pub-subhero-desc">
                    The requested announcement does not exist, has been unpublished, or was removed by the administrator.
                </p>
            <?php endif; ?>
        </div>
    </section>

    <div class="pub-section pub-bg-paper">
        <div class="pub-container pub-article-layout">
            <div class="pub-article-main">
                <?php if (!$announcement): ?>
                    <div class="pub-empty-box">
                        <i data-lucide="file-x" aria-hidden="true"></i>
                        <h2 style="margin:8px 0 6px;font-size:1.2rem;">Record Unavailable (404)</h2>
                        <p>Only active, published official notices are accessible on the public website.</p>
                        <div class="pub-btn-row" style="justify-content:center;margin-top:16px;">
                            <a href="<?= BASE_URL ?>announcements.php" class="pub-btn pub-btn-primary">Browse Published Notices</a>
                            <a href="<?= $homeUrl ?>" class="pub-btn pub-btn-outline">Return Home</a>
                        </div>
                    </div>
                <?php else: ?>
                    <article class="pub-doc-panel pub-article-sheet">
                        <?php if (!empty($announcement['image_url'])):
                            [$aw, $ah] = public_image_dimensions($announcement['image_path'], 1200, 675);
                        ?>
                            <figure class="pub-article-figure">
                                <img
                                    src="<?= clean($announcement['image_url']) ?>"
                                    alt="<?= clean($announcement['title']) ?>"
                                    width="<?= $aw ?>"
                                    height="<?= $ah ?>"
                                    fetchpriority="high"
                                    decoding="async"
                                >
                                <figcaption>
                                    <span>Official attached image &middot; <?= clean($announcement['category']) ?></span>
                                    <a href="<?= clean($announcement['image_url']) ?>" target="_blank" rel="noopener noreferrer">Open full image</a>
                                </figcaption>
                            </figure>
                        <?php endif; ?>

                        <div class="pub-article-body">
                            <?= nl2br(clean((string) $announcement['content'])) ?>
                        </div>

                        <footer class="pub-article-foot">
                            <dl class="pub-article-sig">
                                <div>
                                    <dt>Issuing Office</dt>
                                    <dd>ZPPSU Intellectual Property Office</dd>
                                </div>
                                <div>
                                    <dt>Posted By</dt>
                                    <dd><?= clean($announcement['author_name']) ?></dd>
                                </div>
                                <div>
                                    <dt>Reference ID</dt>
                                    <dd><code>ANN-<?= sprintf('%04d', (int) $announcement['announcement_id']) ?></code></dd>
                                </div>
                                <div>
                                    <dt>Date Published</dt>
                                    <dd><?= clean(format_date($announcement['posted_at'], 'F d, Y')) ?></dd>
                                </div>
                            </dl>

                            <div class="pub-article-actions pub-no-print">
                                <a href="<?= BASE_URL ?>announcements.php" class="pub-btn pub-btn-outline pub-btn-sm">
                                    <i data-lucide="arrow-left" aria-hidden="true"></i>
                                    <span>All Announcements</span>
                                </a>
                                <button type="button" class="pub-btn pub-btn-ghost pub-btn-sm" data-print-page>
                                    <i data-lucide="printer" aria-hidden="true"></i>
                                    <span>Print Notice</span>
                                </button>
                            </div>
                        </footer>
                    </article>

                    <?php if ($prevAnn || $nextAnn): ?>
                        <nav class="pub-article-pager pub-no-print" aria-label="Adjacent announcements">
                            <?php if ($prevAnn): ?>
                                <a href="<?= BASE_URL ?>announcement.php?id=<?= (int) $prevAnn['announcement_id'] ?>" class="pub-pager-link">
                                    <span class="pub-pager-dir">&larr; Earlier Notice</span>
                                    <strong><?= clean(mb_strimwidth($prevAnn['title'], 0, 72, '…')) ?></strong>
                                </a>
                            <?php else: ?>
                                <span></span>
                            <?php endif; ?>
                            <?php if ($nextAnn): ?>
                                <a href="<?= BASE_URL ?>announcement.php?id=<?= (int) $nextAnn['announcement_id'] ?>" class="pub-pager-link is-next">
                                    <span class="pub-pager-dir">Newer Notice &rarr;</span>
                                    <strong><?= clean(mb_strimwidth($nextAnn['title'], 0, 72, '…')) ?></strong>
                                </a>
                            <?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- Sidebar: Recent Published Notices + Contact Box -->
            <aside class="pub-article-aside pub-no-print" aria-label="Recent announcements and office contact">
                <div class="pub-doc-rail-card">
                    <div class="pub-doc-rail-title">Recent Official Notices</div>
                    <?php if (empty($otherRecent)): ?>
                        <p style="font-size:0.875rem;color:var(--pub-muted);margin:0;">No other active announcements at this time.</p>
                    <?php else: ?>
                        <ul class="pub-side-news-list">
                            <?php foreach ($otherRecent as $r): ?>
                                <li>
                                    <a href="<?= BASE_URL ?>announcement.php?id=<?= (int) $r['announcement_id'] ?>">
                                        <span class="pub-side-news-date"><?= clean(format_date($r['posted_at'], 'M d, Y')) ?> &middot; <?= clean($r['category']) ?></span>
                                        <strong><?= clean($r['title']) ?></strong>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <div class="pub-doc-rail-foot">
                        <a href="<?= BASE_URL ?>announcements.php" class="pub-text-action pub-text-action-sm">
                            <span>View Full Archive</span>
                            <i data-lucide="arrow-right" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>

                <div class="pub-doc-rail-card" style="margin-top:16px;">
                    <div class="pub-doc-rail-title">Need Assistance?</div>
                    <p style="font-size:0.875rem;color:var(--pub-muted);margin:0 0 10px;line-height:1.55;">
                        Contact the ZPPSU Intellectual Property Office for clarification regarding this notice.
                    </p>
                    <p style="font-size:0.875rem;margin:0 0 6px;">
                        <a href="mailto:<?= clean($publicSiteCfg['site_email']) ?>" style="color:var(--pub-green);font-weight:600;"><?= clean($publicSiteCfg['site_email']) ?></a>
                    </p>
                    <p style="font-size:0.8125rem;color:var(--pub-muted);margin:0;"><?= clean($publicSiteCfg['office_hours']) ?></p>
                </div>
            </aside>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
