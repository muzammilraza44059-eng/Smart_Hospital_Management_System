<?php
session_start();
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/includes/appointment_email.php';

requireLogin('../login.php');

$user_id = currentUserId();
$user_role = currentRole();
$type = $_GET['type'] ?? '';
$record_id = (int)($_GET['id'] ?? 0);
$receipt = null;
$items = [];
$authorized = false;

if ($record_id > 0 && $type === 'appointment') {
    $statement = $conn->prepare("SELECT a.id, a.patient_id, a.token_number, a.appointment_date, a.appointment_time, a.appointment_status, a.appointment_type, a.appointment_fee, a.payment_status, a.payment_method, a.payment_date, a.reason_for_visit, d.specialist, du.id AS doctor_user_id, du.first_name AS doctor_first_name, du.last_name AS doctor_last_name, pu.first_name AS patient_first_name, pu.last_name AS patient_last_name, pu.phone AS patient_phone, pu.email AS patient_email FROM appointments a JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id JOIN users pu ON pu.id = a.patient_id WHERE a.id = ? LIMIT 1");
    $statement->bind_param('i', $record_id);
    $statement->execute();
    $receipt = $statement->get_result()->fetch_assoc();
    $authorized = $receipt && $receipt['token_number'] !== null && in_array($receipt['appointment_status'], ['pending', 'active', 'confirmed', 'completed'], true) && ($user_role === 'admin'
        || ($user_role === 'patient' && (int)$receipt['patient_id'] === $user_id)
        || ($user_role === 'doctor' && (int)$receipt['doctor_user_id'] === $user_id));
} elseif ($record_id > 0 && $type === 'bed') {
    $statement = $conn->prepare("SELECT r.id, r.patient_id, r.reason, r.reservation_status, r.reserved_at, r.released_at, b.bed_number, b.ward_type, u.first_name, u.last_name, u.phone, u.email FROM bed_reservations r JOIN beds b ON b.id = r.bed_id JOIN users u ON u.id = r.patient_id WHERE r.id = ? LIMIT 1");
    $statement->bind_param('i', $record_id);
    $statement->execute();
    $receipt = $statement->get_result()->fetch_assoc();
    $authorized = $receipt && ($user_role === 'admin'
        || ($user_role === 'patient' && (int)$receipt['patient_id'] === $user_id));
} elseif ($record_id > 0 && $type === 'pharmacy') {
    $statement = $conn->prepare("SELECT o.id, o.patient_id, o.total_amount, o.payment_status, o.created_at, u.first_name, u.last_name, u.phone, u.email FROM pharmacy_orders o JOIN users u ON u.id = o.patient_id WHERE o.id = ? LIMIT 1");
    $statement->bind_param('i', $record_id);
    $statement->execute();
    $receipt = $statement->get_result()->fetch_assoc();
    $authorized = $receipt && $receipt['payment_status'] === 'paid' && ($user_role === 'admin'
        || ($user_role === 'patient' && (int)$receipt['patient_id'] === $user_id));

    if ($authorized) {
        $items_statement = $conn->prepare('SELECT medicine_name, dosage, quantity, unit_price, line_total FROM pharmacy_order_items WHERE order_id = ? ORDER BY id');
        $items_statement->bind_param('i', $record_id);
        $items_statement->execute();
        $item_result = $items_statement->get_result();
        while ($row = $item_result->fetch_assoc()) {
            $items[] = $row;
        }
    }
} elseif ($record_id > 0 && $type === 'lab') {
    $statement = $conn->prepare('SELECT l.*, u.first_name, u.last_name FROM lab_tests l JOIN users u ON u.id = l.patient_id WHERE l.id = ? LIMIT 1');
    $statement->bind_param('i', $record_id);
    $statement->execute();
    $receipt = $statement->get_result()->fetch_assoc();
    $doctor_access = false;

    if ($receipt && $user_role === 'doctor') {
        $doctor_statement = $conn->prepare("SELECT l.id FROM lab_tests l WHERE l.id = ? AND (EXISTS (SELECT 1 FROM appointments a JOIN doctors d ON d.id = a.doctor_id WHERE a.patient_id = l.patient_id AND d.user_id = ? AND a.appointment_status IN ('active', 'confirmed', 'completed')) OR EXISTS (SELECT 1 FROM telemedicine_consultations c JOIN doctors d ON d.id = c.doctor_id WHERE c.patient_id = l.patient_id AND d.user_id = ? AND c.consultation_status IN ('confirmed', 'completed')))");
        $doctor_statement->bind_param('iii', $record_id, $user_id, $user_id);
        $doctor_statement->execute();
        $doctor_access = $doctor_statement->get_result()->num_rows > 0;
    }

    $authorized = $receipt
        && $receipt['status'] === 'reported'
        && $receipt['result'] !== null
        && $receipt['result'] !== ''
        && ($user_role === 'admin'
            || ($user_role === 'patient' && (int)$receipt['patient_id'] === $user_id)
            || ($user_role === 'doctor' && $doctor_access));
} elseif ($record_id > 0 && $type === 'bill') {
    $statement = $conn->prepare('SELECT b.*, u.first_name, u.last_name, u.phone, u.email FROM billing b JOIN users u ON u.id = b.patient_id WHERE b.id = ? LIMIT 1');
    $statement->bind_param('i', $record_id);
    $statement->execute();
    $receipt = $statement->get_result()->fetch_assoc();
    $authorized = $receipt && ($user_role === 'admin' || ($user_role === 'patient' && (int)$receipt['patient_id'] === $user_id));
    if ($authorized && $receipt['related_type'] === 'pharmacy' && $receipt['payment_status'] === 'paid') {
        $items_statement = $conn->prepare('SELECT medicine_name, dosage, quantity, unit_price, line_total FROM pharmacy_order_items WHERE order_id = ? ORDER BY id');
        $items_statement->bind_param('i', $receipt['related_id']);
        $items_statement->execute();
        $item_result = $items_statement->get_result();
        while ($row = $item_result->fetch_assoc()) {
            $items[] = $row;
        }
    }
}

