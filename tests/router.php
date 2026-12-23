<?php

// Router for `php -S`: answers each request with the next scripted step and records what it saw.
// The state lives in files because the built-in server keeps no globals between requests.

declare(strict_types=1);

$dir = getenv('RECEIPTEDIT_MOCK_DIR');
$scriptFile = $dir . '/script.json';
$seenFile = $dir . '/seen.json';

$script = is_file($scriptFile) ? json_decode((string) file_get_contents($scriptFile), true) : [];
$seen = is_file($seenFile) ? json_decode((string) file_get_contents($seenFile), true) : [];

$headers = [];
foreach (getallheaders() as $name => $value) {
    $headers[strtolower($name)] = $value;
}
$seen[] = [
    'method' => $_SERVER['REQUEST_METHOD'],
    'path' => $_SERVER['REQUEST_URI'],
    'headers' => $headers,
    'body' => base64_encode((string) file_get_contents('php://input')),
];
file_put_contents($seenFile, json_encode($seen));

$step = array_shift($script) ?? ['status' => 500, 'json' => ['error' => ['code' => 'NO_SCRIPT', 'message' => 'none']]];
file_put_contents($scriptFile, json_encode($script));

http_response_code($step['status']);
header_remove('X-Powered-By');
$stepHeaders = $step['headers'] ?? [];
if (array_key_exists('json', $step)) {
    $stepHeaders['Content-Type'] = 'application/json';
    $raw = json_encode($step['json']);
} else {
    $raw = base64_decode($step['raw'] ?? '');
}
foreach ($stepHeaders as $name => $value) {
    header($name . ': ' . $value);
}
echo $raw;
return true;
