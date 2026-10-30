<?php

session_start();

require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    $module = preg_replace('/[^a-z]/', '', strtolower($_GET['module'] ?? ''));
    $destination = 'login.php' . ($module !== '' ? '?module=' . rawurlencode($module) : '');
    header('Location: ' . $destination);
    exit;
}

$modules = [
    'patient' => ['Patient Management', 'Review patient profiles, registration details and medical records.'],
    'appointments' => ['Smart Appointments', 'Book and monitor appointments with the hospital team.'],
    'doctor' => ['Doctor Management', 'Manage doctor schedules, diagnosis and prescriptions.'],
    'pharmacy' => ['Pharmacy Management', 'Track medicines and prescription availability.'],
    'laboratory' => ['Laboratory Services', 'Manage tests and patient laboratory reports.'],
    'beds' => ['Bed Management', 'Monitor available, occupied and reserved beds.'],
    'billing' => ['Billing & Payment', 'Review hospital bills and payment records.'],
    'telemedicine' => ['Telemedicine', 'Provide and manage online consultations.']
];

$moduleKey = preg_replace('/[^a-z]/', '', strtolower($_GET['module'] ?? ''));
if (!isset($modules[$moduleKey])) {
    $moduleKey = 'patient';
}

[$moduleTitle, $moduleDescription] = $modules[$moduleKey];
$userName = htmlspecialchars($_SESSION['user_name'] ?? 'User', ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'] ?? 'patient', ENT_QUOTES, 'UTF-8');
$patientCount = 0;
$countResult = $conn->query("SELECT COUNT(*) AS total FROM users WHERE role = 'patient'");
if ($countResult) {
    $patientCount = (int) $countResult->fetch_assoc()['total'];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($moduleTitle, ENT_QUOTES, 'UTF-8'); ?> - Smart Hospital</title>
    <link rel="stylesheet" href="smart-hospital/assets/css/style.css">
    <style>
        .portal { max-width: 1180px; margin: 0 auto; padding: 52px 24px 72px; }
        .portal-header { display: flex; justify-content: space-between; gap: 24px; align-items: end; margin-bottom: 32px; }
        .portal-header h1 { margin: 8px 0; }
        .portal-header p { margin: 0; color: #64748b; }
        .portal-user { text-align: right; color: #475569; }
        .portal-user strong { display: block; color: #102a43; }
        .portal-actions { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 28px; }
        .module-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; }
        .module-link { color: inherit; text-decoration: none; }
        .module-link.active .service-card { border-color: #1e88e5; box-shadow: 0 8px 22px rgba(30, 136, 229, .14); }
        .portal-note { background: #f8fafc; border-left: 4px solid #1e88e5; padding: 18px 20px; margin-bottom: 28px; }
        @media (max-width: 640px) { .portal-header { align-items: start; flex-direction: column; } .portal-user { text-align: left; } }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="logo"><span class="logo-icon">+</span><span>Smart Hospital Management System</span></div>
        <div class="nav-buttons"><a href="index.php" class="btn btn-outline">Home</a><a href="logout.php" class="btn btn-primary">Logout</a></div>
    </header>

    <main class="portal">
        <div class="portal-header">
            <div>
                <span class="badge">HOSPITAL PORTAL</span>
                <h1><?php echo htmlspecialchars($moduleTitle, ENT_QUOTES, 'UTF-8'); ?></h1>
                <p><?php echo htmlspecialchars($moduleDescription, ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
            <div class="portal-user"><strong><?php echo $userName; ?></strong><?php echo $userRole; ?> account</div>
        </div>

        <div class="portal-note">
            <strong>Module ready</strong><br>
            You are signed in and can switch between every hospital management area below. Registered patients: <?php echo $patientCount; ?>.
        </div>

        <div class="portal-actions">
            <a href="register.php" class="btn btn-primary">Register Patient</a>
            <a href="modules/patient.php" class="btn btn-outline">Patient Management</a>
        </div>

        <div class="module-grid">
            <?php 
            $module_links = [
                'patient' => 'modules/patient.php',
                'appointments' => 'modules/appointments.php',
                'doctor' => 'modules/doctor.php',
                'pharmacy' => 'modules/pharmacy.php',
                'laboratory' => 'modules/laboratory.php',
                'beds' => 'modules/beds.php',
                'billing' => 'modules/billing.php',
                'telemedicine' => 'modules/telemedicine.php'
            ];
            foreach ($modules as $key => [$title, $description]): ?>
                <a class="module-link" href="<?php echo $module_links[$key]; ?>">
                    <div class="service-card">
                        <h3><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h3>
                        <p><?php echo htmlspecialchars($description, ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </main>
</body>
</html>
