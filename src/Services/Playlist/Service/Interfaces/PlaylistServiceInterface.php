<?php

declare(strict_types=1);

namespace App\Services\Playlist\Service\Interfaces;

use App\Services\Playlist\Domain\Album;
use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Dto\AddPlaylistTrackDto;
use App\Services\Playlist\Domain\Dto\PlaylistDto;
use App\Services\Playlist\Domain\Dto\TrackDto;
use App\Services\Playlist\Domain\Dto\TrackSuggestionDto;
use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\PlaylistEntry;
use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Domain\TrackSuggestion;
use DateTimeImmutable;

interface PlaylistServiceInterface
{
    public function createArtist(string $name, ?string $spotifyArtistUri = null): Artist;

    public function saveArtist(Artist $artist): void;

    public function findArtist(int $id): ?Artist;

    public function deleteArtist(Artist $artist): void;

    public function createAlbum(
        string $name,
        string $albumUri,
        DateTimeImmutable $releaseDate,
        ?string $imageUrl = null,
    ): Album;

    public function saveAlbum(Album $album): void;

    public function findAlbum(int $id): ?Album;

    public function deleteAlbum(Album $album): void;

    public function createTrack(
        string $name,
        Artist $artist,
        ?string $spotifyTrackUri = null,
        ?Album $album = null,
        ?int $trackNumber = null,
        ?int $durationMs = null,
        bool $explicit = false,
        ?DateTimeImmutable $addedAt = null,
    ): Track;

    public function saveTrack(Track $track): void;

    public function updateTrack(Track $track, TrackDto $data): void;

    public function findTrack(int $id): ?Track;

    public function deleteTrack(Track $track): void;

    public function purgeTrack(Track $track): void;

    public function createPlaylist(string $name, int $year, ?string $slug = null): Playlist;

    public function createPlaylistFromDto(PlaylistDto $data): Playlist;

    public function clonePlaylist(Playlist $source, PlaylistDto $target): Playlist;

    public function backfillPlaylist(Playlist $source, PlaylistDto $target): Playlist;

    public function savePlaylist(Playlist $playlist): void;

    public function updatePlaylist(Playlist $playlist, PlaylistDto $data): void;

    public function findPlaylist(int $id): ?Playlist;

    public function findPlaylistBySlug(string $slug): ?Playlist;

    public function findLatestPlaylist(): ?Playlist;

    /** @return list<Playlist> */
    public function findPreviousPlaylists(): array;

    public function deletePlaylist(Playlist $playlist): void;

    public function purgePlaylist(Playlist $playlist): void;

    public function createPlaylistEntry(Playlist $playlist, Track $track): PlaylistEntry;

    public function savePlaylistEntry(PlaylistEntry $playlistEntry): void;

    public function findPlaylistEntry(int $id): ?PlaylistEntry;

    /** @return list<PlaylistEntry> */
    public function findPlaylistEntries(Playlist $playlist): array;

    public function deletePlaylistEntry(PlaylistEntry $playlistEntry): void;

    /** @return list<Playlist> */
    public function findAllPlaylists(): array;

    /** @return list<Artist> */
    public function findAllArtists(): array;

    /** @return list<Album> */
    public function findAllAlbums(): array;

    public function suggestTrack(TrackSuggestionDto $data): void;

    /** @return list<TrackSuggestion> */
    public function findTrackSuggestions(Playlist $playlist): array;

    public function addNewTrack(Playlist $playlist, AddPlaylistTrackDto $data): Track;
}
