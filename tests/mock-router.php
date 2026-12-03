<?php
// Router for `php -S`: logs each request and replies from a queue.
// MOCK_DIR holds queue.json (list of [status, headers, body]) and log.jsonl.
$dir = getenv('MOCK_DIR');
$headers = [];
foreach ($_SERVER as $k => $v) {
    if (str_starts_with($k, 'HTTP_')) {
        $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
    }
}
if (isset($_SERVER['CONTENT_TYPE'])) {
    $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
}
file_put_contents($dir . '/log.jsonl', json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'uri' => $_SERVER['REQUEST_URI'],
    'headers' => $headers,
    'body' => base64_encode(file_get_contents('php://input')),
]) . "\n", FILE_APPEND);

$queue = json_decode(file_get_contents($dir . '/queue.json'), true) ?: [];
$next = array_shift($queue);
file_put_contents($dir . '/queue.json', json_encode($queue));
if ($next === null) {
    http_response_code(599);
    echo 'nothing queued';
    return true;
}
[$status, $respHeaders, $body] = $next;
http_response_code($status);
foreach ($respHeaders as $k => $v) {
    header("$k: $v");
}
echo $body;
return true;
