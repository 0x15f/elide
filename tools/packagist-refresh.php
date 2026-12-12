<?php

declare(strict_types=1);

$user = getenv('PACKAGIST_USERNAME');
$token = getenv('PACKAGIST_TOKEN');
if (! $user || ! $token) {
    echo "Packagist webhook handles updates; optional refresh credentials not configured.\n";
    exit(0);
}
$url = 'https://packagist.org/api/update-package';
$context = stream_context_create(['http' => ['method' => 'POST', 'header' => [
    'Content-Type: application/json',
    'Authorization: Bearer '.$user.':'.$token,
], 'content' => json_encode(['repository' => 'https://github.com/0x15f/elide'], JSON_THROW_ON_ERROR), 'timeout' => 30, 'ignore_errors' => true]]);
// Do not emit credential-bearing URLs, transport diagnostics or response bodies.
$response = @file_get_contents($url, false, $context);
$status = (http_get_last_response_headers() ?: [])[0] ?? '';
if ($response === false || ! preg_match('/^HTTP\/\S+ 2[0-9][0-9]\b/', $status)) {
    fwrite(STDERR, "Packagist refresh failed; inspect the package webhook in Packagist.\n");
    exit(1);
}
echo "Packagist refresh accepted.\n";
