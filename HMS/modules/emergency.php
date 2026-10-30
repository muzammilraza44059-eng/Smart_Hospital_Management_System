<?php
session_start();
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?module=emergency');
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'patient';
$message = '';
$error = '';
$new_case_id = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_case_status']) && $user_role === 'admin') {
    $case_id = (int)($_POST['case_id'] ?? 0);
    $case_status = $_POST['case_status'] ?? '';
    if ($case_id < 1 || !in_array($case_status, ['waiting', 'in_treatment', 'resolved'], true)) {
        $error = 'Choose a valid emergency request and status.';
    } else {
        $status_update = $conn->prepare('UPDATE emergency_cases SET case_status = ? WHERE id = ?');
        $status_update->bind_param('si', $case_status, $case_id);
        if ($status_update->execute() && $status_update->affected_rows > 0) {
            $message = 'Demo request status updated. This does not notify or dispatch emergency services.';
        } else {
            $error = 'The request status could not be updated.';
        }
    }
}

$user_statement = $conn->prepare('SELECT first_name, last_name, phone FROM users WHERE id = ? LIMIT 1');
$user_statement->bind_param('i', $user_id);
$user_statement->execute();
$current_user = $user_statement->get_result()->fetch_assoc();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_emergency']) && $user_role === 'patient') {
    $patient_name = trim($_POST['patient_name'] ?? '');
    $contact_phone = trim($_POST['contact_phone'] ?? '');
    $emergency_type = trim($_POST['emergency_type'] ?? '');
    $symptoms = trim($_POST['symptoms'] ?? '');
    $triage_level = $_POST['triage_level'] ?? 'urgent';
    $allowed_levels = ['critical', 'urgent', 'stable'];

    if ($patient_name && $contact_phone && $emergency_type && $symptoms && in_array($triage_level, $allowed_levels, true)) {
        $statement = $conn->prepare('INSERT INTO emergency_cases (patient_id, patient_name, contact_phone, emergency_type, symptoms, triage_level) VALUES (?, ?, ?, ?, ?, ?)');
        $statement->bind_param('isssss', $user_id, $patient_name, $contact_phone, $emergency_type, $symptoms, $triage_level);
        if ($statement->execute()) {
            $new_case_id = (int)$conn->insert_id;
            $message = 'Demo request recorded in this account only. No emergency team was notified.';
        } else {
            $error = 'Unable to submit the emergency request. Please call the hospital emergency desk.';
        }
    } else {
        $error = 'Please complete every emergency form field.';
    }
}

