<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\Track;

it('stores the playlist year', function (): void {
    $playlist = new Playlist(name: 'Black Christmas', year: 2026);

    expect($playlist->getYear())->toBe(2026);
});

it('rejects a year outside the supported range', function (int $year): void {
    expect(fn () => new Playlist(name: 'Black Christmas', year: $year))->toThrow(InvalidArgumentException::class);
})->with([0, 10000]);

it('rejects a blank playlist name', function (): void {
    expect(fn () => new Playlist(name: ' ', year: 2026))->toThrow(InvalidArgumentException::class);
});

it('can be renamed', function (): void {
    $playlist = new Playlist(name: 'Black Christmas', year: 2026);
    $playlist->rename(name: ' Black Christmas Playlist ');

    expect($playlist->getName())->toBe('Black Christmas Playlist');
});

it('keeps track order and permits repeat appearances across and within playlists', function (): void {
    $artist = new Artist(name: 'Joni Mitchell');
    $first = new Track(name: 'River', artist: $artist);
    $second = new Track(name: 'Blue', artist: $artist);
    $playlist = new Playlist(name: 'Black Christmas', year: 2026);
    $otherPlaylist = new Playlist(name: 'Black Christmas', year: 2025);

    $playlist->addTrack(track: $first);
    $playlist->addTrack(track: $second);
    $playlist->addTrack(track: $first);
    $otherPlaylist->addTrack(track: $first);

    expect($playlist->getTracks())->toBe([$first, $second, $first])
        ->and($otherPlaylist->getTracks())->toBe([$first]);
});

it('keeps generated slugs within the length limit', function (): void {
    $playlist = new Playlist(name: str_repeat('Festive ', 40), year: 2026);

    expect(strlen($playlist->getSlug()))->toBeLessThanOrEqual(100)
        ->and($playlist->getSlug())->not->toContain('2026');
});

it('rejects invalid explicit slugs', function (string $slug): void {
    expect(fn () => new Playlist(name: 'Black Christmas', year: 2026, slug: $slug))
        ->toThrow(InvalidArgumentException::class);
})->with(['Black-Christmas', 'black--christmas', '-black', 'black_', str_repeat('a', 101)]);
