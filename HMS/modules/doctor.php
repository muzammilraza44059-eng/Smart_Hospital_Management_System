<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?module=doctor');
    exit;
}

// Get all doctors
$doctors = [];
$result = $conn->query("SELECT d.*, u.first_name, u.last_name, u.phone, u.email FROM doctors d JOIN users u ON d.user_id = u.id ORDER BY u.first_name");
while ($row = $result->fetch_assoc()) {
    $doctors[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Management - Smart Hospital</title>
    <link rel="stylesheet" href="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/css/style.css">
    <style>
        .module-container { max-width: 1000px; margin: 0 auto; padding: 40px 20px; }
        .module-section { background: white; border-radius: 8px; padding: 30px; margin-bottom: 30px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .section-title { font-size: 20px; font-weight: 600; margin-bottom: 20px; color: #102a43; }
        .doctor-card { background: #f8f9fa; border-radius: 8px; padding: 20px; margin-bottom: 20px; border-left: 4px solid #1e88e5; }
        .doctor-card h3 { margin: 0 0 10px 0; color: #102a43; }
        .doctor-info { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-top: 15px; }
        .info-item { padding: 10px 0; border-bottom: 1px solid #e0e0e0; font-size: 14px; }
        .info-item:last-child { border-bottom: none; }
        .info-label { color: #666; font-weight: 500; }
        .badge { display: inline-block; padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; background: #e3f2fd; color: #1e88e5; }
        .badge.active { background: #d4edda; color: #155724; }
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
        <h1>Doctor Management</h1>
        <p style="color: #666; margin-bottom: 20px;">Manage doctor schedules, diagnosis and prescriptions</p>

        <div class="module-section">
            <h2 class="section-title">Hospital Doctors</h2>
            
            <?php if (count($doctors) > 0): ?>
                <?php foreach ($doctors as $doctor): ?>
                    <div class="doctor-card">
                        <h3>
                            Dr. <?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?>
                            <span class="badge <?php echo $doctor['status'] === 'active' ? 'active' : ''; ?>">
                                <?php echo ucfirst($doctor['status']); ?>
                            </span>
                        </h3>
                        
                        <div class="doctor-info">
                            <div class="info-item">
                                <span class="info-label">Specialist</span>
                                <div><?php echo htmlspecialchars($doctor['specialist']); ?></div>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Email</span>
                                <div><?php echo htmlspecialchars($doctor['email']); ?></div>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Phone</span>
                                <div><?php echo htmlspecialchars($doctor['phone']); ?></div>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Experience</span>
                                <div><?php echo $doctor['experience']; ?> years</div>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Qualification</span>
                                <div><?php echo htmlspecialchars($doctor['qualification'] ?? 'N/A'); ?></div>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Availability</span>
                                <div><?php echo ($doctor['available_from'] && $doctor['available_to']) 
                                    ? date('h:i A', strtotime($doctor['available_from'])) . ' - ' . date('h:i A', strtotime($doctor['available_to']))
                                    : 'N/A'; ?></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="color: #666; text-align: center; padding: 30px;">No doctors registered yet.</p>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
