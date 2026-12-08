<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure;

use App\Services\Playlist\Domain\Dto\ArtistDto;
use App\Services\Playlist\Domain\Dto\ExportifyTrackDto;
use App\Services\Playlist\Domain\ReleaseDatePrecisionEnum;
use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Service\Exceptions\InvalidExportifyFileException;
use App\Services\Playlist\Service\Exceptions\InvalidExportifyRowException;
use DateTimeImmutable;
use InvalidArgumentException;

final class ExportifyCsvReader
{
    private const array REQUIRED_HEADERS = [
        'Track URI', 'Track Name', 'Artist URI(s)', 'Artist Name(s)',
        'Album URI', 'Album Name', 'Album Release Date',
    ];

    /** @param resource $stream
     *  @return list<string>
     */
    public function readHeader($stream): array
    {
        $line = fgets($stream);

        if ($line === false || trim($line) === '') {
            throw new InvalidExportifyFileException(reason: 'The CSV has no header.');
        }

        $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
        $header = array_map(trim(...), str_getcsv(rtrim($line, "\r\n"), escape: ''));
        $missing = array_diff(self::REQUIRED_HEADERS, $header);

        if ($missing !== []) {
            throw new InvalidExportifyFileException(reason: 'Missing CSV headers: ' . implode(', ', $missing));
        }

        if (in_array('', $header, true) || count(array_unique($header)) !== count($header)) {
            throw new InvalidExportifyFileException(reason: 'CSV headers must be nonblank and unique.');
        }

        return $header;
    }

    /** @param list<string> $header
     *  @param list<string> $values
     */
    public function parseRow(array $header, array $values): ExportifyTrackDto
    {
        if (count($values) !== count($header)) {
            throw new InvalidExportifyRowException(reason: 'The number of values does not match the header.');
        }

        foreach ($values as $value) {
            if (!mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
                throw new InvalidExportifyRowException(reason: 'The record contains invalid UTF-8 or a NUL character.');
            }
        }

        $row = array_combine($header, array_map(trim(...), $values));
        $name = $this->value(row: $row, key: 'Track Name');
        $uri = $this->uri(value: $this->value(row: $row, key: 'Track URI'), type: 'track');

        if ($name === null || $uri === null) {
            throw new InvalidExportifyRowException(reason: 'Track Name and Track URI are required.');
        }

        $albumUri = $this->uri(value: $this->value(row: $row, key: 'Album URI'), type: 'album');
        $albumName = $this->value(row: $row, key: 'Album Name');
        $release = $this->value(row: $row, key: 'Album Release Date');
        $image = $this->value(row: $row, key: 'Album Image URL');

        if ($albumUri === null && ($albumName !== null || $release !== null || $image !== null)) {
            throw new InvalidExportifyRowException(reason: 'Album URI is required when album details are present.');
        }

        if ($image !== null && (!filter_var($image, FILTER_VALIDATE_URL) || !in_array(parse_url($image, PHP_URL_SCHEME), ['http', 'https'], true))) {
            throw new InvalidExportifyRowException(reason: 'Album Image URL must be an HTTP or HTTPS URL.');
        }

        [$date, $precision] = $this->releaseDate(value: $release);
        $explicit = $this->value(row: $row, key: 'Explicit');

        try {
            $isrc = Track::normalizeIsrc(isrc: $this->value(row: $row, key: 'ISRC'));
        } catch (InvalidArgumentException $exception) {
            throw new InvalidExportifyRowException(reason: $exception->getMessage());
        }

        return new ExportifyTrackDto(
            uri: $uri,
            name: $name,
            artists: $this->artists(names: $row['Artist Name(s)'], uris: $row['Artist URI(s)']),
            albumUri: $albumUri,
            albumName: $albumName,
            albumReleaseDate: $date,
            albumDatePrecision: $precision,
            albumImageUrl: $image,
            trackNumber: $this->integer(value: $this->value(row: $row, key: 'Track Number'), minimum: 1, label: 'Track Number'),
            durationMs: $this->integer(value: $this->value(row: $row, key: 'Track Duration (ms)'), minimum: 0, label: 'Track Duration (ms)'),
            explicit: match (strtolower($explicit ?? '')) {
                '' => null,
                'true', '1' => true,
                'false', '0' => false,
                default => throw new InvalidExportifyRowException(reason: 'Explicit must be true or false.'),
            },
            addedAt: $this->timestamp(value: $this->value(row: $row, key: 'Added At')),
            isrc: $isrc,
        );
    }

