
<?php
session_start();

require_once __DIR__ . "/../../includes/db.php";

// 1. Authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit();
}

// 2. Role-based access control
$adminRole = $_SESSION['admin_role'] ?? '';

if ($adminRole !== 'knowledge_base_manager') {
    if ($adminRole === 'system_admin') {
        header("Location: ../pages/dashboard.php");
        exit();
    }

    http_response_code(403);
    exit("Access denied. You are not authorised to access this page.");
}

// 3. Initialise dashboard statistics
$totalCareers = 0;
$activeCareers = 0;
$inactiveCareers = 0;
$incompleteCareers = 0;
$recentCareers = [];
$dbError = false;

// 4. Retrieve knowledge base statistics
$statsSql = "
    SELECT
        COUNT(*) AS total_careers,
        COALESCE(SUM(is_active = 1), 0) AS active_careers,
        COALESCE(SUM(is_active = 0), 0) AS inactive_careers,
        COALESCE(SUM(
            description IS NULL OR TRIM(description) = ''
            OR required_skills IS NULL OR TRIM(required_skills) = ''
            OR work_environment IS NULL OR TRIM(work_environment) = ''
            OR category IS NULL OR TRIM(category) = ''
        ), 0) AS incomplete_careers
    FROM careers
";

$statsResult = mysqli_query($conn, $statsSql);

if ($statsResult) {
    $stats = mysqli_fetch_assoc($statsResult);

    $totalCareers = (int) $stats['total_careers'];
    $activeCareers = (int) $stats['active_careers'];
    $inactiveCareers = (int) $stats['inactive_careers'];
    $incompleteCareers = (int) $stats['incomplete_careers'];
} else {
    $dbError = true;
}

// 5. Retrieve recently added career profiles
$recentSql = "
    SELECT career_id, career_name, category, is_active,
           CASE
               WHEN description IS NULL OR TRIM(description) = ''
                 OR required_skills IS NULL OR TRIM(required_skills) = ''
                 OR work_environment IS NULL OR TRIM(work_environment) = ''
                 OR category IS NULL OR TRIM(category) = ''
               THEN 1
               ELSE 0
           END AS is_incomplete
    FROM careers
    ORDER BY career_id DESC
    LIMIT 5
";

$recentResult = mysqli_query($conn, $recentSql);

if ($recentResult) {
    while ($career = mysqli_fetch_assoc($recentResult)) {
        $recentCareers[] = $career;
    }
} else {
    $dbError = true;
}

// 6. Calculate profile completeness
$completeCareers = max(0, $totalCareers - $incompleteCareers);

$completenessRate = $totalCareers > 0
    ? round(($completeCareers / $totalCareers) * 100)
    : 0;

