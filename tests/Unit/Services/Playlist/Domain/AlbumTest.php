<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\Album;

it('stores the trimmed album name', function (): void {
    $album = new Album(name: '  Blue  ', albumUri: 'spotify:album:0123456789ABCDEFGHIJKL', releaseDate: new DateTimeImmutable('1971-06-22'));

    expect($album->getName())->toBe('Blue');
});

it('stores the album URI', function (): void {
    $uri = 'spotify:album:0123456789ABCDEFGHIJKL';
    $album = new Album(name: 'Blue', albumUri: $uri, releaseDate: new DateTimeImmutable('1971-06-22'));

    expect($album->getAlbumUri())->toBe($uri);
});

it('rejects a blank album name', function (): void {
    expect(fn () => new Album(name: ' ', albumUri: 'spotify:album:0123456789ABCDEFGHIJKL', releaseDate: new DateTimeImmutable('1971-06-22')))
        ->toThrow(InvalidArgumentException::class);
});

it('rejects a blank album URI', function (): void {
    expect(fn () => new Album(name: 'Blue', albumUri: ' ', releaseDate: new DateTimeImmutable('1971-06-22')))
        ->toThrow(InvalidArgumentException::class);
});

it('can be renamed', function (): void {
    $album = new Album(name: 'Original title', albumUri: 'spotify:album:0123456789ABCDEFGHIJKL', releaseDate: new DateTimeImmutable('1971-06-22'));
    $album->rename(name: 'Updated title');

    expect($album->getName())->toBe('Updated title');
});

it('keeps the release date without the time of day', function (): void {
    $album = new Album(
        name: 'Blue',
        albumUri: 'spotify:album:0123456789ABCDEFGHIJKL',
        releaseDate: new DateTimeImmutable('1971-06-22 15:30:45'),
    );

    expect($album->getReleaseDate()->format('Y-m-d H:i:s'))->toBe('1971-06-22 00:00:00');
});

it('can be created without an image URL', function (): void {
    $album = new Album(
        name: 'Blue',
        albumUri: 'spotify:album:0123456789ABCDEFGHIJKL',
        releaseDate: new DateTimeImmutable('1971-06-22'),
    );

    expect($album->getImageUrl())->toBeNull();
});

it('stores the image URL when provided', function (): void {
    $imageUrl = 'https://example.com/cover.jpg';
    $album = new Album(
        name: 'Blue',
        albumUri: 'spotify:album:0123456789ABCDEFGHIJKL',
        releaseDate: new DateTimeImmutable('1971-06-22'),
        imageUrl: $imageUrl,
    );

    expect($album->getImageUrl())->toBe($imageUrl);
});
