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

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? 'all';
$qualityFilter = $_GET['quality'] ?? 'all';

$allowedStatuses = ['all', 'active', 'inactive'];
$allowedQuality = ['all', 'incomplete', 'complete', 'duplicates'];
if (!in_array($statusFilter, $allowedStatuses, true)) $statusFilter = 'all';
if (!in_array($qualityFilter, $allowedQuality, true)) $qualityFilter = 'all';

$careers = [];
$sql = "SELECT career_id, career_name, description, required_skills, work_environment, category, is_active
        FROM careers ORDER BY career_name ASC";
$result = $conn->query($sql);

if (!$result) {
    http_response_code(500);
    exit('Unable to load career records. Please check the database connection and careers table.');
}

while ($row = $result->fetch_assoc()) {
    $careers[] = $row;
}
$result->free();

/* Detect duplicate names across every record, independent of the selected filters. */
$nameCounts = [];
foreach ($careers as $career) {
    $normalizedName = mb_strtolower(trim((string)$career['career_name']));
    if ($normalizedName !== '') {
        $nameCounts[$normalizedName] = ($nameCounts[$normalizedName] ?? 0) + 1;
    }
}

$allCount = count($careers);
$completeCount = 0;
$incompleteCount = 0;
$duplicateCount = 0;
$filteredCareers = [];

foreach ($careers as $career) {
    $missing = [];
    if (trim((string)$career['career_name']) === '') $missing[] = 'Career name';
    if (trim((string)$career['description']) === '') $missing[] = 'Description';
    if (trim((string)$career['required_skills']) === '') $missing[] = 'Required skills';
    if (trim((string)$career['category']) === '') $missing[] = 'Category';
    if (trim((string)$career['work_environment']) === '') $missing[] = 'Work environment';

    $normalizedName = mb_strtolower(trim((string)$career['career_name']));
    $isDuplicate = $normalizedName !== '' && ($nameCounts[$normalizedName] ?? 0) > 1;
    $isComplete = count($missing) === 0;

    if ($isComplete) $completeCount++;
    else $incompleteCount++;
    if ($isDuplicate) $duplicateCount++;

    $career['_missing'] = $missing;
    $career['_duplicate'] = $isDuplicate;
    $career['_complete'] = $isComplete;

    if ($statusFilter === 'active' && (int)$career['is_active'] !== 1) continue;
    if ($statusFilter === 'inactive' && (int)$career['is_active'] === 1) continue;
    if ($qualityFilter === 'incomplete' && $isComplete) continue;
    if ($qualityFilter === 'complete' && !$isComplete) continue;
    if ($qualityFilter === 'duplicates' && !$isDuplicate) continue;

    if ($search !== '') {
        $haystack = implode(' ', [
            $career['career_name'] ?? '',
            $career['description'] ?? '',
            $career['required_skills'] ?? '',
            $career['category'] ?? '',
            $career['work_environment'] ?? ''
        ]);
        if (stripos($haystack, $search) === false) continue;
    }

    $filteredCareers[] = $career;
}

