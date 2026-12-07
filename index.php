<?php
/**
 * index.php
 * -----------------------------------------------------------------
 * ZPPSU Intellectual Property Office — Public Institutional Website
 * Official Philippine state-university / government portal inspired
 * by IPOPHL (ipophil.gov.ph) and USWDS government typography
 * (Merriweather + Public Sans + IBM Plex Mono).
 *
 * Section Order:
 *  1. Dynamic Hero Announcement Carousel (`is_active = 1`)
 *  2. e-Services Quick-Access Bar & Live Registry Counts
 *  3. Mission, Vision, Institutional Identity & University Leadership
 *  4. Intellectual Property Filing Services (`application_types`)
 *  5. News, Announcements & Advisories
 *  6. Application Process & Eligibility
 *  7. Important Filing Guidelines & FAQs
 *  8. Contact Office & Portal Access
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/public_helpers.php';

// Preserve existing route rule: signed-in users go to their portal unless viewing public home explicitly
if (is_logged_in() && !isset($_GET['view'])) {
    redirect(role_home($_SESSION['role_name']));
}

$publicSiteCfg       = get_public_site_config($conn);
$publicNavServices   = get_ip_service_catalog($conn);
$heroAnnouncements   = get_published_announcements($conn, null); // ALL active published records for carousel
$recentAnnouncements = array_slice($heroAnnouncements, 0, 5);
$totalHeroSlides     = count($heroAnnouncements);

$campusFallbackUrl = BASE_URL . 'assets/images/zppsu_campus_ict.jpg';
$publicPreloadImage = ($totalHeroSlides > 0 && !empty($heroAnnouncements[0]['image_url']))
    ? $heroAnnouncements[0]['image_url']
    : $campusFallbackUrl;

$publicNavActive = 'home';
$publicPageTitle = '';
$publicPageDesc  = 'Official Intellectual Property Office portal of Zamboanga Peninsula Polytechnic State University (ZPPSU). Submit and track patent, utility model, industrial design, trademark, and copyright filings under RA 8293.';

$portalFileUrl  = is_logged_in() ? (BASE_URL . role_home($_SESSION['role_name'])) : (BASE_URL . 'register.php');
$portalTrackUrl = is_logged_in() ? (BASE_URL . role_home($_SESSION['role_name'])) : (BASE_URL . 'login.php');

require_once __DIR__ . '/includes/public_head.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main id="main-content" tabindex="-1">

    <!-- ================================================================
         SECTION 1 — HERO: EDITORIAL ANNOUNCEMENT HUB & CAROUSEL
         Inspired by IPOPHL, UP.edu.ph (70/30 slider + notices board),
         WIPO ULF primary banners, and USWDS editorial newsprint stages:
          - Wide landscape uploads (ratio >= 1.35) -> full-bleed 16:9 banner
          - Square/portrait uploads & 1:1 campus photo -> flush edge-to-edge
            two-pane editorial card (zero floating sticker margins or voids)
          - Synchronized right-hand Official Notices board for direct access
         ================================================================ -->
    <section
        class="pub-hero-band"
        id="heroAnnouncementCarousel"
        aria-roledescription="carousel"
        aria-label="Official Announcements and Advisories"
        data-slide-count="<?= max(1, $totalHeroSlides) ?>"
        data-autoplay-ms="6500"
    >
        <div class="pub-container">
            <div class="pub-hero-hub <?= $totalHeroSlides === 0 ? 'is-single-col' : '' ?>">
                <!-- Primary Left Stage (~71%): Dynamic Announcement Carousel -->
                <div class="pub-hero-stage">
                    <div class="pub-carousel-viewport">
                        <div class="pub-carousel-track" id="heroCarouselTrack">
                            <?php if ($totalHeroSlides > 0): ?>
                                <?php foreach ($heroAnnouncements as $idx => $ann):
                                    $annId       = (int) $ann['announcement_id'];
                                    $hasCustom   = !empty($ann['image_url']);
                                    $slideImgUrl = $hasCustom ? $ann['image_url'] : $campusFallbackUrl;
                                    $slideRel    = $hasCustom ? (string) $ann['image_path'] : 'assets/images/zppsu_campus_ict.jpg';
                                    [$imgW, $imgH] = public_image_dimensions($slideRel, 1024, 1024);
                                    $imgRatio    = $imgW / max(1, $imgH);
                                    $isWideBleed = $hasCustom && ($imgRatio >= 1.35);
                                    $isPortrait  = $hasCustom && ($imgRatio < 0.85);
                                    $slideAlt    = $hasCustom
                                        ? ('Announcement image: ' . $ann['title'])
                                        : 'Information and Communication Technology Building at Zamboanga Peninsula Polytechnic State University';
                                    $excerpt     = announcement_excerpt((string) $ann['content'], 185);
                                    $isFirst     = ($idx === 0);
                                    $headingTag  = $isFirst ? 'h1' : 'h2';
                                    $pubDateIso  = date('Y-m-d', strtotime((string) $ann['posted_at']));
                                    $pubDateFmt  = format_date($ann['posted_at'], 'F d, Y');
                                    $slideClass  = $isWideBleed
                                        ? 'is-wide-bleed has-uploaded-img'
                                        : ('is-framed-slide ' . ($hasCustom ? 'has-uploaded-img' : 'is-campus-backdrop'));
                                ?>
                                    <article
                                        class="pub-carousel-slide <?= $isFirst ? 'is-active' : '' ?> <?= $slideClass ?>"
                                        role="group"
                                        aria-roledescription="slide"
                                        aria-label="Slide <?= $idx + 1 ?> of <?= $totalHeroSlides ?>: <?= clean($ann['title']) ?>"
                                        aria-hidden="<?= $isFirst ? 'false' : 'true' ?>"
                                        data-slide-index="<?= $idx ?>"
                                        data-announcement-id="<?= $annId ?>"
                                    >
                                        <?php if ($isWideBleed): ?>
                                            <!-- Wide landscape uploaded photo: crisp full-bleed 16:9 stage -->
                                            <img
                                                src="<?= clean($slideImgUrl) ?>"
                                                alt="<?= clean($slideAlt) ?>"
                                                width="<?= $imgW ?>"
                                                height="<?= $imgH ?>"
                                                class="pub-slide-img"
                                                <?= $isFirst ? 'fetchpriority="high" loading="eager"' : 'loading="lazy"' ?>
                                                decoding="async"
                                            >
                                            <div class="pub-slide-scrim" aria-hidden="true"></div>

                                            <div class="pub-slide-overlay-copy">
                                                <div class="pub-slide-meta">
                                                    <span class="pub-slide-cat"><?= clean($ann['category']) ?></span>
                                                    <time class="pub-slide-date" datetime="<?= clean($pubDateIso) ?>"><?= clean($pubDateFmt) ?></time>
                                                </div>

                                                <<?= $headingTag ?> class="pub-hero-title"><?= clean($ann['title']) ?></<?= $headingTag ?>>

                                                <?php if ($excerpt !== ''): ?>
                                                    <p class="pub-hero-summary"><?= clean($excerpt) ?></p>
                                                <?php endif; ?>

                                                <div class="pub-hero-actions">
                                                    <a href="<?= BASE_URL ?>announcement.php?id=<?= $annId ?>" class="pub-btn pub-btn-hero-light">
                                                        <span>Read More</span>
                                                        <i data-lucide="arrow-right" aria-hidden="true"></i>
                                                    </a>
                                                    <a href="<?= BASE_URL ?>announcements.php" class="pub-btn pub-btn-hero-ghost">
                                                        <span>All Announcements</span>
                                                    </a>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <!-- Square/portrait upload or 1:1 campus photo: flush two-pane newsroom card -->
                                            <div class="pub-slide-split">
                                                <div class="pub-slide-media-pane <?= $isPortrait ? 'is-contain' : '' ?>">
                                                    <img
                                                        src="<?= clean($slideImgUrl) ?>"
                                                        alt="<?= clean($slideAlt) ?>"
                                                        width="<?= $imgW ?>"
                                                        height="<?= $imgH ?>"
                                                        class="pub-slide-split-img"
                                                        <?= $isFirst ? 'fetchpriority="high" loading="eager"' : 'loading="lazy"' ?>
                                                        decoding="async"
                                                    >
                                                    <?php if (!$hasCustom): ?>
                                                        <span class="pub-media-credit">ZPPSU ICT Building &middot; Main Campus</span>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="pub-slide-text-pane">
                                                    <div class="pub-slide-office-tag">
                                                        <span>ZPPSU-IPO &middot; Ref. ANN-<?= sprintf('%04d', $annId) ?></span>
                                                    </div>

                                                    <div class="pub-slide-meta is-light">
                                                        <span class="pub-tag"><?= clean($ann['category']) ?></span>
                                                        <time datetime="<?= clean($pubDateIso) ?>"><?= clean($pubDateFmt) ?></time>
                                                    </div>

                                                    <<?= $headingTag ?> class="pub-hero-title is-dark"><?= clean($ann['title']) ?></<?= $headingTag ?>>

                                                    <?php if ($excerpt !== ''): ?>
                                                        <p class="pub-hero-summary is-dark"><?= clean($excerpt) ?></p>
                                                    <?php endif; ?>

                                                    <div class="pub-slide-author">
                                                        <i data-lucide="building-2" aria-hidden="true"></i>
                                                        <span>Issued by <?= clean($ann['author_name']) ?></span>
                                                    </div>

                                                    <div class="pub-hero-actions">
                                                        <a href="<?= BASE_URL ?>announcement.php?id=<?= $annId ?>" class="pub-btn pub-btn-primary">
                                                            <span>Read Full Notice</span>
                                                            <i data-lucide="arrow-right" aria-hidden="true"></i>
                                                        </a>
                                                        <a href="<?= BASE_URL ?>announcements.php" class="pub-btn pub-btn-outline">
                                                            <span>All Notices</span>
                                                        </a>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <!-- Graceful fallback slide when 0 active announcements exist -->
                                <article
                                    class="pub-carousel-slide is-active is-framed-slide is-campus-backdrop"
                                    role="group"
                                    aria-roledescription="slide"
                                    aria-label="Official institutional portal banner"
                                    aria-hidden="false"
                                    data-slide-index="0"
                                >
                                    <div class="pub-slide-split">
                                        <div class="pub-slide-media-pane">
                                            <img
                                                src="<?= clean($campusFallbackUrl) ?>"
                                                alt="Information and Communication Technology Building at Zamboanga Peninsula Polytechnic State University"
                                                width="1024"
                                                height="1024"
                                                class="pub-slide-split-img"
                                                fetchpriority="high"
                                                loading="eager"
                                                decoding="async"
                                            >
                                            <span class="pub-media-credit">ZPPSU ICT Building &middot; Main Campus</span>
                                        </div>
                                        <div class="pub-slide-text-pane">
                                            <div class="pub-slide-office-tag"><span>Republic Act No. 8293 &middot; Official Portal</span></div>
                                            <h1 class="pub-hero-title is-dark">ZPPSU Intellectual Property Office</h1>
                                            <p class="pub-hero-summary is-dark">
                                                Official online filing, screening, and technical examination registry for
                                                Zamboanga Peninsula Polytechnic State University inventors, authors, and researchers.
                                            </p>
                                            <div class="pub-hero-actions">
                                                <a href="<?= $portalFileUrl ?>" class="pub-btn pub-btn-primary">
                                                    <span>File Application</span>
                                                    <i data-lucide="arrow-right" aria-hidden="true"></i>
                                                </a>
                                                <a href="<?= BASE_URL ?>services.php" class="pub-btn pub-btn-outline">
                                                    <span>Browse Services</span>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </article>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($totalHeroSlides > 1): ?>
                        <!-- Integrated Institutional Control Bar (always visible, never stranded at screen edge) -->
                        <div class="pub-stage-bar" role="group" aria-label="Carousel slide controls">
                            <div class="pub-stage-bar-left">
                                <button type="button" class="pub-stage-btn" id="heroPrevBtn" aria-label="Previous announcement slide">
                                    <i data-lucide="chevron-left" aria-hidden="true"></i>
                                </button>
                                <button type="button" class="pub-stage-btn" id="heroNextBtn" aria-label="Next announcement slide">
                                    <i data-lucide="chevron-right" aria-hidden="true"></i>
                                </button>
                                <button
                                    type="button"
                                    class="pub-stage-btn"
                                    id="heroPauseBtn"
                                    aria-pressed="false"
                                    aria-label="Pause automatic announcement rotation"
                                    title="Pause auto-rotation"
                                >
                                    <span data-icon-pause style="display:inline-flex;align-items:center;"><i data-lucide="pause" aria-hidden="true"></i></span>
                                    <span data-icon-play hidden style="display:inline-flex;align-items:center;"><i data-lucide="play" aria-hidden="true"></i></span>
                                </button>
                                <span class="pub-stage-counter" id="heroSlideCounter">01 / <?= sprintf('%02d', $totalHeroSlides) ?></span>
                            </div>

                            <div class="pub-carousel-dots" id="heroCarouselDots" role="tablist" aria-label="Select announcement slide">
                                <?php foreach ($heroAnnouncements as $idx => $ann): ?>
                                    <button
                                        type="button"
                                        class="pub-carousel-dot <?= $idx === 0 ? 'is-active' : '' ?>"
                                        role="tab"
                                        aria-selected="<?= $idx === 0 ? 'true' : 'false' ?>"
                                        aria-label="Go to slide <?= $idx + 1 ?>: <?= clean(mb_strimwidth($ann['title'], 0, 50, '…')) ?>"
                                        data-slide-to="<?= $idx ?>"
                                    ></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($totalHeroSlides > 0): ?>
                    <!-- Right Rail (~29%): Fixed Official Notices & Advisories Bulletin Board (UP.edu.ph / IPOPHL pattern) -->
                    <aside class="pub-hero-bulletin" aria-label="Official notices index">
                        <div class="pub-bulletin-head">
                            <span class="pub-bulletin-title">
                                <i data-lucide="newspaper" aria-hidden="true"></i>
                                <span>Official Notices</span>
                            </span>
                            <span class="pub-bulletin-count"><?= $totalHeroSlides ?> Published</span>
                        </div>

                        <ol class="pub-bulletin-list">
                            <?php foreach ($heroAnnouncements as $idx => $ann): ?>
                                <li>
                                    <button
                                        type="button"
                                        class="pub-bulletin-btn <?= $idx === 0 ? 'is-active' : '' ?>"
                                        data-slide-to="<?= $idx ?>"
                                        aria-current="<?= $idx === 0 ? 'true' : 'false' ?>"
                                    >
                                        <span class="pub-bulletin-idx"><?= sprintf('%02d', $idx + 1) ?></span>
                                        <span class="pub-bulletin-copy">
                                            <span class="pub-bulletin-meta">
                                                <?= clean($ann['category']) ?> &middot; <?= clean(format_date($ann['posted_at'], 'M d, Y')) ?>
                                            </span>
                                            <strong class="pub-bulletin-name"><?= clean($ann['title']) ?></strong>
                                        </span>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ol>

                        <div class="pub-bulletin-foot">
                            <a href="<?= BASE_URL ?>announcements.php" class="pub-text-action pub-text-action-sm">
                                <span>View All Announcements</span>
                                <i data-lucide="arrow-right" aria-hidden="true"></i>
                            </a>
                            <a href="<?= $portalFileUrl ?>" class="pub-bulletin-portal-link">
                                <span><?= is_logged_in() ? 'Open Portal' : 'File Application' ?></span>
                            </a>
                        </div>
                    </aside>
                <?php endif; ?>
            </div>
        </div>

        <div class="pub-sr-only" id="heroCarouselStatus" aria-live="polite" aria-atomic="true"></div>
    </section>

    <!-- ================================================================
         SECTION 2 — e-SERVICES QUICK-ACCESS BAR & LIVE REGISTRY COUNTS
         ================================================================ -->
    <section class="pub-quickbar" id="quick-access" aria-label="Quick portal services and registry overview">
        <div class="pub-container">
            <div class="pub-quickbar-grid">
                <a href="<?= $portalFileUrl ?>" class="pub-quick-item">
                    <span class="pub-icon-flat" aria-hidden="true"><i data-lucide="file-text"></i></span>
                    <span>
                        <strong>File an IP Application</strong>
                        <small>Register &amp; submit PDF disclosures</small>
                    </span>
                    <i data-lucide="chevron-right" class="pub-quick-go" aria-hidden="true"></i>
                </a>
                <a href="<?= $portalTrackUrl ?>" class="pub-quick-item">
                    <span class="pub-icon-flat" aria-hidden="true"><i data-lucide="search"></i></span>
                    <span>
                        <strong>Application Tracking</strong>
                        <small>Sign in to monitor <?= date('Y') ?>-NNN status</small>
                    </span>
                    <i data-lucide="chevron-right" class="pub-quick-go" aria-hidden="true"></i>
                </a>
                <a href="<?= BASE_URL ?>services.php" class="pub-quick-item">
                    <span class="pub-icon-flat" aria-hidden="true"><i data-lucide="library"></i></span>
                    <span>
                        <strong>IP Protection Categories</strong>
                        <small><?= (int) $publicSiteCfg['stat_categories'] ?> active statutory filing tracks</small>
                    </span>
                    <i data-lucide="chevron-right" class="pub-quick-go" aria-hidden="true"></i>
                </a>
                <a href="<?= BASE_URL ?>announcements.php" class="pub-quick-item">
                    <span class="pub-icon-flat" aria-hidden="true"><i data-lucide="newspaper"></i></span>
                    <span>
                        <strong>Advisories &amp; Notices</strong>
                        <small><?= (int) $publicSiteCfg['stat_announcements'] ?> active public issuance<?= $publicSiteCfg['stat_announcements'] === 1 ? '' : 's' ?></small>
                    </span>
                    <i data-lucide="chevron-right" class="pub-quick-go" aria-hidden="true"></i>
                </a>
            </div>
        </div>
        <div class="pub-metrics-band">
            <div class="pub-container">
                <dl class="pub-metrics-strip is-compact" aria-label="Live institutional registry statistics">
                    <div class="pub-metric">
                        <dd class="pub-metric-val"><?= number_format($publicSiteCfg['stat_total_apps']) ?></dd>
                        <dt class="pub-metric-lbl">Recorded IP Applications</dt>
                    </div>
                    <div class="pub-metric">
                        <dd class="pub-metric-val"><?= number_format($publicSiteCfg['stat_approved_apps']) ?></dd>
                        <dt class="pub-metric-lbl">Approved &amp; Registered Works</dt>
                    </div>
                    <div class="pub-metric">
                        <dd class="pub-metric-val"><?= number_format($publicSiteCfg['stat_categories']) ?></dd>
                        <dt class="pub-metric-lbl">Active IP Service Categories</dt>
                    </div>
                    <div class="pub-metric">
                        <dd class="pub-metric-val"><?= number_format($publicSiteCfg['stat_colleges']) ?></dd>
                        <dt class="pub-metric-lbl">Colleges &amp; Offices Served</dt>
                    </div>
                </dl>
            </div>
        </div>
    </section>

    <!-- ================================================================
         SECTION 3 — MISSION, VISION, INSTITUTIONAL OVERVIEW & LEADERSHIP
         Prominent Mission & Vision statements directly in Section 3,
         paired with exact-proportion 1:1 ZPPSU ICT Building photo and
         exact-proportion 3:2 University President Dr. Nelson P. Cabral graphic.
         ================================================================ -->
    <section class="pub-section pub-bg-white" id="mission-vision" aria-labelledby="mvHeading">
        <div class="pub-container" id="about">
            <div class="pub-section-head">
                <div>
                    <span class="pub-eyebrow">Mission &amp; Vision</span>
                    <h2 id="mvHeading" class="pub-h2">Institutional Mandate, Mission &amp; Vision</h2>
                    <p class="pub-lead">
                        Official guiding statements of the Zamboanga Peninsula Polytechnic State University
                        Intellectual Property Office under Republic Act No. 8293.
                    </p>
                </div>
                <a href="<?= BASE_URL ?>about.php" class="pub-link-more">
                    <span>Read Full About Page</span>
                    <i data-lucide="arrow-right" aria-hidden="true"></i>
                </a>
            </div>

            <!-- Primary Mission & Vision Panels -->
            <div class="pub-mv-cards">
                <article class="pub-mv-card">
                    <div class="pub-mv-card-head">
                        <span class="pub-icon-flat" aria-hidden="true"><i data-lucide="landmark"></i></span>
                        <h3>Our Mission</h3>
                    </div>
                    <p>
                        To safeguard and promote the intellectual creations of ZPPSU students, faculty, and staff
                        through efficient, transparent, and accessible digital IP registration services.
                    </p>
                </article>
                <article class="pub-mv-card">
                    <div class="pub-mv-card-head">
                        <span class="pub-icon-flat" aria-hidden="true"><i data-lucide="eye"></i></span>
                        <h3>Our Vision</h3>
                    </div>
                    <p>
                        A polytechnic state university where every research breakthrough, engineering prototype,
                        and original work is protected, valued, and ready for real-world impact.
                    </p>
                </article>
            </div>

            <!-- Static Institutional Campus Overview (1:1 true proportion — zero cropping) -->
            <div class="pub-campus-banner">
                <figure class="pub-campus-media">
                    <img
                        src="<?= BASE_URL ?>assets/images/zppsu_campus_ict.jpg"
                        alt="Information and Communication Technology Building facade at Zamboanga Peninsula Polytechnic State University, Baliwasan, Zamboanga City"
                        width="1024"
                        height="1024"
                        loading="lazy"
                        decoding="async"
                    >
                    <figcaption>
                        <span>ZPPSU Main Campus &middot; Information &amp; Communication Technology Building, R.T. Lim Blvd., Zamboanga City</span>
                    </figcaption>
                </figure>

                <div class="pub-campus-copy">
                    <img
                        src="<?= BASE_URL ?>assets/images/zppsu_wordmark.png"
                        alt="Zamboanga Peninsula Polytechnic State University"
                        width="268"
                        height="75"
                        class="pub-campus-wordmark"
                        loading="lazy"
                        decoding="async"
                    >
                    <h3 class="pub-h3-serif">One Institutional Registry for University Innovation</h3>
                    <p class="pub-prose">
                        The <strong>ZPPSU Intellectual Property Office (ZPPSU-IPO)</strong> serves as the university's
                        central digital registry for receiving invention disclosures, verifying applicant credentials,
                        coordinating technical evaluation, and maintaining official institutional records pursuant to
                        the Intellectual Property Code of the Philippines (<strong>RA 8293</strong>).
                    </p>
                    <div class="pub-func-block">
                        <h4 class="pub-mini-heading">
                            <i data-lucide="list-checks" aria-hidden="true"></i>
                            <span>Core Functions</span>
                        </h4>
                        <ul class="pub-check-list">
                            <li>Intake screening of standardized PDF disclosures and applicant account verification</li>
                            <li>Routing screened dockets to verified Technical Evaluators with workload transparency</li>
                            <li>Sequential tracking code issuance (<code><?= date('Y') ?>-NNN</code>) and timestamped audit trail</li>
                            <li>Official registry recording and printable registration certificate upon approval</li>
                        </ul>
                    </div>
                    <div class="pub-btn-row">
                        <a href="<?= BASE_URL ?>about.php#units" class="pub-btn pub-btn-outline pub-btn-sm">
                            <span><?= (int) $publicSiteCfg['stat_colleges'] ?> Colleges &amp; Offices Served</span>
                        </a>
                        <a href="<?= $portalFileUrl ?>" class="pub-btn pub-btn-primary pub-btn-sm">
                            <span>Create Applicant Account</span>
                            <i data-lucide="arrow-right" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Message from the University President (exact 3:2 ratio 1024x682 — uncropped) -->
            <div class="pub-leadership-band">
                <div class="pub-leadership-text">
                    <div class="pub-kicker-plain">Office of the University President</div>
                    <h3 class="pub-h3-serif">University Leadership Statement</h3>
                    <blockquote class="pub-blockquote">
                        <p>
                            &ldquo;At Zamboanga Peninsula Polytechnic State University, our mission is to empower
                            individuals to pursue knowledge, embrace diversity, and make a positive impact in the world.
                            As we navigate the ever-evolving landscape of higher education, we remain steadfast in our
                            commitment to excellence, innovation, and inclusivity. <strong>Un Sagwan, Un Layag</strong>.&rdquo;
                        </p>
                        <cite>&mdash; Dr. Nelson P. Cabral, University President</cite>
                    </blockquote>
                </div>

                <figure class="pub-leadership-figure">
                    <div class="pub-leadership-frame">
                        <img
                            src="<?= BASE_URL ?>assets/images/zppsu_president_cabral.jpg"
                            alt="Official quote graphic of ZPPSU University President Dr. Nelson P. Cabral stating the university mission: Un Sagwan, Un Layag."
                            width="1024"
                            height="682"
                            loading="lazy"
                            decoding="async"
                        >
                    </div>
                    <figcaption class="pub-leadership-caption">
                        <span><strong>Dr. Nelson P. Cabral</strong> &middot; University President</span>
                        <span class="pub-leadership-motto">Un Sagwan, Un Layag</span>
                    </figcaption>
                </figure>
            </div>
        </div>
    </section>

    <!-- ================================================================
         SECTION 3B — OFFICIAL IPO OBJECTIVES & SEMINAR-WRITESHOP GALLERY
         Side-by-side editorial layout: 7 official ZPPSU-IPO Objectives on
         the left, 4-photo auto-swiping (2s) event carousel on the right.
         ================================================================ -->
    <?php
    $ipoObjectives = [
        'Promote, preserve, encourage, and aid scientific investigation and research;',
        'Facilitate the transfer of technology from the university to the industry in order that research conducted at the University would benefit the public;',
        'Establish and maintain a fund for research and innovation;',
        'Enhance the prestige of the university as an academic research institution and member of society in pursuing the highest ideals of scholarship and teaching and by conferring the benefits of that scholarship and teaching on the university community and society;',
        'Encourage, assist, and provide mutually beneficial rewards to the University and members of the university community who transfer university intellectual property to the public through commercial channels under this IP Policy;',
        'Establish standards and determine the rights and obligations of the university and creators of intellectual property and allocation of stakeholder interest in a manner that is fair and equitable;',
        'Ensure compliance with applicable laws and regulations and enable the university to secure sponsored research funding at all levels of research.',
    ];
    $ipoGallerySlides = [
        [
            'src'     => BASE_URL . 'assets/images/ipo_writeshop_presentation.jpg',
            'w'       => 1024,
            'h'       => 768,
            'title'   => 'Patent & Utility Model Drafting Session',
            'venue'   => 'ZPPSU-IPO Technical Specification Writeshop · Zamboanga City',
            'alt'     => 'Resource speaker presenting a patent and utility model technical field specification during the ZPPSU-IPO Seminar-Writeshop.',
        ],
        [
            'src'     => BASE_URL . 'assets/images/ipo_writeshop_speakers.jpg',
            'w'       => 1024,
            'h'       => 768,
            'title'   => 'IPOPHL Resource Speakers & ZPPSU-IPO Officials',
            'venue'   => 'Seminar-Writeshop on Application & Protection of IP Rights · Grand Astoria Hotel',
            'alt'     => 'IPOPHL resource speakers and ZPPSU Intellectual Property Office officials receiving Certificates of Appreciation and Zamboanga vinta tokens.',
        ],
        [
            'src'     => BASE_URL . 'assets/images/ipo_writeshop_certificates.jpg',
            'w'       => 1024,
            'h'       => 768,
            'title'   => 'Faculty Inventors & Certificate Awarding',
            'venue'   => 'ZPPSU Faculty, Researchers & IPOPHL Experts · Grand Astoria Hotel',
            'alt'     => 'Group photo of ZPPSU faculty researchers and IPOPHL speakers proudly holding their IP Seminar-Writeshop certificates.',
        ],
        [
            'src'     => BASE_URL . 'assets/images/ipo_writeshop_participants.jpg',
            'w'       => 1024,
            'h'       => 853,
            'title'   => 'University-Wide IP Capacity Building',
            'venue'   => 'Seminar-Writeshop on Intellectual Property Rights · Zamboanga City',
            'alt'     => 'Opening group photo of ZPPSU Intellectual Property Office seminar-writeshop participants and invited IPOPHL resource speakers at Grand Astoria Hotel.',
        ],
    ];
    ?>
    <section class="pub-section pub-bg-paper" id="objectives" aria-labelledby="objectivesHeading">
        <div class="pub-container">
            <div class="pub-obj-layout">
                <!-- Left Column: Official ZPPSU IPO Objectives -->
                <div class="pub-obj-content">
                    <div class="pub-obj-header">
                        <img
                            src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png"
                            alt="ZPPSU Intellectual Property Office Seal"
                            width="48"
                            height="48"
                            class="pub-obj-seal"
                            loading="lazy"
                            decoding="async"
                        >
                        <div>
                            <div class="pub-kicker-plain">ZPPSU Intellectual Property Office</div>
                            <h2 id="objectivesHeading" class="pub-h2" style="margin-bottom:0;">IPO Objectives</h2>
                        </div>
                    </div>
                    <p class="pub-lead" style="margin-top:12px;margin-bottom:22px;">
                        Seven core institutional objectives guiding university research protection, technology transfer,
                        and fair creator stewardship under the ZPPSU Intellectual Property Policy.
                    </p>

                    <ol class="pub-obj-list">
                        <?php foreach ($ipoObjectives as $oIdx => $objText): ?>
                            <li class="pub-obj-item">
                                <span class="pub-obj-num" aria-hidden="true"><?= sprintf('%02d', $oIdx + 1) ?></span>
                                <span class="pub-obj-text"><?= clean($objText) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </div>

                <!-- Right Column: Editorial Event Photo Carousel (2-Second Instant Swipe) -->
                <div class="pub-obj-showcase">
                    <div
                        class="pub-obj-carousel"
                        id="ipoObjectivesCarousel"
                        role="region"
                        aria-roledescription="carousel"
                        aria-label="ZPPSU-IPO Seminar-Writeshop Photo Highlights"
                        data-autoplay-ms="2000"
                    >
                        <div class="pub-obj-viewport" id="objCarouselViewport">
                            <div class="pub-obj-track" id="objCarouselTrack">
                                <?php foreach ($ipoGallerySlides as $gIdx => $slide): ?>
                                    <figure
                                        class="pub-obj-slide<?= $gIdx === 0 ? ' is-active' : '' ?>"
                                        role="group"
                                        aria-roledescription="slide"
                                        aria-label="Slide <?= $gIdx + 1 ?> of <?= count($ipoGallerySlides) ?>: <?= clean($slide['title']) ?>"
                                        aria-hidden="<?= $gIdx === 0 ? 'false' : 'true' ?>"
                                        data-title="<?= clean($slide['title']) ?>"
                                        data-venue="<?= clean($slide['venue']) ?>"
                                    >
                                        <img
                                            src="<?= clean($slide['src']) ?>"
                                            alt="<?= clean($slide['alt']) ?>"
                                            width="<?= (int) $slide['w'] ?>"
                                            height="<?= (int) $slide['h'] ?>"
                                            class="pub-obj-img"
                                            loading="lazy"
                                            decoding="async"
                                        >
                                    </figure>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Segmented 2-Second Progress Indicators -->
                        <div class="pub-obj-segments" role="tablist" aria-label="Select event photo slide">
                            <?php foreach ($ipoGallerySlides as $gIdx => $slide): ?>
                                <button
                                    type="button"
                                    class="pub-obj-seg<?= $gIdx === 0 ? ' is-active' : '' ?>"
                                    role="tab"
                                    aria-selected="<?= $gIdx === 0 ? 'true' : 'false' ?>"
                                    aria-label="Show photo <?= $gIdx + 1 ?>: <?= clean($slide['title']) ?>"
                                    data-obj-to="<?= $gIdx ?>"
                                >
                                    <span class="pub-obj-seg-fill"></span>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <!-- Dynamic Caption & Minimal Editorial Controls -->
                        <div class="pub-obj-meta-bar">
                            <div class="pub-obj-caption">
                                <strong id="objCaptionTitle"><?= clean($ipoGallerySlides[0]['title']) ?></strong>
                                <span id="objCaptionVenue"><?= clean($ipoGallerySlides[0]['venue']) ?></span>
                            </div>
                            <div class="pub-obj-controls-row">
                                <div class="pub-obj-counter-group">
                                    <span class="pub-obj-counter" id="objSlideCounter">01 / <?= sprintf('%02d', count($ipoGallerySlides)) ?></span>
                                    <span class="pub-obj-auto-tag" id="objAutoTag">Auto &middot; 2s</span>
                                </div>
                                <div class="pub-obj-btn-group">
                                    <button type="button" class="pub-obj-ctrl-btn" id="objPrevBtn" aria-label="Previous event photo">
                                        <i data-lucide="chevron-left" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" class="pub-obj-ctrl-btn" id="objPauseBtn" aria-pressed="false" aria-label="Pause automatic photo swipe" title="Pause auto-swipe">
                                        <span data-icon-pause style="display:inline-flex;align-items:center;"><i data-lucide="pause" aria-hidden="true"></i></span>
                                        <span data-icon-play hidden style="display:inline-flex;align-items:center;"><i data-lucide="play" aria-hidden="true"></i></span>
                                    </button>
                                    <button type="button" class="pub-obj-ctrl-btn" id="objNextBtn" aria-label="Next event photo">
                                        <i data-lucide="chevron-right" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Micro-Thumbnail Preview Strip -->
                        <div class="pub-obj-thumbs" aria-label="Event photo thumbnails">
                            <?php foreach ($ipoGallerySlides as $gIdx => $slide): ?>
                                <button
                                    type="button"
                                    class="pub-obj-thumb<?= $gIdx === 0 ? ' is-active' : '' ?>"
                                    aria-label="Jump to photo <?= $gIdx + 1 ?>: <?= clean($slide['title']) ?>"
                                    aria-current="<?= $gIdx === 0 ? 'true' : 'false' ?>"
                                    data-obj-to="<?= $gIdx ?>"
                                >
                                    <img
                                        src="<?= clean($slide['src']) ?>"
                                        alt=""
                                        width="<?= (int) $slide['w'] ?>"
                                        height="<?= (int) $slide['h'] ?>"
                                        loading="lazy"
                                        decoding="async"
                                    >
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ================================================================
         SECTION 4 — SERVICES DIRECTORY (LIVE `application_types`)
         ================================================================ -->
    <section class="pub-section pub-bg-white" id="services" aria-labelledby="servicesHeading">
        <div class="pub-container">
            <div class="pub-section-head">
                <div>
                    <span class="pub-eyebrow">IP Services Directory</span>
                    <h2 id="servicesHeading" class="pub-h2">Intellectual Property Filing Services</h2>
                    <p class="pub-lead">
                        Select an active registration category below to review eligibility, disclosure form fields,
                        and required PDF documentation before starting your application.
                    </p>
                </div>
                <a href="<?= BASE_URL ?>services.php" class="pub-link-more">
                    <span>View All Services &amp; Guides</span>
                    <i data-lucide="arrow-right" aria-hidden="true"></i>
                </a>
            </div>

            <?php if (empty($publicNavServices)): ?>
                <div class="pub-empty-box">
                    <i data-lucide="folder" aria-hidden="true"></i>
                    <p>No active intellectual property service categories are configured yet.</p>
                </div>
            <?php else: ?>
                <div class="pub-services-grid">
                    <?php foreach ($publicNavServices as $svc): ?>
                        <article class="pub-service-card">
                            <div class="pub-service-top">
                                <span class="pub-icon-flat" aria-hidden="true">
                                    <i data-lucide="<?= clean($svc['icon']) ?>"></i>
                                </span>
                                <span class="pub-service-code"><?= clean($svc['code']) ?></span>
                            </div>
                            <h3 class="pub-service-title"><?= clean($svc['type_name']) ?></h3>
                            <p class="pub-service-desc"><?= clean($svc['short_summary']) ?></p>

                            <dl class="pub-service-meta">
                                <div>
                                    <dt>Key Requirement</dt>
                                    <dd><?= clean($svc['requirements'] ?: 'Standardized PDF disclosure package') ?></dd>
                                </div>
                                <div>
                                    <dt>Eligible Filers</dt>
                                    <dd>Students, Faculty &amp; Staff</dd>
                                </div>
                            </dl>

                            <div class="pub-service-foot">
                                <a href="<?= BASE_URL ?>services.php?type=<?= (int) $svc['type_id'] ?>" class="pub-text-action">
                                    <span>Learn More</span>
                                    <i data-lucide="arrow-right" aria-hidden="true"></i>
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- ================================================================
         SECTION 5 — NEWS, ANNOUNCEMENTS & ADVISORIES
         Uses actual published `announcements` records & uploaded images.
         ================================================================ -->
    <section class="pub-section pub-bg-paper" id="announcements" aria-labelledby="newsHeading">
        <div class="pub-container">
            <div class="pub-section-head">
                <div>
                    <span class="pub-eyebrow">Public Issuances</span>
                    <h2 id="newsHeading" class="pub-h2">News, Announcements &amp; Advisories</h2>
                    <p class="pub-lead">
                        Official broadcasts, filing schedules, workshops, and policy notices published by the
                        ZPPSU Intellectual Property Office.
                    </p>
                </div>
                <a href="<?= BASE_URL ?>announcements.php" class="pub-link-more">
                    <span>View All Announcements (<?= $totalHeroSlides ?>)</span>
                    <i data-lucide="arrow-right" aria-hidden="true"></i>
                </a>
            </div>

            <?php if (empty($recentAnnouncements)): ?>
                <div class="pub-empty-box">
                    <i data-lucide="newspaper" aria-hidden="true"></i>
                    <p>No active announcements have been published yet. Official campus notices will appear here automatically once published.</p>
                </div>
            <?php else:
                $leadAnn = $recentAnnouncements[0];
                $moreAnns = array_slice($recentAnnouncements, 1);
            ?>
                <div class="pub-news-layout <?= empty($moreAnns) ? 'is-single' : '' ?>">
                    <!-- Featured / Latest Announcement -->
                    <article class="pub-news-lead">
                        <a href="<?= BASE_URL ?>announcement.php?id=<?= (int) $leadAnn['announcement_id'] ?>" class="pub-news-media-link" aria-label="Read full announcement: <?= clean($leadAnn['title']) ?>">
                            <?php if (!empty($leadAnn['image_url'])):
                                [$lw, $lh] = public_image_dimensions($leadAnn['image_path'], 900, 600);
                            ?>
                                <img
                                    src="<?= clean($leadAnn['image_url']) ?>"
                                    alt="<?= clean($leadAnn['title']) ?>"
                                    width="<?= $lw ?>"
                                    height="<?= $lh ?>"
                                    class="pub-news-img"
                                    loading="lazy"
                                    decoding="async"
                                >
                            <?php else: ?>
                                <div class="pub-notice-plaque is-lead">
                                    <img
                                        src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png"
                                        alt=""
                                        width="46"
                                        height="46"
                                        loading="lazy"
                                        decoding="async"
                                    >
                                    <span class="pub-plaque-office">ZPPSU-IPO Official Issuance</span>
                                    <span class="pub-plaque-date">REF. ANN-<?= sprintf('%04d', (int) $leadAnn['announcement_id']) ?> &middot; <?= clean(format_date($leadAnn['posted_at'], 'M d, Y')) ?></span>
                                </div>
                            <?php endif; ?>
                        </a>
                        <div class="pub-news-lead-body">
                            <div class="pub-news-meta">
                                <span class="pub-tag"><?= clean($leadAnn['category']) ?></span>
                                <time datetime="<?= date('Y-m-d', strtotime((string) $leadAnn['posted_at'])) ?>">
                                    <?= clean(format_date($leadAnn['posted_at'], 'F d, Y')) ?>
                                </time>
                                <span aria-hidden="true">&middot;</span>
                                <span><?= clean($leadAnn['author_name']) ?></span>
                            </div>
                            <h3 class="pub-news-lead-title">
                                <a href="<?= BASE_URL ?>announcement.php?id=<?= (int) $leadAnn['announcement_id'] ?>">
                                    <?= clean($leadAnn['title']) ?>
                                </a>
                            </h3>
                            <p class="pub-news-excerpt"><?= clean(announcement_excerpt((string) $leadAnn['content'], 260)) ?></p>
                            <a href="<?= BASE_URL ?>announcement.php?id=<?= (int) $leadAnn['announcement_id'] ?>" class="pub-text-action">
                                <span>Read Full Notice</span>
                                <i data-lucide="arrow-right" aria-hidden="true"></i>
                            </a>
                        </div>
                    </article>

                    <?php if (!empty($moreAnns)): ?>
                        <!-- Secondary Institutional Notice Feed -->
                        <div class="pub-news-feed" aria-label="Earlier official announcements">
                            <?php foreach ($moreAnns as $mAnn): ?>
                                <article class="pub-news-row">
                                    <a href="<?= BASE_URL ?>announcement.php?id=<?= (int) $mAnn['announcement_id'] ?>" class="pub-news-thumb" aria-label="Open announcement: <?= clean($mAnn['title']) ?>">
                                        <?php if (!empty($mAnn['image_url'])):
                                            [$tw, $th] = public_image_dimensions($mAnn['image_path'], 320, 240);
                                        ?>
                                            <img
                                                src="<?= clean($mAnn['image_url']) ?>"
                                                alt="<?= clean($mAnn['title']) ?>"
                                                width="<?= $tw ?>"
                                                height="<?= $th ?>"
                                                loading="lazy"
                                                decoding="async"
                                            >
                                        <?php else: ?>
                                            <div class="pub-notice-plaque is-thumb">
                                                <img src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png" alt="" width="28" height="28" loading="lazy" decoding="async">
                                                <span><?= clean(format_date($mAnn['posted_at'], 'M d, Y')) ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </a>
                                    <div class="pub-news-row-body">
                                        <div class="pub-news-meta">
                                            <span class="pub-tag pub-tag-quiet"><?= clean($mAnn['category']) ?></span>
                                            <time datetime="<?= date('Y-m-d', strtotime((string) $mAnn['posted_at'])) ?>">
                                                <?= clean(format_date($mAnn['posted_at'], 'M d, Y')) ?>
                                            </time>
                                        </div>
                                        <h3 class="pub-news-row-title">
                                            <a href="<?= BASE_URL ?>announcement.php?id=<?= (int) $mAnn['announcement_id'] ?>">
                                                <?= clean($mAnn['title']) ?>
                                            </a>
                                        </h3>
                                        <p class="pub-news-row-excerpt"><?= clean(announcement_excerpt((string) $mAnn['content'], 115)) ?></p>
                                        <a href="<?= BASE_URL ?>announcement.php?id=<?= (int) $mAnn['announcement_id'] ?>" class="pub-text-action pub-text-action-sm">
                                            <span>Read More</span>
                                            <i data-lucide="arrow-right" aria-hidden="true"></i>
                                        </a>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- ================================================================
         SECTION 6 — NUMBERED APPLICATION PROCESS & ELIGIBILITY
         ================================================================ -->
    <section class="pub-section pub-bg-white" id="process" aria-labelledby="processHeading">
        <div class="pub-container">
            <div class="pub-section-head">
                <div>
                    <h2 id="processHeading" class="pub-h2">How the Application Process Works</h2>
                    <p class="pub-lead">
                        From account registration to final executive approval and certificate issuance, every step is
                        recorded with timestamped history and automated email notifications.
                    </p>
                </div>
            </div>

            <ol class="pub-process-list">
                <li class="pub-process-step">
                    <span class="pub-step-num" aria-hidden="true">01</span>
                    <h3>Register &amp; Verify Email</h3>
                    <p>Complete the 3-step registration form with one-time email verification (OTP), personal affiliation details, and a secure password.</p>
                </li>
                <li class="pub-process-step">
                    <span class="pub-step-num" aria-hidden="true">02</span>
                    <h3>Admin Account Approval</h3>
                    <p>An IPO Administrator verifies your account legitimacy before sign-in access is granted. An approval email is sent automatically.</p>
                </li>
                <li class="pub-process-step">
                    <span class="pub-step-num" aria-hidden="true">03</span>
                    <h3>Submit PDF Disclosure</h3>
                    <p>Use the 4-step online wizard to pick an IP category, answer required disclosure prompts, list co-authors, and attach required PDF files.</p>
                </li>
                <li class="pub-process-step">
                    <span class="pub-step-num" aria-hidden="true">04</span>
                    <h3>Screening &amp; Technical Review</h3>
                    <p>IPO Staff checks completeness and assigns a Technical Evaluator. Both applicant and evaluator are notified by email once assigned.</p>
                </li>
                <li class="pub-process-step">
                    <span class="pub-step-num" aria-hidden="true">05</span>
                    <h3>Final Sign-Off &amp; Registry</h3>
                    <p>Evaluated filings proceed to final administrative decision. Approved works lock in the official registry with a printable certificate.</p>
                </li>
            </ol>

            <!-- Who Can Apply Directory Bar -->
            <div class="pub-eligibility-bar" aria-label="Eligible university applicants">
                <div class="pub-elig-item">
                    <div class="pub-elig-head">
                        <i data-lucide="graduation-cap" aria-hidden="true"></i>
                        <h3>Students</h3>
                    </div>
                    <p>Capstone prototypes, thesis software, design studies, and original academic outputs.</p>
                    <a href="<?= BASE_URL ?>register.php?type=Student" class="pub-text-action pub-text-action-sm">
                        <span>Register as Student</span>
                        <i data-lucide="arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
                <div class="pub-elig-item">
                    <div class="pub-elig-head">
                        <i data-lucide="book-text" aria-hidden="true"></i>
                        <h3>Faculty &amp; Researchers</h3>
                    </div>
                    <p>Research innovations, instructional modules, inventions, and co-authored works.</p>
                    <a href="<?= BASE_URL ?>register.php?type=Faculty" class="pub-text-action pub-text-action-sm">
                        <span>Register as Faculty</span>
                        <i data-lucide="arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
                <div class="pub-elig-item">
                    <div class="pub-elig-head">
                        <i data-lucide="building-2" aria-hidden="true"></i>
                        <h3>University Staff</h3>
                    </div>
                    <p>Administrative systems, institutional manuals, brand marks, and office tools.</p>
                    <a href="<?= BASE_URL ?>register.php?type=Staff" class="pub-text-action pub-text-action-sm">
                        <span>Register as Staff</span>
                        <i data-lucide="arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- ================================================================
         SECTION 7 — IMPORTANT GUIDELINES & FREQUENTLY ASKED QUESTIONS
         ================================================================ -->
    <section class="pub-section pub-bg-paper" id="faq" aria-labelledby="faqHeading">
        <div class="pub-container">
            <div class="pub-guidelines-grid">
                <div>
                    <h2 id="faqHeading" class="pub-h2">Important Filing Guidelines</h2>
                    <p class="pub-prose">
                        Prepare the following specifications prior to uploading your intellectual property package to
                        avoid screening delays or returned applications.
                    </p>

                    <div class="pub-ledger-box">
                        <table class="pub-ledger-table" aria-label="Technical submission guidelines">
                            <tbody>
                                <tr>
                                    <th scope="row">Accepted File Format</th>
                                    <td><strong><?= clean($publicSiteCfg['allowed_file_types']) ?> only</strong> (at least 1 valid PDF attachment is mandatory per filing)</td>
                                </tr>
                                <tr>
                                    <th scope="row">Maximum Upload Size</th>
                                    <td>Up to <strong><?= (int) $publicSiteCfg['max_upload_mb'] ?> MB</strong> per uploaded document</td>
                                </tr>
                                <tr>
                                    <th scope="row">Name Indexing Format</th>
                                    <td>Standardized uppercase <code>FAMILY NAME, FIRST NAME M.I.</code> for inventors &amp; co-authors</td>
                                </tr>
                                <tr>
                                    <th scope="row">Tracking Code Format</th>
                                    <td>Sequential annual reference code (e.g., <code><?= date('Y') ?>-001</code>) generated upon submission</td>
                                </tr>
                                <tr>
                                    <th scope="row">Account Verification</th>
                                    <td>Email OTP verification <strong>plus</strong> ZPPSU-IPO Administrator approval required prior to login</td>
                                </tr>
                                <tr>
                                    <th scope="row">Status Notifications</th>
                                    <td>Automated in-app &amp; email notifications for approval, evaluator assignment, revisions, and decisions</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div>
                    <h2 class="pub-h2">Frequently Asked Questions</h2>
                    <div class="pub-faq-list">
                        <details class="pub-faq-item" open>
                            <summary>Why can I not log in immediately after registering?</summary>
                            <div class="pub-faq-body">
                                <p>
                                    After verifying your email address with the one-time code (OTP) during registration,
                                    your account enters <strong>Pending Approval</strong> status so the ZPPSU-IPO
                                    Administrator can verify your university affiliation. Once approved, you will receive
                                    an email notification letting you know you may sign in.
                                </p>
                            </div>
                        </details>
                        <details class="pub-faq-item">
                            <summary>How do I track the status of my submitted application?</summary>
                            <div class="pub-faq-body">
                                <p>
                                    Sign in to the <a href="<?= BASE_URL ?>login.php">Application Portal</a> and open
                                    <strong>My Applications</strong>. Each filing displays its sequential tracking code
                                    (such as <code><?= date('Y') ?>-001</code>), assigned evaluator, live workflow stage
                                    (<em>Pending</em>, <em>Under Review</em>, <em>Needs Revision</em>, <em>Evaluated</em>,
                                    <em>Approved</em>, or <em>Rejected</em>), and complete audit trail.
                                </p>
                            </div>
                        </details>
                        <details class="pub-faq-item">
                            <summary>Can I include co-inventors or co-authors on one application?</summary>
                            <div class="pub-faq-body">
                                <p>
                                    Yes. During the 4-step online filing wizard, you may add co-authors with their
                                    last name, first name, and optional middle initial. All names are automatically
                                    normalized and printed on the dossier record.
                                </p>
                            </div>
                        </details>
                        <details class="pub-faq-item">
                            <summary>What happens if my application is marked &ldquo;Needs Revision&rdquo;?</summary>
                            <div class="pub-faq-body">
                                <p>
                                    You will receive an email and in-app alert detailing the examiner or staff remarks.
                                    Open the application dossier from your portal dashboard to review the exact comments,
                                    address the required items, and resubmit updated PDF documentation.
                                </p>
                            </div>
                        </details>
                        <details class="pub-faq-item">
                            <summary>What do I receive after my application is approved?</summary>
                            <div class="pub-faq-body">
                                <p>
                                    Once final administrative sign-off is granted, the dossier is locked as an official
                                    read-only institutional record in the ZPPSU-IPO Approved Registry and you receive a
                                    printable institutional registration certificate inside your Applicant Portal.
                                </p>
                            </div>
                        </details>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ================================================================
         SECTION 8 — CONTACT OFFICE & PORTAL ACCESS
         ================================================================ -->
    <section class="pub-section pub-bg-white" id="contact" aria-labelledby="contactHeading">
        <div class="pub-container">
            <div class="pub-section-head">
                <div>
                    <h2 id="contactHeading" class="pub-h2">Contact the ZPPSU Intellectual Property Office</h2>
                    <p class="pub-lead">
                        For assistance with filing categories, account verification, or document screening inquiries,
                        reach our office during official university working hours.
                    </p>
                </div>
            </div>

            <div class="pub-contact-grid">
                <div class="pub-contact-card">
                    <span class="pub-icon-flat" aria-hidden="true"><i data-lucide="map-pin"></i></span>
                    <div>
                        <div class="pub-contact-label">Campus Address</div>
                        <div class="pub-contact-val"><?= clean($publicSiteCfg['address']) ?></div>
                    </div>
                </div>
                <div class="pub-contact-card">
                    <span class="pub-icon-flat" aria-hidden="true"><i data-lucide="mail"></i></span>
                    <div>
                        <div class="pub-contact-label">Official Email</div>
                        <div class="pub-contact-val">
                            <a href="mailto:<?= clean($publicSiteCfg['site_email']) ?>"><?= clean($publicSiteCfg['site_email']) ?></a>
                        </div>
                    </div>
                </div>
                <div class="pub-contact-card">
                    <span class="pub-icon-flat" aria-hidden="true"><i data-lucide="clock"></i></span>
                    <div>
                        <div class="pub-contact-label">Office Hours</div>
                        <div class="pub-contact-val"><?= clean($publicSiteCfg['office_hours']) ?></div>
                    </div>
                </div>
            </div>

            <div class="pub-cta-strip">
                <div>
                    <h3>Ready to submit or monitor an IP application?</h3>
                    <p>Access the official ZPPSU-IPO online portal to register an applicant account or sign in with your verified credentials.</p>
                </div>
                <div class="pub-btn-row">
                    <?php if (is_logged_in()): ?>
                        <a href="<?= BASE_URL . role_home($_SESSION['role_name']) ?>" class="pub-btn pub-btn-primary">Open User Portal</a>
                    <?php else: ?>
                        <a href="<?= BASE_URL ?>register.php" class="pub-btn pub-btn-primary">Register Account</a>
                        <a href="<?= BASE_URL ?>login.php" class="pub-btn pub-btn-outline">Portal Login</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