$cases = [];
if ($user_role !== 'patient') {
    $case_result = $conn->query('SELECT * FROM emergency_cases ORDER BY created_at DESC');
} else {
    $case_statement = $conn->prepare('SELECT * FROM emergency_cases WHERE patient_id = ? ORDER BY created_at DESC');
    $case_statement->bind_param('i', $user_id);
    $case_statement->execute();
    $case_result = $case_statement->get_result();
}
while ($row = $case_result->fetch_assoc()) {
    $cases[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Emergency Department - Smart Hospital</title>
    <link rel="stylesheet" href="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/css/style.css">
    <style>
        .module-container { max-width: 1000px; margin: 0 auto; padding: 40px 20px; }
        .module-section { background: white; border-radius: 8px; padding: 30px; margin-bottom: 30px; box-shadow: 0 2px 8px rgba(0,0,0,.1); }
        .emergency-alert { background: #fff1f2; border-left: 5px solid #dc2626; padding: 18px; margin-bottom: 24px; color: #7f1d1d; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 7px; color: #333; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 11px; border: 1px solid #cbd5e1; border-radius: 4px; font-size: 14px; box-sizing: border-box; }
        .form-group textarea { min-height: 100px; resize: vertical; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
        .message { padding: 14px; margin-bottom: 20px; border-radius: 4px; }
        .message.success { background: #dcfce7; color: #166534; }
        .message.error { background: #fee2e2; color: #991b1b; }
        .case-item { border-left: 4px solid #dc2626; background: #f8fafc; padding: 15px; margin-top: 14px; }
        .case-item strong { color: #102a43; }
        .receipt-link { display: inline-block; margin-top: 8px; padding: 8px 12px; border-radius: 4px; background: #13766f; color: white; text-decoration: none; }
        .status-form { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-top: 10px; }
        .status-form select, .status-form button { min-height: 36px; padding: 7px 10px; border: 1px solid #cbd5e1; border-radius: 4px; }
        @media (max-width: 640px) { .form-grid { grid-template-columns: 1fr; } .module-section { padding: 20px; } }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="logo"><span class="logo-icon">+</span><span>Smart Hospital Management System</span></div>
        <div class="nav-buttons"><a href="../portal.php" class="btn btn-outline">Back to Portal</a><a href="../logout.php" class="btn btn-primary">Logout</a></div>
    </header>
    <main class="module-container">
        <h1>Emergency Department</h1>
        <div class="emergency-alert"><strong>For life-threatening emergencies, call your local emergency number now.</strong><br>This demo form only saves a request to your account. It does not contact or alert emergency services or hospital staff. Do not wait for a web form or PDF.</div>
        <?php if ($message): ?><div class="message success"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="message error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
        <?php if ($new_case_id): ?><p><a class="receipt-link" href="emergency_receipt.php?id=<?php echo $new_case_id; ?>">View / Print Request Receipt</a></p><?php endif; ?>
        <?php if ($user_role === 'patient'): ?>
        <div class="module-section">
            <h2>Record Demo Request</h2>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group"><label for="patient_name">Patient name</label><input id="patient_name" name="patient_name" required value="<?php echo htmlspecialchars(($current_user['first_name'] ?? '') . ' ' . ($current_user['last_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"></div>
                    <div class="form-group"><label for="contact_phone">Contact phone</label><input id="contact_phone" name="contact_phone" required value="<?php echo htmlspecialchars($current_user['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
                </div>
                <div class="form-grid">
                    <div class="form-group"><label for="emergency_type">Emergency type</label><select id="emergency_type" name="emergency_type" required><option value="">Choose one</option><option>Accident or injury</option><option>Breathing difficulty</option><option>Chest pain</option><option>Severe bleeding</option><option>Other</option></select></div>
                    <div class="form-group"><label for="triage_level">Urgency</label><select id="triage_level" name="triage_level"><option value="critical">Critical</option><option value="urgent" selected>Urgent</option><option value="stable">Stable</option></select></div>
                </div>
                <div class="form-group"><label for="symptoms">Symptoms and situation</label><textarea id="symptoms" name="symptoms" required placeholder="Describe what happened and when it started"></textarea></div>
                <button type="submit" name="submit_emergency" class="btn btn-primary">Save Demo Request</button>
            </form>
        </div>
        <?php endif; ?>
        <div class="module-section">
            <h2><?php echo $user_role === 'patient' ? 'Your Emergency Demo Requests' : 'Emergency Demo Requests'; ?></h2>
            <?php if ($cases): foreach ($cases as $case): ?>
                <div class="case-item"><strong><?php echo htmlspecialchars($case['emergency_type'], ENT_QUOTES, 'UTF-8'); ?></strong> | <?php echo ucfirst($case['triage_level']); ?> | <?php echo ucfirst(str_replace('_', ' ', $case['case_status'])); ?><br><?php if ($user_role !== 'patient'): ?><span><?php echo htmlspecialchars($case['patient_name'] . ' · ' . $case['contact_phone'], ENT_QUOTES, 'UTF-8'); ?></span><br><?php endif; ?><span><?php echo htmlspecialchars($case['symptoms'], ENT_QUOTES, 'UTF-8'); ?></span><br><small><?php echo date('M d, Y h:i A', strtotime($case['created_at'])); ?></small><br><a class="receipt-link" href="emergency_receipt.php?id=<?php echo (int)$case['id']; ?>">View / Print Request Receipt</a><?php if ($user_role === 'admin'): ?><form class="status-form" method="POST"><input type="hidden" name="case_id" value="<?php echo (int)$case['id']; ?>"><select name="case_status" aria-label="Update request status"><option value="waiting" <?php echo $case['case_status'] === 'waiting' ? 'selected' : ''; ?>>Waiting</option><option value="in_treatment" <?php echo $case['case_status'] === 'in_treatment' ? 'selected' : ''; ?>>In treatment</option><option value="resolved" <?php echo $case['case_status'] === 'resolved' ? 'selected' : ''; ?>>Resolved</option></select><button type="submit" name="update_case_status">Save demo status</button></form><?php endif; ?></div>
            <?php endforeach; else: ?><p>No emergency requests submitted.</p><?php endif; ?>
        </div>
    </main>
</body>
</html>
