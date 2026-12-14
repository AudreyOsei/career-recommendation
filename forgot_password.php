
<?php
session_start();

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/mail.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {

        // Find the account using a prepared statement
        $stmt = mysqli_prepare(
            $conn,
            "SELECT user_id, name, email FROM users WHERE email = ?"
        );

        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_bind_result($stmt, $userId, $name, $registeredEmail);

        $userFound = mysqli_stmt_fetch($stmt);
        mysqli_stmt_close($stmt);

        if ($userFound) {

            // Generate a secure random token
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            // Token expires after 30 minutes
            $expiresAt = date('Y-m-d H:i:s', time() + 1800);

            // Remove previous unused reset requests for this account
            $deleteStmt = mysqli_prepare(
                $conn,
                "DELETE FROM password_resets
                 WHERE user_id = ? AND used_at IS NULL"
            );

            mysqli_stmt_bind_param($deleteStmt, "i", $userId);
            mysqli_stmt_execute($deleteStmt);
            mysqli_stmt_close($deleteStmt);

            // Save only the hashed token
            $insertStmt = mysqli_prepare(
                $conn,
                "INSERT INTO password_resets
                 (user_id, token_hash, expires_at)
                 VALUES (?, ?, ?)"
            );

            mysqli_stmt_bind_param(
                $insertStmt,
                "iss",
                $userId,
                $tokenHash,
                $expiresAt
            );

            if (mysqli_stmt_execute($insertStmt)) {

                // Local development URL
                $resetLink = "http://localhost/career-recommendation/reset_password.php?token=" . urlencode($token);

                $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

                $emailMessage = "
                    <h2>Password Reset Request</h2>
                    <p>Hello {$safeName},</p>
                    <p>We received a request to reset your password.</p>
                    <p>Click the link below to create a new password:</p>
                    <p>
                        <a href='{$resetLink}'>Reset My Password</a>
                    </p>
                    <p>This link expires in 30 minutes and can only be used once.</p>
                    <p>If you did not request this, you can ignore this email.</p>
                ";

                if (!sendMail(
                    $registeredEmail,
                    $name,
                    "Password Reset Request",
                    $emailMessage
                )) {
                    error_log("Password reset email could not be sent.");
                }

            } else {
                error_log("Password reset record could not be saved.");
            }

            mysqli_stmt_close($insertStmt);
        }

        // Same response whether or not the account exists
        $message = "If an account exists with that email address, a password reset link will be sent.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container">
    <div class="row justify-content-center mt-5">
        <div class="col-md-5">

            <div class="card shadow">
                <div class="card-body p-5">

                    <h2 class="text-center mb-4">Forgot Password</h2>

                    <p class="text-muted text-center">
                        Enter your registered email address to receive a password reset link.
                    </p>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger">
                            <?php echo htmlspecialchars($error); ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($message !== ''): ?>
                        <div class="alert alert-success">
                            <?php echo htmlspecialchars($message); ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST">

                        <div class="mb-4">
                            <label class="form-label">Email Address</label>
                            <input
                                type="email"
                                name="email"
                                class="form-control"
                                required
                            >
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            Send Reset Link
                        </button>

                    </form>

                    <div class="text-center mt-3">
                        <a href="student/login.php">Back to Student Login</a>
                    </div>

                </div>
            </div>

        </div>
    </div>
</div>

</body>
</html>
