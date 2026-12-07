<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\PlaylistEntry;
use App\Services\Playlist\Domain\Track;

it('stores the position of a track in a playlist', function (): void {
    $entry = new PlaylistEntry(
        playlist: new Playlist(name: 'Black Christmas', year: 2026),
        track: new Track(name: 'River', artist: new Artist(name: 'Joni Mitchell')),
        position: 1,
    );

    expect($entry->getPosition())->toBe(1);
});

it('rejects a nonpositive playlist position', function (): void {
    expect(fn () => new PlaylistEntry(
        playlist: new Playlist(name: 'Black Christmas', year: 2026),
        track: new Track(name: 'River', artist: new Artist(name: 'Joni Mitchell')),
        position: 0,
    ))->toThrow(InvalidArgumentException::class);
});
