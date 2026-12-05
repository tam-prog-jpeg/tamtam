<?php
/**
 * about.php
 * -----------------------------------------------------------------
 * Institutional About Page inspired by IPOPHL's About structure.
 * Contains strictly accurate ZPPSU-IPO project facts, live DB
 * colleges/offices directory, supplied campus building photo, and
 * official University President Dr. Nelson P. Cabral quote graphic.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/public_helpers.php';

$publicSiteCfg     = get_public_site_config($conn);
$publicNavServices = get_ip_service_catalog($conn);
$collegesList      = get_active_colleges($conn);

$publicNavActive = 'about';
$publicPageTitle = 'About ZPPSU-IPO';
$publicPageDesc  = 'Mandate, mission, vision, goals, core functions, leadership message, portal governance, and ZPPSU colleges and offices served by the Intellectual Property Office.';

$homeUrl = BASE_URL . 'index.php' . (is_logged_in() ? '?view=home' : '');

require_once __DIR__ . '/includes/public_head.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main id="main-content" tabindex="-1">
    <!-- Institutional Subpage Header -->
    <section class="pub-subhero">
        <div class="pub-container">
            <nav class="pub-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= $homeUrl ?>">Home</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page">About ZPPSU-IPO</span>
            </nav>
            <h1 class="pub-subhero-title">About the Intellectual Property Office</h1>
            <p class="pub-subhero-desc">
                Institutional overview, mission and vision, goals, core functions, university leadership,
                and organizational structure of the ZPPSU-IPO digital registry portal.
            </p>
        </div>
    </section>

    <div class="pub-section pub-bg-paper">
        <div class="pub-container pub-doc-layout">
            <!-- Sticky Left Navigation Rail (IPOPHL / Editorial §B6 wayfinding) -->
            <aside class="pub-doc-rail" aria-label="About page sections">
                <div class="pub-doc-rail-card">
                    <div class="pub-doc-rail-title">In This Section</div>
                    <nav aria-label="On-page navigation">
                        <ul class="pub-doc-nav">
                            <li><a href="#overview">Overview &amp; Background</a></li>
                            <li><a href="#mission-vision">Mission &amp; Vision</a></li>
                            <li><a href="#goals">Goals &amp; Objectives</a></li>
                            <li><a href="#functions">Core Functions</a></li>
                            <li><a href="#leadership">University Leadership</a></li>
                            <li><a href="#governance">Portal Roles &amp; Structure</a></li>
                            <li><a href="#units">Colleges &amp; Offices (<?= count($collegesList) ?>)</a></li>
                            <li><a href="#policies">Policies &amp; Privacy Notice</a></li>
                        </ul>
                    </nav>
                </div>
            </aside>

            <!-- Editorial Prose Column -->
            <div class="pub-doc-main">
                <!-- 1. Overview & Background -->
                <section id="overview" class="pub-doc-panel">
                    <h2 class="pub-h2">Background &amp; Overview</h2>
                    <div class="pub-doc-overview-grid">
                        <div class="pub-doc-prose">
                            <p>
                                The <strong>Intellectual Property Office of Zamboanga Peninsula Polytechnic State University (ZPPSU-IPO)</strong>
                                operates this online management and registry portal to centralize the disclosure, screening,
                                technical evaluation, and recording of intellectual property outputs generated across the university.
                            </p>
                            <p>
                                Serving students, faculty researchers, and administrative staff, the portal aligns its filing
                                categories and structured disclosure questionnaires with the
                                <strong>Intellectual Property Code of the Philippines (Republic Act No. 8293)</strong>—covering
                                Patents, Utility Models, Industrial Designs, Trademarks, Copyright, and custom emerging classifications.
                            </p>
                            <p>
                                By transitioning intake and review from fragmented paper dossiers to an auditable digital registry,
                                ZPPSU-IPO ensures consistent author attribution, PDF document integrity, sequential tracking codes,
                                and transparent communication between applicants, administrators, and technical evaluators.
                            </p>
                        </div>

                        <figure class="pub-doc-figure is-square">
                            <img
                                src="<?= BASE_URL ?>assets/images/zppsu_campus_ict.jpg"
                                alt="Information and Communication Technology Building at Zamboanga Peninsula Polytechnic State University, Baliwasan, Zamboanga City"
                                width="1024"
                                height="1024"
                                loading="lazy"
                                decoding="async"
                            >
                            <figcaption>
                                ZPPSU Main Campus &mdash; Information and Communication Technology Building,
                                R.T. Lim Blvd., Baliwasan, Zamboanga City.
                            </figcaption>
                        </figure>
                    </div>
                </section>

                <!-- 2. Mission & Vision -->
                <section id="mission-vision" class="pub-doc-panel">
                    <h2 class="pub-h2">Mission &amp; Vision</h2>
                    <div class="pub-two-col">
                        <div class="pub-info-tile">
                            <h3>
                                <i data-lucide="landmark" aria-hidden="true"></i>
                                <span>Office Mission</span>
                            </h3>
                            <p>
                                To safeguard and promote the intellectual creations of ZPPSU students, faculty, and staff
                                through efficient, transparent, and accessible digital IP registration services.
                            </p>
                        </div>
                        <div class="pub-info-tile">
                            <h3>
                                <i data-lucide="eye" aria-hidden="true"></i>
                                <span>Office Vision</span>
                            </h3>
                            <p>
                                A polytechnic state university where every research breakthrough, engineering prototype,
                                and original work is protected, valued, and ready for real-world impact.
                            </p>
                        </div>
                    </div>
                </section>

                <!-- 3. Goals & Objectives -->
                <section id="goals" class="pub-doc-panel">
                    <h2 class="pub-h2">Goals &amp; Objectives</h2>
                    <ol class="pub-numbered-list">
                        <li>
                            <strong>Standardize Institutional Disclosure:</strong> Provide category-specific online
                            questionnaires and mandatory PDF upload verification so every submission reaches technical
                            examination complete and consistently formatted.
                        </li>
                        <li>
                            <strong>Ensure Authentic Attribution:</strong> Index all primary creators and co-authors using
                            standardized uppercase surname-first citations (<code>FAMILY NAME, FIRST NAME M.I.</code>) tied
                            to verified university accounts.
                        </li>
                        <li>
                            <strong>Maintain Review Accountability:</strong> Preserve a permanent timestamped status
                            history, technical examiner findings, legal citations, and administrative audit logs for
                            every application docket.
                        </li>
                        <li>
                            <strong>Deliver Timely Status Updates:</strong> Keep applicants and assigned reviewers
                            informed through automated in-app alerts and email notifications upon verification approval,
                            submission, evaluator assignment, revision requests, and final decisions.
                        </li>
                        <li>
                            <strong>Support Data-Driven Reporting:</strong> Track real-time filings across ZPPSU's
                            <?= count($collegesList) ?> colleges and offices to inform institutional research and
                            innovation planning.
                        </li>
                    </ol>
                </section>

                <!-- 4. Core Functions -->
                <section id="functions" class="pub-doc-panel">
                    <h2 class="pub-h2">Core Functions</h2>
                    <div class="pub-two-col">
                        <div class="pub-func-item">
                            <span class="pub-func-num">01</span>
                            <h3>Account Verification &amp; Intake</h3>
                            <p>Validates email-verified applicant registrations prior to portal sign-in and screens newly filed PDF disclosures for completeness.</p>
                        </div>
                        <div class="pub-func-item">
                            <span class="pub-func-num">02</span>
                            <h3>Evaluator Assignment &amp; Routing</h3>
                            <p>Routes screened dockets to verified Technical Evaluators using live workload visibility, locking dossiers read-only during active review.</p>
                        </div>
                        <div class="pub-func-item">
                            <span class="pub-func-num">03</span>
                            <h3>Substantive Technical Examination</h3>
                            <p>Coordinates inline PDF document examination, structured recommendations, statutory reference recording, and revision cycles when needed.</p>
                        </div>
                        <div class="pub-func-item">
                            <span class="pub-func-num">04</span>
                            <h3>Registry &amp; Certificate Issuance</h3>
                            <p>Records final approved applications in the ZPPSU-IPO Approved Registry and generates printable institutional registration certificates.</p>
                        </div>
                    </div>
                </section>

                <!-- 5. University Leadership -->
                <section id="leadership" class="pub-doc-panel">
                    <h2 class="pub-h2">University Leadership Message</h2>
                    <figure class="pub-leadership-figure">
                        <div class="pub-leadership-frame">
                            <img
                                src="<?= BASE_URL ?>assets/images/zppsu_president_cabral.jpg"
                                alt="Official quote graphic of ZPPSU University President Dr. Nelson P. Cabral"
                                width="1024"
                                height="682"
                                loading="lazy"
                                decoding="async"
                            >
                        </div>
                        <figcaption class="pub-leadership-caption">
                            <div>
                                <strong>Dr. Nelson P. Cabral</strong>
                                <span>University President &middot; Zamboanga Peninsula Polytechnic State University</span>
                            </div>
                            <span class="pub-leadership-motto">Un Sagwan, Un Layag</span>
                        </figcaption>
                    </figure>
                    <blockquote class="pub-blockquote">
                        <p>
                            &ldquo;At Zamboanga Peninsula Polytechnic State University, our mission is to empower
                            individuals to pursue knowledge, embrace diversity, and make a positive impact in the world.
                            As we navigate the ever-evolving landscape of higher education, we remain steadfast in our
                            commitment to excellence, innovation, and inclusivity. <strong>Un Sagwan, Un Layag</strong>.&rdquo;
                        </p>
                        <cite>&mdash; Dr. Nelson P. Cabral, University President</cite>
                    </blockquote>
                </section>

                <!-- 6. Portal Roles & Organizational Structure -->
                <section id="governance" class="pub-doc-panel">
                    <h2 class="pub-h2">Portal Governance &amp; Operational Roles</h2>
                    <p class="pub-doc-lead">
                        To enforce separation of duties and protect examination integrity, the ZPPSU-IPO system operates
                        across three clearly defined role permissions:
                    </p>
                    <div class="pub-table-scroll">
                        <table class="pub-data-table" aria-label="ZPPSU-IPO system operational roles">
                            <thead>
                                <tr>
                                    <th scope="col">Role</th>
                                    <th scope="col">Primary Responsibilities</th>
                                    <th scope="col">Access Scope</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><strong>Staff / Administrator</strong></td>
                                    <td>Verifies and approves user accounts, screens submitted PDF packages, assigns verified Technical Evaluators, grants final approval/rejection on evaluated filings, publishes announcements, and exports institutional reports.</td>
                                    <td>Full registry administration &amp; audit logs</td>
                                </tr>
                                <tr>
                                    <td><strong>Technical Evaluator</strong></td>
                                    <td>Examines assigned application dossiers and uploaded PDF specifications, records technical remarks and legal citations, requests revisions, or recommends filings for final sign-off.</td>
                                    <td>Scoped strictly to assigned applications</td>
                                </tr>
                                <tr>
                                    <td><strong>Applicant</strong></td>
                                    <td>Students, faculty researchers, and university staff who submit structured IP disclosures, monitor sequential tracking status, submit revisions when returned, and view approved certificates.</td>
                                    <td>Scoped strictly to own submitted filings</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- 7. Live Colleges & Offices Directory -->
                <section id="units" class="pub-doc-panel">
                    <h2 class="pub-h2">Colleges &amp; University Offices Served</h2>
                    <p class="pub-doc-lead">
                        The following <strong><?= count($collegesList) ?></strong> academic colleges and administrative
                        units are actively registered in the ZPPSU-IPO database:
                    </p>
                    <div class="pub-table-scroll">
                        <table class="pub-data-table" aria-label="Registered ZPPSU colleges and university offices">
                            <thead>
                                <tr>
                                    <th scope="col" style="width:110px;">Unit Code</th>
                                    <th scope="col">College / University Office Name</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($collegesList as $col): ?>
                                    <tr>
                                        <td><code><?= clean($col['college_code']) ?></code></td>
                                        <td><?= clean($col['college_name']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- 8. Portal Policies & Privacy Notice -->
                <section id="policies" class="pub-doc-panel">
                    <h2 class="pub-h2">Submission Policies &amp; Data Notice</h2>
                    <div class="pub-doc-prose">
                        <p>
                            <strong>Document Confidentiality:</strong> Uploaded PDF disclosures, technical drawings,
                            and author manuscripts are stored outside public directory browsing and accessible only to
                            the owning applicant, assigned Technical Evaluator, and authorized ZPPSU-IPO administrators.
                        </p>
                        <p>
                            <strong>Account Verification Policy:</strong> Self-registered accounts undergo mandatory
                            email OTP verification followed by manual verification approval from the ZPPSU-IPO
                            Administrator before login is permitted.
                        </p>
                        <p>
                            <strong>Institutional Record Integrity:</strong> Approved applications lock into read-only
                            status. For data corrections, account inquiries, or withdrawal requests, contact
                            <a href="mailto:<?= clean($publicSiteCfg['site_email']) ?>"><?= clean($publicSiteCfg['site_email']) ?></a>
                            during office hours (<?= clean($publicSiteCfg['office_hours']) ?>).
                        </p>
                    </div>
                </section>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
