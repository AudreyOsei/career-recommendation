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

function profileIsComplete(array $career): bool
{
    foreach (['description', 'required_skills', 'work_environment', 'category'] as $field) {
        if (trim((string)($career[$field] ?? '')) === '') {
            return false;
        }
    }
    return true;
}

$error = '';
$success = $_SESSION['kb_flash'] ?? '';
$error = $_SESSION['kb_flash_error'] ?? '';
unset($_SESSION['kb_flash'], $_SESSION['kb_flash_error']);

$action = $_GET['action'] ?? 'list';
$careerId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$formCareer = [
    'career_name' => '', 'description' => '', 'required_skills' => '',
    'work_environment' => '', 'category' => '', 'is_active' => 1
];

// Load the record when the manager chooses Edit.
if ($action === 'edit') {
    if ($careerId < 1) {
        $error = 'The selected career ID is invalid.';
        $action = 'list';
    } else {
        $stmt = mysqli_prepare($conn, 'SELECT career_id, career_name, description, required_skills, work_environment, category, is_active FROM careers WHERE career_id = ? LIMIT 1');
        if (!$stmt) {
            $error = 'Unable to prepare the career lookup.';
            $action = 'list';
        } else {
            mysqli_stmt_bind_param($stmt, 'i', $careerId);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $record = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);
            if (!$record) {
                $error = 'The requested career profile could not be found.';
                $action = 'list';
            } else {
                $formCareer = $record;
            }
        }
    }
}

// Activate or deactivate a career profile without deleting its record.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'toggle_status') {
    $token = $_POST['csrf_token'] ?? '';
    $toggleId = filter_input(INPUT_POST, 'career_id', FILTER_VALIDATE_INT) ?: 0;

    if (!is_string($token) || !hash_equals($_SESSION['kb_csrf_token'], $token)) {
        $_SESSION['kb_flash_error'] = 'Your session token is invalid. Refresh the page and try again.';
    } elseif ($toggleId < 1) {
        $_SESSION['kb_flash_error'] = 'The selected career ID is invalid.';
    } else {
        $lookup = mysqli_prepare($conn, 'SELECT career_name, is_active FROM careers WHERE career_id = ? LIMIT 1');
        if (!$lookup) {
            $_SESSION['kb_flash_error'] = 'Unable to prepare the career status check.';
        } else {
            mysqli_stmt_bind_param($lookup, 'i', $toggleId);
            mysqli_stmt_execute($lookup);
            $lookupResult = mysqli_stmt_get_result($lookup);
            $currentCareer = mysqli_fetch_assoc($lookupResult);
            mysqli_stmt_close($lookup);

            if (!$currentCareer) {
                $_SESSION['kb_flash_error'] = 'The selected career profile could not be found.';
            } else {
                $newStatus = (int)$currentCareer['is_active'] === 1 ? 0 : 1;
                $update = mysqli_prepare($conn, 'UPDATE careers SET is_active = ? WHERE career_id = ?');
                if (!$update) {
                    $_SESSION['kb_flash_error'] = 'Unable to prepare the career status update.';
                } else {
                    mysqli_stmt_bind_param($update, 'ii', $newStatus, $toggleId);
                    if (mysqli_stmt_execute($update)) {
                        $_SESSION['kb_flash'] = $currentCareer['career_name'] . ($newStatus === 1
                            ? ' has been activated.'
                            : ' has been deactivated and will be excluded from recommendations.');
                    } else {
                        error_log('Career status update failed: ' . mysqli_stmt_error($update));
                        $_SESSION['kb_flash_error'] = 'Unable to update the career status. Please try again.';
                    }
                    mysqli_stmt_close($update);
                }
            }
        }
    }

    header('Location: careers.php');
    exit;
}

