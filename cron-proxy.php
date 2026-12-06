<?php

// Volitelná samostatná proxy pro hosting, který používá HTTP plánovač.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

if (PHP_SAPI !== 'cli') {
    $proxyToken = getenv('CRON_PROXY_TOKEN');
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

    if (! $proxyToken || ! hash_equals('Bearer '.$proxyToken, $authorization)) {
        http_response_code(401);
        exit("Unauthorized.\n");
    }
}

$scheduleToken = getenv('SCHEDULE_TOKEN');
if (! $scheduleToken) {
    http_response_code(503);
    echo "Scheduler token is not configured.\n";
    exit(1);
}

$url = 'https://kbelstisokoli.cz/system/schedule/'.rawurlencode($scheduleToken);
$curl = curl_init($url);
curl_setopt_array($curl, [
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 90,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_USERAGENT => 'KS-Cron-Proxy/5.0',
    CURLOPT_WRITEFUNCTION => static fn ($handle, string $chunk): int => strlen($chunk),
]);

$result = curl_exec($curl);
$status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
$successful = $result === true && $status >= 200 && $status < 300;

http_response_code($successful ? 200 : 502);
printf("Scheduler HTTP status: %d\n", $status);
exit($successful ? 0 : 1);
