<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Tests\Postgres\PostgresTestDatabase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$database = PostgresTestDatabase::connect($input['schema']);
echo $database->scalar('select pg_backend_pid()').PHP_EOL;
flush();

$request = Request::create($input['uri'], 'POST', server: [
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$input['token'],
    'HTTP_IDEMPOTENCY_KEY' => $input['key'],
    'CONTENT_TYPE' => 'application/json',
], content: json_encode($input['payload'], JSON_THROW_ON_ERROR));

$response = $kernel->handle($request);
$kernel->terminate($request, $response);

echo json_encode([
    'status' => $response->getStatusCode(),
    'replayed' => $response->headers->get('Idempotency-Replayed'),
    'body' => $response->getContent(),
], JSON_THROW_ON_ERROR);
