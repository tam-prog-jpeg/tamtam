<?php
/**
 * services.php
 * -----------------------------------------------------------------
 * Public IP Services Directory & Individual Service Detail Page
 * (`services.php` for full overview; `services.php?type=<id>` for
 * a specific live `application_types` category).
 * Grounded strictly in the actual ZPPSU-IPO database & wizard rules.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/public_helpers.php';

$publicSiteCfg     = get_public_site_config($conn);
$publicNavServices = get_ip_service_catalog($conn);

$requestedTypeId = isset($_GET['type']) ? (int) $_GET['type'] : 0;
$selectedService = null;
$notFoundService = false;

if ($requestedTypeId > 0) {
    foreach ($publicNavServices as $svc) {
        if ((int) $svc['type_id'] === $requestedTypeId) {
            $selectedService = $svc;
            break;
        }
    }
    if ($selectedService === null) {
        $notFoundService = true;
        http_response_code(404);
    }
}

$publicNavActive = 'services';
$publicPageTitle = $selectedService
    ? ($selectedService['type_name'] . ' — IP Services')
    : 'IP Filing Services';
$publicPageDesc  = $selectedService
    ? $selectedService['short_summary']
    : 'Explore active ZPPSU Intellectual Property Office filing categories, eligibility, disclosure prompts, PDF requirements, and step-by-step review workflow.';

$homeUrl = BASE_URL . 'index.php' . (is_logged_in() ? '?view=home' : '');
$fileCtaUrl = is_logged_in()
    ? (is_applicant_role($_SESSION['role_name'] ?? '') ? BASE_URL . 'applicant/submit_application.php' : BASE_URL . role_home($_SESSION['role_name']))
    : BASE_URL . 'register.php';

require_once __DIR__ . '/includes/public_head.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main id="main-content" tabindex="-1">
    <section class="pub-subhero">
        <div class="pub-container">
            <nav class="pub-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= $homeUrl ?>">Home</a>
                <span aria-hidden="true">/</span>
                <?php if ($selectedService): ?>
                    <a href="<?= BASE_URL ?>services.php">Services</a>
                    <span aria-hidden="true">/</span>
                    <span aria-current="page"><?= clean($selectedService['type_name']) ?></span>
                <?php else: ?>
                    <span aria-current="page">IP Services</span>
                <?php endif; ?>
            </nav>

            <?php if ($selectedService): ?>
                <div class="pub-subhero-tag"><?= clean($selectedService['code']) ?></div>
                <h1 class="pub-subhero-title"><?= clean($selectedService['type_name']) ?> Filing Service</h1>
                <p class="pub-subhero-desc"><?= clean($selectedService['short_summary']) ?></p>
            <?php else: ?>
                <h1 class="pub-subhero-title">Intellectual Property Services</h1>
                <p class="pub-subhero-desc">
                    Official registration tracks supported by the ZPPSU-IPO portal. Select any category to inspect
                    eligibility, online disclosure fields, required PDF documentation, and workflow stages.
                </p>
            <?php endif; ?>
        </div>
    </section>

    <div class="pub-section pub-bg-paper">
        <div class="pub-container">
            <?php if ($notFoundService): ?>
                <div class="pub-empty-box">
                    <i data-lucide="file-question" aria-hidden="true"></i>
                    <h2 style="margin:8px 0 6px;font-size:1.25rem;">Service Category Not Found</h2>
                    <p>The requested IP service category does not exist or is currently inactive.</p>
                    <a href="<?= BASE_URL ?>services.php" class="pub-btn pub-btn-primary" style="margin-top:14px;">View All Active Services</a>
                </div>
            <?php elseif ($selectedService): ?>
                <!-- Individual Service Detail View -->
                <div class="pub-doc-layout">
                    <aside class="pub-doc-rail" aria-label="Other IP service categories">
                        <div class="pub-doc-rail-card">
                            <div class="pub-doc-rail-title">IP Filing Categories</div>
                            <nav aria-label="Service categories">
                                <ul class="pub-doc-nav">
                                    <?php foreach ($publicNavServices as $item):
                                        $isCur = ((int) $item['type_id'] === (int) $selectedService['type_id']);
                                    ?>
                                        <li>
                                            <a href="<?= BASE_URL ?>services.php?type=<?= (int) $item['type_id'] ?>" class="<?= $isCur ? 'is-active' : '' ?>" <?= $isCur ? 'aria-current="page"' : '' ?>>
                                                <?= clean($item['type_name']) ?>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </nav>
                            <div class="pub-doc-rail-foot">
                                <a href="<?= BASE_URL ?>services.php" class="pub-text-action pub-text-action-sm">
                                    <i data-lucide="arrow-left" aria-hidden="true"></i>
                                    <span>All Services Overview</span>
                                </a>
                            </div>
                        </div>
                    </aside>

                    <div class="pub-doc-main">
                        <section class="pub-doc-panel">
                            <h2 class="pub-h2">Service Overview</h2>
                            <dl class="pub-spec-dl">
                                <div>
                                    <dt>Statutory Reference</dt>
                                    <dd><code><?= clean($selectedService['code']) ?></code></dd>
                                </div>
                                <div>
                                    <dt>Registry Description</dt>
                                    <dd><?= clean($selectedService['description'] ?: $selectedService['short_summary']) ?></dd>
                                </div>
                                <div>
                                    <dt>What This Service Is For</dt>
                                    <dd><?= clean($selectedService['purpose']) ?></dd>
                                </div>
                                <div>
                                    <dt>Who Can Use This Service</dt>
                                    <dd><?= clean($selectedService['eligibility']) ?></dd>
                                </div>
                                <div>
                                    <dt>Accepted File Format</dt>
                                    <dd><strong><?= clean($publicSiteCfg['allowed_file_types']) ?></strong> (max <?= (int) $publicSiteCfg['max_upload_mb'] ?> MB per document; at least 1 PDF required)</dd>
                                </div>
                            </dl>
                        </section>

                        <section class="pub-doc-panel">
                            <h2 class="pub-h2">Basic Documentary Requirements</h2>
                            <?php if ($selectedService['requirements'] !== ''): ?>
                                <p class="pub-doc-lead">
                                    <strong>Database Registry Summary:</strong> <?= clean($selectedService['requirements']) ?>.
                                </p>
                            <?php endif; ?>
                            <ul class="pub-check-list pub-check-list-lg">
                                <?php foreach ($selectedService['checklist'] as $req): ?>
                                    <li><?= clean($req) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </section>

                        <section class="pub-doc-panel">
                            <h2 class="pub-h2">Online Disclosure Form Sections</h2>
                            <p class="pub-doc-lead">
                                When filing a <strong><?= clean($selectedService['type_name']) ?></strong> application inside
                                the 4-step portal wizard, you will complete the following structured prompts:
                            </p>
                            <ol class="pub-numbered-list">
                                <?php foreach ($selectedService['questionnaire'] as $prompt): ?>
                                    <li><?= clean($prompt) ?></li>
                                <?php endforeach; ?>
                            </ol>
                        </section>

                        <section class="pub-doc-panel">
                            <h2 class="pub-h2">How Filing Works</h2>
                            <ol class="pub-numbered-list">
                                <li><strong>Create &amp; Verify Account:</strong> Complete 3-step email-OTP registration and wait for ZPPSU-IPO Administrator approval email.</li>
                                <li><strong>Submit Application Wizard:</strong> Sign in, choose <strong><?= clean($selectedService['type_name']) ?></strong>, enter title &amp; co-authors, complete the prompts above, upload your PDF package, and confirm attestation.</li>
                                <li><strong>Screening &amp; Technical Evaluation:</strong> Receive a sequential <code><?= date('Y') ?>-NNN</code> tracking code. Once an evaluator is assigned, both you and the evaluator receive an automated email notification.</li>
                                <li><strong>Final Decision &amp; Certificate:</strong> Track status updates in your dashboard. Approved applications generate a printable certificate inside the Applicant Portal.</li>
                            </ol>

                            <div class="pub-cta-inline">
                                <a href="<?= $fileCtaUrl ?>" class="pub-btn pub-btn-primary">
                                    <span><?= is_logged_in() ? 'Open Application Portal' : 'Register to File' ?></span>
                                    <i data-lucide="arrow-right" aria-hidden="true"></i>
                                </a>
                                <?php if (!is_logged_in()): ?>
                                    <a href="<?= BASE_URL ?>login.php" class="pub-btn pub-btn-outline">Already Verified? Sign In</a>
                                <?php endif; ?>
                            </div>
                        </section>
                    </div>
                </div>
            <?php else: ?>
                <!-- Complete Services Directory Listing -->
                <div class="pub-services-grid pub-services-grid-lg">
                    <?php foreach ($publicNavServices as $svc): ?>
                        <article class="pub-service-card">
                            <div class="pub-service-top">
                                <span class="pub-icon-flat" aria-hidden="true">
                                    <i data-lucide="<?= clean($svc['icon']) ?>"></i>
                                </span>
                                <span class="pub-service-code"><?= clean($svc['code']) ?></span>
                            </div>
                            <h2 class="pub-service-title"><?= clean($svc['type_name']) ?></h2>
                            <p class="pub-service-desc"><?= clean($svc['short_summary']) ?></p>

                            <dl class="pub-service-meta">
                                <div>
                                    <dt>Purpose</dt>
                                    <dd><?= clean($svc['purpose']) ?></dd>
                                </div>
                                <div>
                                    <dt>Who Can Apply</dt>
                                    <dd><?= clean($svc['eligibility']) ?></dd>
                                </div>
                                <div>
                                    <dt>Basic Requirements</dt>
                                    <dd><?= clean($svc['requirements'] ?: 'Standardized PDF specification') ?></dd>
                                </div>
                            </dl>

                            <div class="pub-service-foot">
                                <a href="<?= BASE_URL ?>services.php?type=<?= (int) $svc['type_id'] ?>" class="pub-btn pub-btn-outline pub-btn-sm">
                                    <span>View Full Guide</span>
                                    <i data-lucide="arrow-right" aria-hidden="true"></i>
                                </a>
                                <a href="<?= $fileCtaUrl ?>" class="pub-text-action pub-text-action-sm">
                                    <span>Apply</span>
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <!-- Summary Comparison Table -->
                <section class="pub-doc-panel" style="margin-top:32px;" aria-labelledby="compareHeading">
                    <h2 id="compareHeading" class="pub-h2">Portal Services Quick Reference</h2>
                    <div class="pub-table-scroll">
                        <table class="pub-data-table" aria-label="Comparison of active IP filing categories">
                            <thead>
                                <tr>
                                    <th scope="col">Category</th>
                                    <th scope="col">Reference</th>
                                    <th scope="col">Short Description</th>
                                    <th scope="col">Required PDF Materials</th>
                                    <th scope="col">Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($publicNavServices as $svc): ?>
                                    <tr>
                                        <td><strong><?= clean($svc['type_name']) ?></strong></td>
                                        <td><code><?= clean($svc['code']) ?></code></td>
                                        <td><?= clean($svc['description'] ?: 'Online IP disclosure & review') ?></td>
                                        <td><?= clean($svc['requirements'] ?: 'Supporting PDF disclosure') ?></td>
                                        <td>
                                            <a href="<?= BASE_URL ?>services.php?type=<?= (int) $svc['type_id'] ?>" class="pub-text-action pub-text-action-sm">
                                                Guide
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
