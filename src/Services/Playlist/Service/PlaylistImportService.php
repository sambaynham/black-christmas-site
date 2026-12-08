<?php

declare(strict_types=1);

namespace App\Services\Playlist\Service;

use App\Services\Playlist\Domain\Album;
use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Dto\AlbumDto;
use App\Services\Playlist\Domain\Dto\ArtistDto;
use App\Services\Playlist\Domain\Dto\ExportifyTrackDto;
use App\Services\Playlist\Domain\Dto\PlaylistImportResultDto;
use App\Services\Playlist\Domain\Dto\TrackDto;
use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Infrastructure\ExportifyCsvReader;
use App\Services\Playlist\Infrastructure\Interfaces\AlbumRepositoryInterface;
use App\Services\Playlist\Infrastructure\Interfaces\ArtistRepositoryInterface;
use App\Services\Playlist\Infrastructure\Interfaces\PlaylistRepositoryInterface;
use App\Services\Playlist\Infrastructure\Interfaces\TrackRepositoryInterface;
use App\Services\Playlist\Infrastructure\PlaylistImportTransaction;
use App\Services\Playlist\Service\Exceptions\InvalidExportifyFileException;
use App\Services\Playlist\Service\Exceptions\InvalidExportifyRowException;
use App\Services\Playlist\Service\Interfaces\PlaylistImportServiceInterface;

final readonly class PlaylistImportService implements PlaylistImportServiceInterface
{
    public function __construct(
        private ExportifyCsvReader $reader,
        private PlaylistImportTransaction $transaction,
        private ArtistRepositoryInterface $artists,
        private AlbumRepositoryInterface $albums,
        private TrackRepositoryInterface $tracks,
        private PlaylistRepositoryInterface $playlists,
    ) {
    }

    /** @param resource $stream */
    public function import(Playlist $playlist, $stream): PlaylistImportResultDto
    {
        $header = $this->reader->readHeader(stream: $stream);

        return $this->transaction->run(playlist: $playlist, import: fn () => $this->importRows(
            playlist: $playlist,
            stream: $stream,
            header: $header,
        ));
    }

    /** @param resource $stream
     *  @param list<string> $header
     */
    private function importRows(Playlist $playlist, $stream, array $header): PlaylistImportResultDto
    {
        $record = 1;
        $added = 0;
        $retained = 0;
        $warnings = [];
        $occurrences = [];
        $membership = [];

        foreach ($playlist->getTracks() as $track) {
            $membership[$track->getId()] = ($membership[$track->getId()] ?? 0) + 1;
        }

        while (($values = fgetcsv($stream, escape: '')) !== false) {
            ++$record;
            if ($values === [null]) {
                continue;
            }

            try {
                $row = $this->reader->parseRow(header: $header, values: $values);
                $track = $this->mergeCatalogue(row: $row);
            } catch (InvalidExportifyRowException $exception) {
                $warnings[] = sprintf('Record %d: %s', $record, $exception->getMessage());

                continue;
            }

            $occurrences[$row->uri] = ($occurrences[$row->uri] ?? 0) + 1;
            $id = $track->getId();

            if ($occurrences[$row->uri] > ($membership[$id] ?? 0)) {
                $playlist->addTrack(track: $track);
                ++$added;
            } else {
                ++$retained;
            }

            // Flush each valid row so later rows can resolve the same URI within this transaction.
            $this->playlists->save(playlist: $playlist);
            $id = $track->getId();
            $membership[$id] = max($membership[$id] ?? 0, $occurrences[$row->uri]);
        }

        if (!feof($stream)) {
            throw new InvalidExportifyFileException(reason: 'The CSV could not be read to the end.');
        }

        return new PlaylistImportResultDto(added: $added, retained: $retained, warnings: $warnings);
    }

    private function mergeCatalogue(ExportifyTrackDto $row): Track
    {
        // Resolve the complete row before making changes. A rejected row leaves no pending writes.
        $album = $this->resolveAlbum(row: $row);
        $artists = [];
        foreach ($row->artists as $credit) {
            $artists[] = $this->resolveArtist(credit: $credit);
        }

        if (count(array_unique(array_map(spl_object_id(...), $artists))) !== count($artists)) {
            throw new InvalidExportifyRowException(reason: 'Multiple artist credits match the same database record.');
        }

        $track = $this->resolveTrack(row: $row, primary: $artists[0], album: $album);

        if ($album !== null) {
            $album->fillMissingImageUrl(imageUrl: $row->albumImageUrl);
            $this->albums->save(album: $album, flush: false);
        }

        foreach ($artists as $index => $artist) {
            $artist->fillMissingSpotifyArtistUri(uri: $row->artists[$index]->spotifyArtistUri);
            $this->artists->save(artist: $artist, flush: false);
        }

        $track->fillMissingMetadata(
            spotifyTrackUri: $row->uri,
            album: $album,
            trackNumber: $row->trackNumber,
            durationMs: $row->durationMs,
            addedAt: $row->addedAt,
            isrc: $row->isrc,
        );
        $this->tracks->save(track: $track, flush: false);

        return $track;
    }

    private function resolveArtist(ArtistDto $credit): Artist
    {
        $uri = $credit->spotifyArtistUri;
        $matches = $uri === null ? [] : $this->artists->findBySpotifyArtistUri(uri: $uri);

        if ($matches === []) {
            $matches = $this->artists->findForImportByName(name: $credit->name, withoutUriOnly: $uri !== null);
        }

        if (count($matches) > 1) {
            throw new InvalidExportifyRowException(reason: 'The artist matches multiple database records.');
        }

        return $matches[0] ?? Artist::make(data: $credit);
    }

    private function resolveAlbum(ExportifyTrackDto $row): ?Album
    {
        if ($row->albumUri === null) {
            return null;
        }

        $matches = $this->albums->findByAlbumUri(uri: $row->albumUri);
        if (count($matches) > 1) {
            throw new InvalidExportifyRowException(reason: 'The album URI matches multiple database records.');
        }
        if ($matches !== []) {
            return $matches[0];
        }
        if ($row->albumName === null || $row->albumReleaseDate === null || $row->albumDatePrecision === null) {
            throw new InvalidExportifyRowException(reason: 'A new album requires Album Name and Album Release Date.');
        }

        return Album::make(data: new AlbumDto(
            name: $row->albumName,
            albumUri: $row->albumUri,
            releaseDate: $row->albumReleaseDate,
            imageUrl: $row->albumImageUrl,
            releaseDatePrecision: $row->albumDatePrecision,
        ));
    }

    private function resolveTrack(ExportifyTrackDto $row, Artist $primary, ?Album $album): Track
    {
        $matches = $this->tracks->findBySpotifyTrackUri(uri: $row->uri);

        if ($matches === [] && $primary->getId() !== null) {
            $matches = array_values(array_filter(
                $this->tracks->findWithoutUriByNameAndArtist(name: $row->name, artist: $primary),
                static fn (Track $track): bool => $album === null || $track->getAlbum() === null || $track->getAlbum() === $album,
            ));
        }

        if (count($matches) > 1) {
            throw new InvalidExportifyRowException(reason: 'The track matches multiple database records.');
        }

        return $matches[0] ?? Track::make(data: new TrackDto(
            name: $row->name,
            artist: $primary,
            spotifyTrackUri: $row->uri,
            album: $album,
            trackNumber: $row->trackNumber,
            durationMs: $row->durationMs,
            explicit: $row->explicit ?? false,
            addedAt: $row->addedAt,
            isrc: $row->isrc,
        ));
    }
}
