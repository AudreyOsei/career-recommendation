
<?php
session_start();

require_once __DIR__ . "/../includes/db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = mysqli_real_escape_string($conn, $_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $sql = "SELECT * FROM admins WHERE email = '$email'";
    $result = mysqli_query($conn, $sql);

    if (!$result) {

        $error = "A database error occurred. Please try again.";

    } elseif (mysqli_num_rows($result) === 1) {

        $admin = mysqli_fetch_assoc($result);

        if (password_verify($password, $admin['password'])) {

            // Regenerate the session ID after successful login.
            session_regenerate_id(true);

            $_SESSION['admin_id'] = $admin['admin_id'];
            $_SESSION['admin_name'] = $admin['fullname'];
            $_SESSION['admin_role'] = $admin['role'];

            if ($admin['role'] === 'system_admin') {

                header("Location: pages/dashboard.php");
                exit();

            } elseif ($admin['role'] === 'knowledge_base_manager') {

                header("Location: knowledge_base/dashboard.php");
                exit();

            } else {

                session_unset();
                session_destroy();

                header("Location: login.php");
                exit();

            }

        } else {

            $error = "Incorrect password.";

        }

    } else {

        $error = "Administrator account not found.";

    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Administrator's Login</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        body {
            background: #f4f6f9;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
        }

        .login-card {
            width: 420px;
            max-width: 95%;
            border: none;
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, .1);
        }

        .logo {
            font-size: 60px;
            color: #0d6efd;
        }
    </style>
</head>

<body>

<div class="card login-card">
    <div class="card-body p-5">

        <div class="text-center mb-4">
            <i class="bi bi-shield-lock-fill logo"></i>

            <h3 class="fw-bold mt-3">
                Administrator's Login
            </h3>

            <p class="text-muted">
                Career Recommendation System
            </p>
        </div>

        <?php if ($error !== ""): ?>
            <div class="alert alert-danger">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <div class="mb-3">
                <label for="email" class="form-label">Email</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    class="form-control"
                    required>
            </div>

            <div class="mb-4">
                <label for="password" class="form-label">Password</label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    class="form-control"
                    required>
            </div>

              <div class="text-end mb-3">
    <a href="../forgot_password.php" class="text-decoration-none">
        Forgot Password?
    </a>
</div>

            <button type="submit" class="btn btn-primary w-100">
                <i class="bi bi-box-arrow-in-right"></i>
                Login
            </button>


        </form>

    </div>
</div>

</body>
</html>
