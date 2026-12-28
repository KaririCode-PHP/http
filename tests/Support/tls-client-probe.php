<?php

declare(strict_types=1);

/* A separate PHP process can select its own certificate trust store at start. */
require dirname(__DIR__, 2) . '/vendor/autoload.php';

use KaririCode\Http\Core\Client\HttpClient;
use KaririCode\Http\Core\Message\Request;
use KaririCode\Http\Exception\NetworkFailureException;

try {
    $response = new HttpClient(timeout: 3.0)->sendRequest(new Request('GET', (string) ($argv[1] ?? '')));
    echo $response->getStatusCode(), ' ', (string) $response->getBody();
} catch (NetworkFailureException) {
    echo 'refused';
}
