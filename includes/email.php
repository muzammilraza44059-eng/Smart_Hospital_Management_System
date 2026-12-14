<?php

use PHPMailer\PHPMailer\PHPMailer;

date_default_timezone_set('Asia/Kolkata');

function logHospitalMailError(string $message): void
{
    $log_path = 'C:\\xampp\\apache\\logs\\shms-mail.log';
    $entry = date(DATE_ATOM) . ' ' . preg_replace('/[\r\n]+/', ' ', $message) . PHP_EOL;

    if (@file_put_contents($log_path, $entry, FILE_APPEND | LOCK_EX) === false) {
        error_log(rtrim($entry));
    }
}

function sendHospitalEmail(
    string $recipient,
    string $subject,
    string $html_body,
    array $attachments = [],
    string $plain_text_body = ''
): string {
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        return 'invalid_address';
    }
    if (preg_match('/[\r\n]/', $subject) === 1) {
        throw new InvalidArgumentException('Email subject cannot contain line breaks.');
    }

    $autoload_path = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload_path)) {
        logHospitalMailError('PHPMailer autoloader is missing at ' . $autoload_path . '. Run Composer install.');
        return 'mailer_unavailable';
    }
    require_once $autoload_path;

    $configuration_path = trim((string)getenv('HMS_SMTP_CONFIG'));
    if ($configuration_path === '') {
        $configuration_path = 'C:\\xampp\\sendmail\\sendmail.ini';
    }
    $configuration = is_file($configuration_path)
        ? @parse_ini_file($configuration_path, false, INI_SCANNER_RAW)
        : false;
    $smtp_host = trim((string)(getenv('HMS_SMTP_HOST') ?: (is_array($configuration) ? ($configuration['smtp_server'] ?? '') : '')));
    $smtp_port = (int)(getenv('HMS_SMTP_PORT') ?: (is_array($configuration) ? ($configuration['smtp_port'] ?? 0) : 0));
    $smtp_username = trim((string)(getenv('HMS_SMTP_USERNAME') ?: (is_array($configuration) ? ($configuration['auth_username'] ?? '') : '')));
    $smtp_password = trim((string)(getenv('HMS_SMTP_PASSWORD') ?: (is_array($configuration) ? ($configuration['auth_password'] ?? '') : '')));
    $smtp_from = trim((string)(getenv('HMS_SMTP_FROM') ?: $smtp_username));
    $smtp_from_name = trim((string)(getenv('HMS_SMTP_FROM_NAME') ?: 'Smart Hospital'));
    if (strtolower($smtp_host) === 'smtp.gmail.com') {
        $smtp_password = preg_replace('/\s+/', '', $smtp_password);
    }
    $smtp_encryption = strtolower(trim((string)getenv('HMS_SMTP_ENCRYPTION')));
    if ($smtp_encryption === '') {
        $smtp_encryption = $smtp_port === 465 ? 'ssl' : ($smtp_port === 587 ? 'tls' : 'none');
    }

    if ($smtp_host === ''
        || $smtp_port < 1
        || $smtp_port > 65535
        || $smtp_username === ''
        || $smtp_password === ''
        || !filter_var($smtp_from, FILTER_VALIDATE_EMAIL)
        || !in_array($smtp_encryption, ['tls', 'ssl', 'none'], true)) {
        logHospitalMailError('SMTP configuration is missing or invalid. Configure HMS_SMTP_HOST, HMS_SMTP_PORT, HMS_SMTP_USERNAME, HMS_SMTP_PASSWORD, and optionally HMS_SMTP_FROM, or set them in ' . $configuration_path . '.');
        return 'not_configured';
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $smtp_host;
        $mail->SMTPAuth = true;
        $mail->Username = $smtp_username;
        $mail->Password = $smtp_password;
        if ($smtp_encryption === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } elseif ($smtp_encryption === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        }
        $mail->Port = $smtp_port;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom($smtp_from, $smtp_from_name);
        $mail->addAddress($recipient);
        $sender_domain = substr(strrchr($smtp_username, '@') ?: '', 1);
        if ($sender_domain !== '') {
            $mail->MessageID = '<' . bin2hex(random_bytes(16)) . '@' . $sender_domain . '>';
        }
        $mail->Subject = $subject;
        $mail->isHTML(true);
        $hospital_address = trim((string)getenv('HMS_HOSPITAL_ADDRESS'));
        $hospital_contact = trim((string)getenv('HMS_HOSPITAL_CONTACT_EMAIL'));
        if ($hospital_contact === '' || !filter_var($hospital_contact, FILTER_VALIDATE_EMAIL)) {
            $hospital_contact = 'supporthms@gmail.com';
        }
        $address_text = $hospital_address !== '' ? $hospital_address : 'Contact the hospital for its current mailing address.';
        $footer_html = '<hr><footer style="color:#62717a;font-size:12px;">'
            . '<strong>Smart Hospital</strong><br>'
            . 'Address: ' . htmlspecialchars($address_text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '<br>'
            . 'Contact: <a href="mailto:' . htmlspecialchars($hospital_contact, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
            . htmlspecialchars($hospital_contact, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</a></footer>';
        if (stripos($html_body, '</body>') !== false) {
            $html_body = preg_replace('/<\/body>/i', $footer_html . '</body>', $html_body, 1);
        } else {
            $html_body .= $footer_html;
        }

        $plain_footer = "\n\nSmart Hospital\nAddress: {$address_text}\nContact: {$hospital_contact}";
        $mail->Body = $html_body;
        $mail->AltBody = $plain_text_body !== ''
            ? rtrim($plain_text_body) . $plain_footer
            : trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</tr>'], "\n", $html_body))) . $plain_footer;

        foreach ($attachments as $attachment) {
            $path = (string)($attachment['path'] ?? '');
            $filename = (string)($attachment['filename'] ?? '');
            $mime_type = (string)($attachment['mime'] ?? 'application/octet-stream');

            if ($path === '' || !file_exists($path)) {
                logHospitalMailError('Email attachment file does not exist: ' . ($path !== '' ? $path : '(empty path)'));
                return 'attachment_failed';
            }
            if (!is_file($path) || !is_readable($path)) {
                logHospitalMailError('Email attachment is not a readable file: ' . $path);
                return 'attachment_failed';
            }
            $file_size = filesize($path);
            if ($file_size === false || $file_size === 0) {
                logHospitalMailError('Email attachment is empty or filesize failed: ' . $path);
                return 'attachment_failed';
            }
            if ($filename === '') {
                $filename = basename($path);
            }
            if (preg_match('/[\r\n"]/', $filename) === 1) {
                logHospitalMailError('Email attachment filename contains invalid characters: ' . basename($path));
                return 'attachment_failed';
            }

            try {
                if (!$mail->addAttachment($path, $filename, PHPMailer::ENCODING_BASE64, $mime_type)) {
                    logHospitalMailError('PHPMailer rejected attachment ' . basename($path) . ': ' . $mail->ErrorInfo);
                    return 'attachment_failed';
                }
            } catch (Throwable $exception) {
                logHospitalMailError('PHPMailer attachment error for ' . basename($path) . ': ' . $mail->ErrorInfo . ' ' . $exception->getMessage());
                return 'attachment_failed';
            }
        }

        if (!$mail->send()) {
            logHospitalMailError('PHPMailer send failed: ' . $mail->ErrorInfo);
            return 'failed';
        }

        return 'sent';
    } catch (Throwable $exception) {
        logHospitalMailError('PHPMailer send failed: ' . $mail->ErrorInfo . ' ' . $exception->getMessage());
        return 'failed';
    }
}
