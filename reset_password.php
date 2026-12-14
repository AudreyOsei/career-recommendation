
<?php
session_start();

require_once __DIR__ . '/includes/db.php';

$error = '';
$success = '';
$validToken = false;

$token = $_POST['token'] ?? $_GET['token'] ?? '';
$token = trim($token);

// Check that the token has the expected format
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    $error = "This password reset link is invalid or expired.";
} else {

    $tokenHash = hash('sha256', $token);

    // Process password submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $newPassword = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (strlen($newPassword) < 8) {
            $error = "Your password must contain at least 8 characters.";
        } elseif ($newPassword !== $confirmPassword) {
            $error = "The passwords do not match.";
        } else {

            mysqli_begin_transaction($conn);

            try {
                // Lock and verify the reset token
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT reset_id, user_id
                     FROM password_resets
                     WHERE token_hash = ?
                     AND used_at IS NULL
                     AND expires_at > NOW()
                     LIMIT 1
                     FOR UPDATE"
                );

                mysqli_stmt_bind_param($stmt, "s", $tokenHash);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_bind_result($stmt, $resetId, $userId);

                $tokenFound = mysqli_stmt_fetch($stmt);
                mysqli_stmt_close($stmt);

                if (!$tokenFound) {
                    throw new Exception(
                        "This password reset link is invalid or expired."
                    );
                }

                // Hash the new password
                $hashedPassword = password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

                // Update the user's password
                $updateStmt = mysqli_prepare(
                    $conn,
                    "UPDATE users SET password = ? WHERE user_id = ?"
                );

                mysqli_stmt_bind_param(
                    $updateStmt,
                    "si",
                    $hashedPassword,
                    $userId
                );

                if (!mysqli_stmt_execute($updateStmt)) {
                    throw new Exception("Unable to update your password.");
                }

                mysqli_stmt_close($updateStmt);

                // Mark the reset token as used
                $usedStmt = mysqli_prepare(
                    $conn,
                    "UPDATE password_resets
                     SET used_at = NOW()
                     WHERE reset_id = ? AND used_at IS NULL"
                );

                mysqli_stmt_bind_param($usedStmt, "i", $resetId);

                if (!mysqli_stmt_execute($usedStmt) ||
                    mysqli_stmt_affected_rows($usedStmt) !== 1) {
                    throw new Exception("Unable to complete password reset.");
                }

                mysqli_stmt_close($usedStmt);

                mysqli_commit($conn);

                $success = "Your password has been reset successfully. You can now log in.";

            } catch (Exception $e) {

                mysqli_rollback($conn);

                $error = $e->getMessage();
                error_log("Password reset error: " . $e->getMessage());
            }
        }
    }

    // Check token availability when displaying the page
    if ($success === '' && $error === '') {

        $checkStmt = mysqli_prepare(
            $conn,
            "SELECT reset_id
             FROM password_resets
             WHERE token_hash = ?
             AND used_at IS NULL
             AND expires_at > NOW()
             LIMIT 1"
        );

        mysqli_stmt_bind_param($checkStmt, "s", $tokenHash);
        mysqli_stmt_execute($checkStmt);
        mysqli_stmt_store_result($checkStmt);

        $validToken = mysqli_stmt_num_rows($checkStmt) === 1;

        mysqli_stmt_close($checkStmt);

        if (!$validToken) {
            $error = "This password reset link is invalid or expired.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reset Password</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<div class="container">
    <div class="row justify-content-center mt-5">
        <div class="col-md-5">

            <div class="card shadow">
                <div class="card-body p-5">

                    <h2 class="text-center mb-4">Reset Password</h2>

                    <?php if ($error !== ''): ?>

                        <div class="alert alert-danger">
                            <?php echo htmlspecialchars($error); ?>
                        </div>

                        <div class="text-center">
                            <a href="forgot_password.php">
                                Request another reset link
                            </a>
                        </div>

                    <?php elseif ($success !== ''): ?>

                        <div class="alert alert-success">
                            <?php echo htmlspecialchars($success); ?>
                        </div>

                        <a href="student/login.php"
                           class="btn btn-primary w-100">
                            Return to Login
                        </a>

                    <?php else: ?>

                        <p class="text-muted text-center">
                            Enter your new password below.
                        </p>

                        <form method="POST">

                            <input type="hidden"
                                   name="token"
                                   value="<?php echo htmlspecialchars($token); ?>">

                            <div class="mb-3">
                                <label class="form-label">New Password</label>

                                <input type="password"
                                       name="password"
                                       class="form-control"
                                       minlength="8"
                                       required>
                            </div>

                            <div class="mb-4">
                                <label class="form-label">
                                    Confirm New Password
                                </label>

                                <input type="password"
                                       name="confirm_password"
                                       class="form-control"
                                       minlength="8"
                                       required>
                            </div>

                            <button type="submit"
                                    class="btn btn-primary w-100">
                                Update Password
                            </button>

                        </form>

                    <?php endif; ?>

                </div>
            </div>

        </div>
    </div>
</div>

</body>
</html>
