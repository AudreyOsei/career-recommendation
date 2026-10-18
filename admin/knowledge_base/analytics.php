
code = r'''<?php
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

function splitValues($value): array {
    $parts = preg_split('/[,;]+/', (string)$value);
    $values = [];
    foreach ($parts as $part) {
        $part = trim($part);
        if ($part !== '') {
            $key = strtolower($part);
            if (!isset($values[$key])) {
                $values[$key] = $part;
            }
        }
    }
    return array_values($values);
}

$sql = "SELECT career_id, career_name, description, required_skills, work_environment, category, is_active
        FROM careers ORDER BY career_name ASC";
$result = $conn->query($sql);

if (!$result) {
    http_response_code(500);
    exit('Unable to load career records. Please check the database connection and careers table.');
}

$careers = [];
while ($row = $result->fetch_assoc()) {
    $careers[] = $row;
}
$result->free();

$total = count($careers);
$active = 0;
$inactive = 0;
$complete = 0;
$incomplete = 0;
$categoryCounts = [];
$skillCounts = [];
$environmentCounts = [];
$missingFieldCounts = [
    'Description' => 0,
    'Required skills' => 0,
    'Category' => 0,
    'Work environment' => 0
];

foreach ($careers as $career) {
    if ((int)$career['is_active'] === 1) $active++;
    else $inactive++;

    $missing = 0;
    if (trim((string)$career['description']) === '') {
        $missingFieldCounts['Description']++;
        $missing++;
    }
    if (trim((string)$career['required_skills']) === '') {
        $missingFieldCounts['Required skills']++;
        $missing++;
    }
    if (trim((string)$career['category']) === '') {
        $missingFieldCounts['Category']++;
        $missing++;
    }
    if (trim((string)$career['work_environment']) === '') {
        $missingFieldCounts['Work environment']++;
        $missing++;
    }
    if ($missing === 0 && trim((string)$career['career_name']) !== '') $complete++;
    else $incomplete++;

    foreach (splitValues($career['category']) as $value) {
        $key = strtolower($value);
        $categoryCounts[$key] = ['label' => $value, 'count' => ($categoryCounts[$key]['count'] ?? 0) + 1];
    }
    foreach (splitValues($career['required_skills']) as $value) {
        $key = strtolower($value);
        $skillCounts[$key] = ['label' => $value, 'count' => ($skillCounts[$key]['count'] ?? 0) + 1];
    }
    foreach (splitValues($career['work_environment']) as $value) {
        $key = strtolower($value);
        $environmentCounts[$key] = ['label' => $value, 'count' => ($environmentCounts[$key]['count'] ?? 0) + 1];
    }
}

$sortCounts = static function (array &$counts): void {
    uasort($counts, static function ($a, $b) {
        return $b['count'] <=> $a['count'] ?: strcasecmp($a['label'], $b['label']);
    });
};
$sortCounts($categoryCounts);
$sortCounts($skillCounts);
$sortCounts($environmentCounts);

$topCategories = array_slice($categoryCounts, 0, 8, true);
$topSkills = array_slice($skillCounts, 0, 10, true);
$topEnvironments = array_slice($environmentCounts, 0, 8, true);

$categoryLabels = array_map(static fn($item) => $item['label'], array_values($topCategories));
$categoryValues = array_map(static fn($item) => $item['count'], array_values($topCategories));
$skillLabels = array_map(static fn($item) => $item['label'], array_values($topSkills));
$skillValues = array_map(static fn($item) => $item['count'], array_values($topSkills));
$environmentLabels = array_map(static fn($item) => $item['label'], array_values($topEnvironments));
$environmentValues = array_map(static fn($item) => $item['count'], array_values($topEnvironments));

$duplicateNames = [];
foreach ($careers as $career) {
    $name = strtolower(trim((string)$career['career_name']));
    if ($name !== '') $duplicateNames[$name] = ($duplicateNames[$name] ?? 0) + 1;
}
$duplicateGroups = count(array_filter($duplicateNames, static fn($count) => $count > 1));

$activePercent = $total > 0 ? round(($active / $total) * 100) : 0;
$completePercent = $total > 0 ? round(($complete / $total) * 100) : 0;

$chartData = [
    'categoryLabels' => $categoryLabels,
    'categoryValues' => $categoryValues,
    'skillLabels' => $skillLabels,
    'skillValues' => $skillValues,
    'environmentLabels' => $environmentLabels,
    'environmentValues' => $environmentValues,
    'active' => $active,
    'inactive' => $inactive,
    'missingLabels' => array_keys($missingFieldCounts),
    'missingValues' => array_values($missingFieldCounts)
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Knowledge Base Analytics | Career Recommendation System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root{--kb-primary:#0d6efd;--kb-primary-dark:#1e293b;--kb-accent:#e7f0ff;--kb-background:#f4f6f9;--kb-text:#212529;--kb-muted:#6c757d;--kb-border:#e5e7eb}
        *{box-sizing:border-box}
        body{margin:0;background:var(--kb-background);color:var(--kb-text);font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
        .sidebar{position:fixed;inset:0 auto 0 0;width:250px;background:var(--kb-primary-dark);color:#fff;padding:24px 15px;overflow-y:auto}
        .brand{font-weight:700;font-size:1.05rem;padding:0 12px 25px;line-height:1.5}.brand small{display:block;font-size:.76rem;font-weight:400;color:#cbd5e1}
        .nav-label{padding:15px 12px 7px;color:#94a3b8;font-size:.72rem;text-transform:uppercase;letter-spacing:.08em}
        .sidebar a{display:flex;gap:12px;align-items:center;padding:11px 12px;margin:3px 0;color:#cbd5e1;text-decoration:none;border-radius:8px;font-size:.92rem}
        .sidebar a:hover,.sidebar a.active{background:var(--kb-primary);color:#fff}
        .main{margin-left:250px;padding:30px;min-width:0}
        .page-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:15px;margin-bottom:24px}
        .page-heading h1{font-size:1.7rem;font-weight:700;margin:0 0 6px}.muted{color:var(--kb-muted)}
        .stat-card,.panel{background:#fff;border:1px solid var(--kb-border);border-radius:13px;box-shadow:0 2px 7px rgba(15,23,42,.035)}
        .stat-card{padding:20px;height:100%;display:flex;align-items:center;gap:16px}
        .stat-icon{width:46px;height:46px;border-radius:12px;display:grid;place-items:center;background:var(--kb-accent);color:var(--kb-primary);font-size:1.1rem;flex-shrink:0}
        .stat-number{font-size:1.65rem;font-weight:750;line-height:1.2}.stat-label{font-size:.86rem;color:var(--kb-muted);margin-top:4px}
        .panel{padding:22px;height:100%}.panel-title{font-weight:700;font-size:1.03rem;margin:0}
        .chart-wrap{position:relative;height:290px;margin-top:20px}
        .progress{height:8px;background:#e9ecef}.progress-bar{background:var(--kb-primary)}
        .metric-row{display:flex;justify-content:space-between;gap:12px;margin:17px 0 7px;font-size:.9rem}
        .table thead th{font-size:.78rem;text-transform:uppercase;letter-spacing:.035em;color:#64748b;background:#f8fafc}
        .table td{vertical-align:middle}.rank-number{display:inline-grid;place-items:center;width:27px;height:27px;border-radius:8px;background:var(--kb-accent);color:var(--kb-primary);font-size:.8rem;font-weight:700}
        .empty-chart{height:290px;display:grid;place-items:center;color:var(--kb-muted);text-align:center;padding:20px}
        @media(max-width:900px){.sidebar{position:relative;width:100%;height:auto}.main{margin-left:0;padding:20px}.sidebar .nav-links{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}.brand{padding-bottom:10px}}
        @media(max-width:560px){.sidebar .nav-links{grid-template-columns:1fr}.page-heading{display:block}.page-heading .btn{margin-top:12px}.main{padding:14px}.panel{padding:14px}}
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
        <a class="active" href="analytics.php"><i class="fa-solid fa-chart-column"></i> Analytics & Reports</a>
    </nav>
    <div class="nav-label">Account</div>
    <a href="../logout.php"><i class="fa-solid fa-right-from-bracket"></i> Sign out</a>
</aside>

<main class="main">
    <div class="page-heading">
        <div><h1>Knowledge Base Analytics</h1><div class="muted">Understand career coverage, common skills and profile maintenance needs.</div></div>
        <a href="quality.php" class="btn btn-outline-primary"><i class="fa-solid fa-shield-halved me-2"></i>Open Data Quality</a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-database"></i></div><div><div class="stat-number"><?= number_format($total) ?></div><div class="stat-label">Career profiles</div></div></div></div>
        <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-toggle-on"></i></div><div><div class="stat-number"><?= number_format($active) ?></div><div class="stat-label">Active profiles</div></div></div></div>
        <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div><div><div class="stat-number"><?= $completePercent ?>%</div><div class="stat-label">Profile completeness</div></div></div></div>
        <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-clone"></i></div><div><div class="stat-number"><?= number_format($duplicateGroups) ?></div><div class="stat-label">Duplicate name groups</div></div></div></div>
    </div>

    <div class="row g-3 mt-1">
        <div class="col-12 col-xl-6"><section class="panel">
            <h2 class="panel-title">Career categories</h2><div class="muted small mt-1">Most frequently assigned categories across career profiles.</div>
            <?php if ($categoryLabels): ?><div class="chart-wrap"><canvas id="categoryChart" aria-label="Career category chart"></canvas></div><?php else: ?><div class="empty-chart">No category data is available yet.</div><?php endif; ?>
        </section></div>
        <div class="col-12 col-xl-6"><section class="panel">
            <h2 class="panel-title">Most common skills</h2><div class="muted small mt-1">Skills recorded most often in career profiles.</div>
            <?php if ($skillLabels): ?><div class="chart-wrap"><canvas id="skillChart" aria-label="Most common skills chart"></canvas></div><?php else: ?><div class="empty-chart">No skills data is available yet.</div><?php endif; ?>
        </section></div>
        <div class="col-12 col-xl-6"><section class="panel">
            <h2 class="panel-title">Profile status</h2><div class="muted small mt-1">Current active and inactive records.</div>
            <div class="chart-wrap"><canvas id="statusChart" aria-label="Active and inactive profile chart"></canvas></div>
            <div class="metric-row"><span>Active profiles</span><strong><?= number_format($active) ?> (<?= $activePercent ?>%)</strong></div>
            <div class="progress"><div class="progress-bar" role="progressbar" style="width:<?= $activePercent ?>%" aria-valuenow="<?= $activePercent ?>" aria-valuemin="0" aria-valuemax="100"></div></div>
            <div class="metric-row"><span>Inactive profiles</span><strong><?= number_format($inactive) ?></strong></div>
        </section></div>
        <div class="col-12 col-xl-6"><section class="panel">
            <h2 class="panel-title">Data quality overview</h2><div class="muted small mt-1">Counts of profiles missing key fields.</div>
            <div class="chart-wrap"><canvas id="qualityChart" aria-label="Missing profile fields chart"></canvas></div>
            <a href="quality.php?quality=incomplete" class="btn btn-sm btn-outline-primary mt-2"><i class="fa-solid fa-magnifying-glass me-1"></i>Review incomplete profiles</a>
        </section></div>
    </div>

    <div class="row g-3 mt-1">
        <div class="col-12 col-xl-6"><section class="panel">
            <h2 class="panel-title">Category coverage</h2><div class="muted small mt-1 mb-3">Top categories by number of career profiles.</div>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>#</th><th>Category</th><th class="text-end">Profiles</th></tr></thead><tbody>
            <?php if (!$topCategories): ?><tr><td colspan="3" class="text-center muted py-4">No category records found.</td></tr><?php else: $i=1; foreach ($topCategories as $item): ?><tr><td><span class="rank-number"><?= $i++ ?></span></td><td><?= e($item['label']) ?></td><td class="text-end fw-semibold"><?= number_format($item['count']) ?></td></tr><?php endforeach; endif; ?>
            </tbody></table></div>
        </section></div>
        <div class="col-12 col-xl-6"><section class="panel">
            <h2 class="panel-title">Work environment coverage</h2><div class="muted small mt-1 mb-3">Most frequently recorded work environments.</div>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>#</th><th>Work environment</th><th class="text-end">Profiles</th></tr></thead><tbody>
            <?php if (!$topEnvironments): ?><tr><td colspan="3" class="text-center muted py-4">No work environment records found.</td></tr><?php else: $i=1; foreach ($topEnvironments as $item): ?><tr><td><span class="rank-number"><?= $i++ ?></span></td><td><?= e($item['label']) ?></td><td class="text-end fw-semibold"><?= number_format($item['count']) ?></td></tr><?php endforeach; endif; ?>
            </tbody></table></div>
        </section></div>
    </div>
    <p class="small muted mt-3 mb-0"><i class="fa-solid fa-circle-info me-1"></i>Reports are calculated from saved records in the <code>careers</code> table. Category, skill and environment counts are based on comma- or semicolon-separated values; a profile is counted once per distinct value.</p>
</main>

<script>
const analytics = <?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const chartFont = {family: 'Inter, system-ui, sans-serif'};
const baseOptions = {responsive:true, maintainAspectRatio:false, plugins:{legend:{labels:{usePointStyle:true, boxWidth:8, font:chartFont}}}};
if (document.getElementById('categoryChart')) {
    new Chart(document.getElementById('categoryChart'), {
        type:'bar',
        data:{labels:analytics.categoryLabels,datasets:[{label:'Profiles',data:analytics.categoryValues,backgroundColor:'#0d6efd',borderRadius:5}]},
        options:{...baseOptions,indexAxis:'y',scales:{x:{beginAtZero:true,ticks:{precision:0}},y:{grid:{display:false}}},plugins:{legend:{display:false}}}
    });
}
if (document.getElementById('skillChart')) {
    new Chart(document.getElementById('skillChart'), {
        type:'bar',
        data:{labels:analytics.skillLabels,datasets:[{label:'Profiles',data:analytics.skillValues,backgroundColor:'#6ea8fe',borderRadius:5}]},
        options:{...baseOptions,indexAxis:'y',scales:{x:{beginAtZero:true,ticks:{precision:0}},y:{grid:{display:false}}},plugins:{legend:{display:false}}}
    });
}
new Chart(document.getElementById('statusChart'), {
    type:'doughnut',
    data:{labels:['Active','Inactive'],datasets:[{data:[analytics.active,analytics.inactive],backgroundColor:['#0d6efd','#ced4da'],borderWidth:0}]},
    options:{...baseOptions,cutout:'68%'}
});
new Chart(document.getElementById('qualityChart'), {
    type:'bar',
    data:{labels:analytics.missingLabels,datasets:[{label:'Profiles missing field',data:analytics.missingValues,backgroundColor:'#ffc107',borderRadius:5}]},
    options:{...baseOptions,scales:{y:{beginAtZero:true,ticks:{precision:0}},x:{grid:{display:false}}},plugins:{legend:{display:false}}}
});
</script>
</body>
</html>

