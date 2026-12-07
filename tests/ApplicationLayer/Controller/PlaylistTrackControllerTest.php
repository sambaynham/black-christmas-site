<?php

declare(strict_types=1);

use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Service\Interfaces\UserServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

uses(WebTestCase::class);

it('redirects guests to sign in before managing playlists', function (): void {
    $browser = self::createClient();
    $browser->request('GET', '/manage/playlists');

    self::assertResponseRedirects('/login');
});

it('denies regular users access to the form and submission', function (): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');
    $email = sprintf('reader-%s@example.com', bin2hex(random_bytes(8)));
    $user = $container->get(id: UserServiceInterface::class)->createUser(
        email: $email,
        password: bin2hex(random_bytes(24)),
    );

    try {
        $browser->loginUser($user);
        $browser->request('GET', '/manage/playlists');
        self::assertResponseStatusCodeSame(403);
        $browser->request('POST', '/manage/playlists/1/tracks/add');
        self::assertResponseStatusCodeSame(403);
    } finally {
        self::getContainer()->get(id: EntityManagerInterface::class)->getConnection()
            ->delete(table: 'site_user', criteria: ['email' => $email]);
    }
});

it('adds tracks with new or suggested credits and preserves playlist order', function (UserRoleEnum $role): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');
    $prefix = 'Form test ' . bin2hex(random_bytes(8));
    $email = sprintf('contributor-%s@example.com', bin2hex(random_bytes(8)));
    $user = $container->get(id: UserServiceInterface::class)->createUser(
        email: $email,
        password: bin2hex(random_bytes(24)),
        role: $role,
    );
    $playlist = $container->get(id: PlaylistServiceInterface::class)->createPlaylist(name: $prefix, year: 2026);
    $playlistId = $playlist->getId();
    $path = sprintf('/manage/playlists/%d/tracks/add', $playlistId);
    $first = $prefix . ' first track';
    $second = $prefix . ' second track';
    $artistName = $prefix . ' artist';
    $albumName = $prefix . ' album';
    $albumUri = 'spotify:album:0123456789ABCDEFGHIJKL';

    try {
        $browser->loginUser($user);
        $list = $browser->request('GET', '/manage/playlists');
        self::assertResponseIsSuccessful();
        $page = $browser->click($list->filter(sprintf('#add-playlist-track-%d', $playlistId))->link());
        self::assertResponseIsSuccessful();

        $browser->submit($page->filter('#playlist-add-track-submit')->form([
            'add_playlist_track[name]' => $first,
            'add_playlist_track[artistName]' => $artistName,
            'add_playlist_track[albumName]' => $albumName,
        ]));
        self::assertResponseStatusCodeSame(422);

        $connection = self::getContainer()->get(id: EntityManagerInterface::class)->getConnection();
        expect($connection->fetchOne(query: 'SELECT COUNT(*) FROM artist WHERE name = ?', params: [$artistName]))->toBe(0);

        $browser->request('POST', $path, ['add_playlist_track' => [
            'name' => $first,
            'artistName' => $artistName,
        ]]);
        self::assertResponseStatusCodeSame(422);

        $page = $browser->request('GET', $path);
        $browser->submit($page->filter('#playlist-add-track-submit')->form([
            'add_playlist_track[name]' => $first,
            'add_playlist_track[artistName]' => $artistName,
            'add_playlist_track[albumName]' => $albumName,
            'add_playlist_track[albumUri]' => $albumUri,
            'add_playlist_track[albumReleaseDate]' => '1971-06-22',
            'add_playlist_track[durationMs]' => '240000',
        ]));
        self::assertResponseRedirects($path, 303);
        $page = $browser->followRedirect();

        expect($page->filter('#playlist-add-track-success-1')->count())->toBe(1);
        $artist = $page->filter('#artist-suggestions option')->extract(['value']);
        $album = $page->filter('#album-suggestions option')->extract(['value']);
        $artistOption = array_values(array_filter($artist, static fn (string $value): bool => str_starts_with($value, $artistName)))[0];
        $albumOption = array_values(array_filter($album, static fn (string $value): bool => str_starts_with($value, $albumName)))[0];

        $browser->submit($page->filter('#playlist-add-track-submit')->form([
            'add_playlist_track[name]' => $second,
            'add_playlist_track[existingArtist]' => $artistOption,
            'add_playlist_track[existingAlbum]' => $albumOption,
        ]));
        self::assertResponseRedirects($path, 303);

        $service = self::getContainer()->get(id: PlaylistServiceInterface::class);
        $tracks = $service->findPlaylist(id: $playlistId)->getTracks();
        expect($tracks)->toHaveCount(2)
            ->and($tracks[0]->getName())->toBe($first)
            ->and($tracks[1]->getName())->toBe($second)
            ->and($tracks[0]->getArtist()->getName())->toBe($artistName)
            ->and($tracks[0]->getAlbum()->getName())->toBe($albumName)
            ->and($tracks[1]->getArtist()->getId())->toBe($tracks[0]->getArtist()->getId())
            ->and($tracks[1]->getAlbum()->getId())->toBe($tracks[0]->getAlbum()->getId())
            ->and($tracks[0]->getDurationMs())->toBe(240000)
            ->and($tracks[0]->getAddedAt())->toBeInstanceOf(DateTimeImmutable::class);
    } finally {
        $connection = self::getContainer()->get(id: EntityManagerInterface::class)->getConnection();
        $connection->delete(table: 'playlist', criteria: ['id' => $playlistId]);
        $connection->delete(table: 'track', criteria: ['name' => $first]);
        $connection->delete(table: 'track', criteria: ['name' => $second]);
        $connection->delete(table: 'album', criteria: ['name' => $albumName]);
        $connection->delete(table: 'artist', criteria: ['name' => $artistName]);
        $connection->delete(table: 'site_user', criteria: ['email' => $email]);
    }
})->with([UserRoleEnum::Contributor, UserRoleEnum::Admin]);
