<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\Dto\PlaylistDto;
use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Service\Interfaces\UserServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

uses(WebTestCase::class);

it('denies contributors access to admin views and mutations', function (): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');
    $email = sprintf('playlist-contributor-%s@example.com', bin2hex(random_bytes(8)));
    $user = $container->get(id: UserServiceInterface::class)->createUser(
        email: $email,
        password: bin2hex(random_bytes(24)),
        role: UserRoleEnum::Contributor,
    );

    try {
        $browser->loginUser($user);
        $browser->request('GET', '/manage/playlists/test/manage');
        self::assertResponseStatusCodeSame(403);
        $browser->request('GET', '/manage/playlists/test/manage/clone');
        self::assertResponseStatusCodeSame(403);
        $browser->request('POST', '/manage/playlists/test/manage/clone');
        self::assertResponseStatusCodeSame(403);
        $browser->request('POST', '/manage/playlists/test/manage/entries/1/edit');
        self::assertResponseStatusCodeSame(403);
        $browser->request('POST', '/manage/playlists/test/manage/entries/1/delete');
        self::assertResponseStatusCodeSame(403);
        $browser->request('GET', '/manage/playlists/test/manage/delete');
        self::assertResponseStatusCodeSame(403);
        $browser->request('POST', '/manage/playlists/test/manage/delete');
        self::assertResponseStatusCodeSame(403);
    } finally {
        self::getContainer()->get(id: EntityManagerInterface::class)->getConnection()
            ->delete(table: 'site_user', criteria: ['email' => $email]);
    }
});

