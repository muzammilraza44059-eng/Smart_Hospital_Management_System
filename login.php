<?php

session_start();

require_once __DIR__ . '/db.php';

$error = '';
$message = isset($_GET['registered']) ? 'Account created successfully. You can now log in.' : '';
$requested_module = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['module'] ?? '')
    : ($_GET['module'] ?? '');
$module = is_string($requested_module)
    ? preg_replace('/[^a-z]/', '', strtolower($requested_module))
    : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $statement = $conn->prepare('SELECT id, first_name, last_name, email, password, role FROM users WHERE email = ? LIMIT 1');
    $statement->bind_param('s', $email);
    $statement->execute();
    $user = $statement->get_result()->fetch_assoc();

    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_role'] = $user['role'];
        $destination = $module === 'appointments' ? 'modules/appointments.php' : 'portal.php';

        header('Location: ' . $destination);
        exit;
    }

    $error = 'Invalid email address or password.';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Login - Smart Hospital Management System</title>

        <link rel="stylesheet"
            href="/Smart_Hospital_Management_System/smart-hospital/assets/css/style.css">

</head>

<body class="auth-body">


<div class="auth-container">


    <!-- LEFT SIDE -->

    <div class="auth-info">

        <div class="auth-brand">

            <div class="logo-icon">
                +
            </div>

            <span>
                Smart Hospital Management System
            </span>

        </div>


        <div class="auth-info-content">

            <span class="badge">
                SMART HEALTHCARE
            </span>

            <h1>
                Welcome Back
            </h1>

            <p>
                Login to access your Smart Hospital
                Management System dashboard.
            </p>


            <div class="auth-features">

                <div>
                    ✓ Secure healthcare management
                </div>

                <div>
                    ✓ Digital medical records
                </div>

                <div>
                    ✓ Smart appointment management
                </div>

                <div>
                    ✓ Integrated healthcare services
                </div>

            </div>

        </div>

    </div>


    <!-- RIGHT SIDE -->

    <div class="auth-form-area">

        <div class="auth-form-card">

            <div class="mobile-logo">

                <div class="logo-icon">
                    +
                </div>

                Smart Hospital Management System

            </div>


            <div class="form-heading">

                <h2>
                    Login
                </h2>

                <p>
                    Enter your account details
                </p>

            </div>

            <?php if ($error !== ''): ?>
                <p class="form-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>

            <?php if ($message !== ''): ?>
                <p class="form-message"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>


            <!-- LOGIN FORM -->

            <form action="login.php" method="POST">
                <?php if ($module !== ''): ?>
                    <input type="hidden" name="module" value="<?php echo htmlspecialchars($module, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>


                <div class="form-group">

                    <label for="email">
                        Email Address
                    </label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Enter your email"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="password">
                        Password
                    </label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        required
                    >

                </div>


                <div class="form-options">

                    <label class="remember">

                        <input
                            type="checkbox"
                            name="remember"
                        >

                        Remember me

                    </label>


                    <a href="#">
                        Forgot Password?
                    </a>

                </div>


                <button
                    type="submit"
                    class="btn btn-primary form-button">

                    Login

                </button>


            </form>


            <div class="auth-divider">

                <span>OR</span>

            </div>


            <p class="register-text">

                Don't have an account?

                <a href="register.php">
                    Create Account
                </a>

            </p>


            <a
                href="index.php"
                class="back-home">

                ← Back to Home

            </a>


        </div>

    </div>

</div>


<script src="/Smart_Hospital_Management_System/smart-hospital/assets/js/script.js"></script>

</body>

</html>