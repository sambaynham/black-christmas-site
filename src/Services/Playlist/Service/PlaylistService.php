<?php

declare(strict_types=1);

namespace App\Services\Playlist\Service;

use App\Services\Playlist\Domain\Album;
use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Dto\AddPlaylistTrackDto;
use App\Services\Playlist\Domain\Dto\AlbumDto;
use App\Services\Playlist\Domain\Dto\ArtistDto;
use App\Services\Playlist\Domain\Dto\PlaylistDto;
use App\Services\Playlist\Domain\Dto\TrackDto;
use App\Services\Playlist\Domain\Dto\TrackSuggestionDto;
use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\PlaylistEntry;
use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Domain\TrackSuggestion;
use App\Services\Playlist\Infrastructure\Interfaces\AlbumRepositoryInterface;
use App\Services\Playlist\Infrastructure\Interfaces\ArtistRepositoryInterface;
use App\Services\Playlist\Infrastructure\Interfaces\PlaylistEntryRepositoryInterface;
use App\Services\Playlist\Infrastructure\Interfaces\PlaylistRepositoryInterface;
use App\Services\Playlist\Infrastructure\Interfaces\PlaylistTrackWriterInterface;
use App\Services\Playlist\Infrastructure\Interfaces\TrackRepositoryInterface;
use App\Services\Playlist\Infrastructure\Interfaces\TrackSuggestionRepositoryInterface;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use DateTimeImmutable;
use InvalidArgumentException;