it('confirms removals and can purge a shared track from every playlist', function (): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');
    $suffix = bin2hex(random_bytes(8));
    $email = sprintf('playlist-admin-%s@example.com', $suffix);
    $user = $container->get(id: UserServiceInterface::class)->createUser(
        email: $email,
        password: bin2hex(random_bytes(24)),
        role: UserRoleEnum::Admin,
    );
    $service = $container->get(id: PlaylistServiceInterface::class);
    $artist = $service->createArtist(name: 'Artist ' . $suffix);
    $zebra = $service->createTrack(name: 'Zebra ' . $suffix, artist: $artist, durationMs: 90000);
    $alpine = $service->createTrack(name: 'Alpine ' . $suffix, artist: $artist, durationMs: 150000);
    $playlist = $service->createPlaylist(name: 'Admin View ' . $suffix, year: 2026);
    $otherPlaylist = $service->createPlaylist(name: 'Shared Track ' . $suffix, year: 2025);
    $first = $service->createPlaylistEntry(playlist: $playlist, track: $zebra);
    $second = $service->createPlaylistEntry(playlist: $playlist, track: $alpine);
    $otherEntry = $service->createPlaylistEntry(playlist: $otherPlaylist, track: $alpine);
    $otherRepeat = $service->createPlaylistEntry(playlist: $otherPlaylist, track: $alpine);
    $otherUnrelated = $service->createPlaylistEntry(playlist: $otherPlaylist, track: $zebra);
    $path = sprintf('/manage/playlists/%s/manage', $playlist->getSlug());

    try {
        $browser->loginUser($user);
        $page = $browser->request('GET', '/manage/playlists');
        $manageLink = $page->filter(sprintf('#playlist-admin-view-%d', $playlist->getId()));
        expect($manageLink->text())->toBe('Manage Playlist')
            ->and($manageLink->attr('href'))->toBe($path);
        $page = $browser->click($manageLink->link());
        self::assertResponseIsSuccessful();
        expect($page->filter('#playlist-admin-public-view')->attr('href'))->toBe('/playlists/' . $playlist->getSlug())
            ->and($page->filter('#playlist-stylesheet')->attr('href'))->toBe('/build/playlist.css');
        expect($page->filter('#playlist-admin-track-rows tr')->extract(['id']))
            ->toBe(['playlist-entry-' . $first->getId(), 'playlist-entry-' . $second->getId()]);

        $page = $browser->click($page->filter('#playlist-sort-track')->link());
        expect($page->filter('#playlist-admin-track-rows tr')->extract(['id']))
            ->toBe(['playlist-entry-' . $second->getId(), 'playlist-entry-' . $first->getId()]);

        $page = $browser->click($page->filter('#playlist-sort-track')->link());
        expect($page->filter('#playlist-admin-track-rows tr')->extract(['id']))
            ->toBe(['playlist-entry-' . $first->getId(), 'playlist-entry-' . $second->getId()]);

        $page = $browser->click($page->filter(sprintf('#playlist-edit-%d', $second->getId()))->link());
        self::assertResponseIsSuccessful();
        $browser->submit($page->filter('#playlist-edit-track-save')->form([
            'edit_playlist_track[name]' => 'Edited Alpine ' . $suffix,
            'edit_playlist_track[durationMs]' => '170000',
        ]));
        self::assertResponseRedirects($path, 303);
        $page = $browser->followRedirect();
        expect($page->filter('#playlist-admin-status-1')->text())->toBe('Track updated.');

        $browser->request('POST', sprintf('%s/entries/%d/delete', $path, $otherEntry->getId()));
        self::assertResponseStatusCodeSame(404);
        $deletePath = sprintf('%s/entries/%d/delete', $path, $second->getId());
        $browser->request('POST', $deletePath, ['confirm_removal' => ['confirm' => '1']]);
        self::assertResponseStatusCodeSame(422);

        $page = $browser->request('GET', $path . '?sort=track&direction=asc');
        $page = $browser->submit($page->filter(sprintf('#playlist-delete-%d', $second->getId()))->form());
        self::assertResponseIsSuccessful();
        expect($page->filter('#remove-playlist-track')->count())->toBe(1);

        $page = $browser->submit($page->filter('#remove-playlist-track-cancel')->form());
        self::assertResponseIsSuccessful();
        expect($page->filter('#playlist-admin-track-rows tr')->extract(['id']))
            ->toBe(['playlist-entry-' . $second->getId(), 'playlist-entry-' . $first->getId()]);

        $page = $browser->submit($page->filter(sprintf('#playlist-delete-%d', $second->getId()))->form());
        $page = $browser->submit($page->filter('#remove-playlist-track-submit')->form(['confirm_removal[purge]' => '1']));
        self::assertResponseStatusCodeSame(422);
        $service = self::getContainer()->get(id: PlaylistServiceInterface::class);
        expect($service->findPlaylistEntry(id: $second->getId()))->not->toBeNull()
            ->and($service->findPlaylistEntry(id: $otherEntry->getId()))->not->toBeNull();

        $page = $browser->request('GET', $deletePath . '?sort=track&direction=asc');
        $browser->submit($page->filter('#remove-playlist-track-submit')->form(['confirm_removal[confirm]' => '1']));
        self::assertResponseRedirects($path . '?sort=track&direction=asc', 303);
        $page = $browser->followRedirect();
        expect($page->filter('#playlist-admin-track-rows tr')->extract(['id']))
            ->toBe(['playlist-entry-' . $first->getId()]);

        $service = self::getContainer()->get(id: PlaylistServiceInterface::class);
        expect($service->findPlaylistEntry(id: $second->getId()))->toBeNull()
            ->and($service->findPlaylistEntry(id: $otherEntry->getId())?->getTrack()->getName())->toBe('Edited Alpine ' . $suffix)
            ->and($service->findTrack(id: $alpine->getId())?->getDurationMs())->toBe(170000);

        $readded = $service->createPlaylistEntry(
            playlist: $service->findPlaylist(id: $playlist->getId()),
            track: $service->findTrack(id: $alpine->getId()),
        );
        $otherPath = sprintf('/manage/playlists/%s/manage', $otherPlaylist->getSlug());
        $page = $browser->request('GET', sprintf('%s/entries/%d/delete', $otherPath, $otherEntry->getId()));
        $browser->submit($page->filter('#remove-playlist-track-submit')->form([
            'confirm_removal[confirm]' => '1',
            'confirm_removal[purge]' => '1',
        ]));
        self::assertResponseRedirects($otherPath, 303);
        $browser->followRedirect();

        $service = self::getContainer()->get(id: PlaylistServiceInterface::class);
        expect($service->findTrack(id: $alpine->getId()))->toBeNull()
            ->and($service->findPlaylistEntry(id: $otherEntry->getId()))->toBeNull()
            ->and($service->findPlaylistEntry(id: $otherRepeat->getId()))->toBeNull()
            ->and($service->findPlaylistEntry(id: $readded->getId()))->toBeNull()
            ->and($service->findPlaylistEntry(id: $otherUnrelated->getId()))->not->toBeNull()
            ->and($service->findTrack(id: $zebra->getId()))->not->toBeNull();
    } finally {
        $connection = self::getContainer()->get(id: EntityManagerInterface::class)->getConnection();
        $connection->delete(table: 'playlist', criteria: ['id' => $playlist->getId()]);
        $connection->delete(table: 'playlist', criteria: ['id' => $otherPlaylist->getId()]);
        $connection->delete(table: 'track', criteria: ['id' => $zebra->getId()]);
        $connection->delete(table: 'track', criteria: ['id' => $alpine->getId()]);
        $connection->delete(table: 'artist', criteria: ['id' => $artist->getId()]);
        $connection->delete(table: 'site_user', criteria: ['email' => $email]);
    }
});