if (!$authorized) {
    http_response_code(404);
    exit('Receipt not found.');
}

if ($type === 'appointment' && ($_GET['format'] ?? '') === 'pdf') {
    $appointment_reference = 'AP-' . str_pad((string)$receipt['id'], 6, '0', STR_PAD_LEFT);
    $pdf = appointmentReceiptPdf([
        'patient' => $receipt['patient_first_name'] . ' ' . $receipt['patient_last_name'],
        'id' => (int)$receipt['id'],
        'reference' => $appointment_reference,
        'doctor' => 'Dr. ' . $receipt['doctor_first_name'] . ' ' . $receipt['doctor_last_name'],
        'specialty' => $receipt['specialist'],
        'date' => date('M d, Y', strtotime($receipt['appointment_date'])),
        'time' => date('h:i A', strtotime($receipt['appointment_time'])),
        'status' => ucfirst($receipt['appointment_status']),
        'token' => '#' . (int)$receipt['token_number'],
        'phone' => $receipt['patient_phone'],
        'email' => $receipt['patient_email'],
        'reason' => $receipt['reason_for_visit'],
        'amount' => $receipt['appointment_type'] === 'professional'
            ? 'Rs. ' . number_format((float)$receipt['appointment_fee'], 2)
            : 'Not applicable',
        'payment_method' => $receipt['payment_method'] ?: 'Not paid',
    ]);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="Appointment_' . $appointment_reference . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, no-store');
    echo $pdf;
    exit;
}

