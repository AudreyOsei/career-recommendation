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

function skillList(string $raw): array
{
    $parts = preg_split('/[,;\n\r]+/', $raw) ?: [];
    $skills = [];
    foreach ($parts as $part) {
        $skill = trim($part);
        if ($skill !== '') {
            $skills[] = $skill;
        }
    }
    return $skills;
}

function skillKey(string $skill): string
{
    return function_exists('mb_strtolower') ? mb_strtolower(trim($skill), 'UTF-8') : strtolower(trim($skill));
}

function loadCareerRows(mysqli $conn): array
{
    $rows = [];
    $result = mysqli_query($conn, 'SELECT career_id, career_name, required_skills, is_active FROM careers ORDER BY career_name ASC');
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
        mysqli_free_result($result);
    }
    return $rows;
}

function saveCareerSkills(mysqli $conn, int $careerId, array $skills): bool
{
    $clean = [];
    $seen = [];
    foreach ($skills as $skill) {
        $skill = trim((string)$skill);
        if ($skill === '') continue;
        $key = skillKey($skill);
        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $clean[] = $skill;
        }
    }
    $joined = implode(', ', $clean);
    $stmt = mysqli_prepare($conn, 'UPDATE careers SET required_skills = ? WHERE career_id = ?');
    if (!$stmt) return false;
    mysqli_stmt_bind_param($stmt, 'si', $joined, $careerId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

$error = '';
$success = $_SESSION['kb_flash'] ?? '';
unset($_SESSION['kb_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)$_SESSION['kb_csrf_token'], $token)) {
        $error = 'Your session token could not be verified. Refresh the page and try again.';
    } else {
        $action = (string)($_POST['form_action'] ?? '');
        $careerId = filter_input(INPUT_POST, 'career_id', FILTER_VALIDATE_INT) ?: 0;
        $skill = trim((string)($_POST['skill'] ?? ''));
        $oldSkill = trim((string)($_POST['old_skill'] ?? ''));

        if ($action === 'add') {
            if ($careerId < 1 || $skill === '' || mb_strlen($skill) > 100) {
                $error = 'Choose a career and enter a skill of no more than 100 characters.';
            } else {
                $stmt = mysqli_prepare($conn, 'SELECT required_skills FROM careers WHERE career_id = ? LIMIT 1');
                if (!$stmt) {
                    $error = 'Unable to look up the selected career.';
                } else {
                    mysqli_stmt_bind_param($stmt, 'i', $careerId);
                    mysqli_stmt_execute($stmt);
                    $result = mysqli_stmt_get_result($stmt);
                    $row = mysqli_fetch_assoc($result);
                    mysqli_stmt_close($stmt);
                    if (!$row) {
                        $error = 'The selected career could not be found.';
                    } else {
                        $skills = skillList((string)$row['required_skills']);
                        $exists = false;
                        foreach ($skills as $existing) {
                            if (skillKey($existing) === skillKey($skill)) { $exists = true; break; }
                        }
                        if ($exists) {
                            $error = 'That skill is already listed for the selected career.';
                        } elseif (saveCareerSkills($conn, $careerId, array_merge($skills, [$skill]))) {
                            $_SESSION['kb_flash'] = 'Skill added to the selected career profile.';
                            header('Location: skills.php');
                            exit;
                        } else {
                            $error = 'Unable to save the skill. Please try again.';
                        }
                    }
                }
            }
        } elseif ($action === 'rename') {
            if ($oldSkill === '' || $skill === '' || mb_strlen($skill) > 100) {
                $error = 'Enter the existing skill and its new name.';
            } else {
                $rows = loadCareerRows($conn);
                $changed = 0;
                $failed = false;
                foreach ($rows as $row) {
                    $skills = skillList((string)$row['required_skills']);
                    $updated = [];
                    $found = false;
                    foreach ($skills as $existing) {
                        if (skillKey($existing) === skillKey($oldSkill)) {
                            $updated[] = $skill;
                            $found = true;
                        } else {
                            $updated[] = $existing;
                        }
                    }
                    if ($found) {
                        if (!saveCareerSkills($conn, (int)$row['career_id'], $updated)) { $failed = true; break; }
                        $changed++;
                    }
                }
                if ($failed) {
                    $error = 'The rename could not be completed for every career. Review the career profiles before retrying.';
                } elseif ($changed === 0) {
                    $error = 'That skill was not found in any career profile.';
                } else {
                    $_SESSION['kb_flash'] = 'Skill renamed across ' . $changed . ' career profile(s).';
                    header('Location: skills.php');
                    exit;
                }
            }
        } elseif ($action === 'delete') {
            if ($oldSkill === '') {
                $error = 'Select a skill to remove.';
            } else {
                $rows = loadCareerRows($conn);
                $changed = 0;
                $failed = false;
                foreach ($rows as $row) {
                    $skills = skillList((string)$row['required_skills']);
                    $updated = array_values(array_filter($skills, fn($item) => skillKey($item) !== skillKey($oldSkill)));
                    if (count($updated) !== count($skills)) {
                        if (!saveCareerSkills($conn, (int)$row['career_id'], $updated)) { $failed = true; break; }
                        $changed++;
                    }
                }
                if ($failed) {
                    $error = 'The skill could not be removed from every career. Review the profiles before retrying.';
                } elseif ($changed === 0) {
                    $error = 'That skill was not found in any career profile.';
                } else {
                    $_SESSION['kb_flash'] = 'Skill removed from ' . $changed . ' career profile(s).';
                    header('Location: skills.php');
                    exit;
                }
            }
        } else {
            $error = 'The requested action is not recognised.';
        }
    }
}

$rows = loadCareerRows($conn);
$careerOptions = [];
$skillMap = [];
$activeCount = 0;
foreach ($rows as $row) {
    if ((int)$row['is_active'] === 1) $activeCount++;
    $careerOptions[] = $row;
    foreach (skillList((string)$row['required_skills']) as $skill) {
        $key = skillKey($skill);
        if (!isset($skillMap[$key])) $skillMap[$key] = ['name' => $skill, 'careers' => []];
        $skillMap[$key]['careers'][] = ['id' => (int)$row['career_id'], 'name' => (string)$row['career_name'], 'active' => (int)$row['is_active'] === 1];
    }
}
$skills = array_values($skillMap);
usort($skills, fn($a, $b) => strcasecmp($a['name'], $b['name']));
$search = trim((string)($_GET['search'] ?? ''));
if ($search !== '') {
    $skills = array_values(array_filter($skills, function ($item) use ($search) {
        if (stripos($item['name'], $search) !== false) return true;
        foreach ($item['careers'] as $career) if (stripos($career['name'], $search) !== false) return true;
        return false;
    }));
}
$totalUniqueSkills = count($skillMap);
$totalCareerLinks = 0;
foreach ($skillMap as $item) $totalCareerLinks += count($item['careers']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Skills Management | Knowledge Base Manager</title>
<style>
:root{--kb-primary:#0d6efd;--kb-primary-dark:#1e293b;--kb-accent:#e7f0ff;--kb-background:#f4f6f9;--kb-text:#212529;--kb-muted:#6c757d;--kb-border:#e5e7eb}
*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:var(--kb-background);color:var(--kb-text)}
.sidebar{position:fixed;top:0;left:0;width:240px;height:100vh;padding:28px 18px;background:var(--kb-primary-dark);color:#fff;overflow-y:auto}.sidebar h2{margin:0 0 30px;font-size:20px}.sidebar a{display:block;margin-bottom:8px;padding:12px 14px;border-radius:6px;color:#e2e8f0;text-decoration:none;font-size:14px}.sidebar a:hover,.sidebar a.active{background:var(--kb-primary);color:#fff}
.main{margin-left:240px;padding:32px}.page-header{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:24px}h1{margin:0 0 8px;font-size:27px}h2{margin:0 0 16px;font-size:19px}.subtitle{margin:0;color:var(--kb-muted);line-height:1.5}.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-bottom:22px}.stat,.card{background:#fff;border:1px solid var(--kb-border);border-radius:10px;padding:22px;box-shadow:0 2px 8px rgba(15,23,42,.03)}.stat span{display:block;color:var(--kb-muted);font-size:13px;margin-bottom:8px}.stat strong{font-size:27px}.card{margin-bottom:22px}.button{display:inline-block;border:0;border-radius:6px;padding:10px 14px;background:var(--kb-primary);color:#fff;text-decoration:none;font-weight:600;font-size:13px;cursor:pointer}.button.secondary{background:#eef2f7;color:#334155}.button.danger{background:#dc3545}.notice{padding:13px 15px;border-radius:7px;margin-bottom:18px;font-size:14px}.notice.success{background:#e8f7ed;color:#176b36;border:1px solid #c9ecd4}.notice.error{background:#fff0f0;color:#a61b1b;border:1px solid #f5cccc}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.form-group{display:flex;flex-direction:column;gap:7px}.form-group label{font-size:13px;font-weight:700}.form-group input,.form-group select,.filters input{width:100%;padding:11px 12px;border:1px solid #cbd5e1;border-radius:6px;font:inherit;background:#fff}.help{font-size:12px;color:var(--kb-muted);line-height:1.5}.form-actions{display:flex;gap:9px;margin-top:16px;flex-wrap:wrap}.filters{display:flex;gap:10px;margin-bottom:16px}.filters input{max-width:360px}.table-wrapper{overflow-x:auto}table{width:100%;border-collapse:collapse;font-size:13px}th,td{text-align:left;padding:13px 12px;border-bottom:1px solid var(--kb-border);vertical-align:top}th{background:#f8fafc;color:#475569;font-size:12px;white-space:nowrap}.career-pills{line-height:2.2}.career-pills .pill{display:inline-block;white-space:nowrap}.pill{display:inline-block;padding:5px 8px;border-radius:20px;background:var(--kb-accent);color:#174ea6;font-size:12px;margin:2px 3px 2px 0}.muted{color:var(--kb-muted)}.skill-actions{display:flex;gap:7px;align-items:center;flex-wrap:wrap}.inline-form{display:inline-flex;gap:6px;align-items:center}.inline-form input{width:150px;padding:7px;border:1px solid #cbd5e1;border-radius:5px}.inline-form .button{padding:7px 9px}.empty{text-align:center;color:var(--kb-muted);padding:28px}
@media(max-width:900px){.sidebar{position:static;width:auto;height:auto;padding:15px}.sidebar h2{margin-bottom:12px}.sidebar a{display:inline-block;margin:3px}.main{margin-left:0;padding:18px}.stats{grid-template-columns:1fr}.form-grid{grid-template-columns:1fr}}@media(max-width:560px){.filters{flex-direction:column}.filters input{max-width:none}.page-header{align-items:flex-start}}
</style>
</head>
<body>
<aside class="sidebar"><h2>Knowledge Base</h2>
<a href="dashboard.php">Dashboard</a><a href="careers.php">Career Profiles</a><a href="skills.php" class="active">Skills Management</a><a href="categories.php">Categories</a><a href="environments.php">Work Environments</a><a href="quality.php">Data Quality</a><a href="reports.php">Reports</a><a href="../logout.php">Logout</a></aside>
<main class="main">
<div class="page-header"><div><h1>Skills Management</h1><p class="subtitle">Review the skills attached to career profiles and keep the recommendation knowledge base consistent.</p></div><a class="button" href="careers.php?action=add">+ Add Career Profile</a></div>
<?php if ($success !== ''): ?><div class="notice success"><?= e($success) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<div class="stats"><div class="stat"><span>Unique Skills</span><strong><?= (int)$totalUniqueSkills ?></strong></div><div class="stat"><span>Skill-to-Career Links</span><strong><?= (int)$totalCareerLinks ?></strong></div><div class="stat"><span>Career Profiles</span><strong><?= count($rows) ?></strong><small class="muted">(<?= (int)$activeCount ?> active)</small></div></div>
<section class="card"><h2>Add a Skill to a Career</h2><p class="subtitle" style="margin-bottom:18px">Skills are stored in each career profile's Required Skills field, so changes here immediately update that profile's knowledge-base data.</p>
<form method="post" action="skills.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['kb_csrf_token']) ?>"><input type="hidden" name="form_action" value="add"><div class="form-grid"><div class="form-group"><label for="career_id">Career Profile</label><select id="career_id" name="career_id" required><option value="">Select a career</option><?php foreach ($careerOptions as $career): ?><option value="<?= (int)$career['career_id'] ?>"><?= e($career['career_name']) ?><?= (int)$career['is_active'] === 1 ? '' : ' (Inactive)' ?></option><?php endforeach; ?></select></div><div class="form-group"><label for="skill">Skill Name</label><input id="skill" name="skill" maxlength="100" required placeholder="e.g. Data visualisation"><span class="help">Use one skill per entry. Duplicate skills within the selected profile are prevented.</span></div></div><div class="form-actions"><button class="button" type="submit">Add Skill</button></div></form></section>
<section class="card"><h2>Skill Catalogue</h2><form class="filters" method="get" action="skills.php"><input type="search" name="search" value="<?= e($search) ?>" placeholder="Search skill or career name"><button class="button" type="submit">Search</button><a class="button secondary" href="skills.php">Reset</a></form>
<div class="table-wrapper"><table><thead><tr><th>Skill</th><th>Used in Career Profiles</th><th>Career Profiles</th><th>Manage Skill</th></tr></thead><tbody>
<?php if ($skills): foreach ($skills as $item): ?><tr><td><strong><?= e($item['name']) ?></strong></td><td><?= count($item['careers']) ?></td><td class="career-pills"><?php foreach ($item['careers'] as $career): ?><span class="pill" title="<?= $career['active'] ? 'Active career' : 'Inactive career' ?>"><?= e($career['name']) ?><?= $career['active'] ? '' : ' (Inactive)' ?></span><?php endforeach; ?></td><td><div class="skill-actions"><form class="inline-form" method="post" action="skills.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['kb_csrf_token']) ?>"><input type="hidden" name="form_action" value="rename"><input type="hidden" name="old_skill" value="<?= e($item['name']) ?>"><input type="text" name="skill" maxlength="100" required aria-label="New name for <?= e($item['name']) ?>" placeholder="New skill name"><button class="button" type="submit">Rename</button></form><form method="post" action="skills.php" onsubmit="return confirm('Remove this skill from every career profile where it appears? This cannot be undone.');"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['kb_csrf_token']) ?>"><input type="hidden" name="form_action" value="delete"><input type="hidden" name="old_skill" value="<?= e($item['name']) ?>"><button class="button danger" type="submit">Remove</button></form></div></td></tr><?php endforeach; else: ?><tr><td class="empty" colspan="4">No skills found. Add a skill above or change your search.</td></tr><?php endif; ?>
</tbody></table></div><p class="help" style="margin-top:14px">Rename updates matching skill names across all career profiles. Remove deletes that skill from all career profiles; it does not delete the career profiles themselves.</p></section>
</main></body></html>
