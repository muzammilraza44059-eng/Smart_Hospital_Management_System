<?php
session_start();
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

requireRole(['doctor'], '../login.php');
$user_id = currentUserId();
$message = '';
$error = '';
$selected_patient_id = (int)($_GET['patient_id'] ?? $_POST['patient_id'] ?? 0);

$doctor_statement = $conn->prepare('SELECT id FROM doctors WHERE user_id = ? LIMIT 1');
$doctor_statement->bind_param('i', $user_id);
$doctor_statement->execute();
$doctor = $doctor_statement->get_result()->fetch_assoc();
if (!$doctor) {
	http_response_code(403);
	exit('A doctor profile is required to access this workspace.');
}
$doctor_id = (int)$doctor['id'];

$patient_scope_sql = "(EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id = u.id AND a.doctor_id = ? AND a.appointment_status IN ('active', 'confirmed', 'completed')) OR EXISTS (SELECT 1 FROM telemedicine_consultations c WHERE c.patient_id = u.id AND c.doctor_id = ? AND c.consultation_status IN ('confirmed', 'completed')))";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['save_diagnosis']) || isset($_POST['save_prescription']))) {
	$patient_id = (int)($_POST['patient_id'] ?? 0);
	$appointment_id = (int)($_POST['appointment_id'] ?? 0);
	$patient_check = $conn->prepare("SELECT u.id FROM users u WHERE u.id = ? AND u.role = 'patient' AND (EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id = u.id AND a.doctor_id = ? AND a.appointment_status IN ('active', 'confirmed', 'completed')) OR EXISTS (SELECT 1 FROM telemedicine_consultations c WHERE c.patient_id = u.id AND c.doctor_id = ? AND c.consultation_status IN ('confirmed', 'completed')))");
	$patient_check->bind_param('iii', $patient_id, $doctor_id, $doctor_id);
	$patient_check->execute();
	$patient_is_assigned = (bool)$patient_check->get_result()->fetch_assoc();
	$valid_appointment_id = null;

	if ($appointment_id > 0) {
		$appointment_check = $conn->prepare("SELECT id FROM appointments WHERE id = ? AND patient_id = ? AND doctor_id = ? AND appointment_status IN ('active', 'confirmed', 'completed') LIMIT 1");
		$appointment_check->bind_param('iii', $appointment_id, $patient_id, $doctor_id);
		$appointment_check->execute();
		$valid_appointment_id = $appointment_check->get_result()->fetch_assoc()['id'] ?? null;
	}

	if (!$patient_is_assigned || ($appointment_id > 0 && !$valid_appointment_id)) {
		$error = 'You can only create records for your own assigned patients and appointments.';
	} elseif (isset($_POST['save_diagnosis'])) {
		$title = trim($_POST['diagnosis_title'] ?? '');
		$note_text = trim($_POST['diagnosis_text'] ?? '');
		if ($title === '' || strlen($title) > 180 || $note_text === '') {
			$error = 'Enter a diagnosis title and clinical note.';
		} else {
			$note_type = 'diagnosis';
			$diagnosis_insert = $conn->prepare('INSERT INTO clinical_notes (patient_id, doctor_id, appointment_id, note_type, title, note_text) VALUES (?, ?, ?, ?, ?, ?)');
			$diagnosis_insert->bind_param('iiisss', $patient_id, $doctor_id, $valid_appointment_id, $note_type, $title, $note_text);
			if ($diagnosis_insert->execute()) {
				$message = 'Diagnosis saved to this patient record.';
				$selected_patient_id = $patient_id;
			} else {
				$error = 'Diagnosis could not be saved.';
			}
		}
	} else {
		$medicine_id = (int)($_POST['medicine_id'] ?? 0);
		$dosage = trim($_POST['dosage'] ?? '');
		$frequency = trim($_POST['frequency'] ?? '');
		$duration = trim($_POST['duration'] ?? '');
		$prescription_notes = trim($_POST['prescription_notes'] ?? '');
		$medicine_check = $conn->prepare('SELECT id FROM medicines WHERE id = ? LIMIT 1');
		$medicine_check->bind_param('i', $medicine_id);
		$medicine_check->execute();
		if (!$medicine_check->get_result()->fetch_assoc() || $dosage === '' || $frequency === '' || $duration === '') {
			$error = 'Choose a medicine and provide dosage, frequency, and duration.';
		} else {
			$prescription_date = date('Y-m-d');
			$prescription_insert = $conn->prepare('INSERT INTO prescriptions (patient_id, doctor_id, medicine_id, dosage, frequency, duration, date_prescribed, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
			$prescription_insert->bind_param('iiisssss', $patient_id, $doctor_id, $medicine_id, $dosage, $frequency, $duration, $prescription_date, $prescription_notes);
			if ($prescription_insert->execute()) {
				$message = 'Prescription saved to this patient record.';
				$selected_patient_id = $patient_id;
			} else {
				$error = 'Prescription could not be saved.';
			}
		}
	}
}

$patients = [];
$patient_list = $conn->prepare("SELECT u.id, u.first_name, u.last_name, u.phone, u.email FROM users u WHERE u.role = 'patient' AND $patient_scope_sql ORDER BY u.first_name, u.last_name");
$patient_list->bind_param('ii', $doctor_id, $doctor_id);
$patient_list->execute();
$patient_result = $patient_list->get_result();
while ($row = $patient_result->fetch_assoc()) {
	$patients[] = $row;
}

$selected_patient = null;
foreach ($patients as $patient_row) {
	if ((int)$patient_row['id'] === $selected_patient_id) {
		$selected_patient = $patient_row;
		break;
	}
}
if (!$selected_patient && $patients) {
	$selected_patient = $patients[0];
	$selected_patient_id = (int)$selected_patient['id'];
}

$appointments = [];
$clinical_notes = [];
$prescriptions = [];
$lab_tests = [];
$telemedicine_requests = [];
$medicines = [];
if ($selected_patient) {
	$appointment_list = $conn->prepare("SELECT id, appointment_date, appointment_time, appointment_status, reason_for_visit, token_number FROM appointments WHERE patient_id = ? AND doctor_id = ? AND appointment_status IN ('active', 'confirmed', 'completed') ORDER BY appointment_date DESC, appointment_time DESC");
	$appointment_list->bind_param('ii', $selected_patient_id, $doctor_id);
	$appointment_list->execute();
	$appointment_result = $appointment_list->get_result();
	while ($row = $appointment_result->fetch_assoc()) $appointments[] = $row;

	$note_list = $conn->prepare('SELECT id, appointment_id, note_type, title, note_text, created_at FROM clinical_notes WHERE patient_id = ? AND doctor_id = ? ORDER BY created_at DESC, id DESC');
	$note_list->bind_param('ii', $selected_patient_id, $doctor_id);
	$note_list->execute();
	$note_result = $note_list->get_result();
	while ($row = $note_result->fetch_assoc()) $clinical_notes[] = $row;

	$prescription_list = $conn->prepare('SELECT p.*, m.medicine_name FROM prescriptions p JOIN medicines m ON m.id = p.medicine_id WHERE p.patient_id = ? AND p.doctor_id = ? ORDER BY p.date_prescribed DESC, p.id DESC');
	$prescription_list->bind_param('ii', $selected_patient_id, $doctor_id);
	$prescription_list->execute();
	$prescription_result = $prescription_list->get_result();
	while ($row = $prescription_result->fetch_assoc()) $prescriptions[] = $row;

	$lab_list = $conn->prepare("SELECT l.* FROM lab_tests l WHERE l.patient_id = ? AND (EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id = l.patient_id AND a.doctor_id = ? AND a.appointment_status IN ('active', 'confirmed', 'completed')) OR EXISTS (SELECT 1 FROM telemedicine_consultations c WHERE c.patient_id = l.patient_id AND c.doctor_id = ? AND c.consultation_status IN ('confirmed', 'completed'))) ORDER BY l.test_date DESC, l.id DESC");
	$lab_list->bind_param('iii', $selected_patient_id, $doctor_id, $doctor_id);
	$lab_list->execute();
	$lab_result = $lab_list->get_result();
	while ($row = $lab_result->fetch_assoc()) $lab_tests[] = $row;

	$telemedicine_list = $conn->prepare('SELECT id, scheduled_at, consultation_type, consultation_status, reason FROM telemedicine_consultations WHERE patient_id = ? AND doctor_id = ? ORDER BY scheduled_at DESC');
	$telemedicine_list->bind_param('ii', $selected_patient_id, $doctor_id);
	$telemedicine_list->execute();
	$telemedicine_result = $telemedicine_list->get_result();
	while ($row = $telemedicine_result->fetch_assoc()) $telemedicine_requests[] = $row;
}

$medicine_result = $conn->query('SELECT id, medicine_name, dosage FROM medicines ORDER BY medicine_name');
while ($row = $medicine_result->fetch_assoc()) $medicines[] = $row;
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Doctor Workspace - Smart Hospital</title>
	<link rel="stylesheet" href="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/css/style.css">
	<style>
		.workspace { max-width: 1180px; margin: 0 auto; padding: 34px 24px 60px; }
		.workspace-heading { display:flex; justify-content:space-between; align-items:end; gap:20px; margin-bottom:24px; }
		.workspace-heading h1 { margin:0 0 4px; color:#17324d; font-size:30px; }
		.workspace-heading p { margin:0; color:#64748b; }
		.workspace-grid { display:grid; grid-template-columns:270px minmax(0,1fr); gap:28px; align-items:start; }
		.patient-list { border-right:1px solid #dfe6e9; padding-right:18px; }
		.patient-list h2, .record-section h2 { margin:0 0 12px; color:#17324d; font-size:18px; }
		.patient-link { display:block; padding:11px 10px; border-bottom:1px solid #e4eaed; color:#304555; text-decoration:none; }
		.patient-link[aria-current="true"] { background:#eaf4f2; color:#155b58; font-weight:700; }
		.patient-link small { display:block; color:#71808d; font-size:12px; font-weight:400; }
		.record-header { padding-bottom:14px; margin-bottom:18px; border-bottom:1px solid #dfe6e9; }
		.record-header h2 { margin:0 0 4px; font-size:21px; }
		.record-header p { margin:0; color:#64748b; }
		.notice { padding:11px 14px; margin-bottom:16px; border-left:3px solid #bd7a0c; background:#fff8e9; color:#68470f; font-size:13px; }
		.message { padding:12px 14px; margin-bottom:16px; border-radius:4px; }
		.message.success { background:#e8f4ee; color:#245b3d; }
		.message.error { background:#fcebea; color:#8a3029; }
		.record-section { padding:20px 0; border-bottom:1px solid #dfe6e9; }
		.record-form { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; align-items:end; margin:12px 0 18px; }
		.record-form label { display:block; margin-bottom:5px; color:#304555; font-size:13px; font-weight:600; }
		.record-form input, .record-form select, .record-form textarea { width:100%; min-height:40px; padding:8px 10px; border:1px solid #cbd5e1; border-radius:4px; font:inherit; font-size:13px; }
		.record-form textarea { min-height:76px; resize:vertical; }
		.record-form .wide { grid-column:1/-1; }
		.record-form button { min-height:38px; padding:8px 13px; border:0; border-radius:4px; background:#176b68; color:white; font-weight:600; cursor:pointer; }
		.record-row { padding:11px 0; border-top:1px solid #edf0f2; }
		.record-row strong { color:#263e50; }
		.record-row p { margin:4px 0 0; color:#526575; white-space:pre-wrap; }
		.record-meta { color:#71808d; font-size:12px; }
		.data-table { width:100%; border-collapse:collapse; font-size:13px; }
		.data-table th, .data-table td { padding:9px 7px; border-bottom:1px solid #e5eaed; text-align:left; vertical-align:top; }
		.data-table th { color:#526575; font-size:11px; text-transform:uppercase; }
		.status { display:inline-block; padding:3px 7px; border-radius:3px; background:#eef2f4; color:#526575; font-size:11px; font-weight:700; }
		@media(max-width:760px){.workspace{padding:24px 16px}.workspace-grid{grid-template-columns:1fr}.patient-list{border-right:0;border-bottom:1px solid #dfe6e9;padding:0 0 16px}.patient-list-links{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:4px}.workspace-heading{align-items:flex-start;flex-direction:column}}
		@media(max-width:480px){.record-form{grid-template-columns:1fr}.record-form .wide{grid-column:auto}.workspace-heading h1{font-size:25px}}
	</style>
</head>
<body>
<header class="navbar"><div class="logo"><span class="logo-icon">+</span><span>Smart Hospital Management System</span></div><div class="nav-buttons"><a href="../portal.php" class="btn btn-outline">Back to Portal</a><a href="../logout.php" class="btn btn-primary">Logout</a></div></header>
<main class="workspace">
	<div class="workspace-heading"><div><h1>Doctor Workspace</h1><p>Patient records, laboratory reports, diagnoses and prescriptions</p></div></div>
	<div class="notice">Only patients linked to your confirmed or completed appointments and telemedicine consultations appear here. Entered records become part of the patient chart.</div>
	<?php if ($message): ?><div class="message success"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
	<?php if ($error): ?><div class="message error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
	<div class="workspace-grid">
		<aside class="patient-list"><h2>My patients · <?php echo count($patients); ?></h2>
			<?php if ($patients): ?><div class="patient-list-links"><?php foreach ($patients as $patient_row): ?><a class="patient-link" aria-current="<?php echo $selected_patient && (int)$selected_patient['id'] === (int)$patient_row['id'] ? 'true' : 'false'; ?>" href="doctor_workspace.php?patient_id=<?php echo (int)$patient_row['id']; ?>"><?php echo htmlspecialchars($patient_row['first_name'] . ' ' . $patient_row['last_name'], ENT_QUOTES, 'UTF-8'); ?><small><?php echo htmlspecialchars($patient_row['email'], ENT_QUOTES, 'UTF-8'); ?></small></a><?php endforeach; ?></div><?php else: ?><p>No assigned patients yet.</p><?php endif; ?>
		</aside>
		<section>
			<?php if (!$selected_patient): ?><p class="record-row">A patient record will appear here after you confirm an appointment or telemedicine request.</p><?php else: ?>
				<div class="record-header"><h2><?php echo htmlspecialchars($selected_patient['first_name'] . ' ' . $selected_patient['last_name'], ENT_QUOTES, 'UTF-8'); ?></h2><p><?php echo htmlspecialchars($selected_patient['email'] . ' · ' . $selected_patient['phone'], ENT_QUOTES, 'UTF-8'); ?></p></div>
				<section class="record-section"><h2>Appointments and consultations</h2>
					<?php if ($appointments): ?><div style="overflow-x:auto"><table class="data-table"><thead><tr><th>Date</th><th>Status</th><th>Token</th><th>Reason</th></tr></thead><tbody><?php foreach ($appointments as $appointment): ?><tr><td><?php echo date('M d, Y', strtotime($appointment['appointment_date'])) . ' ' . date('g:i A', strtotime($appointment['appointment_time'])); ?></td><td><?php echo htmlspecialchars(ucfirst($appointment['appointment_status']), ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo $appointment['token_number'] !== null ? (int)$appointment['token_number'] : '—'; ?></td><td><?php echo htmlspecialchars($appointment['reason_for_visit'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
					<?php foreach ($telemedicine_requests as $consultation): ?><div class="record-row"><strong><?php echo $consultation['consultation_type'] === 'video' ? 'Video consultation' : 'Chat consultation'; ?></strong> <span class="status"><?php echo htmlspecialchars($consultation['consultation_status'], ENT_QUOTES, 'UTF-8'); ?></span><div class="record-meta"><?php echo date('M d, Y g:i A', strtotime($consultation['scheduled_at'])); ?></div><p><?php echo htmlspecialchars($consultation['reason'], ENT_QUOTES, 'UTF-8'); ?></p></div><?php endforeach; ?>
				</section>
				<section class="record-section"><h2>Diagnoses and clinical notes</h2>
					<form class="record-form" method="POST"><input type="hidden" name="patient_id" value="<?php echo $selected_patient_id; ?>"><div><label for="appointment_id">Link appointment (optional)</label><select name="appointment_id" id="appointment_id"><option value="0">General patient note</option><?php foreach ($appointments as $appointment): ?><option value="<?php echo (int)$appointment['id']; ?>"><?php echo date('M d, Y', strtotime($appointment['appointment_date'])) . ' · ' . ucfirst($appointment['appointment_status']); ?></option><?php endforeach; ?></select></div><div><label for="diagnosis_title">Diagnosis title</label><input id="diagnosis_title" name="diagnosis_title" maxlength="180" required></div><div class="wide"><label for="diagnosis_text">Clinical note</label><textarea id="diagnosis_text" name="diagnosis_text" required></textarea></div><button type="submit" name="save_diagnosis">Save diagnosis</button></form>
					<?php if ($clinical_notes): foreach ($clinical_notes as $note): ?><div class="record-row"><strong><?php echo htmlspecialchars($note['title'], ENT_QUOTES, 'UTF-8'); ?></strong> <span class="status"><?php echo htmlspecialchars(str_replace('_', ' ', $note['note_type']), ENT_QUOTES, 'UTF-8'); ?></span><div class="record-meta"><?php echo date('M d, Y g:i A', strtotime($note['created_at'])); ?></div><p><?php echo htmlspecialchars($note['note_text'], ENT_QUOTES, 'UTF-8'); ?></p></div><?php endforeach; else: ?><p>No diagnoses or notes recorded by you for this patient.</p><?php endif; ?>
				</section>
				<section class="record-section"><h2>Laboratory reports</h2>
					<?php if ($lab_tests): ?><div style="overflow-x:auto"><table class="data-table"><thead><tr><th>Test</th><th>Date</th><th>Status</th><th>Result</th><th>Notes</th></tr></thead><tbody><?php foreach ($lab_tests as $test): ?><tr><td><?php echo htmlspecialchars($test['test_name'], ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo date('M d, Y', strtotime($test['test_date'])); ?></td><td><?php echo htmlspecialchars(ucfirst($test['status']), ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo htmlspecialchars($test['result'] ?: 'Awaiting report', ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo htmlspecialchars($test['notes'] ?: '', ENT_QUOTES, 'UTF-8'); ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p>No lab tests are linked to this patient yet.</p><?php endif; ?>
					<p><a href="laboratory.php">Request or report a lab test</a></p>
				</section>
				<section class="record-section"><h2>Prescriptions</h2>
					<form class="record-form" method="POST"><input type="hidden" name="patient_id" value="<?php echo $selected_patient_id; ?>"><div><label for="medicine_id">Medicine</label><select id="medicine_id" name="medicine_id" required><option value="">Select medicine</option><?php foreach ($medicines as $medicine): ?><option value="<?php echo (int)$medicine['id']; ?>"><?php echo htmlspecialchars($medicine['medicine_name'] . ($medicine['dosage'] ? ' · ' . $medicine['dosage'] : ''), ENT_QUOTES, 'UTF-8'); ?></option><?php endforeach; ?></select></div><div><label for="prescription_dosage">Dose</label><input id="prescription_dosage" name="dosage" maxlength="50" required></div><div><label for="frequency">Frequency</label><input id="frequency" name="frequency" maxlength="100" placeholder="e.g. twice daily" required></div><div><label for="duration">Duration</label><input id="duration" name="duration" maxlength="50" placeholder="e.g. 7 days" required></div><div class="wide"><label for="prescription_notes">Instructions</label><textarea id="prescription_notes" name="prescription_notes"></textarea></div><button type="submit" name="save_prescription">Save prescription</button></form>
					<?php if ($prescriptions): ?><div style="overflow-x:auto"><table class="data-table"><thead><tr><th>Medicine</th><th>Dosage</th><th>Frequency</th><th>Duration</th><th>Date</th></tr></thead><tbody><?php foreach ($prescriptions as $prescription): ?><tr><td><?php echo htmlspecialchars($prescription['medicine_name'], ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo htmlspecialchars($prescription['dosage'] ?: '', ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo htmlspecialchars($prescription['frequency'] ?: '', ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo htmlspecialchars($prescription['duration'] ?: '', ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo date('M d, Y', strtotime($prescription['date_prescribed'])); ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p>No prescriptions written by you for this patient.</p><?php endif; ?>
				</section>
			<?php endif; ?>
		</section>
	</div>
</main>
</body>
</html>
