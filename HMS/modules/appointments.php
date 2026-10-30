<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?module=appointments');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'patient';

// Handle appointment booking
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_appointment'])) {
    $doctor_id = (int)($_POST['doctor_id'] ?? 0);
    $appointment_date = $_POST['appointment_date'] ?? '';
    $appointment_time = $_POST['appointment_time'] ?? '';
    $reason = trim($_POST['reason_for_visit'] ?? '');
    
    if ($doctor_id > 0 && $appointment_date && $appointment_time && $reason) {
        // Generate token number (based on date and count)
        $token_result = $conn->query("SELECT MAX(token_number) as max_token FROM appointments WHERE doctor_id = $doctor_id AND appointment_date = '$appointment_date'");
        $token_row = $token_result->fetch_assoc();
        $token_number = ($token_row['max_token'] ?? 0) + 1;
        
        // Insert appointment
        $stmt = $conn->prepare("INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, token_number, reason_for_visit) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('iissss', $user_id, $doctor_id, $appointment_date, $appointment_time, $token_number, $reason);
        
        if ($stmt->execute()) {
            $message = "✓ Appointment booked successfully! Your Token Number: <strong>$token_number</strong>";
        } else {
            $error = "Error booking appointment. Please try again.";
        }
    } else {
        $error = "Please fill all required fields.";
    }
}

// Get doctors list
$doctors = [];
$doctor_result = $conn->query("SELECT d.id, d.specialist, u.first_name, u.last_name FROM doctors d JOIN users u ON d.user_id = u.id WHERE d.status = 'active' ORDER BY u.first_name");
while ($row = $doctor_result->fetch_assoc()) {
    $doctors[] = $row;
}

// Get user's appointments
$appointments = [];
if ($user_role === 'patient') {
    $appt_result = $conn->query("SELECT a.*, d.specialist, u.first_name, u.last_name FROM appointments a JOIN doctors d ON a.doctor_id = d.id JOIN users u ON d.user_id = u.id WHERE a.patient_id = $user_id ORDER BY a.appointment_date DESC, a.appointment_time DESC");
    while ($row = $appt_result->fetch_assoc()) {
        $appointments[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Appointments - Smart Hospital</title>
    <link rel="stylesheet" href="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/css/style.css">
    <style>
        .module-container { max-width: 1000px; margin: 0 auto; padding: 40px 20px; }
        .module-section { background: white; border-radius: 8px; padding: 30px; margin-bottom: 30px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .section-title { font-size: 20px; font-weight: 600; margin-bottom: 20px; color: #102a43; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-size: 14px; font-weight: 500; margin-bottom: 8px; color: #333; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; }
        .form-group textarea { resize: vertical; min-height: 80px; }
        .message { padding: 15px; margin-bottom: 20px; border-radius: 4px; }
        .message.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .message.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .btn-submit { background: #1e88e5; color: white; padding: 12px 24px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: 500; }
        .btn-submit:hover { background: #1565c0; }
        .appointment-item { background: #f8f9fa; border-left: 4px solid #1e88e5; padding: 15px; margin-bottom: 15px; border-radius: 4px; }
        .appointment-item h4 { margin: 0 0 10px 0; color: #102a43; }
        .appointment-detail { font-size: 14px; color: #555; margin: 5px 0; }
        .appointment-detail strong { color: #333; }
        .token-badge { display: inline-block; background: #1e88e5; color: white; padding: 6px 12px; border-radius: 20px; font-weight: bold; margin-left: 10px; }
        .appointment-status { display: inline-block; padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: 500; }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-confirmed { background: #d4edda; color: #155724; }
        .status-completed { background: #d1ecf1; color: #0c5460; }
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
        <h1>Smart Appointments</h1>
        <p style="color: #666; margin-bottom: 20px;">Book doctor appointments and get instant token numbers with perfect date and time slots</p>

        <?php if ($message): ?>
            <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="message error"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($user_role === 'patient'): ?>
            <div class="module-section">
                <h2 class="section-title">Book New Appointment</h2>
                
                <form method="POST" action="">
                    <div class="form-group">
                        <label>Select Doctor *</label>
                        <select name="doctor_id" required>
                            <option value="">-- Choose a Doctor --</option>
                            <?php foreach ($doctors as $doctor): ?>
                                <option value="<?php echo $doctor['id']; ?>">
                                    Dr. <?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?> 
                                    (<?php echo htmlspecialchars($doctor['specialist']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                        <div class="form-group">
                            <label>Appointment Date *</label>
                            <input type="date" name="appointment_date" required min="<?php echo date('Y-m-d'); ?>">
                        </div>

                        <div class="form-group">
                            <label>Appointment Time *</label>
                            <input type="time" name="appointment_time" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Reason for Visit *</label>
                        <textarea name="reason_for_visit" required placeholder="Describe your medical condition or reason for appointment..."></textarea>
                    </div>

                    <button type="submit" name="book_appointment" class="btn-submit">Book Appointment & Get Token</button>
                </form>
            </div>

            <div class="module-section">
                <h2 class="section-title">Your Appointments</h2>
                
                <?php if (count($appointments) > 0): ?>
                    <?php foreach ($appointments as $appt): ?>
                        <div class="appointment-item">
                            <h4>
                                Dr. <?php echo htmlspecialchars($appt['first_name'] . ' ' . $appt['last_name']); ?>
                                <span class="token-badge">Token #<?php echo $appt['token_number']; ?></span>
                            </h4>
                            <div class="appointment-detail">
                                <strong>Specialist:</strong> <?php echo htmlspecialchars($appt['specialist']); ?>
                            </div>
                            <div class="appointment-detail">
                                <strong>Date & Time:</strong> <?php echo date('M d, Y', strtotime($appt['appointment_date'])) . ' at ' . date('h:i A', strtotime($appt['appointment_time'])); ?>
                            </div>
                            <div class="appointment-detail">
                                <strong>Status:</strong> 
                                <span class="appointment-status status-<?php echo $appt['appointment_status']; ?>">
                                    <?php echo ucfirst($appt['appointment_status']); ?>
                                </span>
                            </div>
                            <div class="appointment-detail">
                                <strong>Reason:</strong> <?php echo htmlspecialchars($appt['reason_for_visit']); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color: #666; text-align: center; padding: 30px;">No appointments scheduled yet. Book your first appointment above!</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="module-section">
                <p>This module is available for patients. Please <a href="../portal.php">go back to portal</a>.</p>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
