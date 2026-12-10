<?php
/**
 * applicant/certificate.php
 * -----------------------------------------------------------------
 * Printable "Certificate of Approval" for an application the
 * logged-in applicant owns and that has status = approved. Uses the
 * browser's native Print / Save-as-PDF (Ctrl+P) — no PDF library
 * required, keeping the stack plain PHP as specified.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['Applicant']);

$applicationId = (int) ($_GET['id'] ?? 0);

$stmt = mysqli_prepare($conn, "SELECT applicant_id FROM applicants WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($stmt);
$applicantId = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['applicant_id'] ?? 0;
mysqli_stmt_close($stmt);

$stmt = mysqli_prepare($conn, "
    SELECT a.*, t.type_name, u.first_name, u.middle_initial, u.last_name,
           c.college_name, d.department_name
    FROM applications a
    JOIN application_types t ON t.type_id = a.type_id
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    WHERE a.application_id = ? AND a.applicant_id = ? AND a.status = 'approved'
");
mysqli_stmt_bind_param($stmt, 'ii', $applicationId, $applicantId);
mysqli_stmt_execute($stmt);
$application = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$application) {
    die('<div style="font-family:\'Public Sans\',system-ui,-apple-system,\'Segoe UI\',Arial,sans-serif;padding:50px;text-align:center;color:#47584E;"><h2 style="font-family:\'Merriweather\',Georgia,serif;font-weight:700;color:#105430;">Access Restricted</h2><p>This application is not approved yet, or you do not have permission to view its certificate.</p><p><a href="' . BASE_URL . 'applicant/my_applications.php" style="color:#105430;font-weight:600;">&larr; Back to My Applications</a></p></div>');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Certificate of Approval — <?= clean($application['tracking_code']) ?></title>
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700;800&family=Public+Sans:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700;1,400&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <script src="<?= BASE_URL ?>assets/vendor/lucide.min.js?v=<?= @filemtime(__DIR__ . '/../assets/vendor/lucide.min.js') ?: '1' ?>"></script>
    <style>
        :root {
            --cert-border: #105430;
            --cert-accent: #B84718;
            --cert-bg: #F7F7F5;
        }
        * { box-sizing: border-box; }
        body { 
            font-family: 'Public Sans', system-ui, -apple-system, 'Segoe UI', Arial, sans-serif; 
            background: var(--cert-bg); 
            margin: 0; 
            padding: 30px 20px; 
            color: #161816;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .cert-toolbar {
            width: 100%;
            max-width: 860px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            font-size: 13.5px;
            font-weight: 600;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s ease;
            border: 1px solid transparent;
        }
        .btn-outline {
            background: #FFFFFF;
            border-color: #CBD5E1;
            color: #334155;
        }
        .btn-outline:hover {
            background: #F1F5F9;
            border-color: #94A3B8;
        }
        .btn-primary {
            background: #105430;
            color: #FFFFFF;
        }
        .btn-primary:hover {
            background: #0A3820;
        }

        .cert-wrapper { 
            width: 100%;
            max-width: 860px; 
            background: #FFFFFF; 
            border: 12px solid var(--cert-border); 
            padding: 60px 50px; 
            text-align: center; 
            position: relative; 
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.08);
            border-radius: 4px;
        }
        .cert-wrapper::before { 
            content: ""; 
            position: absolute; 
            inset: 12px; 
            border: 1.5px solid var(--cert-accent); 
            pointer-events: none; 
        }
        .cert-seal-img {
            width: 92px;
            height: 92px;
            border-radius: 50%;
            object-fit: contain;
            display: block;
            margin: 0 auto 16px;
        }
        .cert-institution { 
            color: #5A605C; 
            font-size: 12.5px; 
            font-weight: 700;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-bottom: 6px; 
        }
        .cert-title { 
            color: var(--cert-border); 
            font-family: 'Cinzel', serif;
            font-size: 28px; 
            font-weight: 700;
            letter-spacing: 2px; 
            margin: 8px 0 4px; 
        }
        .cert-office { 
            color: var(--cert-accent); 
            font-size: 13px; 
            font-weight: 700;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 28px; 
        }
        .cert-body-text { 
            font-family: 'Playfair Display', serif; 
            color: #2C302D; 
            font-size: 15px; 
            line-height: 1.8; 
            margin: 20px 0; 
        }
        .cert-ip-title { 
            font-family: 'Playfair Display', serif;
            font-size: 24px; 
            font-weight: 700;
            color: #161816; 
            margin: 18px 0; 
            padding: 8px 24px;
            display: inline-block;
            border-bottom: 2px solid var(--cert-accent);
            max-width: 90%;
            line-height: 1.4;
        }
        .cert-meta { 
            font-size: 12.5px; 
            color: #5A605C; 
            margin-top: 36px; 
            padding-top: 20px;
            border-top: 1px solid #E7E8E5;
            display: flex;
            justify-content: space-around;
        }
        .cert-meta-item {
            text-align: center;
        }
        .cert-meta-label {
            font-size: 10.5px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #787E7A;
            margin-bottom: 4px;
        }
        .cert-meta-value {
            font-family: 'JetBrains Mono', monospace;
            font-weight: 600;
            color: #161816;
            font-size: 13px;
        }

        @media (max-width: 720px) {
            body {
                padding: 16px 12px 28px;
            }
            .cert-toolbar {
                flex-wrap: wrap;
                gap: 10px;
                margin-bottom: 16px;
            }
            .cert-toolbar .btn {
                flex: 1 1 180px;
                justify-content: center;
                min-height: 44px;
            }
            .cert-wrapper {
                border-width: 7px;
                padding: 32px 20px;
            }
            .cert-wrapper::before {
                inset: 7px;
            }
            .cert-seal-img {
                width: 68px;
                height: 68px;
                margin-bottom: 12px;
            }
            .cert-title {
                font-size: 20px;
                letter-spacing: 1px;
            }
            .cert-office {
                font-size: 11px;
                letter-spacing: 1.4px;
                margin-bottom: 18px;
            }
            .cert-ip-title {
                font-size: 18px;
                padding: 6px 12px;
                max-width: 100%;
                word-break: break-word;
            }
            .cert-body-text {
                font-size: 14px;
                line-height: 1.65;
            }
            .cert-meta {
                flex-direction: column;
                gap: 14px;
                margin-top: 24px;
                padding-top: 16px;
            }
        }

        @media print { 
            .cert-toolbar { display: none; } 
            body { background: #FFFFFF; padding: 0; } 
            .cert-wrapper { border: 10px solid #105430; box-shadow: none; max-width: 100%; } 
        }
    </style>
</head>
<body>
    <div class="cert-toolbar">
        <a href="<?= BASE_URL ?>applicant/application_view.php?id=<?= $applicationId ?>" class="btn btn-outline">
            <i data-lucide="arrow-left" style="width:16px;height:16px;"></i> Return to Dossier
        </a>
        <button onclick="window.print()" class="btn btn-primary">
            <i data-lucide="printer" style="width:16px;height:16px;"></i> Print / Save as PDF
        </button>
    </div>

    <div class="cert-wrapper">
        <img src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png" alt="ZPPSU-IPO Official Seal" class="cert-seal-img" width="92" height="92">
        <div class="cert-institution">Republic of the Philippines &middot; Region IX</div>
        <div class="cert-institution" style="color:var(--cert-border);font-weight:800;">Zamboanga Peninsula Polytechnic State University</div>
        <h1 class="cert-title">Certificate of Approval</h1>
        <div class="cert-office">Intellectual Property Office</div>

        <p class="cert-body-text">
            This certifies that the intellectual property disclosure and formal filing titled
        </p>
        
        <div class="cert-ip-title">
            "<?= clean($application['title']) ?>"
        </div>

        <p class="cert-body-text">
            submitted by <strong><?= clean(format_user_row_name($application)) ?></strong>
            <?php if (!empty($application['college_name'])): ?>
                of the <strong><?= clean($application['college_name']) ?></strong>
            <?php endif; ?>
            under the institutional classification of <strong><?= clean($application['type_name']) ?></strong>,
            has been rigorously screened, technically evaluated, and officially granted
            <strong style="color:var(--cert-border);">FULL APPROVAL</strong> in accordance with Republic Act No. 8293
            (Intellectual Property Code of the Philippines) and university IP regulations.
        </p>

        <div class="cert-meta">
            <div class="cert-meta-item">
                <div class="cert-meta-label">Tracking Identification</div>
                <div class="cert-meta-value"><?= clean($application['tracking_code']) ?></div>
            </div>
            <div class="cert-meta-item">
                <div class="cert-meta-label">Approval Date</div>
                <div class="cert-meta-value"><?= format_date($application['updated_at'], 'F d, Y') ?></div>
            </div>
            <div class="cert-meta-item">
                <div class="cert-meta-label">Office Verification</div>
                <div class="cert-meta-value" style="color:var(--cert-accent);">VALIDATED &middot; IPO-ZPPSU</div>
            </div>
        </div>
    </div>

    <script>
        lucide.createIcons();
    </script>
</body>
</html>