final readonly class PlaylistService implements PlaylistServiceInterface
{
    public function __construct(
        private ArtistRepositoryInterface $artistRepository,
        private AlbumRepositoryInterface $albumRepository,
        private TrackRepositoryInterface $trackRepository,
        private PlaylistRepositoryInterface $playlistRepository,
        private PlaylistEntryRepositoryInterface $playlistEntryRepository,
        private PlaylistTrackWriterInterface $trackWriter,
        private TrackSuggestionRepositoryInterface $suggestions,
    ) {
    }

    public function createArtist(string $name, ?string $spotifyArtistUri = null): Artist
    {
        $artist = Artist::make(data: new ArtistDto(name: $name, spotifyArtistUri: $spotifyArtistUri));
        $this->saveArtist(artist: $artist);

        return $artist;
    }

    public function saveArtist(Artist $artist): void
    {
        $this->artistRepository->save(artist: $artist);
    }

    public function findArtist(int $id): ?Artist
    {
        return $this->artistRepository->findById(id: $id);
    }

    public function deleteArtist(Artist $artist): void
    {
        $this->artistRepository->delete(artist: $artist);
    }

    public function createAlbum(
        string $name,
        string $albumUri,
        DateTimeImmutable $releaseDate,
        ?string $imageUrl = null,
    ): Album
    {
        $album = Album::make(data: new AlbumDto(name: $name, albumUri: $albumUri, releaseDate: $releaseDate, imageUrl: $imageUrl));
        $this->saveAlbum(album: $album);

        return $album;
    }

    public function saveAlbum(Album $album): void
    {
        $this->albumRepository->save(album: $album);
    }

    public function findAlbum(int $id): ?Album
    {
        return $this->albumRepository->findById(id: $id);
    }

    public function deleteAlbum(Album $album): void
    {
        $this->albumRepository->delete(album: $album);
    }

    public function createTrack(
        string $name,
        Artist $artist,
        ?string $spotifyTrackUri = null,
        ?Album $album = null,
        ?int $trackNumber = null,
        ?int $durationMs = null,
        bool $explicit = false,
        ?DateTimeImmutable $addedAt = null,
    ): Track
    {
        $track = Track::make(data: new TrackDto(
            name: $name,
            artist: $artist,
            spotifyTrackUri: $spotifyTrackUri,
            album: $album,
            trackNumber: $trackNumber,
            durationMs: $durationMs,
            explicit: $explicit,
            addedAt: $addedAt,
        ));
        $this->saveTrack(track: $track);

        return $track;
    }

    public function saveTrack(Track $track): void
    {
        $this->trackRepository->save(track: $track);
    }

    public function updateTrack(Track $track, TrackDto $data): void
    {
        $track->update(data: $data);
        $this->saveTrack(track: $track);
    }

    public function findTrack(int $id): ?Track
    {
        return $this->trackRepository->findById(id: $id);
    }

    public function deleteTrack(Track $track): void
    {
        $this->trackRepository->delete(track: $track);
    }

    public function purgeTrack(Track $track): void
    {
        $this->trackRepository->purge(track: $track);
    }

    public function createPlaylist(string $name, int $year, ?string $slug = null): Playlist
    {
        return $this->createPlaylistFromDto(data: new PlaylistDto(name: $name, year: $year, slug: $slug));
    }

    public function createPlaylistFromDto(PlaylistDto $data): Playlist
    {
        $playlist = $this->makePlaylist(data: $data);
        $this->savePlaylist(playlist: $playlist);

        return $playlist;
    }

    public function clonePlaylist(Playlist $source, PlaylistDto $target): Playlist
    {
        $playlist = $this->makePlaylist(data: $target);
        foreach ($this->findPlaylistEntries(playlist: $source) as $entry) {
            $playlist->addTrack(track: $entry->getTrack());
        }
        $this->savePlaylist(playlist: $playlist);

        return $playlist;
    }

    private function makePlaylist(PlaylistDto $data): Playlist
    {
        if ($data->slug === null) {
            $sequence = 1;
            do {
                $slug = Playlist::suggestSlug(name: $data->name, sequence: $sequence);
                ++$sequence;
            } while ($this->playlistRepository->findBySlug(slug: $slug) !== null);

            $data = new PlaylistDto(
                name: $data->name,
                year: $data->year,
                slug: $slug,
                blurb: $data->blurb,
                spotifyPlaylistUrl: $data->spotifyPlaylistUrl,
            );
        }

        return Playlist::make(data: $data);
    }

    public function backfillPlaylist(Playlist $source, PlaylistDto $target): Playlist
    {
        $playlist = Playlist::make(data: $target);
        if ($playlist->getYear() >= $source->getYear()) {
            throw new InvalidArgumentException('The backfill year must be earlier than the source playlist year.');
        }

        $cutoff = new DateTimeImmutable(sprintf('%04d-01-01T00:00:00Z', $playlist->getYear() + 1));

        foreach ($this->findPlaylistEntries(playlist: $source) as $entry) {
            $track = $entry->getTrack();
            $addedAt = $track->getAddedAt();

            if ($addedAt !== null && $addedAt < $cutoff) {
                $playlist->addTrack(track: $track);
            }
        }

        $this->savePlaylist(playlist: $playlist);

        return $playlist;
    }

    public function savePlaylist(Playlist $playlist): void
    {
        $this->playlistRepository->save(playlist: $playlist);
    }

    public function updatePlaylist(Playlist $playlist, PlaylistDto $data): void
    {
        $playlist->updateDetails(data: $data);
        $this->savePlaylist(playlist: $playlist);
    }

    public function findPlaylist(int $id): ?Playlist
    {
        return $this->playlistRepository->findById(id: $id);
    }

    public function findPlaylistBySlug(string $slug): ?Playlist
    {
        return $this->playlistRepository->findBySlug(slug: $slug);
    }

    public function findLatestPlaylist(): ?Playlist
    {
        return $this->playlistRepository->findLatest();
    }

    /** @return list<Playlist> */
    public function findPreviousPlaylists(): array
    {
        return $this->playlistRepository->findPrevious();
    }

    public function deletePlaylist(Playlist $playlist): void
    {
        $this->playlistRepository->delete(playlist: $playlist);
    }

    public function purgePlaylist(Playlist $playlist): void
    {
        $this->playlistRepository->purge(playlist: $playlist);
    }

    public function createPlaylistEntry(Playlist $playlist, Track $track): PlaylistEntry
    {
        $playlistEntry = $playlist->addTrack(track: $track);
        $this->savePlaylistEntry(playlistEntry: $playlistEntry);

        return $playlistEntry;
    }

    public function savePlaylistEntry(PlaylistEntry $playlistEntry): void
    {
        $this->playlistEntryRepository->save(playlistEntry: $playlistEntry);
    }

    public function findPlaylistEntry(int $id): ?PlaylistEntry
    {
        return $this->playlistEntryRepository->findById(id: $id);
    }

    /** @return list<PlaylistEntry> */
    public function findPlaylistEntries(Playlist $playlist): array
    {
        return $this->playlistEntryRepository->findForPlaylist(playlist: $playlist);
    }

    public function deletePlaylistEntry(PlaylistEntry $playlistEntry): void
    {
        $this->playlistEntryRepository->delete(playlistEntry: $playlistEntry);
    }

    /** @return list<Playlist> */
    public function findAllPlaylists(): array
    {
        return $this->playlistRepository->findAllByYear();
    }

    /** @return list<Artist> */
    public function findAllArtists(): array
    {
        return $this->artistRepository->findAllByName();
    }

    /** @return list<Album> */
    public function findAllAlbums(): array
    {
        return $this->albumRepository->findAllByName();
    }

    public function suggestTrack(TrackSuggestionDto $data): void
    {
        $this->suggestions->save(suggestion: TrackSuggestion::make(data: $data));
    }

    /** @return list<TrackSuggestion> */
    public function findTrackSuggestions(Playlist $playlist): array
    {
        return $this->suggestions->findForPlaylist(playlist: $playlist);
    }

    public function addNewTrack(Playlist $playlist, AddPlaylistTrackDto $data): Track
    {
        $artist = $data->artist instanceof ArtistDto ? Artist::make(data: $data->artist) : $data->artist;
        $album = $data->album instanceof AlbumDto ? Album::make(data: $data->album) : $data->album;
        $track = Track::make(data: new TrackDto(
            name: $data->name,
            artist: $artist,
            spotifyTrackUri: $data->spotifyTrackUri,
            album: $album,
            trackNumber: $data->trackNumber,
            durationMs: $data->durationMs,
            explicit: $data->explicit,
            addedAt: new DateTimeImmutable(),
        ));

        $this->trackWriter->append(playlist: $playlist, track: $track);

        return $track;
    }
}
