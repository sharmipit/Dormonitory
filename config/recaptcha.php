<?php
/**
 * Server-side reCAPTCHA v2 verification (shared by all login / signup handlers).
 * Returns true only when Google confirms the token. Never throws.
 */
function verify_recaptcha($token, string $secret): bool
{
    // $token comes straight from $_POST, so it can be missing or even an array
    if ($secret === '' || !is_string($token) || $token === '') {
        return false;
    }

    $url = 'https://www.google.com/recaptcha/api/siteverify';
    $payload = http_build_query([
        'secret'   => $secret,
        'response' => $token,
        'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
    ]);

    // 1st try: PHP streams (with a timeout so the page never hangs)
    $context = stream_context_create(['http' => [
        'method'  => 'POST',
        'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content' => $payload,
        'timeout' => 8,
    ]]);
    $raw = @file_get_contents($url, false, $context);

    // 2nd try: cURL, if streams failed
    if ($raw === false && function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 8,
        ]);
        $raw = curl_exec($ch);
        curl_close($ch);
    }

    if ($raw === false || $raw === null) {
        error_log('reCAPTCHA: could not reach Google to verify the token.');
        return false;
    }

    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['success'])) {
        error_log('reCAPTCHA: verification rejected ' . json_encode($data['error-codes'] ?? []));
        return false;
    }
    return true;
}
