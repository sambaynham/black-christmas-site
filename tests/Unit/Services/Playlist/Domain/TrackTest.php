<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\Album;
use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Domain\TrackSource;
use App\Services\Playlist\Domain\TrackSourceProviderEnum;

it('creates a track from its name and artist', function (): void {
    $artist = new Artist(name: 'Joni Mitchell');
    $track = new Track(name: ' River ', artist: $artist);

    expect($track->getName())->toBe('River')
        ->and($track->getArtist())->toBe($artist)
        ->and($track->getAlbum())->toBeNull()
        ->and($track->getSpotifyTrackUri())->toBeNull()
        ->and($track->getTrackNumber())->toBeNull()
        ->and($track->getDurationMs())->toBeNull()
        ->and($track->isExplicit())->toBeFalse()
        ->and($track->getAddedAt())->toBeNull();
});

it('stores track metadata when supplied', function (): void {
    $artist = new Artist(name: 'Joni Mitchell');
    $album = new Album(
        name: 'Blue',
        albumUri: 'spotify:album:0123456789ABCDEFGHIJKL',
        releaseDate: new DateTimeImmutable('1971-06-22'),
    );
    $addedAt = new DateTimeImmutable('2026-12-07T12:00:00+00:00');
    $track = new Track(
        name: 'River',
        artist: $artist,
        spotifyTrackUri: 'spotify:track:0123456789ABCDEFGHIJKL',
        album: $album,
        trackNumber: 8,
        durationMs: 240000,
        explicit: true,
        addedAt: $addedAt,
    );

    $source = $track->findSource(provider: TrackSourceProviderEnum::Spotify, storefront: TrackSource::GLOBAL_STOREFRONT);

    expect($track->getSpotifyTrackUri())->toBe('spotify:track:0123456789ABCDEFGHIJKL')
        ->and($source?->getUri())->toBe('spotify:track:0123456789ABCDEFGHIJKL')
        ->and($track->getAlbum())->toBe($album)
        ->and($track->getTrackNumber())->toBe(8)
        ->and($track->getDurationMs())->toBe(240000)
        ->and($track->isExplicit())->toBeTrue()
        ->and($track->getAddedAt())->toBe($addedAt);
});

it('rejects a blank track name', function (): void {
    expect(fn () => new Track(name: ' ', artist: new Artist(name: 'Joni Mitchell')))
        ->toThrow(InvalidArgumentException::class);
});

it('rejects an out of range track number or duration', function (?int $number, ?int $duration): void {
    expect(fn () => new Track(
        name: 'River',
        artist: new Artist(name: 'Joni Mitchell'),
        trackNumber: $number,
        durationMs: $duration,
    ))->toThrow(InvalidArgumentException::class);
})->with([[0, null], [null, -1]]);