// Add or update a career profile using prepared statements.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') !== 'toggle_status') {
    $postedAction = $_POST['form_action'] ?? '';
    $postedId = filter_input(INPUT_POST, 'career_id', FILTER_VALIDATE_INT) ?: 0;
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['kb_csrf_token'], $token)) {
        $error = 'Your session token is invalid. Refresh the page and try again.';
        $action = $postedAction === 'update' ? 'edit' : 'add';
        $careerId = $postedId;
    } else {
        $formCareer = [
            'career_name' => trim((string)($_POST['career_name'] ?? '')),
            'description' => trim((string)($_POST['description'] ?? '')),
            'required_skills' => trim((string)($_POST['required_skills'] ?? '')),
            'work_environment' => trim((string)($_POST['work_environment'] ?? '')),
            'category' => trim((string)($_POST['category'] ?? '')),
            'is_active' => filter_var($_POST['is_active'] ?? null, FILTER_VALIDATE_INT)
        ];

        if (
            $formCareer['career_name'] === '' || $formCareer['description'] === '' ||
            $formCareer['required_skills'] === '' || $formCareer['work_environment'] === '' ||
            $formCareer['category'] === ''
        ) {
            $error = 'Please complete all required career profile fields.';
        } elseif (strlen($formCareer['career_name']) > 100) {
            $error = 'The career name must not exceed 100 characters.';
        } elseif (strlen($formCareer['category']) > 100) {
            $error = 'The category must not exceed 100 characters.';
        } elseif (!in_array($formCareer['is_active'], [0, 1], true)) {
            $error = 'Please select a valid career status.';
        } elseif ($postedAction === 'update' && $postedId < 1) {
            $error = 'The career ID is invalid. Please reopen the profile and try again.';
        } elseif (!in_array($postedAction, ['add', 'update'], true)) {
            $error = 'The submitted action is invalid.';
        } else {
            // Prevent duplicate names, ignoring case. Exclude the current row on update.
            if ($postedAction === 'update') {
                $dupSql = 'SELECT career_id FROM careers WHERE LOWER(career_name) = LOWER(?) AND career_id <> ? LIMIT 1';
                $dupStmt = mysqli_prepare($conn, $dupSql);
                if ($dupStmt) {
                    mysqli_stmt_bind_param($dupStmt, 'si', $formCareer['career_name'], $postedId);
                }
            } else {
                $dupSql = 'SELECT career_id FROM careers WHERE LOWER(career_name) = LOWER(?) LIMIT 1';
                $dupStmt = mysqli_prepare($conn, $dupSql);
                if ($dupStmt) {
                    mysqli_stmt_bind_param($dupStmt, 's', $formCareer['career_name']);
                }
            }

            if (!$dupStmt) {
                $error = 'Unable to validate the career name.';
            } else {
                mysqli_stmt_execute($dupStmt);
                $dupResult = mysqli_stmt_get_result($dupStmt);
                $duplicate = mysqli_fetch_assoc($dupResult);
                mysqli_stmt_close($dupStmt);

                if ($duplicate) {
                    $error = 'A career with this name already exists. Please use a different name or edit the existing profile.';
                } else {
                    if ($postedAction === 'update') {
                        $sql = 'UPDATE careers SET career_name = ?, description = ?, required_skills = ?, work_environment = ?, category = ?, is_active = ? WHERE career_id = ?';
                        $stmt = mysqli_prepare($conn, $sql);
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, 'sssssii', $formCareer['career_name'], $formCareer['description'], $formCareer['required_skills'], $formCareer['work_environment'], $formCareer['category'], $formCareer['is_active'], $postedId);
                        }
                    } else {
                        $sql = 'INSERT INTO careers (career_name, description, required_skills, work_environment, category, is_active) VALUES (?, ?, ?, ?, ?, ?)';
                        $stmt = mysqli_prepare($conn, $sql);
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, 'sssssi', $formCareer['career_name'], $formCareer['description'], $formCareer['required_skills'], $formCareer['work_environment'], $formCareer['category'], $formCareer['is_active']);
                        }
                    }

                    if (empty($stmt)) {
                        $error = 'Unable to prepare the database update.';
                    } elseif (mysqli_stmt_execute($stmt)) {
                        mysqli_stmt_close($stmt);
                        $_SESSION['kb_flash'] = $postedAction === 'update'
                            ? 'Career profile updated successfully.'
                            : 'Career profile added successfully.';
                        header('Location: careers.php');
                        exit;
                    } else {
                        error_log('Career save failed: ' . mysqli_stmt_error($stmt));
                        $error = 'Unable to save the career profile. Please check the information and try again.';
                        mysqli_stmt_close($stmt);
                    }
                }
            }
        }

        $action = $postedAction === 'update' ? 'edit' : 'add';
        $careerId = $postedId;
    }
}

// Search and filter the saved career profiles.
$search = trim((string)($_GET['search'] ?? ''));
$status = (string)($_GET['status'] ?? 'all');
if (!in_array($status, ['all', 'active', 'inactive'], true)) {
    $status = 'all';
}
$searchTerm = '%' . $search . '%';
$sql = 'SELECT career_id, career_name, description, required_skills, work_environment, category, is_active FROM careers WHERE (career_name LIKE ? OR category LIKE ? OR description LIKE ?)';
if ($status === 'active') {
    $sql .= ' AND is_active = 1';
} elseif ($status === 'inactive') {
    $sql .= ' AND is_active = 0';
}
$sql .= ' ORDER BY career_name ASC';
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'sss', $searchTerm, $searchTerm, $searchTerm);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$careers = [];
while ($row = mysqli_fetch_assoc($result)) {
    $careers[] = $row;
}
mysqli_stmt_close($stmt);

