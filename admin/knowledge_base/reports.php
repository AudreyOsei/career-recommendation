<?php
session_start();

require_once __DIR__ . '/../../includes/db.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

$role = $_SESSION['admin_role'] ?? '';
if ($role !== 'knowledge_base_manager') {
    if ($role === 'system_admin') {
        header('Location: ../pages/dashboard.php');
        exit;
    }
    http_response_code(403);
    exit('Access denied.');
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function reportValues($raw): array {
    $parts = preg_split('/[,;\r\n]+/', (string)$raw) ?: [];
    $unique = [];
    foreach ($parts as $part) {
        $value = trim($part);
        if ($value === '') continue;
        $key = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        if (!isset($unique[$key])) $unique[$key] = $value;
    }
    return array_values($unique);
}

function csvSafe($value): string {
    $value = (string)$value;
    // Prevent spreadsheet formula execution when a CSV is opened in Excel or similar software.
    if ($value !== '' && preg_match('/^[\s]*[=+\-@]/', $value)) {
        return "'" . $value;
    }
    return $value;
}

$sql = "SELECT career_id, career_name, description, required_skills, work_environment, category, is_active
        FROM careers ORDER BY career_name ASC";
$result = $conn->query($sql);
if (!$result) {
    http_response_code(500);
    exit('Unable to load career records. Please check the database connection and careers table.');
}

$careers = [];
while ($row = $result->fetch_assoc()) $careers[] = $row;
$result->free();

$summary = [
    'total' => count($careers),
    'active' => 0,
    'inactive' => 0,
    'complete' => 0,
    'incomplete' => 0,
    'missing_description' => 0,
    'missing_skills' => 0,
    'missing_category' => 0,
    'missing_environment' => 0,
];
$categoryCounts = [];
$skillCounts = [];
$environmentCounts = [];
$nameCounts = [];

foreach ($careers as $career) {
    if ((int)$career['is_active'] === 1) $summary['active']++;
    else $summary['inactive']++;

    $missing = 0;
    if (trim((string)$career['description']) === '') { $summary['missing_description']++; $missing++; }
    if (trim((string)$career['required_skills']) === '') { $summary['missing_skills']++; $missing++; }
    if (trim((string)$career['category']) === '') { $summary['missing_category']++; $missing++; }
    if (trim((string)$career['work_environment']) === '') { $summary['missing_environment']++; $missing++; }
    if ($missing === 0 && trim((string)$career['career_name']) !== '') $summary['complete']++;
    else $summary['incomplete']++;

    $nameKey = function_exists('mb_strtolower') ? mb_strtolower(trim((string)$career['career_name']), 'UTF-8') : strtolower(trim((string)$career['career_name']));
    if ($nameKey !== '') $nameCounts[$nameKey] = ($nameCounts[$nameKey] ?? 0) + 1;

    foreach (reportValues($career['category']) as $value) {
        $key = strtolower($value);
        $categoryCounts[$key] = ['label' => $value, 'count' => ($categoryCounts[$key]['count'] ?? 0) + 1];
    }
    foreach (reportValues($career['required_skills']) as $value) {
        $key = strtolower($value);
        $skillCounts[$key] = ['label' => $value, 'count' => ($skillCounts[$key]['count'] ?? 0) + 1];
    }
    foreach (reportValues($career['work_environment']) as $value) {
        $key = strtolower($value);
        $environmentCounts[$key] = ['label' => $value, 'count' => ($environmentCounts[$key]['count'] ?? 0) + 1];
    }
}

$duplicateNames = array_filter($nameCounts, static fn($count) => $count > 1);
$sortCounts = static function (array &$items): void {
    uasort($items, static function ($a, $b) {
        return $b['count'] <=> $a['count'] ?: strcasecmp($a['label'], $b['label']);
    });
};
$sortCounts($categoryCounts);
$sortCounts($skillCounts);
$sortCounts($environmentCounts);

$reportType = $_GET['type'] ?? 'overview';
$allowedTypes = ['overview', 'careers', 'skills', 'categories', 'environments', 'quality'];
if (!in_array($reportType, $allowedTypes, true)) $reportType = 'overview';
$statusFilter = $_GET['status'] ?? 'all';
if (!in_array($statusFilter, ['all', 'active', 'inactive'], true)) $statusFilter = 'all';
$search = trim((string)($_GET['search'] ?? ''));

$filteredCareers = array_values(array_filter($careers, static function ($career) use ($statusFilter, $search) {
    if ($statusFilter === 'active' && (int)$career['is_active'] !== 1) return false;
    if ($statusFilter === 'inactive' && (int)$career['is_active'] !== 0) return false;
    if ($search !== '') {
        $text = implode(' ', [
            $career['career_name'] ?? '', $career['description'] ?? '',
            $career['required_skills'] ?? '', $career['category'] ?? '',
            $career['work_environment'] ?? ''
        ]);
        if (stripos($text, $search) === false) return false;
    }
    return true;
}));

$reportRows = [];
$reportHeaders = [];
$reportTitle = '';
switch ($reportType) {
    case 'careers':
        $reportTitle = 'Career Profile Register';
        $reportHeaders = ['Career ID', 'Career Name', 'Category', 'Required Skills', 'Work Environment', 'Status', 'Description'];
        foreach ($filteredCareers as $career) {
            $reportRows[] = [
                $career['career_id'], $career['career_name'], $career['category'],
                $career['required_skills'], $career['work_environment'],
                (int)$career['is_active'] === 1 ? 'Active' : 'Inactive', $career['description']
            ];
        }
        break;
    case 'quality':
        $reportTitle = 'Data Quality Report';
        $reportHeaders = ['Career ID', 'Career Name', 'Status', 'Missing Fields', 'Duplicate Name'];
        foreach ($filteredCareers as $career) {
            $missing = [];
            if (trim((string)$career['career_name']) === '') $missing[] = 'Career name';
            if (trim((string)$career['description']) === '') $missing[] = 'Description';
            if (trim((string)$career['required_skills']) === '') $missing[] = 'Required skills';
            if (trim((string)$career['category']) === '') $missing[] = 'Category';
            if (trim((string)$career['work_environment']) === '') $missing[] = 'Work environment';
            $nameKey = function_exists('mb_strtolower') ? mb_strtolower(trim((string)$career['career_name']), 'UTF-8') : strtolower(trim((string)$career['career_name']));
            $reportRows[] = [
                $career['career_id'], $career['career_name'],
                (int)$career['is_active'] === 1 ? 'Active' : 'Inactive',
                $missing ? implode(', ', $missing) : 'None',
                ($nameKey !== '' && ($nameCounts[$nameKey] ?? 0) > 1) ? 'Yes' : 'No'
            ];
        }
        break;
    case 'skills':
        $reportTitle = 'Skills Catalogue Report';
        $reportHeaders = ['Skill', 'Career Profile Count', 'Career Profiles'];
        foreach ($skillCounts as $item) {
            $linked = [];
            foreach ($filteredCareers as $career) {
                foreach (reportValues($career['required_skills']) as $skill) {
                    if (strcasecmp($skill, $item['label']) === 0) {
                        $linked[] = $career['career_name'];
                        break;
                    }
                }
            }
            if ($search !== '' && stripos($item['label'] . ' ' . implode(' ', $linked), $search) === false) continue;
            $reportRows[] = [$item['label'], count($linked), implode('; ', $linked)];
        }
        break;
    case 'categories':
        $reportTitle = 'Career Category Report';
        $reportHeaders = ['Category', 'Career Profile Count', 'Career Profiles'];
        foreach ($categoryCounts as $item) {
            $linked = [];
            foreach ($filteredCareers as $career) {
                foreach (reportValues($career['category']) as $category) {
                    if (strcasecmp($category, $item['label']) === 0) { $linked[] = $career['career_name']; break; }
                }
            }
            if ($search !== '' && stripos($item['label'] . ' ' . implode(' ', $linked), $search) === false) continue;
            $reportRows[] = [$item['label'], count($linked), implode('; ', $linked)];
        }
        break;
    case 'environments':
        $reportTitle = 'Work Environment Report';
        $reportHeaders = ['Work Environment', 'Career Profile Count', 'Career Profiles'];
        foreach ($environmentCounts as $item) {
            $linked = [];
            foreach ($filteredCareers as $career) {
                foreach (reportValues($career['work_environment']) as $environment) {
                    if (strcasecmp($environment, $item['label']) === 0) { $linked[] = $career['career_name']; break; }
                }
            }
            if ($search !== '' && stripos($item['label'] . ' ' . implode(' ', $linked), $search) === false) continue;
            $reportRows[] = [$item['label'], count($linked), implode('; ', $linked)];
        }
        break;
    default:
        $reportTitle = 'Knowledge Base Overview';
        $reportHeaders = ['Metric', 'Value'];
        $reportRows = [
            ['Total career profiles', $summary['total']],
            ['Active profiles', $summary['active']],
            ['Inactive profiles', $summary['inactive']],
            ['Complete profiles', $summary['complete']],
            ['Profiles needing attention', $summary['incomplete']],
            ['Missing descriptions', $summary['missing_description']],
            ['Missing required skills', $summary['missing_skills']],
            ['Missing categories', $summary['missing_category']],
            ['Missing work environments', $summary['missing_environment']],
            ['Duplicate career-name groups', count($duplicateNames)],
            ['Distinct categories', count($categoryCounts)],
            ['Distinct skills', count($skillCounts)],
            ['Distinct work environments', count($environmentCounts)],
        ];
        break;
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'knowledge-base-' . $reportType . '-' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    $output = fopen('php://output', 'w');
    // UTF-8 BOM improves compatibility with Microsoft Excel.
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, $reportHeaders);
    foreach ($reportRows as $row) {
        fputcsv($output, array_map('csvSafe', $row));
    }
    fclose($output);
    exit;
}