$managerName = $_SESSION['admin_name'] ?? 'Knowledge Base Manager';
$managerName = htmlspecialchars(
    $managerName,
    ENT_QUOTES,
    'UTF-8'
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Knowledge Base Workspace</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet">

    <style>
        :root {
    --kb-primary: #0d6efd;
    --kb-primary-dark: #1e293b;
    --kb-accent: #e7f0ff;
    --kb-background: #f4f6f9;
    --kb-text: #212529;
    --kb-muted: #6c757d;
    --kb-border: #e5e7eb;
}

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--kb-background);
            color: var(--kb-text);
            font-family: Arial, Helvetica, sans-serif;
        }

        .kb-layout {
            display: flex;
            min-height: 100vh;
        }

        .kb-sidebar {
            width: 250px;
            flex-shrink: 0;
            background: var(--kb-primary-dark);
            color: #fff;
            padding: 25px 16px;
        }

        .kb-brand {
            padding: 5px 12px 25px;
            border-bottom: 1px solid rgba(255,255,255,.15);
            margin-bottom: 25px;
        }

        .kb-brand-icon {
            width: 44px;
            height: 44px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            background: rgba(255,255,255,.12);
            font-size: 23px;
            margin-bottom: 14px;
        }

        .kb-brand h5 {
            font-weight: 700;
            margin-bottom: 6px;
        }

        .kb-brand p {
            color: #c2d9d4;
            font-size: 12px;
            margin: 0;
        }

        .kb-nav-label {
            color: #9fc5bd;
            text-transform: uppercase;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.2px;
            padding: 0 12px;
            margin: 22px 0 10px;
        }

        .kb-nav a {
            display: flex;
            align-items: center;
            gap: 12px;
            color: #d8e8e4;
            text-decoration: none;
            padding: 12px;
            margin-bottom: 5px;
            border-radius: 9px;
            font-size: 14px;
            transition: background .2s ease;
        }

        .kb-nav a:hover,
        .kb-nav a.active {
            background: rgba(255,255,255,.13);
            color: #fff;
        }

        .kb-nav a.active {
            border-left: 3px solid #8ad4bd;
            padding-left: 9px;
        }

        .kb-nav i {
            font-size: 17px;
        }

        .kb-logout {
            border-top: 1px solid rgba(255,255,255,.15);
            margin-top: 30px;
            padding-top: 18px;
        }

        .kb-main {
            flex: 1;
            min-width: 0;
        }

        .kb-topbar {
            background: #fff;
            border-bottom: 1px solid var(--kb-border);
            padding: 18px 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .kb-topbar-label {
            color: var(--kb-muted);
            font-size: 12px;
            margin-top: 4px;
        }

        .kb-role {
            background: var(--kb-accent);
            color: var(--kb-primary-dark);
            border-radius: 20px;
            padding: 8px 12px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .kb-content {
            padding: 32px;
            max-width: 1600px;
            margin: auto;
        }

        .kb-eyebrow {
            color: var(--kb-primary);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1.4px;
            margin-bottom: 8px;
        }

        .kb-heading {
            font-size: clamp(25px, 3vw, 34px);
            font-weight: 750;
            letter-spacing: -.8px;
            margin-bottom: 9px;
        }

        .kb-subtitle {
            color: var(--kb-muted);
            max-width: 700px;
            line-height: 1.7;
            font-size: 14px;
        }

        .kb-panel {
            background: #fff;
            border: 1px solid var(--kb-border);
            border-radius: 15px;
            padding: 23px;
            height: 100%;
        }

        .kb-stat {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
        }

        .kb-stat-label {
            color: var(--kb-muted);
            font-size: 13px;
            margin-bottom: 12px;
        }

        .kb-stat-number {
            font-size: 32px;
            font-weight: 750;
            line-height: 1.1;
            margin-bottom: 9px;
        }

        .kb-stat-note {
            font-size: 12px;
            color: var(--kb-muted);
        }

        .kb-stat-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            flex-shrink: 0;
            border-radius: 12px;
            background: var(--kb-accent);
            color: var(--kb-primary);
            font-size: 21px;
        }

        .kb-stat-icon.warning {
            background: #fff0d7;
            color: #936000;
        }

        .kb-stat-icon.danger {
            background: #fde8e8;
            color: #b42318;
        }

        .kb-section-title {
            font-size: 17px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .kb-section-description {
            font-size: 12px;
            color: var(--kb-muted);
            margin-bottom: 0;
        }

        .kb-action {
            display: flex;
            align-items: flex-start;
            gap: 15px;
            height: 100%;
            padding: 19px;
            border: 1px solid var(--kb-border);
            border-radius: 13px;
            background: #fff;
            text-decoration: none;
            color: var(--kb-text);
            transition: border-color .2s, transform .2s, box-shadow .2s;
        }

        .kb-action:hover {
            border-color: #8bbab0;
            transform: translateY(-2px);
            box-shadow: 0 8px 22px rgba(16,63,61,.07);
            color: var(--kb-text);
        }

        .kb-action-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 43px;
            height: 43px;
            flex-shrink: 0;
            border-radius: 11px;
            background: var(--kb-accent);
            color: var(--kb-primary);
            font-size: 21px;
        }

        .kb-action h6 {
            font-weight: 700;
            margin: 2px 0 7px;
        }

        .kb-action p {
            color: var(--kb-muted);
            font-size: 12px;
            line-height: 1.6;
            margin-bottom: 10px;
        }

        .kb-action-link {
            color: var(--kb-primary);
            font-size: 12px;
            font-weight: 700;
        }

        .kb-progress {
            height: 9px;
            background: #e8efec;
            border-radius: 10px;
            overflow: hidden;
        }

        .kb-progress-bar {
            height: 100%;
            background: var(--kb-primary);
            border-radius: 10px;
        }

        .kb-table {
            vertical-align: middle;
            margin-top: 15px;
        }

        .kb-table thead th {
            background: #f7f9f8;
            color: var(--kb-muted);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .5px;
            padding: 13px 12px;
            border-bottom: 1px solid var(--kb-border);
        }

        .kb-table tbody td {
            padding: 14px 12px;
            font-size: 13px;
            border-color: #edf1ef;
        }

        .kb-status {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .kb-status.active {
            color: #176448;
            background: #e0f4e9;
        }

        .kb-status.inactive {
            color: #6b7280;
            background: #eef0f2;
        }

        .kb-status.incomplete {
            color: #935f00;
            background: #fff0d3;
        }

        .kb-empty {
            text-align: center;
            color: var(--kb-muted);
            padding: 32px 10px !important;
        }

        .kb-footer {
            padding: 20px 32px;
            color: var(--kb-muted);
            font-size: 11px;
            border-top: 1px solid var(--kb-border);
            background: #fff;
        }

        @media (max-width: 900px) {
            .kb-sidebar {
                width: 210px;
            }

            .kb-content {
                padding: 24px 18px;
            }

            .kb-topbar {
                padding: 16px 20px;
            }
        }

        @media (max-width: 650px) {
            .kb-layout {
                display: block;
            }

            .kb-sidebar {
                width: 100%;
                padding: 16px;
            }

            .kb-brand {
                padding-bottom: 15px;
                margin-bottom: 12px;
            }

            .kb-brand-icon {
                display: none;
            }

            .kb-nav {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 4px;
            }

            .kb-nav-label {
                margin-top: 15px;
            }

            .kb-nav a {
                margin: 0;
                padding: 10px;
                font-size: 12px;
            }

            .kb-logout {
                margin-top: 12px;
                padding-top: 12px;
            }

            .kb-content {
                padding: 23px 14px;
            }

            .kb-topbar {
                padding: 14px;
            }

            .kb-role {
                font-size: 10px;
                padding: 7px 9px;
            }

            .kb-panel {
                padding: 17px;
            }
        }
    </style>
</head>

<body>

<div class="kb-layout">

    <!-- Knowledge Base Manager navigation -->
    <aside class="kb-sidebar">

        <div class="kb-brand">
            <div class="kb-brand-icon">
                <i class="bi bi-journal-richtext"></i>
            </div>

            <h5>Career Knowledge</h5>
            <p>Knowledge Base Workspace</p>
        </div>

        <nav class="kb-nav">

            <div class="kb-nav-label">Workspace</div>

            <a href="dashboard.php" class="active" aria-current="page">
                <i class="bi bi-grid-1x2"></i>
                Overview
            </a>

            <a href="careers.php">
                <i class="bi bi-briefcase"></i>
                Career Profiles
            </a>

            <div class="kb-nav-label">Career Data</div>

            <a href="skills.php">
                <i class="bi bi-tools"></i>
                Skills
            </a>

            <a href="categories.php">
                <i class="bi bi-tags"></i>
                Categories
            </a>

            <a href="environments.php">
                <i class="bi bi-building"></i>
                Work Environments
            </a>

            <div class="kb-nav-label">Quality</div>

            <a href="quality.php">
                <i class="bi bi-clipboard2-check"></i>
                Data Quality
            </a>

            <a href="reports.php">
                <i class="bi bi-file-earmark-bar-graph"></i>
                Knowledge Base Reports
            </a>

            <div class="kb-logout">
                <a href="../logout.php">
                    <i class="bi bi-box-arrow-left"></i>
                    Logout
                </a>
            </div>

        </nav>
    </aside>

    <!-- Main workspace -->
    <div class="kb-main">

        <header class="kb-topbar">
            <div>
                <strong>Knowledge Base Workspace</strong>
                <div class="kb-topbar-label">
                    Career information and data quality management
                </div>
            </div>

            <span class="kb-role">
                <i class="bi bi-shield-check me-1"></i>
                Knowledge Base Manager
            </span>
        </header>

        <main class="kb-content">

            <section class="mb-4">
                <div class="kb-eyebrow">Knowledge Base / Overview</div>

                <h1 class="kb-heading">Good day, <?= $managerName ?></h1>

                <p class="kb-subtitle">
                    Maintain accurate, complete and relevant career information
                    to support the system's personalised career recommendations.
                    Use this workspace to manage career profiles and monitor
                    the quality of the knowledge base.
                </p>
            </section>

            <?php if ($dbError): ?>
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    Some dashboard information could not be loaded. Check the
                    database connection and careers table before relying on
                    these statistics.
                </div>
            <?php endif; ?>

            <!-- Knowledge base statistics -->
            <section class="row g-3 mb-4">

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="kb-panel">
                        <div class="kb-stat">
                            <div>
                                <div class="kb-stat-label">Total career profiles</div>
                                <div class="kb-stat-number">
                                    <?= number_format($totalCareers) ?>
                                </div>
                                <div class="kb-stat-note">
                                    All records in the database
                                </div>
                            </div>

                            <div class="kb-stat-icon">
                                <i class="bi bi-database"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="kb-panel">
                        <div class="kb-stat">
                            <div>
                                <div class="kb-stat-label">Active careers</div>
                                <div class="kb-stat-number">
                                    <?= number_format($activeCareers) ?>
                                </div>
                                <div class="kb-stat-note">
                                    Marked available for use
                                </div>
                            </div>

                            <div class="kb-stat-icon">
                                <i class="bi bi-check-circle"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="kb-panel">
                        <div class="kb-stat">
                            <div>
                                <div class="kb-stat-label">Inactive careers</div>
                                <div class="kb-stat-number">
                                    <?= number_format($inactiveCareers) ?>
                                </div>
                                <div class="kb-stat-note">
                                    Not marked active
                                </div>
                            </div>

                            <div class="kb-stat-icon">
                                <i class="bi bi-pause-circle"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="kb-panel">
                        <div class="kb-stat">
                            <div>
                                <div class="kb-stat-label">Incomplete profiles</div>
                                <div class="kb-stat-number">
                                    <?= number_format($incompleteCareers) ?>
                                </div>
                                <div class="kb-stat-note">
                                    Missing one or more required fields
                                </div>
                            </div>

                            <div class="kb-stat-icon <?= $incompleteCareers > 0 ? 'warning' : '' ?>">
                                <i class="bi bi-exclamation-circle"></i>
                            </div>
                        </div>
                    </div>
                </div>

            </section>

            <!-- Management shortcuts -->
            <section class="mb-4">

                <div class="mb-3">
                    <h2 class="kb-section-title">Knowledge Base Management</h2>
                    <p class="kb-section-description">
                        Shortcuts to the main career data management tasks.
                    </p>
                </div>

                <div class="row g-3">

                    <div class="col-12 col-md-6 col-xl-4">
                        <a href="careers.php" class="kb-action">
                            <div class="kb-action-icon">
                                <i class="bi bi-briefcase"></i>
                            </div>

                            <div>
                                <h6>Career Profiles</h6>
                                <p>
                                    Add new careers, update descriptions,
                                    manage skills and maintain career records.
                                </p>
                                <span class="kb-action-link">
                                    Manage career profiles
                                    <i class="bi bi-arrow-right ms-1"></i>
                                </span>
                            </div>
                        </a>
                    </div>

                    <div class="col-12 col-md-6 col-xl-4">
                        <a href="skills.php" class="kb-action">
                            <div class="kb-action-icon">
                                <i class="bi bi-tools"></i>
                            </div>

                            <div>
                                <h6>Skills Management</h6>
                                <p>
                                    Review and maintain the skills associated
                                    with different career paths.
                                </p>
                                <span class="kb-action-link">
                                    Manage skills
                                    <i class="bi bi-arrow-right ms-1"></i>
                                </span>
                            </div>
                        </a>
                    </div>

                    <div class="col-12 col-md-6 col-xl-4">
                        <a href="categories.php" class="kb-action">
                            <div class="kb-action-icon">
                                <i class="bi bi-tags"></i>
                            </div>

                            <div>
                                <h6>Career Categories</h6>
                                <p>
                                    Organise career profiles into meaningful
                                    professional and industry categories.
                                </p>
                                <span class="kb-action-link">
                                    Manage categories
                                    <i class="bi bi-arrow-right ms-1"></i>
                                </span>
                            </div>
                        </a>
                    </div>

                    <div class="col-12 col-md-6 col-xl-4">
                        <a href="environments.php" class="kb-action">
                            <div class="kb-action-icon">
                                <i class="bi bi-building"></i>
                            </div>

                            <div>
                                <h6>Work Environments</h6>
                                <p>
                                    Maintain the working environments linked
                                    to each career profile.
                                </p>
                                <span class="kb-action-link">
                                    Manage environments
                                    <i class="bi bi-arrow-right ms-1"></i>
                                </span>
                            </div>
                        </a>
                    </div>

                    <div class="col-12 col-md-6 col-xl-4">
                        <a href="quality.php" class="kb-action">
                            <div class="kb-action-icon">
                                <i class="bi bi-clipboard2-check"></i>
                            </div>

                            <div>
                                <h6>Data Quality Review</h6>
                                <p>
                                    Identify incomplete career profiles that
                                    need descriptions, skills or other details.
                                </p>
                                <span class="kb-action-link">
                                    Review data quality
                                    <i class="bi bi-arrow-right ms-1"></i>
                                </span>
                            </div>
                        </a>
                    </div>

                    <div class="col-12 col-md-6 col-xl-4">
                        <a href="reports.php" class="kb-action">
                            <div class="kb-action-icon">
                                <i class="bi bi-file-earmark-bar-graph"></i>
                            </div>

                            <div>
                                <h6>Knowledge Base Reports</h6>
                                <p>
                                    Review career record totals, active profiles
                                    and data completeness.
                                </p>
                                <span class="kb-action-link">
                                    View knowledge base reports
                                    <i class="bi bi-arrow-right ms-1"></i>
                                </span>
                            </div>
                        </a>
                    </div>

                </div>
            </section>

            <!-- Data completeness -->
            <section class="row g-3 mb-4">

                <div class="col-12 col-lg-5">
                    <div class="kb-panel">

                        <h2 class="kb-section-title">Profile Completeness</h2>

                        <p class="kb-section-description mb-4">
                            Percentage of career profiles with all four
                            required information fields populated.
                        </p>

                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-semibold">Complete profiles</span>
                            <strong><?= $completenessRate ?>%</strong>
                        </div>

                        <div
                            class="kb-progress mb-3"
                            role="progressbar"
                            aria-label="Career profile completeness"
                            aria-valuenow="<?= $completenessRate ?>"
                            aria-valuemin="0"
                            aria-valuemax="100">

                            <div
                                class="kb-progress-bar"
                                style="width: <?= $completenessRate ?>%">
                            </div>
                        </div>

                        <div class="d-flex justify-content-between small text-secondary">
                            <span>
                                <?= number_format($completeCareers) ?> complete
                            </span>
                            <span>
                                <?= number_format($incompleteCareers) ?> incomplete
                            </span>
                        </div>

                        <?php if ($incompleteCareers > 0): ?>
                            <a href="quality.php"
                               class="btn btn-outline-success btn-sm mt-4">
                                Review incomplete profiles
                                <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        <?php else: ?>
                            <p class="small text-success mt-4 mb-0">
                                <i class="bi bi-check-circle me-1"></i>
                                No incomplete profiles detected by these checks.
                            </p>
                        <?php endif; ?>

                    </div>
                </div>

                <div class="col-12 col-lg-7">
                    <div class="kb-panel">

                        <h2 class="kb-section-title">Career Data Standards</h2>

                        <p class="kb-section-description mb-3">
                            Each profile should include the following information.
                        </p>

                        <div class="d-flex align-items-start gap-3 py-3 border-bottom">
                            <i class="bi bi-card-text text-success fs-5"></i>
                            <div>
                                <div class="fw-semibold small">Career description</div>
                                <div class="text-secondary small">
                                    Clear information about the role and its responsibilities.
                                </div>
                            </div>
                        </div>

                        <div class="d-flex align-items-start gap-3 py-3 border-bottom">
                            <i class="bi bi-tools text-success fs-5"></i>
                            <div>
                                <div class="fw-semibold small">Required skills</div>
                                <div class="text-secondary small">
                                    Relevant skills used to match a person's profile to a career.
                                </div>
                            </div>
                        </div>

                        <div class="d-flex align-items-start gap-3 py-3 border-bottom">
                            <i class="bi bi-building text-success fs-5"></i>
                            <div>
                                <div class="fw-semibold small">Work environment</div>
                                <div class="text-secondary small">
                                    Information about the environments in which the role may be performed.
                                </div>
                            </div>
                        </div>

                        <div class="d-flex align-items-start gap-3 pt-3">
                            <i class="bi bi-tags text-success fs-5"></i>
                            <div>
                                <div class="fw-semibold small">Career category</div>
                                <div class="text-secondary small">
                                    A category that helps organise and classify the career.
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

            </section>

            <!-- Recently added careers -->
            <section class="kb-panel mb-4">

                <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                    <div>
                        <h2 class="kb-section-title">Recent Career Records</h2>
                        <p class="kb-section-description">
                            The five most recently added career records, based on career ID.
                        </p>
                    </div>

                    <a href="careers.php"
                       class="btn btn-outline-success btn-sm">
                        View all careers
                        <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>

                <div class="table-responsive">

                    <table class="table kb-table mb-0">

                        <thead>
                            <tr>
                                <th>Career</th>
                                <th>Category</th>
                                <th>Status</th>
                                <th>Data quality</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php if (empty($recentCareers)): ?>

                            <tr>
                                <td colspan="4" class="kb-empty">
                                    <i class="bi bi-database fs-3 d-block mb-2"></i>
                                    No career records found.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($recentCareers as $career): ?>
                                <tr>
                                    <td class="fw-semibold">
                                        <?= htmlspecialchars(
                                            $career['career_name'] ?? '',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            $career['category'] ?? 'Uncategorised',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?php if ((int) $career['is_active'] === 1): ?>
                                            <span class="kb-status active">Active</span>
                                        <?php else: ?>
                                            <span class="kb-status inactive">Inactive</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if ((int) $career['is_incomplete'] === 1): ?>
                                            <span class="kb-status incomplete">
                                                Needs review
                                            </span>
                                        <?php else: ?>
                                            <span class="kb-status active">
                                                Complete
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php endif; ?>
                        </tbody>

                    </table>
                </div>

            </section>

        </main>

        <footer class="kb-footer">
            Career Recommendation System
            <span class="mx-2">|</span>
            Knowledge Base Management Workspace
        </footer>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
