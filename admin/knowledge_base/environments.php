<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/db.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

$adminRole = $_SESSION['admin_role'] ?? '';
if ($adminRole !== 'knowledge_base_manager') {
    if ($adminRole === 'system_admin') {
        header('Location: ../pages/dashboard.php');
        exit;
    }
    http_response_code(403);
    exit('Access denied. You are not authorised to access this page.');
}

if (empty($_SESSION['kb_csrf_token'])) {
    $_SESSION['kb_csrf_token'] = bin2hex(random_bytes(32));
}

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function splitEnvironments(string $value): array
{
    $parts = preg_split('/[,;]+/', $value) ?: [];
    $unique = [];
    foreach ($parts as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        $key = mb_strtolower($part, 'UTF-8');
        if (!isset($unique[$key])) {
            $unique[$key] = $part;
        }
    }
    return array_values($unique);
}

function environmentExists(array $environments, string $needle): bool
{
    foreach ($environments as $environment) {
        if (mb_strtolower($environment, 'UTF-8') === mb_strtolower(trim($needle), 'UTF-8')) {
            return true;
        }
    }
    return false;
}

$error = '';
$success = (string)($_SESSION['kb_flash'] ?? '');
unset($_SESSION['kb_flash']);
$selectedNew = trim((string)($_GET['assign'] ?? ''));

