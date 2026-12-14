<?php
session_start();
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/includes/appointment_email.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?module=appointments');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'patient';
$professional_fee = 1500.00;

// Handle appointment booking
$message = '';
$error = '';
$receipt_id = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_appointment'])) {
    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    if ($user_role === 'patient' && $appointment_id > 0) {
        $cancel_statement = $conn->prepare("UPDATE appointments SET appointment_status = 'cancelled' WHERE id = ? AND patient_id = ? AND appointment_status IN ('pending', 'active', 'confirmed')");
        $patient_id = (int)$user_id;
        $cancel_statement->bind_param('ii', $appointment_id, $patient_id);
        if ($cancel_statement->execute() && $cancel_statement->affected_rows === 1) {
            $message = 'Appointment cancelled successfully.';
        } else {
            $error = 'This appointment cannot be cancelled.';
        }
    } else {
        $error = 'This appointment cannot be cancelled.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_appointment'])) {
    $doctor_id = (int)($_POST['doctor_id'] ?? 0);
    $appointment_date = is_string($_POST['appointment_date'] ?? null) ? $_POST['appointment_date'] : '';
    $appointment_time = is_string($_POST['appointment_time'] ?? null) ? $_POST['appointment_time'] : '';
    $reason_input = $_POST['reason_for_visit'] ?? '';
    $reason = is_string($reason_input) ? trim($reason_input) : '';
    $appointment_type_input = is_string($_POST['appointment_type'] ?? null) ? $_POST['appointment_type'] : '';
    $appointment_type = in_array($appointment_type_input, ['general', 'professional'], true)
        ? $appointment_type_input
        : '';
    $payment_method = is_string($_POST['demo_payment_method'] ?? null) ? $_POST['demo_payment_method'] : '';
    $demo_payment_methods = ['Demo Card', 'Demo Easypaisa', 'Demo JazzCash'];
    $payment_is_valid = $appointment_type === 'general'
        || ($appointment_type === 'professional' && in_array($payment_method, $demo_payment_methods, true));
    
    $valid_date = DateTime::createFromFormat('!Y-m-d', $appointment_date);
    $valid_time = DateTime::createFromFormat('!H:i', $appointment_time);
    if ($doctor_id > 0 && $valid_date && $valid_date->format('Y-m-d') === $appointment_date
        && $appointment_date >= date('Y-m-d') && $valid_time && $valid_time->format('H:i') === $appointment_time
        && $reason !== '' && $payment_is_valid) {
        $token_statement = $conn->prepare('SELECT COALESCE(MAX(token_number), 0) + 1 AS next_token FROM appointments WHERE doctor_id = ? AND appointment_date = ?');
        $token_statement->bind_param('is', $doctor_id, $appointment_date);
        $token_statement->execute();
        $token_number = (int)$token_statement->get_result()->fetch_assoc()['next_token'];
        
        // Insert appointment
        $appointment_fee = $appointment_type === 'professional' ? $professional_fee : 0;
        $payment_status = $appointment_type === 'professional' ? 'paid' : 'pending';
        $payment_date = $appointment_type === 'professional' ? date('Y-m-d H:i:s') : null;
        $payment_method = $appointment_type === 'professional' ? $payment_method : null;
        $stmt = $conn->prepare("INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, token_number, appointment_type, appointment_fee, payment_status, payment_method, payment_date, reason_for_visit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $patient_id = (int)$user_id;
        $stmt->bind_param('iissisdssss', $patient_id, $doctor_id, $appointment_date, $appointment_time, $token_number, $appointment_type, $appointment_fee, $payment_status, $payment_method, $payment_date, $reason);
        
        if ($stmt->execute()) {
            $receipt_id = (int)$conn->insert_id;
            $appointment_statement = $conn->prepare("SELECT a.id, a.patient_id, a.token_number, a.appointment_date, a.appointment_time, a.appointment_status, a.appointment_type, a.appointment_fee AS amount, a.payment_status, a.payment_method, a.payment_date, a.reason_for_visit, d.specialist, du.first_name AS doctor_first_name, du.last_name AS doctor_last_name, pu.first_name AS patient_first_name, pu.last_name AS patient_last_name, pu.phone, pu.email FROM appointments a JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id JOIN users pu ON pu.id = a.patient_id WHERE a.id = ? AND a.patient_id = ? LIMIT 1");
            $appointment_statement->bind_param('ii', $receipt_id, $patient_id);
            $appointment_statement->execute();
            $appointment = $appointment_statement->get_result()->fetch_assoc();
            if ($appointment) {
                $email_status = sendAppointmentConfirmationEmail($conn, $appointment, 'booking');
                $email_message = $email_status === 'sent'
                    ? ' A confirmation email with a PDF receipt was sent.'
                    : ($email_status === 'not_configured'
                        ? ' Email was not sent because SMTP is not configured; you can download the receipt below.'
                        : ' Email could not be sent (' . str_replace('_', ' ', $email_status) . '); you can download the receipt below.');
                $message = 'Appointment booked successfully. Your token number is ' . $token_number . '.' . $email_message;
            } else {
                $message = 'Appointment booked successfully. Your token number is ' . $token_number . ', but the receipt details could not be loaded.';
            }
        } else {
            $error = $stmt->errno === 1062
                ? 'That appointment time is no longer available. Please choose another time.'
                : 'Error booking appointment. Please try again.';
        }
    } else {
        $error = 'Choose a doctor, a valid appointment date and time, and enter a reason for your visit.';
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
    <link rel="stylesheet" href="/Smart_Hospital_Management_System/smart-hospital/assets/css/style.css">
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
        .status-cancelled { background: #f8d7da; color: #721c24; }
        .payment-panel { background: #eef7ff; border: 1px solid #b8ddf7; border-radius: 6px; padding: 15px; margin-bottom: 20px; }
        .payment-panel p { margin: 0 0 12px 0; color: #475569; font-size: 14px; }
        .payment-note { color: #856404; background: #fff3cd; border-radius: 4px; padding: 10px; font-size: 13px; margin-top: 10px; }
        .btn-cancel { background: #dc3545; color: white; border: none; border-radius: 4px; padding: 8px 14px; cursor: pointer; font-size: 13px; }
        .btn-cancel:hover { background: #b02a37; }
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
            <div class="message success">
                <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
                <?php if ($receipt_id > 0): ?>
                    <a href="receipt.php?type=appointment&amp;id=<?php echo $receipt_id; ?>">View receipt</a>
                    · <a href="receipt.php?type=appointment&amp;id=<?php echo $receipt_id; ?>&amp;format=pdf">Download PDF</a>
                <?php endif; ?>
            </div>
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

                    <div class="form-group">
                        <label for="appointment_type">Appointment Type *</label>
                        <select id="appointment_type" name="appointment_type" required>
                            <option value="general">General Appointment</option>
                            <option value="professional">Professional Appointment - Demo payment Rs. <?php echo number_format($professional_fee, 2); ?></option>
                        </select>
                    </div>

                    <div id="demo-payment-panel" class="payment-panel" hidden>
                        <p><strong>Professional tier demo payment</strong></p>
                        <div class="form-group">
                            <label for="demo_payment_method">Demo Payment Method *</label>
                            <select id="demo_payment_method" name="demo_payment_method">
                                <option value="">-- Choose a demo method --</option>
                                <option value="Demo Card">Demo Card</option>
                                <option value="Demo Easypaisa">Demo Easypaisa</option>
                                <option value="Demo JazzCash">Demo JazzCash</option>
                            </select>
                        </div>
                        <div class="payment-note">Demo only: no real money will be collected and no card or account details are required.</div>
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
                                <strong>Reason:</strong> <?php echo htmlspecialchars($appt['reason_for_visit'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <?php if ($appt['appointment_type'] === 'professional'): ?>
                                <div class="appointment-detail">
                                    <strong>Appointment tier:</strong> Professional
                                </div>
                                <div class="appointment-detail">
                                    <strong>Demo payment:</strong> Rs. <?php echo number_format((float)$appt['appointment_fee'], 2); ?>
                                    · <?php echo ucfirst($appt['payment_status']); ?>
                                    <?php if ($appt['payment_method']): ?> · <?php echo htmlspecialchars($appt['payment_method'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <div class="appointment-detail">
                                <?php if (in_array($appt['appointment_status'], ['pending', 'active', 'confirmed', 'completed'], true)): ?>
                                    <a href="receipt.php?type=appointment&amp;id=<?php echo (int)$appt['id']; ?>">View receipt</a>
                                    · <a href="receipt.php?type=appointment&amp;id=<?php echo (int)$appt['id']; ?>&amp;format=pdf">Download PDF</a>
                                <?php endif; ?>
                            </div>
                            <?php if (in_array($appt['appointment_status'], ['pending', 'active', 'confirmed'], true)): ?>
                                <form method="POST" action="" onsubmit="return confirm('Cancel this appointment?');">
                                    <input type="hidden" name="appointment_id" value="<?php echo (int)$appt['id']; ?>">
                                    <button type="submit" name="cancel_appointment" class="btn-cancel">Cancel Appointment</button>
                                </form>
                            <?php endif; ?>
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
    <script>
        (function () {
            var typeSelect = document.getElementById('appointment_type');
            var paymentPanel = document.getElementById('demo-payment-panel');
            var paymentMethod = document.getElementById('demo_payment_method');
            if (!typeSelect || !paymentPanel || !paymentMethod) {
                return;
            }

            function updatePaymentPanel() {
                var isProfessional = typeSelect.value === 'professional';
                paymentPanel.hidden = !isProfessional;
                paymentMethod.required = isProfessional;
                if (!isProfessional) {
                    paymentMethod.value = '';
                }
            }

            typeSelect.addEventListener('change', updatePaymentPanel);
            updatePaymentPanel();
        }());
    </script>
</body>
</html>
