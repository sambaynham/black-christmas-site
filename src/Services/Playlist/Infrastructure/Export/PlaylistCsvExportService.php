<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Export;

use App\Services\Playlist\Domain\TrackSource;
use App\Services\Playlist\Domain\TrackSourceProviderEnum;
use App\Services\Playlist\Service\Interfaces\PlaylistCsvExportServiceInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use RuntimeException;

final readonly class PlaylistCsvExportService implements PlaylistCsvExportServiceInterface
{
    private const int LOCK_ID = 25149495;

    private const array HEADERS = [
        'Position', 'Track Name', 'Track URI', 'Artist Name', 'Artist URI',
        'Album Name', 'Album URI', 'Album Release Date', 'Album Image URL',
        'Track Number', 'Track Duration (ms)', 'Explicit', 'Added At',
    ];

    public function __construct(private Connection $connection)
    {
    }

    public function findBySlug(string $slug): ?string
    {
        $csv = $this->connection->fetchOne(
            query: 'SELECT export.contents FROM playlist_csv_export export JOIN playlist ON playlist.id = export.playlist_id WHERE playlist.slug = ?',
            params: [$slug],
        );

        return $csv === false ? null : $csv;
    }

    public function generatePending(): int
    {
        return $this->connection->transactional(func: function (Connection $db): int {
            if ((int) $db->fetchOne(
                query: 'SELECT CASE WHEN pg_try_advisory_xact_lock(?) THEN 1 ELSE 0 END',
                params: [self::LOCK_ID],
            ) !== 1) {
                return 0;
            }

            $jobs = $db->fetchAllAssociative(query: 'SELECT id, playlist_id FROM playlist_csv_job ORDER BY id LIMIT 1000');
            $requested = array_column($jobs, 'playlist_id');
            $targets = in_array(null, $requested, true)
                ? $db->fetchFirstColumn(query: 'SELECT id FROM playlist')
                : array_merge($requested, $db->fetchFirstColumn(query: '
                    SELECT playlist.id FROM playlist
                    LEFT JOIN playlist_csv_export export ON export.playlist_id = playlist.id
                    WHERE export.playlist_id IS NULL
                '));

            $count = 0;
            foreach (array_unique($targets) as $target) {
                $id = (int) $target;
                if ($db->fetchOne(query: 'SELECT id FROM playlist WHERE id = ? FOR UPDATE', params: [$id]) === false) {
                    continue;
                }

                $db->executeStatement(
                    sql: '
                        INSERT INTO playlist_csv_export (playlist_id, contents) VALUES (?, ?)
                        ON CONFLICT (playlist_id) DO UPDATE SET contents = EXCLUDED.contents
                    ',
                    params: [$id, $this->buildCsv(playlistId: $id)],
                );
                ++$count;
            }

            if ($jobs !== []) {
                $db->executeStatement(
                    sql: 'DELETE FROM playlist_csv_job WHERE id IN (?)',
                    params: [array_column($jobs, 'id')],
                    types: [ArrayParameterType::INTEGER],
                );
            }

            return $count;
        });
    }

    private function buildCsv(int $playlistId): string
    {
        $rows = $this->connection->iterateNumeric(
            query: <<<SQL
                SELECT entry.position, track.name, spotify.uri, artist.name, artist.spotify_artist_uri,
                       album.name, album.album_uri,
                       CASE album.release_date_precision
                           WHEN 'year' THEN to_char(album.release_date, 'YYYY')
                           WHEN 'month' THEN to_char(album.release_date, 'YYYY-MM')
                           ELSE to_char(album.release_date, 'YYYY-MM-DD')
                       END,
                       album.image_url, track.track_number, track.duration_ms,
                       CASE WHEN track.explicit THEN 'true' ELSE 'false' END,
                       to_char(track.added_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"')
                FROM playlist_entry entry
                JOIN track ON track.id = entry.track_id
                JOIN artist ON artist.id = track.artist_id
                LEFT JOIN track_source spotify ON spotify.track_id = track.id
                    AND spotify.provider = ? AND spotify.storefront = ?
                LEFT JOIN album ON album.id = track.album_id
                WHERE entry.playlist_id = ?
                ORDER BY entry.position ASC
                SQL,
            params: [TrackSourceProviderEnum::Spotify->value, TrackSource::GLOBAL_STOREFRONT, $playlistId],
        );

        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to open the playlist CSV stream.');
        }

        try {
            fputcsv($stream, self::HEADERS, escape: '', eol: "\r\n");
            foreach ($rows as $row) {
                fputcsv($stream, array_map(self::csvCell(...), $row), escape: '', eol: "\r\n");
            }

            rewind($stream);
            $contents = stream_get_contents($stream);
            if ($contents === false) {
                throw new RuntimeException('Unable to read the generated playlist CSV.');
            }

            return $contents;
        } finally {
            fclose($stream);
        }
    }

    private static function csvCell(string|int|null $value): string
    {
        $value = (string) $value;

        // Export user-entered text as text when opened by a spreadsheet.
        return preg_match('/^(?:[\r\n\t]|\s*[=+@-])/', $value) === 1 ? "'" . $value : $value;
    }
}