// Load career profiles from the existing database.
$careerOptions = [];
$loadStmt = mysqli_prepare($conn, 'SELECT career_id, career_name, work_environment, is_active FROM careers ORDER BY career_name ASC');
if ($loadStmt) {
    mysqli_stmt_execute($loadStmt);
    $loadResult = mysqli_stmt_get_result($loadStmt);
    while ($row = mysqli_fetch_assoc($loadResult)) {
        $row['environments'] = splitEnvironments((string)($row['work_environment'] ?? ''));
        $careerOptions[] = $row;
    }
    mysqli_stmt_close($loadStmt);
} else {
    $error = 'Unable to load career profiles from the database.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)$_SESSION['kb_csrf_token'], $token)) {
        $error = 'Your session token is invalid or expired. Refresh the page and try again.';
    } else {
        $formAction = (string)($_POST['form_action'] ?? '');
        $environment = trim((string)($_POST['environment'] ?? ''));
        $careerId = filter_var($_POST['career_id'] ?? null, FILTER_VALIDATE_INT);
        $careerId = ($careerId && $careerId > 0) ? (int)$careerId : 0;

        if ($formAction === 'add') {
            if ($environment === '' || mb_strlen($environment, 'UTF-8') > 100) {
                $error = 'Enter a work environment name of no more than 100 characters.';
            } elseif (preg_match('/[,;]/', $environment)) {
                $error = 'Environment names cannot contain commas or semicolons because these are used as separators.';
            } else {
                $exists = false;
                foreach ($careerOptions as $career) {
                    if (environmentExists($career['environments'], $environment)) {
                        $exists = true;
                        break;
                    }
                }
                if ($exists) {
                    $error = 'This work environment already exists. You can assign it to another career below.';
                } else {
                    $_SESSION['kb_flash'] = 'Work environment added to the knowledge-base list. Select a career to assign it.';
                    header('Location: environments.php?assign=' . rawurlencode($environment));
                    exit;
                }
            }
        } elseif ($formAction === 'assign') {
            if ($careerId < 1 || $environment === '') {
                $error = 'Select a career profile and a valid work environment.';
            } elseif (preg_match('/[,;]/', $environment) || mb_strlen($environment, 'UTF-8') > 100) {
                $error = 'The work environment name is invalid.';
            } else {
                $findStmt = mysqli_prepare($conn, 'SELECT career_name, work_environment FROM careers WHERE career_id = ? LIMIT 1');
                if (!$findStmt) {
                    $error = 'Unable to validate the selected career profile.';
                } else {
                    mysqli_stmt_bind_param($findStmt, 'i', $careerId);
                    mysqli_stmt_execute($findStmt);
                    $findResult = mysqli_stmt_get_result($findStmt);
                    $career = mysqli_fetch_assoc($findResult);
                    mysqli_stmt_close($findStmt);
                    if (!$career) {
                        $error = 'The selected career profile could not be found.';
                    } else {
                        $environments = splitEnvironments((string)($career['work_environment'] ?? ''));
                        if (environmentExists($environments, $environment)) {
                            $error = 'This career already has that work environment.';
                        } else {
                            $environments[] = $environment;
                            $newValue = implode(', ', $environments);
                            $updateStmt = mysqli_prepare($conn, 'UPDATE careers SET work_environment = ? WHERE career_id = ?');
                            if ($updateStmt) {
                                mysqli_stmt_bind_param($updateStmt, 'si', $newValue, $careerId);
                                if (mysqli_stmt_execute($updateStmt)) {
                                    mysqli_stmt_close($updateStmt);
                                    $_SESSION['kb_flash'] = 'Work environment assigned to ' . $career['career_name'] . ' successfully.';
                                    header('Location: environments.php');
                                    exit;
                                }
                                error_log('Environment assignment failed: ' . mysqli_stmt_error($updateStmt));
                                mysqli_stmt_close($updateStmt);
                            }
                            $error = 'Unable to save the work environment assignment.';
                        }
                    }
                }
            }
        } elseif ($formAction === 'rename') {
            $oldEnvironment = trim((string)($_POST['old_environment'] ?? ''));
            if ($oldEnvironment === '' || $environment === '' || preg_match('/[,;]/', $environment) || mb_strlen($environment, 'UTF-8') > 100) {
                $error = 'Enter a valid new work environment name.';
            } elseif (mb_strtolower($oldEnvironment, 'UTF-8') === mb_strtolower($environment, 'UTF-8')) {
                $error = 'The new name must be different from the current name.';
            } else {
                $affected = 0;
                $failed = false;
                // Update the exact environment token in every career profile, preserving other values.
                foreach ($careerOptions as $career) {
                    $environments = $career['environments'];
                    if (!environmentExists($environments, $oldEnvironment)) {
                        continue;
                    }
                    $updated = [];
                    foreach ($environments as $item) {
                        if (mb_strtolower($item, 'UTF-8') === mb_strtolower($oldEnvironment, 'UTF-8')) {
                            $item = $environment;
                        }
                        $duplicate = false;
                        foreach ($updated as $already) {
                            if (mb_strtolower($already, 'UTF-8') === mb_strtolower($item, 'UTF-8')) {
                                $duplicate = true;
                                break;
                            }
                        }
                        if (!$duplicate) {
                            $updated[] = $item;
                        }
                    }
                    $newValue = implode(', ', $updated);
                    $updateStmt = mysqli_prepare($conn, 'UPDATE careers SET work_environment = ? WHERE career_id = ?');
                    if (!$updateStmt) {
                        $failed = true;
                        break;
                    }
                    mysqli_stmt_bind_param($updateStmt, 'si', $newValue, $career['career_id']);
                    if (mysqli_stmt_execute($updateStmt)) {
                        $affected++;
                    } else {
                        $failed = true;
                        error_log('Environment rename failed: ' . mysqli_stmt_error($updateStmt));
                    }
                    mysqli_stmt_close($updateStmt);
                    if ($failed) {
                        break;
                    }
                }
                if ($failed) {
                    $error = 'The rename could not be completed for every career. Review the career profiles before trying again.';
                } else {
                    $_SESSION['kb_flash'] = 'Work environment renamed in ' . $affected . ' career profile(s).';
                    header('Location: environments.php');
                    exit;
                }
            }
        } elseif ($formAction === 'remove') {
            $environment = trim((string)($_POST['environment'] ?? ''));
            if ($environment === '') {
                $error = 'Select a work environment to remove.';
            } else {
                $affected = 0;
                $failed = false;
                foreach ($careerOptions as $career) {
                    if (!environmentExists($career['environments'], $environment)) {
                        continue;
                    }
                    $remaining = array_values(array_filter($career['environments'], static function ($item) use ($environment) {
                        return mb_strtolower($item, 'UTF-8') !== mb_strtolower($environment, 'UTF-8');
                    }));
                    $newValue = implode(', ', $remaining);
                    $updateStmt = mysqli_prepare($conn, 'UPDATE careers SET work_environment = ? WHERE career_id = ?');
                    if (!$updateStmt) {
                        $failed = true;
                        break;
                    }
                    mysqli_stmt_bind_param($updateStmt, 'si', $newValue, $career['career_id']);
                    if (mysqli_stmt_execute($updateStmt)) {
                        $affected++;
                    } else {
                        $failed = true;
                        error_log('Environment removal failed: ' . mysqli_stmt_error($updateStmt));
                    }
                    mysqli_stmt_close($updateStmt);
                    if ($failed) {
                        break;
                    }
                }
                if ($failed) {
                    $error = 'The work environment could not be removed from every career. Review the profiles before trying again.';
                } else {
                    $_SESSION['kb_flash'] = 'Work environment removed from ' . $affected . ' career profile(s). Career profiles were not deleted.';
                    header('Location: environments.php');
                    exit;
                }
            }
        } else {
            $error = 'The requested action is not recognised.';
        }
    }
}

