<?php

require_once __DIR__ . '/email.php';

function appointmentReceiptPdf(array $details): string
{
    $lines = [
        'Smart Hospital Management System',
        'Appointment Confirmation',
        'Patient name: ' . $details['patient'],
        'Appointment ID: ' . $details['id'] . ' (' . $details['reference'] . ')',
        'Doctor name: ' . $details['doctor'],
        'Department: ' . $details['specialty'],
        'Appointment date: ' . $details['date'],
        'Appointment time: ' . $details['time'],
        'Booking status: ' . $details['status'],
        'Token number: ' . $details['token'],
        'Phone: ' . $details['phone'],
        'Email: ' . $details['email'],
        'Reason for visit: ' . $details['reason'],
        'Appointment fee: ' . $details['amount'],
        'Payment method: ' . $details['payment_method'],
    ];
    $pdf_lines = [];
    foreach ($lines as $line) {
        $line = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$line);
        $line = $line === false ? '' : $line;
        $line = preg_replace('/[^\x20-\x7E]/', ' ', $line);
        foreach (explode("\n", wordwrap(str_replace(["\r", "\n"], ' ', $line), 88, "\n", true)) as $wrapped_line) {
            $pdf_lines[] = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $wrapped_line);
        }
    }

    $lines_per_page = 50;
    $page_count = max(1, (int)ceil(count($pdf_lines) / $lines_per_page));
    $page_contents = [];
    for ($page = 0; $page < $page_count; $page++) {
        $content = "BT\n/F1 11 Tf\n50 790 Td\n14 TL\n";
        foreach (array_slice($pdf_lines, $page * $lines_per_page, $lines_per_page) as $line) {
            $content .= '(' . $line . ") Tj\nT*\n";
        }
        $content .= "ET\n";
        $page_contents[] = $content;
    }

    $kids = [];
    for ($page = 0; $page < $page_count; $page++) {
        $kids[] = (4 + $page * 2) . ' 0 R';
    }
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $page_count . ' >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    foreach ($page_contents as $page => $content) {
        $page_object = 4 + $page * 2;
        $content_object = $page_object + 1;
        $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . $content_object . ' 0 R >>';
        $objects[] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "endstream";
    }
    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xref_offset = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    foreach (array_slice($offsets, 1) as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref_offset . "\n%%EOF";

    return $pdf;
}

function saveAppointmentReceiptPdf(array $details, string $appointment_reference): ?string
{
    $pdf_path = tempnam(sys_get_temp_dir(), 'shms-appointment-');
    if ($pdf_path === false) {
        error_log('Appointment PDF could not be saved: failed to create a temporary file.');
        return null;
    }

    $verified = false;
    try {
        $pdf = appointmentReceiptPdf($details);
        $bytes_written = file_put_contents($pdf_path, $pdf, LOCK_EX);
        if ($bytes_written === false || $bytes_written !== strlen($pdf)) {
            error_log('Appointment PDF generation failed: incomplete write for ' . $appointment_reference . '.');
            return null;
        }
        if (!file_exists($pdf_path)) {
            error_log('Appointment PDF generation failed: file does not exist after writing (' . $appointment_reference . ').');
            return null;
        }
        if (!is_readable($pdf_path)) {
            error_log('Appointment PDF generation failed: file is not readable (' . $appointment_reference . ').');
            return null;
        }

        $file_size = filesize($pdf_path);
        $saved_pdf = file_get_contents($pdf_path);
        if ($file_size === false || $file_size === 0 || $saved_pdf === false
            || strlen($saved_pdf) !== $file_size
            || substr($saved_pdf, 0, 8) !== "%PDF-1.4"
            || strpos($saved_pdf, '%%EOF') === false) {
            error_log('Appointment PDF generation failed: saved file is empty, unreadable, or invalid (' . $appointment_reference . ').');
            return null;
        }

        $verified = true;
        return $pdf_path;
    } catch (Throwable $exception) {
        error_log('Appointment PDF generation failed for ' . $appointment_reference . ': ' . $exception->getMessage());
        return null;
    } finally {
        if (!$verified && file_exists($pdf_path) && !unlink($pdf_path)) {
            error_log('Invalid temporary appointment PDF could not be removed: ' . $pdf_path);
        }
    }
}

