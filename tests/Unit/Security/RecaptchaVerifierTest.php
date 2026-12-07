<?php

declare(strict_types=1);

use App\Security\RecaptchaVerifier;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

it('sends the response token and secret to Google for verification', function (): void {
    $response = new MockResponse('{"success":true}');
    $verifier = new RecaptchaVerifier(
        httpClient: new MockHttpClient(responseFactory: $response),
        siteKey: 'site-key',
        secretKey: 'secret-key',
    );

    expect($verifier->verify(token: 'response-token'))->toBeTrue();

    parse_str($response->getRequestOptions()['body'], $body);
    expect($body)->toBe(['secret' => 'secret-key', 'response' => 'response-token']);
});

it('rejects failed, malformed and unavailable verification responses', function (): void {
    $client = new MockHttpClient(responseFactory: [
        new MockResponse('{"success":false}'),
        new MockResponse('{"success":"true"}'),
        new MockResponse('invalid JSON'),
        static fn () => throw new TransportException('Provider unavailable'),
    ]);
    $verifier = new RecaptchaVerifier(httpClient: $client, siteKey: 'site-key', secretKey: 'secret-key');

    for ($i = 0; $i < 4; ++$i) {
        expect($verifier->verify(token: 'response-token'))->toBeFalse();
    }
});

it('rejects submissions without both reCAPTCHA keys configured', function (): void {
    $client = new MockHttpClient();
    $verifier = new RecaptchaVerifier(httpClient: $client, siteKey: 'site-key', secretKey: '');

    expect($verifier->siteKey())->toBeNull()
        ->and($verifier->verify(token: 'response-token'))->toBeFalse()
        ->and($client->getRequestsCount())->toBe(0);
});