// Re-read the data after processing a possible failed form submission.
$loadStmt = mysqli_prepare($conn, 'SELECT career_id, career_name, work_environment, is_active FROM careers ORDER BY career_name ASC');
$rows = [];
$allEnvironments = [];
$activeCount = 0;
$totalLinks = 0;
if ($loadStmt) {
    mysqli_stmt_execute($loadStmt);
    $loadResult = mysqli_stmt_get_result($loadStmt);
    while ($row = mysqli_fetch_assoc($loadResult)) {
        $row['environments'] = splitEnvironments((string)($row['work_environment'] ?? ''));
        $rows[] = $row;
        if ((int)$row['is_active'] === 1) {
            $activeCount++;
        }
        foreach ($row['environments'] as $environment) {
            $key = mb_strtolower($environment, 'UTF-8');
            if (!isset($allEnvironments[$key])) {
                $allEnvironments[$key] = ['name' => $environment, 'careers' => []];
            }
            $allEnvironments[$key]['careers'][] = $row['career_name'];
            $totalLinks++;
        }
    }
    mysqli_stmt_close($loadStmt);
}

$allEnvironments = array_values($allEnvironments);
usort($allEnvironments, static function ($a, $b) {
    return strcasecmp($a['name'], $b['name']);
});
$search = trim((string)($_GET['search'] ?? ''));
if ($search !== '') {
    $needle = mb_strtolower($search, 'UTF-8');
    $allEnvironments = array_values(array_filter($allEnvironments, static function ($item) use ($needle) {
        if (mb_strpos(mb_strtolower($item['name'], 'UTF-8'), $needle) !== false) {
            return true;
        }
        foreach ($item['careers'] as $careerName) {
            if (mb_strpos(mb_strtolower($careerName, 'UTF-8'), $needle) !== false) {
                return true;
            }
        }
        return false;
    }));
}
$totalUniqueEnvironments = count(array_unique(array_map(static function ($item) {
    return mb_strtolower($item['name'], 'UTF-8');
}, array_values((function () use ($conn) {
    $names = [];
    $stmt = mysqli_prepare($conn, 'SELECT work_environment FROM careers');
    if ($stmt) {
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($result)) {
            foreach (splitEnvironments((string)($r['work_environment'] ?? '')) as $name) {
                $names[] = ['name' => $name];
            }
        }
        mysqli_stmt_close($stmt);
    }
    return $names;
})()))));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Work Environments | Knowledge Base Manager</title>
<style>
:root{--kb-primary:#0d6efd;--kb-primary-dark:#1e293b;--kb-accent:#e7f0ff;--kb-background:#f4f6f9;--kb-text:#212529;--kb-muted:#6c757d;--kb-border:#e5e7eb}
*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:var(--kb-background);color:var(--kb-text)}
.sidebar{position:fixed;top:0;left:0;width:240px;height:100vh;padding:28px 18px;background:var(--kb-primary-dark);color:#fff;overflow-y:auto}.sidebar h2{margin:0 0 30px;font-size:20px}.sidebar a{display:block;margin-bottom:8px;padding:12px 14px;border-radius:6px;color:#e2e8f0;text-decoration:none;font-size:14px}.sidebar a:hover,.sidebar a.active{background:var(--kb-primary);color:#fff}
.main{margin-left:240px;padding:32px}.page-header{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:24px}h1{margin:0 0 8px;font-size:27px}h2{margin:0 0 12px;font-size:18px}.subtitle{margin:0;color:var(--kb-muted);line-height:1.5;font-size:14px}
.button{display:inline-block;padding:10px 14px;border:1px solid var(--kb-primary);border-radius:6px;background:var(--kb-primary);color:#fff;text-decoration:none;font-size:13px;cursor:pointer}.button:hover{background:#0b5ed7}.button.secondary{background:#fff;color:var(--kb-text);border-color:var(--kb-border)}.button.danger{background:#fff;color:#b02a37;border-color:#dc3545}
.card,.stat{background:#fff;border:1px solid var(--kb-border);border-radius:10px;padding:22px;margin-bottom:20px;box-shadow:0 2px 6px rgba(15,23,42,.03)}.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-bottom:20px}.stat span{display:block;color:var(--kb-muted);font-size:13px;margin-bottom:9px}.stat strong{font-size:27px}.notice{padding:13px 16px;border-radius:7px;margin-bottom:18px;font-size:14px}.notice.success{background:#d1e7dd;color:#0f5132}.notice.error{background:#f8d7da;color:#842029}
.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}.form-group{display:flex;flex-direction:column;gap:7px}.form-group label{font-size:13px;font-weight:600}.form-group input,.form-group select{width:100%;padding:11px 12px;border:1px solid #ced4da;border-radius:6px;font:inherit;background:#fff}.help{font-size:12px;color:var(--kb-muted);line-height:1.5}.filters{display:flex;gap:10px;margin-bottom:16px}.filters input{max-width:360px;flex:1;padding:10px 12px;border:1px solid #ced4da;border-radius:6px;font:inherit}.table-wrapper{overflow-x:auto}table{width:100%;border-collapse:collapse;font-size:13px}th,td{text-align:left;padding:13px 12px;border-bottom:1px solid var(--kb-border);vertical-align:top}th{background:#f8fafc;color:#475569;font-size:12px;white-space:nowrap}.pill{display:inline-block;padding:5px 8px;border-radius:20px;background:var(--kb-accent);color:#174ea6;font-size:12px;margin:2px 3px 2px 0}.muted{color:var(--kb-muted)}.inline-form{display:flex;gap:7px;align-items:center;flex-wrap:wrap;margin:0 0 8px}.inline-form input{width:160px;padding:7px 8px;border:1px solid #ced4da;border-radius:5px;font:inherit}.inline-form .button{padding:7px 9px}.empty{text-align:center;color:var(--kb-muted);padding:28px}.career-list{line-height:1.8}
@media(max-width:900px){.sidebar{position:static;width:auto;height:auto;padding:15px}.sidebar h2{margin-bottom:12px}.sidebar a{display:inline-block;margin:3px}.main{margin-left:0;padding:18px}.stats{grid-template-columns:1fr}.form-grid{grid-template-columns:1fr}}@media(max-width:560px){.filters{flex-direction:column}.filters input{max-width:none}.page-header{align-items:flex-start}}
</style>
</head>
<body>
<aside class="sidebar"><h2>Knowledge Base</h2><a href="dashboard.php">Dashboard</a><a href="careers.php">Career Profiles</a><a href="skills.php">Skills Management</a><a href="categories.php">Categories</a><a href="environments.php" class="active">Work Environments</a><a href="quality.php">Data Quality</a><a href="reports.php">Reports</a><a href="../logout.php">Logout</a></aside>
<main class="main">
<div class="page-header"><div><h1>Work Environments</h1><p class="subtitle">Manage the work settings attached to career profiles and used by the recommendation system.</p></div><a class="button" href="careers.php?action=add">+ Add Career Profile</a></div>
<?php if ($success !== ''): ?><div class="notice success"><?= e($success) ?></div><?php endif; ?><?php if ($error !== ''): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<div class="stats">
    <div class="stat"><span>Unique Work Environments</span><strong>
        
<?= (int)$totalUniqueEnvironments ?>

</strong>
</div>
<div class="stat">
    <span>Environment-to-Career Links</span>
    <strong><?= (int)$totalLinks ?>

</strong></div>
<div class="stat">
    <span>Career Profiles</span>
    <strong><?= count($rows) ?></strong>
    <div class="help">
        <?= (int)$activeCount ?> active profiles</div>
    </div></div>
<section class="card">
    <h2>Add a Work Environment</h2>
    <p class="subtitle" style="margin-bottom:16px">Add an environment name, then assign it to one or more career profiles. 
        Names are stored in each career profile's Work Environment field.</p>
<form method="post" action="environments.php">
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['kb_csrf_token']) ?>">
    <input type="hidden" name="form_action" value="add">
    <div class="form-grid"><div class="form-group">
        <label for="environment">Environment name</label>
        <input id="environment" name="environment" maxlength="100" required placeholder="e.g. Remote, Office-based, Hybrid">
        <span class="help">Use one environment per entry. Commas and semicolons are reserved as separators.</span></div>
        <div class="form-group" style="justify-content:end">
            <button class="button" type="submit">Add Environment</button>
        </div></div>
    
    </form>
<?php if ($selectedNew !== ''): ?>
    
    <hr style="border:0;border-top:1px solid var(--kb-border);margin:20px 0"><h2>Assign “<?= e($selectedNew) ?>” to a Career</h2>
    
    <form method="post" action="environments.php">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['kb_csrf_token']) ?>"><input type="hidden" name="form_action" value="assign"><input type="hidden" name="environment" value="<?= e($selectedNew) ?>"><div class="form-grid"><div class="form-group"><label for="career_id">Career profile</label><select id="career_id" name="career_id" required><option value="">Select a career</option><?php foreach ($careerOptions as $career): ?><option value="<?= (int)$career['career_id'] ?>"><?= e($career['career_name']) ?><?= (int)$career['is_active'] === 1 ? '' : ' (Inactive)' ?></option><?php endforeach; ?></select></div><div class="form-group" style="justify-content:end"><button class="button" type="submit">Assign Environment</button></div></div></form><?php endif; ?></section>
<section class="card"><h2>Environment Records</h2><form method="get" action="environments.php" class="filters"><input type="text" name="search" value="<?= e($search) ?>" placeholder="Search environment or career name"><button class="button" type="submit">Search</button><a class="button secondary" href="environments.php">Reset</a></form>
<div class="table-wrapper"><table><thead><tr><th>Work Environment</th><th>Assigned Careers</th><th>Rename</th><th>Remove</th></tr></thead><tbody>
<?php if (count($allEnvironments) > 0): foreach ($allEnvironments as $item): ?><tr><td><strong><?= e($item['name']) ?></strong></td><td class="career-list"><?php foreach ($item['careers'] as $careerName): ?><span class="pill"><?= e($careerName) ?></span><?php endforeach; ?></td><td><form class="inline-form" method="post" action="environments.php" onsubmit="return confirm('Rename this environment across all matching career profiles?')"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['kb_csrf_token']) ?>"><input type="hidden" name="form_action" value="rename"><input type="hidden" name="old_environment" value="<?= e($item['name']) ?>"><input name="environment" maxlength="100" required aria-label="New name for <?= e($item['name']) ?>" placeholder="New name"><button class="button" type="submit">Rename</button></form></td><td><form method="post" action="environments.php" onsubmit="return confirm('Remove this environment from all career profiles? The career profiles themselves will not be deleted.')"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['kb_csrf_token']) ?>"><input type="hidden" name="form_action" value="remove"><input type="hidden" name="environment" value="<?= e($item['name']) ?>"><button class="button danger" type="submit">Remove</button></form></td></tr><?php endforeach; else: ?><tr><td colspan="4" class="empty">No work environments found. Add an environment or reset your search.</td></tr><?php endif; ?>
</tbody>
</table>
</div>
</section>
<section class="card"><h2>Career Environment Overview</h2><p class="subtitle" style="margin-bottom:16px">This view shows each profile's current environment values, including inactive careers.</p><div class="table-wrapper"><table><thead><tr><th>Career Profile</th><th>Work Environments</th><th>Status</th></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><td><?= e($row['career_name']) ?></td><td><?php if ($row['environments']): foreach ($row['environments'] as $environment): ?><span class="pill"><?= e($environment) ?></span><?php endforeach; else: ?><span class="muted">Not specified</span><?php endif; ?></td><td><?= (int)$row['is_active'] === 1 ? '<span class="pill">Active</span>' : '<span class="pill">Inactive</span>' ?></td></tr><?php endforeach; ?></tbody></table></div></section>
</main>
</body>
</html>
