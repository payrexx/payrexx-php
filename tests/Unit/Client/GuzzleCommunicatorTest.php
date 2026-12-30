<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Payrexx\CommunicationAdapter\GuzzleCommunication;
use Payrexx\Communicator;
use Payrexx\Payrexx;

it('can create a GuzzleCommunication object', function () {
    $mock = new MockHandler([
        new Response(
            200,
            ['Content-Type' => 'application/json'],
            json_encode(['authToken' => 'fake-token'])
        ),
    ]);

    $handlerStack = HandlerStack::create($mock);
    $client = new Client(['handler' => $handlerStack]);
    $guzzleCommunication = new GuzzleCommunication($client);
    $response = $guzzleCommunication->requestApi("test", ['instance' => 'demo']);

    expect($response)->toBeArray()
        ->and($response)->toHaveKeys(['info', 'body'])
        ->and($response['info'])->toMatchArray([
            'http_code' => 200,
            'contentType' => 'application/json',
        ])
        ->and($response['body'])->toMatchArray(['authToken' => 'fake-token']);
});

it('can create a Payrexx instance and newest api version', function () {
    $versions = Communicator::VERSIONS;
    $latestVersion = (string) end($versions);

    $payrexx = new Payrexx('demo', 'demo');

    expect($payrexx)->toBeInstanceOf(Payrexx::class)
        ->and($payrexx->getVersion())->toBe($latestVersion);
});

it('can create a Payrexx instance with GuzzleCommunication as handler', function () {
    new Payrexx(
        'demo',
        'demo',
        Communicator::GUZZLE_COMMUNICATION_HANDLER,
        'payrexx.com');
})->throwsNoExceptions();

function captureGuzzleRequest(array $params): array
{
    $history = [];
    $handlerStack = HandlerStack::create(new MockHandler([new Response(200)]));
    $handlerStack->push(Middleware::history($history));

    $guzzleCommunication = new GuzzleCommunication(new Client(['handler' => $handlerStack]));
    $guzzleCommunication->requestApi('test', $params + ['instance' => 'demo']);

    $request = $history[0]['request'];

    return [
        'contentType' => $request->getHeaderLine('Content-Type'),
        'body' => (string) $request->getBody(),
    ];
}

it('sends string parameters as text', function (string $value) {
    $params = ['title' => $value, 'nested' => ['level1' => ['level2' => $value]]];
    $request = captureGuzzleRequest($params);

    expect($request['contentType'])->toBe('application/json')
        ->and(json_decode($request['body'], true))->toBe($params + ['instance' => 'demo']);
})->with([
    'plain text' => 'My title',
    'file name' => __FILE__,
]);

it('uploads a CURLFile and keeps the other parameters as text', function () {
    $image = dirname(__DIR__, 3) . '/examples/payrexx-logo.png';
    $request = captureGuzzleRequest([
        'name' => __FILE__,
        'headerImage' => new CURLFile($image),
        'headerImageCustomLink' => ['https://example.com', __FILE__],
    ]);

    expect($request['contentType'])->toStartWith('multipart/form-data')
        ->and(substr_count($request['body'], 'filename='))->toBe(1)
        ->and($request['body'])->toContain('name="headerImage"; filename="payrexx-logo.png"')
        ->and($request['body'])->toContain(file_get_contents($image))
        ->and(substr_count($request['body'], "\r\n\r\n" . __FILE__ . "\r\n"))->toBe(2);
});

it('returns a redirect response like the cURL adapter instead of following it', function () {
    $history = [];
    $handlerStack = HandlerStack::create(new MockHandler([
        new Response(302, ['Location' => 'https://example.com/']),
        new Response(200),
    ]));
    $handlerStack->push(Middleware::history($history));

    $guzzleCommunication = new GuzzleCommunication(new Client(['handler' => $handlerStack]));
    $response = $guzzleCommunication->requestApi('test', ['instance' => 'demo']);

    expect($response['info']['http_code'])->toBe(302)
        ->and($history)->toHaveCount(1);
});
