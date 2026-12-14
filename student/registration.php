
<?php
session_start();

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/mail.php';

if (!isset($conn) || !$conn) {
    die("Database connection failed.");
}

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Check whether passwords match
    if ($password !== $confirm_password) {

        $error = "Passwords do not match.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } else {

        // Check whether email already exists
        $stmt = mysqli_prepare(
            $conn,
            "SELECT user_id FROM users WHERE email = ?"
        );

        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);

        $emailExists = mysqli_stmt_num_rows($stmt) > 0;

        mysqli_stmt_close($stmt);

        if ($emailExists) {

            $error = "Email already exists.";

        } else {

            // Hash password securely
            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Insert new student account
            $insertStmt = mysqli_prepare(
                $conn,
                "INSERT INTO users (name, email, password)
                 VALUES (?, ?, ?)"
            );

            mysqli_stmt_bind_param(
                $insertStmt,
                "sss",
                $name,
                $email,
                $hashed_password
            );

            if (mysqli_stmt_execute($insertStmt)) {

                mysqli_stmt_close($insertStmt);

                // Prepare welcome email
                $safeName = htmlspecialchars(
                    $name,
                    ENT_QUOTES,
                    'UTF-8'
                );

                $loginLink = "http://localhost/career-recommendation/student/login.php";

                $emailMessage = "
                    <h2>Welcome to the Career Recommendation System!</h2>

                    <p>Hello {$safeName},</p>

                    <p>
                        Your account has been successfully created.
                    </p>

                    <p>
                        Thank you for registering with our Career
                        Recommendation System.
                    </p>

                    <p>
                        You can now log in and explore career
                        recommendations based on your interests,
                        preferences and skills.
                    </p>

                    <p>
                        <a href='{$loginLink}'>
                            Login to Your Account
                        </a>
                    </p>

                    <p>
                        Best regards,<br>
                        Career Recommendation System
                    </p>
                ";

                // Send welcome email
                $emailSent = sendMail(
                    $email,
                    $name,
                    "Welcome to the Career Recommendation System",
                    $emailMessage
                );

                if ($emailSent) {

                    $success = "Registration successful! A welcome email has been sent to your registered email address.";

                } else {

                    $success = "Registration successful! However, we could not send your welcome email. You can still log in to your account.";

                }

            } else {

                $error = "Registration failed. Please try again.";

                mysqli_stmt_close($insertStmt);
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Register</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">

</head>

<body class="bg-light">

<div class="container">

    <div class="row justify-content-center mt-5">

        <div class="col-md-6">

            <div class="card shadow">

                <div class="card-body p-5">

                    <h2 class="text-center mb-4">
                        Create Account
                    </h2>

                    <?php if ($error !== ""): ?>

                        <div class="alert alert-danger">
                            <?php echo htmlspecialchars($error); ?>
                        </div>

                    <?php endif; ?>

                    <?php if ($success !== ""): ?>

                        <div class="alert alert-success">

                            <?php echo htmlspecialchars($success); ?>

                            <div class="mt-3">
                                <a href="login.php"
                                   class="btn btn-primary">
                                    Proceed to Login
                                </a>
                            </div>

                        </div>

                    <?php else: ?>

                        <form method="POST">

                            <div class="mb-3">

                                <label class="form-label">
                                    Full Name
                                </label>

                                <input
                                    type="text"
                                    name="name"
                                    class="form-control"
                                    required>

                            </div>

                            <div class="mb-3">

                                <label class="form-label">
                                    Email
                                </label>

                                <input
                                    type="email"
                                    name="email"
                                    class="form-control"
                                    required>

                            </div>

                            <div class="mb-3">

                                <label class="form-label">
                                    Password
                                </label>

                                <input
                                    type="password"
                                    name="password"
                                    class="form-control"
                                    required>

                            </div>

                            <div class="mb-4">

                                <label class="form-label">
                                    Confirm Password
                                </label>

                                <input
                                    type="password"
                                    name="confirm_password"
                                    class="form-control"
                                    required>

                            </div>

                            <button
                                type="submit"
                                class="btn btn-primary w-100">

                                Register

                            </button>

                        </form>

                        <div class="text-center mt-3">

                            Already have an account?

                            <a href="login.php">
                                Login
                            </a>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>

</div>

</body>
</html>
