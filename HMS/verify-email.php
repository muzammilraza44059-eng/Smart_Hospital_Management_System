<?php

require_once __DIR__ . '/db.php';

$verified = false;
$error = '';
$token = strtolower(trim($_GET['token'] ?? ''));

if (preg_match('/^[a-f0-9]{64}$/', $token) === 1) {
    $tokenHash = hash('sha256', $token);
    $statement = $conn->prepare("UPDATE users SET email_verified_at = NOW(), email_verification_token_hash = NULL, email_verification_expires_at = NULL WHERE role = 'patient' AND email_verified_at IS NULL AND email_verification_token_hash = ? AND email_verification_expires_at >= NOW()");
    $statement->bind_param('s', $tokenHash);
    $statement->execute();
    $verified = $statement->affected_rows === 1;
}

if (!$verified) {
    $error = 'This verification link is invalid or expired. You can request a new link from the registration page.';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification - Smart Hospital</title>
    <link rel="stylesheet" href="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/css/style.css">
</head>
<body class="auth-body">
    <main class="auth-container">
        <section class="auth-form-area">
            <div class="auth-form-card">
                <div class="form-heading">
                    <h2><?php echo $verified ? 'Email verified' : 'Verification link unavailable'; ?></h2>
                    <p><?php echo $verified
                        ? 'Your patient registration is complete. You can now log in to Smart Hospital.'
                        : htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
                <a class="btn btn-primary form-button" href="login.php">Go to login</a>
                <?php if (!$verified): ?>
                    <p class="register-text"><a href="register.php">Open registration to request a new verification link</a></p>
                <?php endif; ?>
            </div>
        </section>
    </main>
</body>
</html>
