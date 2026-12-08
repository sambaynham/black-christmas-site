<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\AppleMusic;

use App\Services\Playlist\Domain\Dto\AppleMusicSongDto;
use App\Services\Playlist\Domain\TrackSource;
use App\Services\Playlist\Infrastructure\Interfaces\AppleMusicCatalogInterface;
use App\Services\Playlist\Service\Exceptions\AppleMusicLookupException;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class AppleMusicCatalog implements AppleMusicCatalogInterface
{
    private const string API_ORIGIN = 'https://api.music.apple.com';
    private const int MAX_PAGES = 20;

    public function __construct(
        private HttpClientInterface $http,
        #[Autowire('%env(APPLE_MUSIC_DEVELOPER_TOKEN)%')]
        #[SensitiveParameter]
        private string $developerToken,
    ) {
    }

    public function isConfigured(): bool
    {
        return trim($this->developerToken) !== '';
    }

    public function findSongs(array $isrcs): array
    {
        $path = '/v1/catalog/' . TrackSource::UK_STOREFRONT . '/songs';
        $endpoint = self::API_ORIGIN . $path;
        $payload = $this->getPage(url: $endpoint, query: ['filter[isrc]' => implode(',', $isrcs)]);
        $songs = $payload['data'];

        for ($page = 1; isset($payload['next']); ++$page) {
            $next = $payload['next'];
            if ($page >= self::MAX_PAGES || !is_string($next) || !str_starts_with($next, $path . '?')) {
                throw new AppleMusicLookupException('Apple Music returned an unexpected or incomplete response.');
            }

            $payload = $this->getPage(url: self::API_ORIGIN . $next);
            array_push($songs, ...$payload['data']);
        }

        $results = [];
        foreach ($songs as $song) {
            $attributes = $song['attributes'] ?? [];
            $id = $song['id'] ?? null;
            $isrc = $attributes['isrc'] ?? null;
            $url = $attributes['url'] ?? null;
            if (!is_string($id) || preg_match('/\A[0-9]{1,100}\z/', $id) !== 1
                || !is_string($isrc) || !in_array($isrc, $isrcs, true)
                || !isset($attributes['playParams']) || !is_string($url)
                || preg_match('~\Ahttps://music\.apple\.com/gb/[^\s]+\z~', $url) !== 1) {
                continue;
            }

            $results[$isrc][] = new AppleMusicSongDto(
                id: $id,
                url: $url,
                albumName: is_string($attributes['albumName'] ?? null) ? $attributes['albumName'] : null,
                durationMs: is_int($attributes['durationInMillis'] ?? null) ? $attributes['durationInMillis'] : null,
            );
        }

        return $results;
    }

    /** @param array<string, string> $query
     *  @return array{data: list<mixed>, next?: mixed}
     */
    private function getPage(string $url, array $query = []): array
    {
        try {
            $response = $this->http->request(method: 'GET', url: $url, options: [
                'query' => $query,
                'auth_bearer' => trim($this->developerToken),
                'headers' => ['Accept' => 'application/json'],
                'max_redirects' => 0,
                'max_duration' => 15,
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                throw new AppleMusicLookupException(sprintf('Apple Music returned HTTP %d. Check the token if access was denied.', $status));
            }
            $payload = $response->toArray();
        } catch (ExceptionInterface) {
            throw new AppleMusicLookupException('Apple Music could not be reached or its response could not be read.');
        }

        if (!is_array($payload['data'] ?? null) || !array_is_list($payload['data'])) {
            throw new AppleMusicLookupException('Apple Music returned an unexpected response.');
        }

        return $payload;
    }
}