it('edits the playlist details and clears an optional blurb without changing the slug', function (): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');
    $suffix = bin2hex(random_bytes(8));
    $email = sprintf('playlist-editor-%s@example.com', $suffix);
    $user = $container->get(id: UserServiceInterface::class)->createUser(
        email: $email,
        password: bin2hex(random_bytes(24)),
        role: UserRoleEnum::Admin,
    );
    $playlist = $container->get(id: PlaylistServiceInterface::class)->createPlaylist(name: 'Playlist ' . $suffix, year: 2026);
    $path = sprintf('/manage/playlists/%s/manage', $playlist->getSlug());
    $blurb = "An annual playlist.\n\n<script>literal text</script>";

    try {
        $browser->loginUser($user);
        $page = $browser->request('GET', $path);
        $page = $browser->click($page->filter('#playlist-admin-edit')->link());
        self::assertResponseIsSuccessful();
        expect($page->filter('#playlist_details_slug')->count())->toBe(0);

        $browser->submit($page->filter('#edit-playlist-submit')->form([
            'playlist_details[name]' => 'Updated playlist ' . $suffix,
            'playlist_details[year]' => '2027',
            'playlist_details[blurb]' => $blurb,
            'playlist_details[spotifyPlaylistUrl]' => 'https://open.spotify.com/playlist/0123456789ABCDEFGHIJKL',
        ]));
        self::assertResponseRedirects($path, 303);
        $page = $browser->followRedirect();
        expect($page->filter('#playlist-admin-blurb')->text())->toContain('<script>literal text</script>')
            ->and($page->filter('#playlist-admin-blurb script')->count())->toBe(0);

        $service = self::getContainer()->get(id: PlaylistServiceInterface::class);
        $saved = $service->findPlaylistBySlug(slug: $playlist->getSlug());
        expect($saved?->getName())->toBe('Updated playlist ' . $suffix)
            ->and($saved?->getYear())->toBe(2027)
            ->and($saved?->getBlurb())->toBe($blurb)
            ->and($saved?->getSpotifyPlaylistUrl())->toBe('https://open.spotify.com/playlist/0123456789ABCDEFGHIJKL');

        $page = $browser->click($page->filter('#playlist-admin-edit')->link());
        $browser->submit($page->filter('#edit-playlist-submit')->form([
            'playlist_details[blurb]' => '',
            'playlist_details[spotifyPlaylistUrl]' => '',
        ]));
        self::assertResponseRedirects($path, 303);
        $page = $browser->followRedirect();
        $saved = self::getContainer()->get(id: PlaylistServiceInterface::class)
            ->findPlaylistBySlug(slug: $playlist->getSlug());
        expect($page->filter('#playlist-admin-blurb')->count())->toBe(0)
            ->and($saved?->getBlurb())->toBeNull()
            ->and($saved?->getSpotifyPlaylistUrl())->toBeNull();
    } finally {
        $connection = self::getContainer()->get(id: EntityManagerInterface::class)->getConnection();
        $connection->delete(table: 'playlist', criteria: ['id' => $playlist->getId()]);
        $connection->delete(table: 'site_user', criteria: ['email' => $email]);
    }
});

