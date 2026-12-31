<?php

/**
 * Behaves as eAPI does, for HttpTransportTest
 */

declare(strict_types=1);

if (($_SERVER['PHP_AUTH_USER'] ?? '') !== 'nms' || ($_SERVER['PHP_AUTH_PW'] ?? '') !== 'pass:word') {
    http_response_code(401);
    exit;
}
if ($_SERVER['REQUEST_URI'] !== '/command-api') {
    http_response_code(404);
    exit;
}

$request = json_decode((string) file_get_contents('php://input'), true);
$command = $request['params']['cmds'][0];
$failed = fn (string $error) => ['error' => ['code' => 1002, 'message' => "CLI command 1 of 1 '$command' failed: invalid command", 'data' => [['errors' => [$error]]]]];

if ($command === 'show slow') {
    sleep(2);
}
echo $command === 'show nonsense' ? '<html>' : json_encode(['jsonrpc' => '2.0', 'id' => $request['id']] + match ($command) {
    'show wrong' => $failed('Invalid input (at token 1: \'wrong\')'),
    'show secret' => $failed('Invalid input (privileged mode required)'),
    default => ['result' => [['method' => $_SERVER['REQUEST_METHOD'], 'request' => $request]]],
});
