<?php

function normalizeSmsPhone(string $phone): ?string
{
    $digits = preg_replace('/\D+/', '', $phone);
    if (strlen($digits) === 10) {
        return '+91' . $digits;
    }
    if (strlen($digits) >= 11 && strlen($digits) <= 15 && substr(trim($phone), 0, 1) === '+') {
        return '+' . $digits;
    }

    return null;
}

function sendSmsNotification(string $phone, string $message): string
{
    if (!function_exists('curl_init')) {
        error_log('SMS delivery failed: the PHP cURL extension is not enabled.');
        return 'failed';
    }

    $accountSid = getenv('HMS_TWILIO_ACCOUNT_SID');
    $authToken = getenv('HMS_TWILIO_AUTH_TOKEN');
    $fromNumber = getenv('HMS_TWILIO_FROM_NUMBER');
    if (
        !is_string($accountSid) || $accountSid === ''
        || !is_string($authToken) || $authToken === ''
        || !is_string($fromNumber) || $fromNumber === ''
    ) {
        return 'not_configured';
    }

    $toNumber = normalizeSmsPhone($phone);
    if ($toNumber === null || !preg_match('/^\+[1-9]\d{7,14}$/', $fromNumber)) {
        return 'invalid_number';
    }

    $curl = curl_init('https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($accountSid) . '/Messages.json');
    if ($curl === false) {
        error_log('SMS delivery failed: could not initialize the HTTP client.');
        return 'failed';
    }

    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['From' => $fromNumber, 'To' => $toNumber, 'Body' => $message]),
        CURLOPT_USERPWD => $accountSid . ':' . $authToken,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
    ]);
    $response = curl_exec($curl);
    $httpStatus = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlError = $response === false ? curl_error($curl) : '';
    curl_close($curl);

    if ($response === false || $httpStatus < 200 || $httpStatus >= 300) {
        error_log('SMS delivery failed; provider HTTP status: ' . $httpStatus . ($curlError !== '' ? ', transport error: ' . $curlError : ''));
        return 'failed';
    }

    return 'sent';
}
