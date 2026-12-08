<?php

declare(strict_types=1);

use App\Services\Playlist\Infrastructure\AppleMusic\AppleMusicCatalog;
use App\Services\Playlist\Service\Exceptions\AppleMusicLookupException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

it('reads paginated ISRC matches from the UK storefront and rejects unplayable or unexpected links', function (): void {
    $code = 'GBABC2612345';
    $valid = 'https://music.apple.com/gb/album/black-christmas/19?i=20';
    $first = new MockResponse(json_encode([
        'data' => [
            ['id' => '1', 'attributes' => ['isrc' => $code, 'url' => $valid]],
            ['id' => '2', 'attributes' => [
                'isrc' => $code, 'url' => 'https://example.com/gb/song', 'playParams' => ['id' => '2'],
            ]],
        ],
        'next' => '/v1/catalog/gb/songs?offset=2',
    ], JSON_THROW_ON_ERROR));
    $second = new MockResponse(json_encode(['data' => [
        ['id' => '20', 'attributes' => [
            'isrc' => $code, 'url' => $valid, 'albumName' => 'Black Christmas',
            'durationInMillis' => 123000, 'playParams' => ['id' => '20'],
        ]],
    ]], JSON_THROW_ON_ERROR));
    $client = new MockHttpClient(responseFactory: [$first, $second]);
    $catalog = new AppleMusicCatalog(http: $client, developerToken: 'test-token');

    $results = $catalog->findSongs(isrcs: [$code]);

    expect($results[$code])->toHaveCount(1)
        ->and($results[$code][0]->url)->toBe($valid)
        ->and($first->getRequestUrl())->toContain('https://api.music.apple.com/v1/catalog/gb/songs?', $code)
        ->and($second->getRequestUrl())->toBe('https://api.music.apple.com/v1/catalog/gb/songs?offset=2');
});

it('reports failed catalogue requests separately from an empty match', function (): void {
    $client = new MockHttpClient(responseFactory: [
        new MockResponse('{"errors":[]}', ['http_code' => 429]),
        new MockResponse('{"data":[]}'),
    ]);
    $catalog = new AppleMusicCatalog(http: $client, developerToken: 'test-token');
    $isrcs = ['GBABC2612345'];

    expect(fn (): array => $catalog->findSongs(isrcs: $isrcs))
        ->toThrow(AppleMusicLookupException::class, 'Apple Music returned HTTP 429');
    expect($catalog->findSongs(isrcs: $isrcs))->toBe([]);
});