function claimAppointmentEmail(mysqli $conn, int $appointment_id, string $notification_type, string $recipient, bool $resend): string
{
    $conn->begin_transaction();
    try {
        $insert = $conn->prepare("INSERT IGNORE INTO appointment_email_log (appointment_id, notification_type, recipient, status, last_attempt_at) VALUES (?, ?, ?, 'sending', NOW())");
        $insert->bind_param('iss', $appointment_id, $notification_type, $recipient);
        $insert->execute();
        $is_new_attempt = $insert->affected_rows === 1;

        $lookup = $conn->prepare('SELECT status, TIMESTAMPDIFF(SECOND, last_attempt_at, NOW()) AS seconds_since_attempt, TIMESTAMPDIFF(SECOND, last_sent_at, NOW()) AS seconds_since_sent FROM appointment_email_log WHERE appointment_id = ? AND notification_type = ? FOR UPDATE');
        $lookup->bind_param('is', $appointment_id, $notification_type);
        $lookup->execute();
        $record = $lookup->get_result()->fetch_assoc();
        if (!$record) {
            throw new RuntimeException('Appointment email log record could not be loaded.');
        }

        if (!$is_new_attempt) {
            $seconds_since_attempt = max(0, (int)$record['seconds_since_attempt']);
            if ($record['status'] === 'sending' && $seconds_since_attempt < 600) {
                $conn->commit();
                return 'cooldown';
            }
            if ($record['status'] === 'sent' && !$resend) {
                $conn->commit();
                return 'duplicate';
            }
            if ($resend && $record['seconds_since_sent'] !== null && (int)$record['seconds_since_sent'] < 300) {
                $conn->commit();
                return 'cooldown';
            }
            if ($record['status'] === 'failed' && $seconds_since_attempt < 60) {
                $conn->commit();
                return 'cooldown';
            }
        }

        $update = $conn->prepare("UPDATE appointment_email_log SET recipient = ?, status = 'sending', last_attempt_at = NOW() WHERE appointment_id = ? AND notification_type = ?");
        $update->bind_param('sis', $recipient, $appointment_id, $notification_type);
        $update->execute();
        $conn->commit();
        return 'claimed';
    } catch (Throwable $exception) {
        $conn->rollback();
        logHospitalMailError('Could not reserve appointment email attempt: ' . $exception->getMessage());
        return 'failed';
    }
}

function finishAppointmentEmail(mysqli $conn, int $appointment_id, string $notification_type, string $status): void
{
    try {
        $statement = $conn->prepare("UPDATE appointment_email_log SET status = ?, last_sent_at = IF(? = 'sent', NOW(), last_sent_at) WHERE appointment_id = ? AND notification_type = ? AND status = 'sending'");
        $statement->bind_param('ssis', $status, $status, $appointment_id, $notification_type);
        $statement->execute();
        if ($statement->affected_rows !== 1) {
            logHospitalMailError('Could not record final appointment email status for appointment ' . $appointment_id . '.');
        }
    } catch (Throwable $exception) {
        logHospitalMailError('Could not update appointment email status: ' . $exception->getMessage());
    }
}

