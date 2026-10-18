<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../../includes/db.php';
if (!isset($_SESSION['admin_id'])) { header('Location: ../login.php'); exit; }
$adminRole = $_SESSION['admin_role'] ?? '';
if ($adminRole !== 'knowledge_base_manager') {
    if ($adminRole === 'system_admin') { header('Location: ../pages/dashboard.php'); exit; }
    http_response_code(403); exit('Access denied. You are not authorised to access this page.');
}
if (empty($_SESSION['kb_csrf_token'])) { $_SESSION['kb_csrf_token'] = bin2hex(random_bytes(32)); }
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function categoryList(string $raw): array {
    $parts = preg_split('/[,;\n\r]+/', $raw) ?: []; $out = []; $seen = [];
    foreach ($parts as $part) { $v = trim($part); if ($v === '') continue; $key = categoryKey($v); if (!isset($seen[$key])) { $seen[$key] = true; $out[] = $v; } }
    return $out;
}
function categoryKey(string $value): string { $value = trim($value); return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value); }
function loadCategoryCareers(mysqli $conn): array {
    $rows = []; $result = mysqli_query($conn, 'SELECT career_id, career_name, category, is_active FROM careers ORDER BY career_name ASC');
    if ($result) { while ($row = mysqli_fetch_assoc($result)) $rows[] = $row; mysqli_free_result($result); }
    return $rows;
}
function saveCareerCategories(mysqli $conn, int $careerId, array $categories): bool {
    $clean = []; $seen = [];
    foreach ($categories as $category) { $category = trim((string)$category); if ($category === '') continue; $key = categoryKey($category); if (!isset($seen[$key])) { $seen[$key] = true; $clean[] = $category; } }
    $joined = implode(', ', $clean); $stmt = mysqli_prepare($conn, 'UPDATE careers SET category = ? WHERE career_id = ?');
    if (!$stmt) return false; mysqli_stmt_bind_param($stmt, 'si', $joined, $careerId); $ok = mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt); return $ok;
}
$error = ''; $success = $_SESSION['kb_flash'] ?? ''; unset($_SESSION['kb_flash']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)$_SESSION['kb_csrf_token'], $token)) {
        $error = 'Your session token could not be verified. Refresh the page and try again.';
    } else {
        $action = (string)($_POST['form_action'] ?? '');
        $category = trim((string)($_POST['category'] ?? ''));
        $newCategory = trim((string)($_POST['new_category'] ?? ''));
        if ($action === 'add') {
            if ($category === '' || (function_exists('mb_strlen') ? mb_strlen($category) : strlen($category)) > 100 || preg_match('/[,;\r\n]/', $category)) {
                $error = 'Enter one category name of no more than 100 characters. Do not include commas or semicolons.';
            } else {
                $map = []; foreach (loadCategoryCareers($conn) as $row) foreach (categoryList((string)$row['category']) as $existing) $map[categoryKey($existing)] = true;
                if (isset($map[categoryKey($category)])) $error = 'That category already exists in one or more career profiles.';
                else { $_SESSION['kb_flash'] = 'Category name accepted. Assign it to a career profile below to save it to the knowledge base.'; header('Location: categories.php?new=' . rawurlencode($category)); exit; }
            }
        } elseif ($action === 'rename') {
            if ($category === '' || $newCategory === '' || preg_match('/[,;\r\n]/', $newCategory) || (function_exists('mb_strlen') ? mb_strlen($newCategory) : strlen($newCategory)) > 100) {
                $error = 'Choose an existing category and enter a valid new name (maximum 100 characters, without commas or semicolons).';
            } else {
                $rows = loadCategoryCareers($conn); $changed = 0; $failed = false;
                foreach ($rows as $row) {
                    $list = categoryList((string)$row['category']); $updated = []; $found = false;
                    foreach ($list as $existing) { if (categoryKey($existing) === categoryKey($category)) { $updated[] = $newCategory; $found = true; } else { $updated[] = $existing; } }
                    if ($found) { if (!saveCareerCategories($conn, (int)$row['career_id'], $updated)) { $failed = true; break; } $changed++; }
                }
                if ($failed) $error = 'The rename could not be completed for every career profile. Review the affected profiles before retrying.';
                elseif (!$changed) $error = 'That category was not found in any career profile.';
                else { $_SESSION['kb_flash'] = 'Category renamed across ' . $changed . ' career profile(s).'; header('Location: categories.php'); exit; }
            }
        } elseif ($action === 'delete') {
            if ($category === '') $error = 'Select a category to remove.';
            else {
                $rows = loadCategoryCareers($conn); $changed = 0; $failed = false;
                foreach ($rows as $row) {
                    $list = categoryList((string)$row['category']); $updated = array_values(array_filter($list, fn($item) => categoryKey($item) !== categoryKey($category)));
                    if (count($updated) !== count($list)) { if (!saveCareerCategories($conn, (int)$row['career_id'], $updated)) { $failed = true; break; } $changed++; }
                }
                if ($failed) $error = 'The category could not be removed from every career profile. Review the affected profiles before retrying.';
                elseif (!$changed) $error = 'That category was not found in any career profile.';
                else { $_SESSION['kb_flash'] = 'Category removed from ' . $changed . ' career profile(s).'; header('Location: categories.php'); exit; }
            }
        } elseif ($action === 'assign') {
            $careerId = filter_var($_POST['career_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            if ($careerId < 1 || $category === '') $error = 'Select a career profile and enter a valid category.';
            else {
                $stmt = mysqli_prepare($conn, 'SELECT category FROM careers WHERE career_id = ? LIMIT 1');
                if (!$stmt) $error = 'Unable to look up the selected career profile.';
                else {
                    mysqli_stmt_bind_param($stmt, 'i', $careerId); mysqli_stmt_execute($stmt); $res = mysqli_stmt_get_result($stmt); $row = mysqli_fetch_assoc($res); mysqli_stmt_close($stmt);
                    if (!$row) $error = 'The selected career profile was not found.';
                    else {
                        $list = categoryList((string)$row['category']); $exists = false; foreach ($list as $item) if (categoryKey($item) === categoryKey($category)) $exists = true;
                        if ($exists) $error = 'That category is already assigned to this career profile.';
                        elseif (saveCareerCategories($conn, $careerId, array_merge($list, [$category]))) { $_SESSION['kb_flash'] = 'Category assigned to the selected career profile.'; header('Location: categories.php'); exit; }
                        else $error = 'Unable to save the category assignment.';
                    }
                }
            }
        } else $error = 'The requested action is not recognised.';
    }
}
$rows = loadCategoryCareers($conn); $categoryMap = []; $activeCount = 0;
foreach ($rows as $row) {
    if ((int)$row['is_active'] === 1) $activeCount++;
    foreach (categoryList((string)$row['category']) as $name) { $key = categoryKey($name); if (!isset($categoryMap[$key])) $categoryMap[$key] = ['name' => $name, 'careers' => []]; $categoryMap[$key]['careers'][] = ['id' => (int)$row['career_id'], 'name' => (string)$row['career_name'], 'active' => (int)$row['is_active'] === 1]; }
}
$categories = array_values($categoryMap); usort($categories, fn($a, $b) => strcasecmp($a['name'], $b['name']));
$search = trim((string)($_GET['search'] ?? ''));
if ($search !== '') $categories = array_values(array_filter($categories, function ($item) use ($search) { if (stripos($item['name'], $search) !== false) return true; foreach ($item['careers'] as $career) if (stripos($career['name'], $search) !== false) return true; return false; }));
$selectedNew = trim((string)($_GET['new'] ?? '')); $careerOptions = $rows;
$totalCategories = count($categoryMap); $totalLinks = 0; foreach ($categoryMap as $item) $totalLinks += count($item['careers']);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Categories | Knowledge Base Manager</title>
<style>

:root{--kb-primary:#0d6efd;--kb-primary-dark:#1e293b;--kb-accent:#e7f0ff;--kb-background:#f4f6f9;--kb-text:#212529;--kb-muted:#6c757d;--kb-border:#e5e7eb}*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:var(--kb-background);color:var(--kb-text)}.sidebar{position:fixed;top:0;left:0;width:240px;height:100vh;padding:28px 18px;background:var(--kb-primary-dark);color:#fff;overflow-y:auto}.sidebar h2{margin:0 0 30px;font-size:20px}.sidebar a{display:block;margin-bottom:8px;padding:12px 14px;border-radius:6px;color:#e2e8f0;text-decoration:none;font-size:14px}.sidebar a:hover,.sidebar a.active{background:var(--kb-primary);color:#fff}.main{margin-left:240px;padding:32px}.page-header{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:24px}h1{margin:0 0 8px;font-size:27px}h2{font-size:18px;margin:0 0 14px}.subtitle{color:var(--kb-muted);font-size:14px;margin:0}.card{background:#fff;border:1px solid var(--kb-border);border-radius:10px;padding:22px;margin-bottom:22px;box-shadow:0 2px 5px rgba(0,0,0,.025)}.button{display:inline-block;border:1px solid var(--kb-primary);border-radius:6px;background:var(--kb-primary);color:#fff;padding:10px 14px;font-size:13px;text-decoration:none;cursor:pointer}.button.secondary{background:#fff;color:var(--kb-primary)}.button.danger{background:#fff;color:#b02a37;border-color:#dc3545}.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-bottom:22px}.stat{background:#fff;border:1px solid var(--kb-border);border-radius:10px;padding:18px}.stat span{display:block;color:var(--kb-muted);font-size:13px;margin-bottom:9px}.stat strong{font-size:27px}.notice{padding:12px 15px;border-radius:6px;margin-bottom:18px;font-size:14px}.success{background:#d1e7dd;color:#0f5132}.error{background:#f8d7da;color:#842029}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}.form-group{display:flex;flex-direction:column;gap:7px}.form-group label{font-size:13px;font-weight:600}.form-group input,.form-group select{width:100%;padding:10px 11px;border:1px solid #ced4da;border-radius:5px;font:14px Arial,sans-serif;background:#fff}.help{font-size:12px;color:var(--kb-muted)}.filters{display:flex;gap:10px;flex-wrap:wrap;margin:18px 0}.filters input{flex:1;min-width:220px;padding:10px;border:1px solid #ced4da;border-radius:5px}.table-wrapper{overflow-x:auto}table{width:100%;border-collapse:collapse;font-size:13px}th,td{padding:13px 12px;border-bottom:1px solid var(--kb-border);text-align:left;vertical-align:top}th{background:#f8f9fa;white-space:nowrap}.tag{display:inline-block;padding:4px 8px;border-radius:20px;background:var(--kb-accent);color:#084298;font-size:12px}.muted{color:var(--kb-muted)}.inline-form{display:inline-flex;gap:6px;align-items:center;flex-wrap:wrap}.inline-form input{max-width:180px;padding:7px;border:1px solid #ced4da;border-radius:4px}.actions{display:flex;gap:7px;flex-wrap:wrap}.empty{text-align:center;color:var(--kb-muted);padding:28px}.career-list{line-height:1.8}.small{font-size:12px;color:var(--kb-muted)}
@media(max-width:900px){.sidebar{position:static;width:100%;height:auto;padding:15px}.sidebar h2{margin-bottom:12px}.sidebar a{display:inline-block;margin:3px}.main{margin-left:0;padding:18px}.stats{grid-template-columns:1fr}.form-grid{grid-template-columns:1fr}}@media(max-width:560px){.filters{flex-direction:column}.page-header{align-items:flex-start}}
</style>
</head>
<body>
<aside class="sidebar">
    <h2>Knowledge Base</h2>
    <a href="dashboard.php">Dashboard</a>
    <a href="careers.php">Career Profiles</a>
    <a href="skills.php">Skills Management</a>
    <a href="categories.php" class="active">Categories</a>
    <a href="environments.php">Work Environments</a>
    <a href="quality.php">Data Quality</a>
    <a href="reports.php">Reports</a><a href="../logout.php">Logout</a>
</aside>

<main class="main">
    <div class="page-header">
        <div><h1>Categories Management</h1>
        <p class="subtitle">Manage the categories attached to career profiles and used by the recommendation engine.</p></div>
        <a class="button" href="careers.php?action=add">+ Add Career Profile</a></div>

        <?php if ($success !== ''): ?>
    <div class="notice success">
        
    <?= e($success) ?>

</div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div class="notice error">
        <?= e($error) ?></div><?php endif; ?>

        <div class="stats">
    
<div class="stat">
    <span>Unique Categories</span>
    
    <strong><?= (int)$totalCategories ?></strong>
</div>
<div class="stat">
    <span>Category-to-Career Links</span><strong><?= (int)$totalLinks ?></strong></div><div class="stat"><span>Career Profiles</span><strong><?= count($rows) ?></strong><div class="small"><?= (int)$activeCount ?> active profiles</div></div></div>

    <section class="card">
    <h2>Add a Category</h2>
    
    <p class="subtitle" style="margin-bottom:16px">Category names are stored in each career profile. Use one category name per entry; comma and semicolon are reserved as separators.</p>
    
    <form method="post" action="categories.php">
        
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['kb_csrf_token']) ?>"><input type="hidden" name="form_action" value="add">
    <div class="form-grid">
        <div class="form-group">
        <label for="category">New category name</label>
    <input id="category" name="category" maxlength="100" required placeholder="e.g. Technology"></div>
    <div class="form-group" style="justify-content:end">
        <button class="button" type="submit">Add Category</button>
    </div>
</div>
</form>
<?php if ($selectedNew !== ''): ?>
    <hr style="border:0;border-top:1px solid var(--kb-border);margin:20px 0">
    <h2>Assign “<?= e($selectedNew) ?>” to a Career</h2>
    <form method="post" action="categories.php">
        <input type="hidden" name="csrf_token" value="
        <?= e($_SESSION['kb_csrf_token']) ?>">
        
        <input type="hidden" name="form_action" value="assign">
        <input type="hidden" name="category" value="<?= e($selectedNew) ?>">
        <div class="form-grid">
            <div class="form-group">
                <label for="career_id">Career profile</label>
                <select id="career_id" name="career_id" required>
                    <option value="">Select a career</option>
                    <?php foreach ($careerOptions as $opt): ?>
                        <option value="<?= (int)$opt['career_id'] ?>">
                            
                        <?= e($opt['career_name']) ?>
                        <?= (int)$opt['is_active'] === 1 ? '' : ' (Inactive)' ?>
                    </option>
                        
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="justify-content:end">
                    <button class="button" type="submit">Assign Category</button>
                </div>
            </div>
        </form>
        <?php endif; ?>
    </section>

<section class="card">
    <h2>Category Records</h2>
    <form method="get" action="categories.php" class="filters">
        <input type="text" name="search" value="<?= e($search) ?>" placeholder="Search by category or career name">
        <button class="button" type="submit">Search</button>
        <a class="button secondary" href="categories.php">Reset</a>
    </form>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>Category</th>
                    <th>Career Profiles</th>
                    <th>Links</th>
                    <th>Rename Category</th>
                    <th>Remove</th>
                </tr>
            </thead>
            <tbody>
<?php if ($categories): foreach ($categories as $item): ?>
    <tr>
        <td>
            <strong>
                <?= e($item['name']) ?></strong>
            </td>
            <td class="career-list">
                <?php foreach ($item['careers'] as $career): ?>
                    <div><?= e($career['name']) ?> <?= $career['active'] ? '' : '<span class="small">(Inactive)</span>' ?></div><?php endforeach; ?>
                </td>
                <td>
                    <span class="tag">
                        <?= count($item['careers']) ?> career(s)</span>
                    </td>
                    <td>
                        <form method="post" action="categories.php" class="inline-form" onsubmit="return confirm('Rename this category across all associated career profiles?');">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['kb_csrf_token']) ?>">
                            <input type="hidden" name="form_action" value="rename">
                            <input type="hidden" name="category" value="<?= e($item['name']) ?>">
                            <input type="text" name="new_category" maxlength="100" required placeholder="New name">
                            <button class="button secondary" type="submit">Rename</button>
                        </form>
                    </td>
                    <td>
                        <form method="post" action="categories.php" onsubmit="return confirm('Remove this category from every associated career profile? This does not delete the career profiles.');">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['kb_csrf_token']) ?>">
                            <input type="hidden" name="form_action" value="delete">
                            <input type="hidden" name="category" value="<?= e($item['name']) ?>">
                            <button class="button danger" type="submit">Remove</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; else: ?>
                <tr>
                    <td colspan="5" class="empty">No categories found. Add categories to career profiles to see them listed here.</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
</main>
</body>
</html>
