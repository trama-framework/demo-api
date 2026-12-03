<?php

declare(strict_types=1);

use DemoApi\App;
use DemoApi\Database;
use DemoApi\Input;
use DemoApi\Request;

require __DIR__.'/../vendor/autoload.php';

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = (string) parse_url(is_string($uri) ? $uri : '/', PHP_URL_PATH);

if ($path === '/openapi.yaml') {
    header('Content-Type: application/yaml');
    readfile(__DIR__.'/../openapi.yaml');

    return;
}

$headers = [];

foreach (getallheaders() as $name => $value) {
    if (is_string($value)) {
        $headers[strtolower((string) $name)] = $value;
    }
}

$query = [];

foreach ($_GET as $name => $value) {
    if (is_string($value)) {
        $query[(string) $name] = $value;
    }
}

$body = json_decode((string) file_get_contents('php://input'), true);

$app = new App(
    Database::open(getenv('DATABASE_PATH') ?: __DIR__.'/../storage/demo.sqlite'),
    (int) (getenv('SESSION_LIFETIME') ?: 3600),
);

$response = $app->handle(new Request(
    method: is_string($method) ? $method : 'GET',
    path: $path,
    query: $query,
    headers: $headers,
    body: new Input(is_array($body) ? $body : []),
));

http_response_code($response->status);

if ($response->body !== null) {
    header("Content-Type: {$response->contentType}");
    echo json_encode($response->body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