function sendAppointmentConfirmationEmail(
    mysqli $conn,
    array $appointment,
    string $notification_type = 'confirmation',
    bool $resend = false
): string
{
    if (!in_array($notification_type, ['booking', 'confirmation'], true)) {
        throw new InvalidArgumentException('Unsupported appointment email type.');
    }
    if (!filter_var($appointment['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
        return 'invalid_address';
    }

    $appointment_id = (int)$appointment['id'];
    if ($appointment_id <= 0) {
        return 'not_sent';
    }
    $claim_status = claimAppointmentEmail($conn, $appointment_id, $notification_type, (string)$appointment['email'], $resend);
    if ($claim_status !== 'claimed') {
        return $claim_status;
    }

    $appointment_reference = 'AP-' . str_pad((string)$appointment['id'], 6, '0', STR_PAD_LEFT);
    $appointment_date = date('M d, Y', strtotime($appointment['appointment_date']));
    $appointment_time = date('h:i A', strtotime($appointment['appointment_time']));
    $patient_name = trim($appointment['patient_first_name'] . ' ' . $appointment['patient_last_name']);
    $doctor_name = 'Dr. ' . trim($appointment['doctor_first_name'] . ' ' . $appointment['doctor_last_name']);
    $amount = isset($appointment['amount']) && $appointment['amount'] !== null
        ? 'Rs. ' . number_format((float)$appointment['amount'], 2)
        : 'Not recorded';
    $appointment_status = (string)($appointment['appointment_status'] ?? 'pending');
    $is_confirmed = in_array($appointment_status, ['active', 'confirmed', 'completed'], true);
    $booking_status = ucfirst($appointment_status);
    $token_number = $appointment['token_number'] === null ? 'Not issued yet' : '#' . (int)$appointment['token_number'];
    $payment_method = trim((string)($appointment['payment_method'] ?? '')) ?: 'Not paid yet';
    $details = [
        'id' => (int)$appointment['id'],
        'reference' => $appointment_reference,
        'token' => $token_number,
        'patient' => $patient_name,
        'phone' => $appointment['phone'],
        'email' => $appointment['email'],
        'doctor' => $doctor_name,
        'specialty' => $appointment['specialist'],
        'date' => $appointment_date,
        'time' => $appointment_time,
        'status' => $booking_status,
        'reason' => $appointment['reason_for_visit'],
        'amount' => $amount,
        'payment_method' => $payment_method,
    ];
    $pdf_path = null;
    $email_status = 'failed';
    try {
        $pdf_path = saveAppointmentReceiptPdf($details, $appointment_reference);
        if ($pdf_path === null) {
            $email_status = 'pdf_failed';
            return $email_status;
        }

        $notice_text = $is_confirmed
            ? 'Your appointment is confirmed. Payment recorded is demo-only; no real payment was collected.'
            : 'Your appointment request has been received and is pending payment confirmation.';
        $html_escape = static function ($value): string {
            return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        $html_details = [
        'Appointment ID' => $appointment_reference,
        'Patient' => $patient_name,
        'Doctor' => $doctor_name,
        'Department' => $appointment['specialist'],
        'Date' => $appointment_date,
        'Time' => $appointment_time,
        'Booking status' => $booking_status,
        'Token number' => $token_number,
        'Reason for visit' => $appointment['reason_for_visit'],
        'Appointment fee' => $amount,
        'Payment method' => $payment_method,
        ];
        $html_rows = '';
        foreach ($html_details as $label => $value) {
            $html_rows .= '<tr><th align="left" style="padding:8px;border-bottom:1px solid #d8e0e3;">' . $html_escape($label)
                . '</th><td style="padding:8px;border-bottom:1px solid #d8e0e3;">' . $html_escape($value) . '</td></tr>';
        }
        $html_body = '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#172b3a;">'
        . '<h2>' . ($is_confirmed ? 'Appointment confirmed' : 'Appointment request received') . '</h2>'
        . '<p>Hello ' . $html_escape($patient_name) . ',</p>'
        . '<p>' . $html_escape($notice_text) . '</p>'
        . '<table style="border-collapse:collapse;width:100%;max-width:640px;">' . $html_rows . '</table>'
        . '<p><strong>PDF receipt attached:</strong> ' . $html_escape($appointment_reference)
        . '.pdf</p><p>Smart Hospital Management System</p></body></html>';
        $plain_text_body = "Hello {$patient_name},\n\n"
        . "{$notice_text}\n"
        . "Appointment ID: {$appointment_reference}\n"
        . "Patient: {$patient_name}\n"
        . "Doctor: {$doctor_name}\n"
        . "Department: {$appointment['specialist']}\n"
        . "Date: {$appointment_date}\n"
        . "Time: {$appointment_time}\n"
        . "Booking status: {$booking_status}\n"
        . "Token: {$token_number}\n"
        . "Reason for visit: {$appointment['reason_for_visit']}\n"
        . "Appointment fee: Rs. {$amount}\n"
        . "Payment method: {$payment_method}\n\n"
        . "The appointment confirmation PDF is attached.\n";

        $email_status = sendHospitalEmail(
            (string)$appointment['email'],
            ($is_confirmed ? 'Appointment confirmed - ' : 'Appointment booking received - ') . $appointment_reference,
            $html_body,
            [[
                'path' => $pdf_path,
                'filename' => 'Appointment_' . $appointment_reference . '.pdf',
                'mime' => 'application/pdf',
            ]],
            $plain_text_body
        );
        return $email_status;
    } catch (Throwable $exception) {
        logHospitalMailError('Appointment email preparation failed for ' . $appointment_reference . ': ' . $exception->getMessage());
        return 'failed';
    } finally {
        if ($pdf_path !== null && file_exists($pdf_path) && !unlink($pdf_path)) {
            logHospitalMailError('Temporary appointment PDF could not be removed: ' . $pdf_path);
        }
        finishAppointmentEmail($conn, $appointment_id, $notification_type, $email_status);
    }
}
