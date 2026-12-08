<?php

declare(strict_types=1);

use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Service\Interfaces\UserServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

uses(WebTestCase::class);

it('requires a signed-in user to open the create-playlist form', function (): void {
    $browser = self::createClient();
    $browser->request('GET', '/manage/playlists/create');

    self::assertResponseRedirects('/login');
});

it('rejects a playlist submission from a regular user', function (): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');
    $email = sprintf('playlist-reader-%s@example.com', bin2hex(random_bytes(8)));
    $user = $container->get(id: UserServiceInterface::class)->createUser(
        email: $email,
        password: bin2hex(random_bytes(24)),
    );

    try {
        $browser->loginUser($user);
        $browser->request('POST', '/manage/playlists/create', ['playlist_details' => ['name' => 'Denied', 'year' => '2026']]);

        self::assertResponseStatusCodeSame(403);
    } finally {
        self::getContainer()->get(id: EntityManagerInterface::class)->getConnection()
            ->delete(table: 'site_user', criteria: ['email' => $email]);
    }
});

it('creates a playlist with a slug from the management form', function (UserRoleEnum $role): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $suffix = bin2hex(random_bytes(8));
    $email = sprintf('playlist-creator-%s@example.com', $suffix);
    $name = 'Black Christmas ' . $suffix;
    $slug = 'black-christmas-' . $suffix;
    $blurb = "A winter playlist.\n\nHolly, jolly, melancholy.";
    $user = $container->get(id: UserServiceInterface::class)->createUser(
        email: $email,
        password: bin2hex(random_bytes(24)),
        role: $role,
    );

    try {
        $browser->loginUser($user);
        $page = $browser->request('GET', '/manage/playlists');
        $page = $browser->click($page->filter('#manage-playlists-create')->link());
        self::assertResponseIsSuccessful();
        expect($page->filter('html')->attr('data-bs-theme'))->toBe('light')
            ->and($page->filter('meta[name="color-scheme"]')->attr('content'))->toBe('light')
            ->and($page->filter('#playlist-stylesheet')->attr('href'))->toBe('/build/playlist.css')
            ->and($page->filter('#playlist_details_name.form-control')->count())->toBe(1)
            ->and($page->filter('#create-playlist-submit.btn-primary')->count())->toBe(1);

        $page = $browser->submit($page->filter('#create-playlist-submit')->form([
            'playlist_details[name]' => $name,
            'playlist_details[year]' => '2026.5',
        ]));
        self::assertResponseStatusCodeSame(422);

        $browser->request('POST', '/manage/playlists/create', [
            'playlist_details' => ['name' => $name, 'year' => '2026'],
        ]);
        self::assertResponseStatusCodeSame(422);

        $service = self::getContainer()->get(id: PlaylistServiceInterface::class);
        expect($service->findPlaylistBySlug(slug: $slug))->toBeNull();

        $page = $browser->request('GET', '/manage/playlists/create');
        $page = $browser->submit($page->filter('#create-playlist-submit')->form([
            'playlist_details[name]' => $name,
            'playlist_details[year]' => '2026',
            'playlist_details[spotifyPlaylistUrl]' => 'https://example.com/playlist/0123456789ABCDEFGHIJKL',
        ]));
        self::assertResponseStatusCodeSame(422);

        $browser->submit($page->filter('#create-playlist-submit')->form([
            'playlist_details[name]' => $name,
            'playlist_details[year]' => '2026',
            'playlist_details[blurb]' => $blurb,
            'playlist_details[spotifyPlaylistUrl]' => 'https://open.spotify.com/playlist/0123456789ABCDEFGHIJKL',
        ]));
        self::assertResponseRedirects('/manage/playlists', 303);
        $page = $browser->followRedirect();
        $playlist = self::getContainer()->get(id: PlaylistServiceInterface::class)->findPlaylistBySlug(slug: $slug);

        expect($playlist?->getName())->toBe($name)
            ->and($playlist?->getYear())->toBe(2026)
            ->and($playlist?->getBlurb())->toBe($blurb)
            ->and($playlist?->getSpotifyPlaylistUrl())->toBe('https://open.spotify.com/playlist/0123456789ABCDEFGHIJKL')
            ->and($playlist?->getTracks())->toBe([])
            ->and($page->filter('#playlist-created-1')->text())->toBe('Playlist created.')
            ->and($page->filter(sprintf('#playlist-slug-%d', $playlist->getId()))->text())->toBe($slug);
    } finally {
        $connection = self::getContainer()->get(id: EntityManagerInterface::class)->getConnection();
        $connection->delete(table: 'playlist', criteria: ['name' => $name]);
        $connection->delete(table: 'site_user', criteria: ['email' => $email]);
    }
})->with([UserRoleEnum::Contributor, UserRoleEnum::Admin]);
