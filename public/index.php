<?php

declare(strict_types=1);

use StarSearchMini\Http\Kernel;

require __DIR__ . '/../vendor/autoload.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$rawBody = file_get_contents('php://input') ?: '';

$kernel = Kernel::fromEnvironment();
$response = $kernel->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $path, $rawBody);
$payload = json_encode($response->body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

http_response_code($response->status);
header('Content-Type: application/json');
header('Content-Length: ' . strlen($payload));
echo $payload;
flush();

$kernel->log($path, $rawBody, $response, $_SERVER['HTTP_USER_AGENT'] ?? '');
