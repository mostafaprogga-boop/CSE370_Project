<?php
function send_recovery_sms(string $phone, string $code): bool
{
    $sid = getenv('TWILIO_ACCOUNT_SID');
    $token = getenv('TWILIO_AUTH_TOKEN');
    $from = getenv('TWILIO_FROM_NUMBER');
    if (!$sid || !$token || !$from || !preg_match('/^AC[a-f0-9]{32}$/i', $sid)) {
        return false;
    }
    $curl = curl_init('https://api.twilio.com/2010-04-01/Accounts/' . $sid . '/Messages.json');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['To' => $phone, 'From' => $from, 'Body' => 'Your FundPeer recovery code is ' . $code . '. It expires in 10 minutes.']),
        CURLOPT_USERPWD => $sid . ':' . $token,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);
    $response = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    return $response !== false && $status >= 200 && $status < 300;
}
