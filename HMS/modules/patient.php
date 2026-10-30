<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?module=patient');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'patient';

// Get patient information
$patient_info = null;
if ($user_role === 'patient') {
    $result = $conn->query("SELECT * FROM users WHERE id = $user_id");
    $patient_info = $result->fetch_assoc();
}

// Get all patients (for admin/doctor view)
$all_patients = [];
if ($user_role !== 'patient') {
    $result = $conn->query("SELECT * FROM users WHERE role = 'patient' ORDER BY first_name");
    while ($row = $result->fetch_assoc()) {
        $all_patients[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Management - Smart Hospital</title>
    <link rel="stylesheet" href="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/css/style.css">
    <style>
        .module-container { max-width: 1000px; margin: 0 auto; padding: 40px 20px; }
        .module-section { background: white; border-radius: 8px; padding: 30px; margin-bottom: 30px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .section-title { font-size: 20px; font-weight: 600; margin-bottom: 20px; color: #102a43; }
        .patient-card { background: #f8f9fa; border-radius: 8px; padding: 20px; margin-bottom: 20px; }
        .patient-card h3 { margin: 0 0 15px 0; color: #102a43; }
        .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px; }
        .info-item { padding: 12px; background: white; border-radius: 4px; border-left: 3px solid #1e88e5; }
        .info-item strong { display: block; color: #666; font-size: 12px; text-transform: uppercase; margin-bottom: 5px; }
        .info-item span { display: block; color: #333; font-size: 16px; font-weight: 500; }
        .patient-table { width: 100%; border-collapse: collapse; }
        .patient-table th { background: #f0f2f5; padding: 12px; text-align: left; font-weight: 600; color: #333; border-bottom: 2px solid #1e88e5; }
        .patient-table td { padding: 12px; border-bottom: 1px solid #eee; }
        .patient-table tr:hover { background: #f8f9fa; }
        .badge { display: inline-block; padding: 4px 8px; border-radius: 20px; font-size: 12px; font-weight: 500; background: #e3f2fd; color: #1e88e5; }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="logo"><span class="logo-icon">+</span><span>Smart Hospital Management System</span></div>
        <div class="nav-buttons">
            <a href="../portal.php" class="btn btn-outline">Back to Portal</a>
            <a href="../logout.php" class="btn btn-primary">Logout</a>
        </div>
    </header>

    <main class="module-container">
        <h1>Patient Management</h1>
        <p style="color: #666; margin-bottom: 20px;">Review patient profiles, registration details and medical records</p>

        <?php if ($user_role === 'patient' && $patient_info): ?>
            <div class="module-section">
                <h2 class="section-title">Your Profile</h2>
                
                <div class="patient-card">
                    <h3><?php echo htmlspecialchars($patient_info['first_name'] . ' ' . $patient_info['last_name']); ?></h3>
                    
                    <div class="info-grid">
                        <div class="info-item">
                            <strong>Email</strong>
                            <span><?php echo htmlspecialchars($patient_info['email']); ?></span>
                        </div>
                        <div class="info-item">
                            <strong>Phone</strong>
                            <span><?php echo htmlspecialchars($patient_info['phone']); ?></span>
                        </div>
                        <div class="info-item">
                            <strong>Date of Birth</strong>
                            <span><?php echo date('M d, Y', strtotime($patient_info['dob'])); ?></span>
                        </div>
                        <div class="info-item">
                            <strong>Gender</strong>
                            <span><?php echo ucfirst(htmlspecialchars($patient_info['gender'])); ?></span>
                        </div>
                        <div class="info-item">
                            <strong>Address</strong>
                            <span><?php echo htmlspecialchars($patient_info['address'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-item">
                            <strong>Member Since</strong>
                            <span><?php echo date('M d, Y', strtotime($patient_info['created_at'])); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="module-section">
                <h2 class="section-title">Medical Records & Documents</h2>
                <p style="color: #666;">No medical records added yet. Records will appear here when they are uploaded by hospital staff.</p>
            </div>
        <?php elseif ($user_role !== 'patient'): ?>
            <div class="module-section">
                <h2 class="section-title">All Registered Patients</h2>
                
                <?php if (count($all_patients) > 0): ?>
                    <div style="overflow-x: auto;">
                        <table class="patient-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Date of Birth</th>
                                    <th>Address</th>
                                    <th>Joined</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($all_patients as $patient): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($patient['email']); ?></td>
                                        <td><?php echo htmlspecialchars($patient['phone']); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($patient['dob'])); ?></td>
                                        <td><?php echo htmlspecialchars($patient['address'] ?? 'N/A'); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($patient['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p style="color: #666; margin-top: 15px; font-size: 14px;">Total Patients: <strong><?php echo count($all_patients); ?></strong></p>
                <?php else: ?>
                    <p style="color: #666; text-align: center; padding: 30px;">No patients registered yet.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
