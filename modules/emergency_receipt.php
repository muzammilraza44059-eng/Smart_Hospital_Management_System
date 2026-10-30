<?php
session_start();
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

requireLogin('../login.php');
$user_id = currentUserId();
$user_role = currentRole();
$case_id = (int)($_GET['id'] ?? 0);
$statement = $conn->prepare('SELECT * FROM emergency_cases WHERE id = ? LIMIT 1');
$statement->bind_param('i', $case_id);
$statement->execute();
$case = $statement->get_result()->fetch_assoc();
if (!$case || ($user_role === 'patient' && (int)$case['patient_id'] !== $user_id) || !in_array($user_role, ['patient', 'doctor', 'admin'], true)) {
    http_response_code(404);
    exit('Request receipt not found.');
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
    <title>Emergency Demo Request Receipt #<?php echo (int)$case['id']; ?></title>
    <style>
        :root { font-family: "Segoe UI", Arial, sans-serif; color: #202c32; background: #f1f4f5; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 28px 16px; }
        .actions { width: min(720px,100%); margin: 0 auto 14px; display: flex; justify-content: flex-end; gap: 8px; }
        .actions a, .actions button { display: inline-block; border: 0; border-radius: 4px; padding: 10px 14px; color: #fff; background: #13766f; text-decoration: none; cursor: pointer; }
        .actions a { background: #52616b; }
        main { width: min(720px,100%); margin: auto; padding: 36px; background: #fff; border-top: 5px solid #b42318; box-shadow: 0 6px 24px rgba(20,35,42,.12); }
        h1 { margin: 0 0 6px; font-size: 23px; }
        .ref { color: #52616b; }
        .warning { margin: 22px 0; padding: 15px; border-left: 4px solid #b42318; background: #fff1f2; color: #7f1d1d; font-weight: 600; }
        dl { display: grid; grid-template-columns: 1fr 1fr; gap: 18px 24px; margin: 24px 0; }
        dt { color: #61717a; font-size: 12px; text-transform: uppercase; margin-bottom: 4px; }
        dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }
        .details { border-top: 1px solid #dde4e6; padding-top: 18px; }
        .footer { border-top: 1px solid #dde4e6; padding-top: 16px; margin-top: 30px; color: #52616b; font-size: 13px; }
        @media(max-width:520px){ main{padding:24px 18px} dl{grid-template-columns:1fr} }
        @media print { :root { background:#fff } body { padding:0 } .actions { display:none } main { width:100%; box-shadow:none; padding:24px; border-top-width:3px } }
    </style>
</head>
<body>
<nav class="actions"><a href="emergency.php">Back</a><button type="button" onclick="window.print()">Print / Save PDF</button></nav>
<main>
    <h1>Emergency Demo Request</h1>
    <div class="ref">Reference ER-<?php echo str_pad((string)$case['id'], 6, '0', STR_PAD_LEFT); ?> · Saved <?php echo date('M d, Y h:i A', strtotime($case['created_at'])); ?></div>
    <div class="warning">THIS IS NOT AN EMERGENCY DISPATCH OR CONFIRMATION. No emergency service or hospital team was notified by this demo application. If this is an emergency, call your local emergency number now.</div>
    <dl>
        <div><dt>Patient</dt><dd><?php echo $escape($case['patient_name']); ?></dd></div>
        <div><dt>Contact phone</dt><dd><?php echo $escape($case['contact_phone']); ?></dd></div>
        <div><dt>Request type</dt><dd><?php echo $escape($case['emergency_type']); ?></dd></div>
        <div><dt>Urgency selected</dt><dd><?php echo $escape(ucfirst($case['triage_level'])); ?></dd></div>
        <div><dt>Demo record status</dt><dd><?php echo $escape(ucfirst(str_replace('_', ' ', $case['case_status']))); ?></dd></div>
    </dl>
    <section class="details"><h2>Reported symptoms and situation</h2><p><?php echo nl2br($escape($case['symptoms'])); ?></p></section>
    <footer class="footer">This printable document is a copy of information saved in the demo account. It does not verify clinical review, dispatch, arrival, or treatment.</footer>
</main>
</body>
</html>
