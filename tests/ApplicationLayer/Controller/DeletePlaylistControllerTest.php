<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Service\Interfaces\UserServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

uses(WebTestCase::class);

it('deletes a playlist only after confirmation and purges the selected catalogue tracks only when requested', function (bool $purge): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $suffix = bin2hex(random_bytes(8));
    $email = sprintf('playlist-delete-%s@example.com', $suffix);
    $admin = $container->get(id: UserServiceInterface::class)->createUser(
        email: $email,
        password: bin2hex(random_bytes(24)),
        role: UserRoleEnum::Admin,
    );
    $service = $container->get(id: PlaylistServiceInterface::class);
    $artist = $service->createArtist(name: 'Artist ' . $suffix);
    $album = $service->createAlbum(
        name: 'Album ' . $suffix,
        albumUri: 'spotify:album:0123456789ABCDEFGHIJKL',
        releaseDate: new DateTimeImmutable('1994-11-01'),
    );
    $shared = $service->createTrack(name: 'Shared track ' . $suffix, artist: $artist, album: $album);
    $exclusive = $service->createTrack(name: 'Exclusive track ' . $suffix, artist: $artist, album: $album);
    $unrelated = $service->createTrack(name: 'Unrelated track ' . $suffix, artist: $artist, album: $album);
    $playlist = $service->createPlaylist(name: 'Delete playlist ' . $suffix, year: 2026);
    $other = $service->createPlaylist(name: 'Keep playlist ' . $suffix, year: 2025);
    $service->createPlaylistEntry(playlist: $playlist, track: $shared);
    $service->createPlaylistEntry(playlist: $playlist, track: $shared);
    $service->createPlaylistEntry(playlist: $playlist, track: $exclusive);
    $service->createPlaylistEntry(playlist: $other, track: $shared);
    $service->createPlaylistEntry(playlist: $other, track: $unrelated);
    $service->createPlaylistEntry(playlist: $other, track: $shared);

    $path = sprintf('/manage/playlists/%s/manage', $playlist->getSlug());

    try {
        $browser->loginUser($admin);
        $page = $browser->request('GET', $path . '?sort=track&direction=desc');
        $page = $browser->click($page->filter('#playlist-admin-delete')->link());
        self::assertResponseIsSuccessful();

        $page = $browser->submit($page->filter('#delete-playlist-cancel')->form());
        self::assertResponseIsSuccessful();
        expect($page->filter('#playlist-sort-track')->ancestors()->first()->attr('aria-sort'))->toBe('descending')
            ->and($page->filter('#playlist-admin-track-rows tr')->count())->toBe(3);

        $page = $browser->click($page->filter('#playlist-admin-delete')->link());
        $page = $browser->submit($page->filter('#delete-playlist-submit')->form(['confirm_removal[purge]' => '1']));
        self::assertResponseStatusCodeSame(422);

        $service = self::getContainer()->get(id: PlaylistServiceInterface::class);
        expect($service->findPlaylist(id: $playlist->getId()))->not->toBeNull()
            ->and($service->findTrack(id: $shared->getId()))->not->toBeNull();

        $browser->request('POST', $path . '/delete', ['confirm_removal' => ['confirm' => '1', 'purge' => '1']]);
        self::assertResponseStatusCodeSame(422);

        $page = $browser->request('GET', $path . '/delete');
        $confirm = $page->filter('#delete-playlist-submit')->form(['confirm_removal[confirm]' => '1']);
        if ($purge) {
            $confirm['confirm_removal[purge]']->tick();
        }
        $browser->submit($confirm);
        self::assertResponseRedirects('/manage/playlists', 303);
        $page = $browser->followRedirect();

        $service = self::getContainer()->get(id: PlaylistServiceInterface::class);
        $remainingTracks = $service->findPlaylist(id: $other->getId())->getTracks();
        expect($page->filter('#playlist-deleted-1')->count())->toBe(1)
            ->and($service->findPlaylist(id: $playlist->getId()))->toBeNull()
            ->and($service->findTrack(id: $shared->getId()) === null)->toBe($purge)
            ->and($service->findTrack(id: $exclusive->getId()) === null)->toBe($purge)
            ->and(array_map(static fn (Track $track): ?int => $track->getId(), $remainingTracks))
            ->toBe($purge ? [$unrelated->getId()] : [$shared->getId(), $unrelated->getId(), $shared->getId()])
            ->and($service->findArtist(id: $artist->getId()))->not->toBeNull()
            ->and($service->findAlbum(id: $album->getId()))->not->toBeNull();
    } finally {
        $connection = self::getContainer()->get(id: EntityManagerInterface::class)->getConnection();
        $connection->delete(table: 'playlist', criteria: ['id' => $playlist->getId()]);
        $connection->delete(table: 'playlist', criteria: ['id' => $other->getId()]);
        $connection->delete(table: 'track', criteria: ['id' => $shared->getId()]);
        $connection->delete(table: 'track', criteria: ['id' => $exclusive->getId()]);
        $connection->delete(table: 'track', criteria: ['id' => $unrelated->getId()]);
        $connection->delete(table: 'album', criteria: ['id' => $album->getId()]);
        $connection->delete(table: 'artist', criteria: ['id' => $artist->getId()]);
        $connection->delete(table: 'site_user', criteria: ['email' => $email]);
    }
})->with(['keep catalogue tracks' => [false], 'purge catalogue tracks' => [true]]);