$duplicateProfiles = 0;
foreach ($careers as $career) {
    $normalizedName = mb_strtolower(trim((string)$career['career_name']));
    if ($normalizedName !== '' && ($nameCounts[$normalizedName] ?? 0) > 1) $duplicateProfiles++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Quality Management | Career Recommendation System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <style>
        :root{--kb-primary:#0d6efd;--kb-primary-dark:#1e293b;--kb-accent:#e7f0ff;--kb-background:#f4f6f9;--kb-text:#212529;--kb-muted:#6c757d;--kb-border:#e5e7eb}
        *{box-sizing:border-box}
        body{margin:0;background:var(--kb-background);color:var(--kb-text);font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
        .sidebar{position:fixed;inset:0 auto 0 0;width:250px;background:var(--kb-primary-dark);color:#fff;padding:24px 15px;overflow-y:auto}
        .brand{font-weight:700;font-size:1.05rem;padding:0 12px 25px;line-height:1.5}
        .brand small{display:block;font-size:.76rem;font-weight:400;color:#cbd5e1}
        .nav-label{padding:15px 12px 7px;color:#94a3b8;font-size:.72rem;text-transform:uppercase;letter-spacing:.08em}
        .sidebar a{display:flex;gap:12px;align-items:center;padding:11px 12px;margin:3px 0;color:#cbd5e1;text-decoration:none;border-radius:8px;font-size:.92rem}
        .sidebar a:hover,.sidebar a.active{background:var(--kb-primary);color:#fff}
        .main{margin-left:250px;padding:30px;min-width:0}
        .page-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:15px;margin-bottom:24px}
        .page-heading h1{font-size:1.7rem;font-weight:700;margin:0 0 6px}
        .muted{color:var(--kb-muted)}
        .stat-card,.panel{background:#fff;border:1px solid var(--kb-border);border-radius:13px;box-shadow:0 2px 7px rgba(15,23,42,.035)}
        .stat-card{padding:20px;height:100%;display:flex;align-items:center;gap:16px}
        .stat-icon{width:46px;height:46px;border-radius:12px;display:grid;place-items:center;background:var(--kb-accent);color:var(--kb-primary);font-size:1.1rem;flex-shrink:0}
        .stat-number{font-size:1.65rem;font-weight:750;line-height:1.2}
        .stat-label{font-size:.86rem;color:var(--kb-muted);margin-top:4px}
        .panel{padding:22px;margin-top:22px}
        .panel-title{font-weight:700;font-size:1.05rem;margin:0}
        .form-control,.form-select{min-height:42px;border-color:#dbe1e8}
        .btn-primary{background:var(--kb-primary);border-color:var(--kb-primary)}
        .table thead th{font-size:.78rem;text-transform:uppercase;letter-spacing:.035em;color:#64748b;background:#f8fafc;border-bottom:1px solid var(--kb-border);white-space:nowrap}
        .table td{vertical-align:middle;padding-top:15px;padding-bottom:15px}
        .career-name{font-weight:650}
        .missing-list{display:flex;flex-wrap:wrap;gap:5px;max-width:360px}
        .missing-chip{font-size:.75rem;background:#fff3cd;color:#7a5700;border:1px solid #ffe69c;padding:3px 7px;border-radius:20px}
        .status-pill{display:inline-block;border-radius:20px;padding:4px 9px;font-size:.76rem;font-weight:600}
        .status-active{background:#d1e7dd;color:#0f5132}.status-inactive{background:#e9ecef;color:#495057}
        .quality-good{background:#d1e7dd;color:#0f5132}.quality-needs-work{background:#fff3cd;color:#7a5700}
        .duplicate-note{font-size:.76rem;color:#b02a37;margin-top:4px}
        .empty-state{text-align:center;padding:45px 15px;color:var(--kb-muted)}
        .empty-state i{font-size:2rem;margin-bottom:12px;color:#94a3b8}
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
        <a class="active" href="quality.php"><i class="fa-solid fa-shield-halved"></i> Data Quality</a>
    </nav>
    <div class="nav-label">Account</div>
    <a href="../logout.php"><i class="fa-solid fa-right-from-bracket"></i> Sign out</a>
</aside>

<main class="main">
    <div class="page-heading">
        <div>
            <h1>Data Quality Management</h1>
            <div class="muted">Review career profile completeness and identify duplicate career names.</div>
        </div>
        <a href="careers.php" class="btn btn-primary"><i class="fa-solid fa-briefcase me-2"></i>Manage Careers</a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-database"></i></div><div><div class="stat-number"><?= number_format($allCount) ?></div><div class="stat-label">Total profiles</div></div></div></div>
        <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div><div><div class="stat-number"><?= number_format($completeCount) ?></div><div class="stat-label">Complete profiles</div></div></div></div>
        <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-triangle-exclamation"></i></div><div><div class="stat-number"><?= number_format($incompleteCount) ?></div><div class="stat-label">Profiles needing attention</div></div></div></div>
        <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon"><i class="fa-solid fa-clone"></i></div><div><div class="stat-number"><?= number_format($duplicateProfiles) ?></div><div class="stat-label">Profiles with duplicate names</div></div></div></div>
    </div>

    <section class="panel">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div><h2 class="panel-title">Career profile audit</h2><div class="muted small mt-1">Missing fields are calculated from the saved database records.</div></div>
            <span class="badge text-bg-light border"><?= count($filteredCareers) ?> result(s)</span>
        </div>

        <form method="get" class="row g-2 mb-4">
            <div class="col-12 col-lg-5"><input type="search" name="search" class="form-control" placeholder="Search career, skills, category..." value="<?= e($search) ?>"></div>
            <div class="col-6 col-lg-3">
                <select name="quality" class="form-select">
                    <option value="all" <?= $qualityFilter === 'all' ? 'selected' : '' ?>>All quality statuses</option>
                    <option value="incomplete" <?= $qualityFilter === 'incomplete' ? 'selected' : '' ?>>Needs attention</option>
                    <option value="complete" <?= $qualityFilter === 'complete' ? 'selected' : '' ?>>Complete profiles</option>
                    <option value="duplicates" <?= $qualityFilter === 'duplicates' ? 'selected' : '' ?>>Duplicate names</option>
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <select name="status" class="form-select">
                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All statuses</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-6 col-lg-1 d-grid"><button class="btn btn-primary" type="submit" title="Apply filters"><i class="fa-solid fa-filter"></i></button></div>
            <div class="col-6 col-lg-1 d-grid"><a class="btn btn-outline-secondary" href="quality.php" title="Clear filters"><i class="fa-solid fa-rotate-left"></i></a></div>
        </form>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Career profile</th><th>Quality</th><th>Missing information</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php if (!$filteredCareers): ?>
                    <tr><td colspan="5"><div class="empty-state"><i class="fa-solid fa-clipboard-check d-block"></i><strong>No matching profiles</strong><div class="mt-1">Try changing the search term or filters.</div></div></td></tr>
                <?php else: ?>
                    <?php foreach ($filteredCareers as $career): ?>
                        <tr>
                            <td>
                                <div class="career-name"><?= e($career['career_name'] ?: 'Unnamed career') ?></div>
                                <div class="small muted mt-1">ID: <?= (int)$career['career_id'] ?></div>
                                <?php if ($career['_duplicate']): ?><div class="duplicate-note"><i class="fa-solid fa-clone me-1"></i>Duplicate name detected</div><?php endif; ?>
                            </td>
                            <td><span class="status-pill <?= $career['_complete'] ? 'quality-good' : 'quality-needs-work' ?>"><?= $career['_complete'] ? 'Complete' : 'Needs attention' ?></span></td>
                            <td>
                                <?php if (!$career['_missing']): ?>
                                    <span class="text-success small"><i class="fa-solid fa-check me-1"></i>No missing required fields</span>
                                <?php else: ?>
                                    <div class="missing-list"><?php foreach ($career['_missing'] as $field): ?><span class="missing-chip"><?= e($field) ?></span><?php endforeach; ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="status-pill <?= (int)$career['is_active'] === 1 ? 'status-active' : 'status-inactive' ?>"><?= (int)$career['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                            <td><a class="btn btn-sm btn-outline-primary" href="careers.php?action=edit&id=<?= (int)$career['career_id'] ?>"><i class="fa-solid fa-pen-to-square me-1"></i>Review</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <p class="small muted mt-3 mb-0"><i class="fa-solid fa-circle-info me-1"></i>A profile is marked complete when its name, description, required skills, category and work environment are all populated. Duplicate detection ignores letter case and surrounding spaces.</p>
</main>
</body>
</html>
