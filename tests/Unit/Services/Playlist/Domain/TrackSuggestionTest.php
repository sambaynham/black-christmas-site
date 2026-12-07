<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\Dto\TrackSuggestionDto;
use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\TrackSuggestion;
use App\Services\User\Domain\User;
use App\Services\User\Domain\UserRoleEnum;

it('creates a suggestion from its DTO without requiring a Spotify track', function (): void {
    $suggestion = TrackSuggestion::make(data: new TrackSuggestionDto(
        playlist: new Playlist(name: 'Black Christmas', year: 2026),
        submittedBy: new User(email: 'listener@example.com', passwordHash: bin2hex(random_bytes(32)), role: UserRoleEnum::Contributor),
        trackName: '  River  ',
        artistName: '  Joni Mitchell  ',
    ));

    expect($suggestion->getTrackName())->toBe('River')
        ->and($suggestion->getArtistName())->toBe('Joni Mitchell')
        ->and($suggestion->getSpotifyTrackUri())->toBeNull()
        ->and($suggestion->getSubmittedAt())->toBeInstanceOf(DateTimeImmutable::class);
});
