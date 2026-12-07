<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\Artist;

it('stores a trimmed artist name', function (): void {
    $artist = new Artist(name: '  Tom Waits  ');

    expect($artist->getName())->toBe('Tom Waits');
});

it('rejects a blank artist name', function (): void {
    expect(fn () => new Artist(name: ' '))->toThrow(InvalidArgumentException::class);
});

it('can be renamed', function (): void {
    $artist = new Artist(name: 'Original credit');
    $artist->rename(name: 'Updated credit');

    expect($artist->getName())->toBe('Updated credit');
});

it('can be created without a Spotify artist URI', function (): void {
    $artist = new Artist(name: 'Frédéric Chopin');

    expect($artist->getSpotifyArtistUri())->toBeNull();
});

it('stores the Spotify artist URI when provided', function (): void {
    $uri = 'spotify:artist:0123456789ABCDEFGHIJKL';
    $artist = new Artist(name: 'Example Artist', spotifyArtistUri: $uri);

    expect($artist->getSpotifyArtistUri())->toBe($uri);
});