$escape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $type === 'lab' ? 'Laboratory Report' : ucfirst($type) . ' Slip'; ?> #<?php echo $record_id; ?> - Smart Hospital</title>
    <style>
        :root { color-scheme: light; font-family: "Segoe UI", Arial, sans-serif; color: #172b3a; background: #edf2f4; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px 16px; }
        .actions { width: min(760px, 100%); margin: 0 auto 16px; display: flex; justify-content: flex-end; gap: 10px; }
        .actions a, .actions button { border: 0; border-radius: 4px; background: #126b67; color: white; padding: 11px 16px; font-size: 14px; text-decoration: none; cursor: pointer; }
        .actions a { background: #566672; }
        .slip { width: min(760px, 100%); margin: auto; padding: 42px 48px; background: white; border-top: 5px solid #126b67; box-shadow: 0 8px 26px rgba(23, 43, 58, .12); }
        .slip-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; padding-bottom: 24px; border-bottom: 1px solid #d8e0e3; }
        .brand { margin: 0 0 5px; font-size: 21px; }
        .subtitle { margin: 0; color: #62717a; font-size: 13px; }
        .document-kind { text-align: right; }
        .document-kind h1 { margin: 0 0 5px; font-size: 17px; }
        .document-kind p { margin: 0; color: #62717a; font-size: 13px; }
        .reference { margin: 24px 0; padding: 12px 14px; background: #eef6f5; color: #126b67; font-weight: 700; }
        .details { display: grid; grid-template-columns: 1fr 1fr; gap: 18px 28px; margin: 22px 0; }
        .detail { min-width: 0; }
        .detail dt { margin-bottom: 5px; color: #62717a; font-size: 12px; text-transform: uppercase; }
        .detail dd { margin: 0; overflow-wrap: anywhere; font-size: 15px; font-weight: 600; }
        .reason { margin-top: 24px; padding-top: 18px; border-top: 1px solid #d8e0e3; }
        .reason h2 { margin: 0 0 8px; font-size: 14px; }
        .reason p { margin: 0; white-space: pre-wrap; line-height: 1.5; }
        table { width: 100%; margin-top: 20px; border-collapse: collapse; }
        th, td { padding: 11px 8px; border-bottom: 1px solid #d8e0e3; text-align: left; font-size: 13px; }
        th { background: #f3f6f7; }
        td.numeric, th.numeric { text-align: right; }
        .total { margin-top: 15px; text-align: right; font-size: 17px; font-weight: 700; }
        .footer { margin-top: 35px; padding-top: 15px; border-top: 1px solid #d8e0e3; color: #62717a; font-size: 12px; }
        @media (max-width: 520px) { .slip { padding: 28px 22px; } .slip-header { flex-direction: column; } .document-kind { text-align: left; } .details { grid-template-columns: 1fr; } }
        @media print { :root { background: white; } body { padding: 0; } .actions { display: none; } .slip { width: 100%; padding: 24px; box-shadow: none; border-top-width: 3px; } }
    </style>
</head>
<body>
    <nav class="actions screen-only">
        <a href="javascript:history.back()">Back</a>
        <?php if ($type === 'appointment'): ?><a href="receipt.php?type=appointment&amp;id=<?php echo $record_id; ?>&amp;format=pdf">Download PDF</a><?php endif; ?>
        <button type="button" onclick="window.print()">Print / Save PDF</button>
    </nav>
    <main class="slip">
        <header class="slip-header">
            <div>
                <p class="brand"><strong>Smart Hospital</strong></p>
                <p class="subtitle">Patient services and care</p>
            </div>
            <div class="document-kind">
                <h1><?php echo $type === 'appointment' ? 'Appointment Token' : ($type === 'bed' ? 'Bed Reservation' : ($type === 'pharmacy' ? 'Pharmacy Purchase' : ($type === 'lab' ? 'Laboratory Report' : 'Hospital Bill'))); ?></h1>
                <p>Issued <?php echo date('M d, Y h:i A'); ?></p>
            </div>
        </header>

        <?php if ($type === 'appointment'): ?>
            <div class="reference">TOKEN #<?php echo (int)$receipt['token_number']; ?> · AP-<?php echo str_pad((string)$receipt['id'], 6, '0', STR_PAD_LEFT); ?></div>
            <dl class="details">
                <div class="detail"><dt>Patient</dt><dd><?php echo $escape($receipt['patient_first_name'] . ' ' . $receipt['patient_last_name']); ?></dd></div>
                <div class="detail"><dt>Doctor</dt><dd>Dr. <?php echo $escape($receipt['doctor_first_name'] . ' ' . $receipt['doctor_last_name']); ?></dd></div>
                <div class="detail"><dt>Specialty</dt><dd><?php echo $escape($receipt['specialist']); ?></dd></div>
                <div class="detail"><dt>Date and time</dt><dd><?php echo date('M d, Y', strtotime($receipt['appointment_date'])) . ' at ' . date('h:i A', strtotime($receipt['appointment_time'])); ?></dd></div>
                <div class="detail"><dt>Contact</dt><dd><?php echo $escape($receipt['patient_phone']); ?></dd></div>
                <div class="detail"><dt>Email</dt><dd><?php echo $escape($receipt['patient_email']); ?></dd></div>
                <div class="detail"><dt>Status</dt><dd><?php echo $escape(ucfirst($receipt['appointment_status'])); ?></dd></div>
                <div class="detail"><dt>Appointment tier</dt><dd><?php echo $escape(ucfirst($receipt['appointment_type'])); ?></dd></div>
                <?php if ($receipt['appointment_type'] === 'professional'): ?>
                    <div class="detail"><dt>Demo payment</dt><dd>Rs. <?php echo number_format((float)$receipt['appointment_fee'], 2); ?> · <?php echo $escape(ucfirst($receipt['payment_status'])); ?></dd></div>
                    <div class="detail"><dt>Payment method</dt><dd><?php echo $escape($receipt['payment_method'] ?: 'Not recorded'); ?></dd></div>
                    <?php if ($receipt['payment_date']): ?><div class="detail"><dt>Paid on</dt><dd><?php echo date('M d, Y h:i A', strtotime($receipt['payment_date'])); ?></dd></div><?php endif; ?>
                <?php endif; ?>
            </dl>
            <section class="reason"><h2>Reason for visit</h2><p><?php echo $escape($receipt['reason_for_visit']); ?></p></section>
        <?php elseif ($type === 'bed'): ?>
            <div class="reference">BED RESERVATION · BR-<?php echo str_pad((string)$receipt['id'], 6, '0', STR_PAD_LEFT); ?></div>
            <dl class="details">
                <div class="detail"><dt>Patient</dt><dd><?php echo $escape($receipt['first_name'] . ' ' . $receipt['last_name']); ?></dd></div>
                <div class="detail"><dt>Bed</dt><dd><?php echo $escape($receipt['bed_number']); ?></dd></div>
                <div class="detail"><dt>Ward</dt><dd><?php echo $escape($receipt['ward_type']); ?></dd></div>
                <div class="detail"><dt>Reserved on</dt><dd><?php echo date('M d, Y h:i A', strtotime($receipt['reserved_at'])); ?></dd></div>
                <div class="detail"><dt>Status</dt><dd><?php echo $escape(ucfirst($receipt['reservation_status'])); ?></dd></div>
                <div class="detail"><dt>Contact</dt><dd><?php echo $escape($receipt['phone']); ?></dd></div>
            </dl>
            <section class="reason"><h2>Reason for admission</h2><p><?php echo $escape($receipt['reason']); ?></p></section>
        <?php elseif ($type === 'pharmacy'): ?>
            <div class="reference">PHARMACY SLIP · PH-<?php echo str_pad((string)$receipt['id'], 6, '0', STR_PAD_LEFT); ?></div>
            <dl class="details">
                <div class="detail"><dt>Patient</dt><dd><?php echo $escape($receipt['first_name'] . ' ' . $receipt['last_name']); ?></dd></div>
                <div class="detail"><dt>Purchase date</dt><dd><?php echo date('M d, Y h:i A', strtotime($receipt['created_at'])); ?></dd></div>
                <div class="detail"><dt>Contact</dt><dd><?php echo $escape($receipt['phone']); ?></dd></div>
                <div class="detail"><dt>Order number</dt><dd>PH-<?php echo str_pad((string)$receipt['id'], 6, '0', STR_PAD_LEFT); ?></dd></div>
            </dl>
            <table>
                <thead><tr><th>Medicine</th><th>Dosage</th><th class="numeric">Qty</th><th class="numeric">Unit price</th><th class="numeric">Amount</th></tr></thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?php echo $escape($item['medicine_name']); ?></td>
                            <td><?php echo $escape($item['dosage']); ?></td>
                            <td class="numeric"><?php echo (int)$item['quantity']; ?></td>
                            <td class="numeric">Rs. <?php echo number_format((float)$item['unit_price'], 2); ?></td>
                            <td class="numeric">Rs. <?php echo number_format((float)$item['line_total'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="total">Total: Rs. <?php echo number_format((float)$receipt['total_amount'], 2); ?></p>
        <?php elseif ($type === 'lab'): ?>
            <div class="reference">VERIFIED LABORATORY REPORT · LAB-<?php echo str_pad((string)$receipt['id'], 6, '0', STR_PAD_LEFT); ?></div>
            <dl class="details">
                <div class="detail"><dt>Patient</dt><dd><?php echo $escape($receipt['first_name'] . ' ' . $receipt['last_name']); ?></dd></div>
                <div class="detail"><dt>Test</dt><dd><?php echo $escape($receipt['test_name']); ?></dd></div>
                <div class="detail"><dt>Category</dt><dd><?php echo $escape($receipt['test_type'] ?: 'Unspecified'); ?></dd></div>
                <div class="detail"><dt>Collection date</dt><dd><?php echo date('M d, Y', strtotime($receipt['test_date'])); ?></dd></div>
                <div class="detail"><dt>Status</dt><dd><?php echo $escape(ucfirst($receipt['status'])); ?></dd></div>
                <div class="detail"><dt>Report generated</dt><dd><?php echo date('M d, Y h:i A'); ?></dd></div>
            </dl>
            <section class="reason"><h2>Laboratory result</h2><p><?php echo $escape($receipt['result']); ?></p></section>
            <?php if ($receipt['notes']): ?><section class="reason"><h2>Clinical notes</h2><p><?php echo $escape($receipt['notes']); ?></p></section><?php endif; ?>
        <?php else: ?>
            <div class="reference">BILL · BL-<?php echo str_pad((string)$receipt['id'], 6, '0', STR_PAD_LEFT); ?></div>
            <dl class="details">
                <div class="detail"><dt>Patient</dt><dd><?php echo $escape($receipt['first_name'] . ' ' . $receipt['last_name']); ?></dd></div>
                <div class="detail"><dt>Service</dt><dd><?php echo $escape($receipt['service_type']); ?></dd></div>
                <div class="detail"><dt>Bill date</dt><dd><?php echo date('M d, Y', strtotime($receipt['bill_date'])); ?></dd></div>
                <div class="detail"><dt>Amount</dt><dd>Rs. <?php echo number_format((float)$receipt['amount'], 2); ?></dd></div>
                <div class="detail"><dt>Payment status</dt><dd><?php echo $escape(ucfirst($receipt['payment_status'])); ?></dd></div>
                <div class="detail"><dt>Payment method</dt><dd><?php echo $escape($receipt['payment_method'] ?: 'Not recorded'); ?></dd></div>
                <?php if ($receipt['payment_date']): ?><div class="detail"><dt>Paid on</dt><dd><?php echo date('M d, Y', strtotime($receipt['payment_date'])); ?></dd></div><?php endif; ?>
            </dl>
            <?php if ($receipt['service_description']): ?><section class="reason"><h2>Details</h2><p><?php echo $escape($receipt['service_description']); ?></p></section><?php endif; ?>
            <?php if ($items): ?>
                <table>
                    <thead><tr><th>Medicine</th><th>Dosage</th><th class="numeric">Qty</th><th class="numeric">Unit price</th><th class="numeric">Amount</th></tr></thead>
                    <tbody><?php foreach ($items as $item): ?><tr><td><?php echo $escape($item['medicine_name']); ?></td><td><?php echo $escape($item['dosage']); ?></td><td class="numeric"><?php echo (int)$item['quantity']; ?></td><td class="numeric">Rs. <?php echo number_format((float)$item['unit_price'], 2); ?></td><td class="numeric">Rs. <?php echo number_format((float)$item['line_total'], 2); ?></td></tr><?php endforeach; ?></tbody>
                </table>
            <?php endif; ?>
        <?php endif; ?>

        <footer class="footer">This slip is generated from your Smart Hospital account records. Keep it for your reference.</footer>
    </main>
</body>
</html>