$types = [
    'overview' => 'Overview',
    'careers' => 'Career profiles',
    'skills' => 'Skills catalogue',
    'categories' => 'Categories',
    'environments' => 'Work environments',
    'quality' => 'Data quality'
];
$completionPercent = $summary['total'] > 0 ? round(($summary['complete'] / $summary['total']) * 100) : 0;
$exportParams = http_build_query(['type' => $reportType, 'status' => $statusFilter, 'search' => $search, 'export' => 'csv']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reports | Career Recommendation System</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<style>
:root{--kb-primary:#0d6efd;--kb-primary-dark:#1e293b;--kb-accent:#e7f0ff;--kb-background:#f4f6f9;--kb-text:#212529;--kb-muted:#6c757d;--kb-border:#e5e7eb}
*{box-sizing:border-box}body{margin:0;background:var(--kb-background);color:var(--kb-text);font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
.sidebar{position:fixed;inset:0 auto 0 0;width:250px;background:var(--kb-primary-dark);color:#fff;padding:24px 15px;overflow-y:auto}
.brand{font-weight:700;font-size:1.05rem;padding:0 12px 25px;line-height:1.5}.brand small{display:block;font-size:.76rem;font-weight:400;color:#cbd5e1}
.nav-label{padding:15px 12px 7px;color:#94a3b8;font-size:.72rem;text-transform:uppercase;letter-spacing:.08em}
.sidebar a{display:flex;gap:12px;align-items:center;padding:11px 12px;margin:3px 0;color:#cbd5e1;text-decoration:none;border-radius:8px;font-size:.92rem}
.sidebar a:hover,.sidebar a.active{background:var(--kb-primary);color:#fff}
.main{margin-left:250px;padding:30px;min-width:0}.page-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:15px;margin-bottom:24px}
.page-heading h1{font-size:1.7rem;font-weight:700;margin:0 0 6px}.muted{color:var(--kb-muted)}
.stat-card,.panel{background:#fff;border:1px solid var(--kb-border);border-radius:13px;box-shadow:0 2px 7px rgba(15,23,42,.035)}
.stat-card{padding:19px;height:100%;display:flex;align-items:center;gap:15px}.stat-icon{width:44px;height:44px;border-radius:12px;display:grid;place-items:center;background:var(--kb-accent);color:var(--kb-primary);flex-shrink:0}
.stat-number{font-size:1.6rem;font-weight:750;line-height:1.2}.stat-label{font-size:.84rem;color:var(--kb-muted);margin-top:4px}
.panel{padding:22px;margin-top:22px}.panel-title{font-weight:700;font-size:1.05rem;margin:0}
.form-control,.form-select{min-height:42px;border-color:#dbe1e8}.btn-primary{background:var(--kb-primary);border-color:var(--kb-primary)}
.report-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-top:18px}.report-tabs a{padding:9px 13px;border-radius:8px;border:1px solid var(--kb-border);background:#fff;text-decoration:none;color:#334155;font-size:.88rem}
.report-tabs a.active,.report-tabs a:hover{background:var(--kb-primary);border-color:var(--kb-primary);color:#fff}
.table thead th{font-size:.78rem;text-transform:uppercase;letter-spacing:.035em;color:#64748b;background:#f8fafc;white-space:nowrap}
.table td{vertical-align:middle;padding-top:13px;padding-bottom:13px;overflow-wrap:anywhere}
.table-wrap{overflow-x:auto}.report-label{font-weight:700}.empty{text-align:center;padding:35px;color:var(--kb-muted)}
@media(max-width:900px){.sidebar{position:relative;width:100%;height:auto}.main{margin-left:0;padding:20px}.sidebar .nav-links{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}.brand{padding-bottom:10px}}
@media(max-width:560px){.sidebar .nav-links{grid-template-columns:1fr}.page-heading{display:block}.page-heading .btn{margin-top:12px}.main{padding:14px}.panel{padding:14px}}
@media print{.sidebar,.no-print,.report-tabs,.filters,.page-heading .btn{display:none!important}.main{margin:0;padding:0}.panel,.stat-card{box-shadow:none;border:1px solid #ddd}.page-heading{margin-bottom:12px}body{background:#fff}.table{font-size:10pt}}
</style>
</head>
<body>
<aside class="sidebar">
    <div class="brand"><i class="fa-solid fa-compass me-2"></i>Career Recommendation<small>Knowledge Base Management</small></div>
    <div class="nav-label">Knowledge Base</div>
    <nav class="nav-links">
        <a href="dashboard.php"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>
        <a href="careers.php"><i class="fa-solid fa-briefcase"></i> Careers</a>
        <a href="skills.php"><i class="fa-solid fa-list-check"></i> Skills</a>
        <a href="categories.php"><i class="fa-solid fa-layer-group"></i> Categories</a>
        <a href="environments.php"><i class="fa-solid fa-building"></i> Work Environments</a>
        <a href="quality.php"><i class="fa-solid fa-shield-halved"></i> Data Quality</a>
        <a href="analytics.php"><i class="fa-solid fa-chart-column"></i> Analytics</a>
        <a class="active" href="reports.php"><i class="fa-solid fa-file-lines"></i> Reports</a>
    </nav>
    <div class="nav-label">Account</div><a href="../logout.php"><i class="fa-solid fa-right-from-bracket"></i> Sign out</a>
</aside>

<main class="main">
    <div class="page-heading">
        <div><h1>Reports</h1><div class="muted">Generate and export reports from the current career knowledge base.</div></div>
        <div class="d-flex flex-wrap gap-2 no-print">
            <button type="button" onclick="window.print()" class="btn btn-outline-secondary"><i class="fa-solid fa-print me-2"></i>Print / Save PDF</button>
            <a class="btn btn-primary" href="?<?= e($exportParams) ?>"><i class="fa-solid fa-file-csv me-2"></i>Export CSV</a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-6 col-xl-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-database"></i></div><div><div class="stat-number"><?= number_format($summary['total']) ?></div><div class="stat-label">Career profiles</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-toggle-on"></i></div><div><div class="stat-number"><?= number_format($summary['active']) ?></div><div class="stat-label">Active profiles</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div><div><div class="stat-number"><?= $completionPercent ?>%</div><div class="stat-label">Profile completeness</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-triangle-exclamation"></i></div><div><div class="stat-number"><?= number_format($summary['incomplete']) ?></div><div class="stat-label">Need attention</div></div></div></div>
    </div>

    <section class="panel">
        <h2 class="panel-title">Choose a report</h2>
        <div class="report-tabs no-print">
            <?php foreach ($types as $key => $label): ?>
                <a class="<?= $reportType === $key ? 'active' : '' ?>" href="?<?= e(http_build_query(['type' => $key])) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
        <form class="row g-2 mt-3 filters no-print" method="get" action="reports.php">
            <input type="hidden" name="type" value="<?= e($reportType) ?>">
            <div class="col-12 col-lg-6"><input class="form-control" type="search" name="search" value="<?= e($search) ?>" placeholder="Search within report"></div>
            <div class="col-8 col-lg-3"><select class="form-select" name="status"><option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All profile statuses</option><option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active only</option><option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive only</option></select></div>
            <div class="col-4 col-lg-3 d-grid"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-filter me-2"></i>Apply filters</button></div>
        </form>
    </section>

    <section class="panel">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div><h2 class="panel-title"><?= e($reportTitle) ?></h2><div class="muted small mt-1">Generated <?= e(date('d M Y, H:i')) ?> · <?= number_format(count($reportRows)) ?> row(s)</div></div>
            <a class="btn btn-sm btn-outline-primary no-print" href="?<?= e($exportParams) ?>"><i class="fa-solid fa-download me-1"></i>Download this report</a>
        </div>
        <div class="table-wrap">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><?php foreach ($reportHeaders as $header): ?><th><?= e($header) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php if (!$reportRows): ?>
                    <tr><td class="empty" colspan="<?= count($reportHeaders) ?>">No report records match your filters.</td></tr>
                <?php else: foreach ($reportRows as $row): ?>
                    <tr><?php foreach ($row as $index => $value): ?><td><?php if ($reportType === 'overview' && $index === 0): ?><span class="report-label"><?= e($value) ?></span><?php else: ?><?= e($value === '' || $value === null ? '—' : $value) ?><?php endif; ?></td><?php endforeach; ?></tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <p class="small muted mt-3"><i class="fa-solid fa-circle-info me-1"></i>CSV exports use the selected report and filters. Print / Save PDF uses your browser's print dialog. Reports are generated from the saved records in the <code>careers</code> table and do not change your data.</p>
</main>
</body>
</html>