it('clones a playlist with a new name and year while keeping its track order and repetitions', function (): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $suffix = bin2hex(random_bytes(8));
    $email = 'playlist-clone-' . $suffix . '@example.com';
    $admin = $container->get(id: UserServiceInterface::class)->createUser(
        email: $email,
        password: bin2hex(random_bytes(24)),
        role: UserRoleEnum::Admin,
    );
    $playlists = $container->get(id: PlaylistServiceInterface::class);
    $source = $playlists->createPlaylistFromDto(data: new PlaylistDto(
        name: 'Source ' . $suffix,
        year: 2026,
        blurb: 'The original blurb.',
        spotifyPlaylistUrl: 'https://open.spotify.com/playlist/0123456789ABCDEFGHIJKL',
    ));
    $name = 'Cloned ' . $suffix;
    $reserved = $playlists->createPlaylist(name: $name, year: 2025);
    $slug = Playlist::suggestSlug(name: $name, sequence: 2);
    $artist = $playlists->createArtist(name: 'Clone artist ' . $suffix);
    $first = $playlists->createTrack(name: 'Zebra ' . $suffix, artist: $artist);
    $second = $playlists->createTrack(name: 'Alpine ' . $suffix, artist: $artist);
    foreach ([$first, $second, $first] as $track) {
        $playlists->createPlaylistEntry(playlist: $source, track: $track);
    }
    $sourcePath = '/manage/playlists/' . $source->getSlug() . '/manage';
    $targetPath = '/manage/playlists/' . $slug . '/manage';

    try {
        $browser->loginUser($admin);
        $page = $browser->request('GET', $sourcePath . '?sort=track');
        $page = $browser->click($page->filter('#playlist-admin-clone')->link());
        self::assertResponseIsSuccessful();
        expect($page->filter('#clone-playlist-cancel')->attr('href'))->toBe($sourcePath)
            ->and($page->filter('#playlist_details_blurb')->text())->toBe($source->getBlurb())
            ->and($page->filter('#playlist_details_spotifyPlaylistUrl')->attr('value') ?? '')->toBe('');

        $page = $browser->submit($page->filter('#clone-playlist-submit')->form([
            'playlist_details[name]' => $name,
            'playlist_details[year]' => '0',
        ]));
        self::assertResponseStatusCodeSame(422);
        $browser->submit($page->filter('#clone-playlist-submit')->form([
            'playlist_details[name]' => $name,
            'playlist_details[year]' => '2027',
        ]));
        self::assertResponseRedirects($targetPath, 303);
        $page = $browser->followRedirect();
        expect($page->filter('#playlist-admin-status-1')->text())->toBe('Playlist cloned.');

        $playlists = self::getContainer()->get(id: PlaylistServiceInterface::class);
        $cloned = $playlists->findPlaylistBySlug(slug: $slug);
        $original = $playlists->findPlaylistBySlug(slug: $source->getSlug());
        $expectedTracks = [$first->getId(), $second->getId(), $first->getId()];
        expect($cloned?->getName())->toBe($name)
            ->and($cloned?->getYear())->toBe(2027)
            ->and($cloned?->getBlurb())->toBe('The original blurb.')
            ->and($cloned?->getSpotifyPlaylistUrl())->toBeNull()
            ->and(array_map(static fn ($track): ?int => $track->getId(), $cloned->getTracks()))->toBe($expectedTracks)
            ->and($original?->getYear())->toBe(2026)
            ->and(array_map(static fn ($track): ?int => $track->getId(), $original->getTracks()))->toBe($expectedTracks)
            ->and((int) $connection->fetchOne(
                query: 'SELECT COUNT(*) FROM playlist_csv_job WHERE playlist_id = ?',
                params: [$cloned->getId()],
            ))->toBe(1);
    } finally {
        $connection->delete(table: 'playlist', criteria: ['slug' => $slug]);
        $connection->delete(table: 'playlist', criteria: ['id' => $reserved->getId()]);
        $connection->delete(table: 'playlist', criteria: ['id' => $source->getId()]);
        foreach ([$first, $second] as $track) {
            $connection->delete(table: 'track', criteria: ['id' => $track->getId()]);
        }
        $connection->delete(table: 'artist', criteria: ['id' => $artist->getId()]);
        $connection->delete(table: 'site_user', criteria: ['email' => $email]);
    }
});