    private function value(array $row, string $key): ?string
    {
        $value = $row[$key] ?? '';

        return $value === '' ? null : $value;
    }

    private function uri(?string $value, string $type): ?string
    {
        if ($value !== null && preg_match('/^spotify:' . $type . ':[a-zA-Z0-9]{22}$/D', $value) !== 1) {
            throw new InvalidExportifyRowException(reason: sprintf('Invalid Spotify %s URI.', $type));
        }

        return $value;
    }

    /** @return non-empty-list<ArtistDto> */
    private function artists(string $names, string $uris): array
    {
        $names = preg_split('/(?<!\\\\),/', $names);
        $uris = $uris === '' ? array_fill(0, count($names), '') : array_map(trim(...), explode(',', $uris));

        if (count($names) !== count($uris)) {
            throw new InvalidExportifyRowException(reason: 'Artist names and URIs must have matching entries.');
        }

        $artists = [];
        $identities = [];
        foreach ($names as $index => $value) {
            $name = trim(str_replace('\\,', ',', $value));
            $uri = $this->uri(value: $uris[$index] === '' ? null : $uris[$index], type: 'artist');
            $identity = $uri ?? 'name:' . $name;

            if ($name === '' || isset($identities[$identity])) {
                throw new InvalidExportifyRowException(reason: 'Artist credits must be nonblank and distinct.');
            }

            $identities[$identity] = true;
            $artists[] = new ArtistDto(name: $name, spotifyArtistUri: $uri);
        }

        return $artists;
    }

    /** @return array{?DateTimeImmutable, ?ReleaseDatePrecisionEnum} */
    private function releaseDate(?string $value): array
    {
        if ($value === null) {
            return [null, null];
        }

        [$date, $precision] = match (true) {
            preg_match('/^[0-9]{4}$/D', $value) === 1 => [$value . '-01-01', ReleaseDatePrecisionEnum::Year],
            preg_match('/^[0-9]{4}-[0-9]{2}$/D', $value) === 1 => [$value . '-01', ReleaseDatePrecisionEnum::Month],
            preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value) === 1 => [$value, ReleaseDatePrecisionEnum::Day],
            default => throw new InvalidExportifyRowException(reason: 'Album Release Date must be YYYY, YYYY-MM, or YYYY-MM-DD.'),
        };

        if (!checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            throw new InvalidExportifyRowException(reason: 'Album Release Date is not a valid calendar date.');
        }

        return [new DateTimeImmutable($date), $precision];
    }

    private function integer(?string $value, int $minimum, string $label): ?int
    {
        if ($value === null) {
            return null;
        }

        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum, 'max_range' => 2147483647]]);

        if ($number === false) {
            throw new InvalidExportifyRowException(reason: $label . ' must be a whole number in range.');
        }

        return $number;
    }

    private function timestamp(?string $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?(?:Z|[+-][0-9]{2}:[0-9]{2})$/D', $value) !== 1
            || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
            || (int) substr($value, 11, 2) > 23 || (int) substr($value, 14, 2) > 59 || (int) substr($value, 17, 2) > 59) {
            throw new InvalidExportifyRowException(reason: 'Added At must be a valid ISO 8601 timestamp with a time zone.');
        }

        $date = DateTimeImmutable::createFromFormat(format: str_contains($value, '.') ? '!Y-m-d\TH:i:s.uP' : '!Y-m-d\TH:i:sP', datetime: $value);

        if ($date === false || DateTimeImmutable::getLastErrors() !== false) {
            throw new InvalidExportifyRowException(reason: 'Added At must be a valid ISO 8601 timestamp with a time zone.');
        }

        return $date;
    }
}
