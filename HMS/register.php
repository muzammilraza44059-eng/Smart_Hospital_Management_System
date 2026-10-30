<?php

session_start();

require_once __DIR__ . '/db.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $dob = $_POST['dob'] ?? '';
    $gender = $_POST['gender'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        $statement = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $statement->bind_param('s', $email);
        $statement->execute();

        if ($statement->get_result()->num_rows > 0) {
            $error = 'An account with that email already exists.';
        } else {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $statement = $conn->prepare('INSERT INTO users (first_name, last_name, dob, gender, phone, email, address, password) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $statement->bind_param('ssssssss', $firstName, $lastName, $dob, $gender, $phone, $email, $address, $passwordHash);

            if ($statement->execute()) {
                header('Location: login.php?registered=1');
                exit;
            }

            $error = 'Registration could not be completed. Please try again.';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Register - Smart Hospital Management System</title>

        <link rel="stylesheet"
            href="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/css/style.css">

</head>

<body class="auth-body">


<div class="auth-container">


    <!-- LEFT INFORMATION -->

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
                JOIN SMART HEALTHCARE
            </span>

            <h1>
                Create Your Account
            </h1>

            <p>
                Register with the Smart Hospital Management
                System to access digital healthcare services.
            </p>


            <div class="auth-features">

                <div>
                    ✓ Manage your healthcare profile
                </div>

                <div>
                    ✓ Book doctor appointments
                </div>

                <div>
                    ✓ Access medical records
                </div>

                <div>
                    ✓ View prescriptions and reports
                </div>

            </div>

        </div>

    </div>


    <!-- REGISTER FORM -->

    <div class="auth-form-area">

        <div class="auth-form-card register-card">


            <div class="mobile-logo">

                <div class="logo-icon">
                    +
                </div>

                Smart Hospital Management System

            </div>


            <div class="form-heading">

                <h2>
                    Create Account
                </h2>

                <p>
                    Register as a patient
                </p>

            </div>

            <?php if ($error !== ''): ?>
                <p class="form-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>


            <form action="register.php" method="POST">


                <div class="form-row">

                    <div class="form-group">

                        <label for="first_name">
                            First Name
                        </label>

                        <input
                            type="text"
                            id="first_name"
                            name="first_name"
                            placeholder="First name"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label for="last_name">
                            Last Name
                        </label>

                        <input
                            type="text"
                            id="last_name"
                            name="last_name"
                            placeholder="Last name"
                            required
                        >

                    </div>

                </div>


                <div class="form-group">

                    <label for="dob">
                        Date of Birth
                    </label>

                    <input
                        type="date"
                        id="dob"
                        name="dob"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        Gender
                    </label>

                    <div class="radio-group">

                        <label>
                            <input
                                type="radio"
                                name="gender"
                                value="Male"
                                required
                            >
                            Male
                        </label>

                        <label>
                            <input
                                type="radio"
                                name="gender"
                                value="Female"
                            >
                            Female
                        </label>

                        <label>
                            <input
                                type="radio"
                                name="gender"
                                value="Other"
                            >
                            Other
                        </label>

                    </div>

                </div>


                <div class="form-group">

                    <label for="phone">
                        Phone Number
                    </label>

                    <input
                        type="tel"
                        id="phone"
                        name="phone"
                        placeholder="Enter phone number"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="email">
                        Email Address
                    </label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Enter email address"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="address">
                        Address
                    </label>

                    <textarea
                        id="address"
                        name="address"
                        placeholder="Enter your address"
                        rows="3"
                    ></textarea>

                </div>


                <div class="form-row">

                    <div class="form-group">

                        <label for="password">
                            Password
                        </label>

                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Create password"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label for="confirm_password">
                            Confirm Password
                        </label>

                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            placeholder="Confirm password"
                            required
                        >

                    </div>

                </div>


                <label class="terms">

                    <input
                        type="checkbox"
                        required
                    >

                    I agree to the Terms and Conditions.

                </label>


                <button
                    type="submit"
                    class="btn btn-primary form-button">

                    Create Account

                </button>


            </form>


            <p class="register-text">

                Already have an account?

                <a href="login.php">
                    Login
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


<script src="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/js/script.js"></script>

</body>

</html>