$isForm = in_array($action, ['add', 'edit'], true);
$formTitle = $action === 'edit' ? 'Edit Career Profile' : 'Add a New Career Profile';
$formAction = $action === 'edit' ? 'update' : 'add';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Career Profiles | Knowledge Base Manager</title>
    <style>
        :root{--kb-primary:#0d6efd;--kb-primary-dark:#1e293b;--kb-accent:#e7f0ff;--kb-background:#f4f6f9;--kb-text:#212529;--kb-muted:#6c757d;--kb-border:#e5e7eb}
        *{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:var(--kb-background);color:var(--kb-text)}
        .sidebar{position:fixed;top:0;left:0;width:240px;height:100vh;padding:28px 18px;background:var(--kb-primary-dark);color:#fff;overflow-y:auto}
        .sidebar h2{margin:0 0 30px;font-size:20px}.sidebar a{display:block;margin-bottom:8px;padding:12px 14px;border-radius:6px;color:#e2e8f0;text-decoration:none;font-size:14px}.sidebar a:hover,.sidebar a.active{background:var(--kb-primary);color:#fff}
        .main{margin-left:240px;padding:32px}.page-header{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:24px}h1{margin:0 0 8px;font-size:27px}.subtitle{margin:0;color:var(--kb-muted);font-size:14px}
        .card{background:#fff;border:1px solid var(--kb-border);border-radius:10px;padding:24px;margin-bottom:24px}.card h2{margin-top:0;font-size:19px}.button{display:inline-block;border:0;border-radius:6px;padding:11px 16px;background:var(--kb-primary);color:#fff;text-decoration:none;cursor:pointer;font-size:14px}.button:hover{background:#0b5ed7}.button.secondary{background:#e9ecef;color:var(--kb-text)}
        .filters{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px}input,textarea,select{width:100%;padding:11px 12px;border:1px solid #ced4da;border-radius:6px;font:inherit;background:#fff}.filters input{flex:1;min-width:200px}.filters select{width:170px}
        .form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px}.form-group{margin-bottom:18px}.form-group.full-width{grid-column:1/-1}label{display:block;margin-bottom:8px;font-weight:600;font-size:14px}.help-text{display:block;margin-top:6px;color:var(--kb-muted);font-size:12px;line-height:1.5}.form-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:8px}
        .notice{padding:14px 16px;border-radius:6px;margin-bottom:20px;font-size:14px}.notice.success{background:#d1e7dd;color:#0f5132}.notice.error{background:#f8d7da;color:#842029}.table-wrapper{overflow-x:auto}table{width:100%;border-collapse:collapse;font-size:13px}th,td{padding:14px 12px;border-bottom:1px solid var(--kb-border);text-align:left;vertical-align:top}th{background:#f8f9fa;font-weight:600;white-space:nowrap}.status{display:inline-block;padding:5px 9px;border-radius:20px;font-size:12px;white-space:nowrap}.status.active{background:#d1e7dd;color:#0f5132}.status.inactive{background:#f8d7da;color:#842029}.status.complete{background:var(--kb-accent);color:#084298}.status.incomplete{background:#fff3cd;color:#664d03}.empty-state{padding:30px;text-align:center;color:var(--kb-muted)}.small-button{display:inline-block;padding:7px 10px;border-radius:5px;border:1px solid var(--kb-primary);color:var(--kb-primary);text-decoration:none;white-space:nowrap}.small-button:hover{background:var(--kb-accent)}.row-actions{display:flex;gap:7px;flex-wrap:wrap}.inline-form{display:inline-block;margin:0}.small-button.deactivate-button{border-color:#dc3545;color:#b02a37;background:#fff}.small-button.deactivate-button:hover{background:#f8d7da}.small-button.activate-button{border-color:#198754;color:#146c43;background:#fff}.small-button.activate-button:hover{background:#d1e7dd}
        @media(max-width:900px){.sidebar{position:static;width:100%;height:auto}.main{margin-left:0;padding:20px}}@media(max-width:600px){.form-grid{grid-template-columns:1fr}.form-group.full-width{grid-column:auto}}
    </style>
</head>
<body>
<aside class="sidebar">
    <h2>Knowledge Base</h2>
    <a href="dashboard.php">Dashboard</a>
    <a href="careers.php" class="active">Career Profiles</a>
    <a href="skills.php">Skills Management</a>
    <a href="categories.php">Categories</a>
    <a href="environments.php">Work Environments</a>
    <a href="quality.php">Data Quality</a>
    <a href="reports.php">Reports</a>
    <a href="../logout.php">Logout</a>
</aside>
<main class="main">
    <div class="page-header">
        <div><h1>Career Profiles</h1><p class="subtitle">Manage the career information used by the recommendation system.</p></div>
        <a class="button" href="careers.php?action=add">+ Add Career</a>
    </div>

    <?php if ($success !== ''): ?><div class="notice success"><?= e($success) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>

    <?php if ($isForm): ?>
    <section class="card">
        <h2><?= e($formTitle) ?></h2>
        <p class="subtitle">Complete all required fields. Separate multiple skills, categories or work environments with commas.</p>
        <form method="POST" action="careers.php?action=<?= e($formAction) ?><?= $action === 'edit' ? '&id=' . (int)$careerId : '' ?>">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['kb_csrf_token']) ?>">
            <input type="hidden" name="form_action" value="<?= e($formAction) ?>">
            <?php if ($action === 'edit'): ?><input type="hidden" name="career_id" value="<?= (int)$careerId ?>"><?php endif; ?>
            <div class="form-grid">
                <div class="form-group"><label for="career_name">Career Name *</label><input id="career_name" name="career_name" maxlength="100" required value="<?= e($formCareer['career_name']) ?>" placeholder="e.g. Data Scientist"></div>
                <div class="form-group"><label for="category">Category *</label><input id="category" name="category" maxlength="100" required value="<?= e($formCareer['category']) ?>" placeholder="e.g. Technology, Business"><small class="help-text">For multiple categories, separate them with commas.</small></div>
                <div class="form-group full-width"><label for="description">Career Description *</label><textarea id="description" name="description" rows="4" required placeholder="Describe the role and its main responsibilities."><?= e($formCareer['description']) ?></textarea></div>
                <div class="form-group"><label for="required_skills">Required Skills *</label><textarea id="required_skills" name="required_skills" rows="4" required placeholder="e.g. Python, SQL, Communication"><?= e($formCareer['required_skills']) ?></textarea><small class="help-text">Separate skills with commas. These values are used by the recommendation engine.</small></div>
                <div class="form-group"><label for="work_environment">Work Environment *</label><textarea id="work_environment" name="work_environment" rows="4" required placeholder="e.g. Office, Remote, Collaborative"><?= e($formCareer['work_environment']) ?></textarea><small class="help-text">Separate environments with commas.</small></div>
                <div class="form-group"><label for="is_active">Career Status *</label><select id="is_active" name="is_active" required><option value="1" <?= (string)$formCareer['is_active'] === '1' ? 'selected' : '' ?>>Active</option><option value="0" <?= (string)$formCareer['is_active'] === '0' ? 'selected' : '' ?>>Inactive</option></select><small class="help-text">Inactive database profiles are excluded from career recommendations.</small></div>
            </div>
            <div class="form-actions"><button type="submit" class="button"><?= $action === 'edit' ? 'Save Changes' : 'Save Career Profile' ?></button><a href="careers.php" class="button secondary">Cancel</a></div>
        </form>
    </section>
    <?php endif; ?>

    <section class="card">
        <h2>Career Profile Records</h2>
        <form method="GET" action="careers.php" class="filters">
            <input type="text" name="search" value="<?= e($search) ?>" placeholder="Search by career, category or description...">
            <select name="status"><option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All statuses</option><option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option></select>
            <button type="submit" class="button">Apply Filters</button><a href="careers.php" class="button secondary">Reset</a>
        </form>
        <div class="table-wrapper"><table>
            <thead><tr><th>Career</th><th>Category</th><th>Required Skills</th><th>Work Environment</th><th>Status</th><th>Profile Quality</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (count($careers) > 0): foreach ($careers as $career): ?>
                <tr>
                    <td><strong><?= e($career['career_name']) ?></strong><br><small>ID: <?= (int)$career['career_id'] ?></small></td>
                    <td><?= e($career['category']) ?></td><td><?= e($career['required_skills']) ?></td><td><?= e($career['work_environment']) ?></td>
                    <td><?php if ((int)$career['is_active'] === 1): ?><span class="status active">Active</span><?php else: ?><span class="status inactive">Inactive</span><?php endif; ?></td>
                    <td><?php if (profileIsComplete($career)): ?><span class="status complete">Complete</span><?php else: ?><span class="status incomplete">Incomplete</span><?php endif; ?></td>
                    <td class="row-actions">
                        <a class="small-button" href="careers.php?action=edit&id=<?= (int)$career['career_id'] ?>">Edit</a>
                        <form method="POST" action="careers.php" class="inline-form" onsubmit="return confirm('<?= (int)$career['is_active'] === 1 ? 'Deactivate' : 'Activate' ?> this career profile?');">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['kb_csrf_token']) ?>">
                            <input type="hidden" name="form_action" value="toggle_status">
                            <input type="hidden" name="career_id" value="<?= (int)$career['career_id'] ?>">
                            <button type="submit" class="small-button <?= (int)$career['is_active'] === 1 ? 'deactivate-button' : 'activate-button' ?>"><?= (int)$career['is_active'] === 1 ? 'Deactivate' : 'Activate' ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; else: ?><tr><td colspan="7" class="empty-state">No career profiles found. You can add one using the Add Career button.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
</main>
</body>
</html>
