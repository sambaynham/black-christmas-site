<?php

declare(strict_types=1);

use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Service\Interfaces\UserServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

uses(WebTestCase::class);

it('requires authentication for the account page', function (): void {
    $browser = self::createClient();
    $browser->request('GET', '/account');

    self::assertResponseRedirects('/login');
});

it('rejects sign-in without a CSRF token', function (): void {
    $browser = self::createClient();
    $browser->request('POST', '/login', [
        '_username' => 'account@example.com',
        '_password' => bin2hex(random_bytes(24)),
    ]);
    self::assertResponseRedirects('/login');

    $page = $browser->followRedirect();

    expect($page->filter('#user-login-error')->count())->toBe(1);
});

it('rejects an incorrect password and signs a user in and out', function (): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $manager = $container->get(id: EntityManagerInterface::class);
    $users = $container->get(id: UserServiceInterface::class);

    expect($manager->getConnection()->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $email = sprintf('browser-%s@example.com', bin2hex(random_bytes(8)));
    $password = bin2hex(random_bytes(24));
    $user = $users->createUser(email: $email, password: $password, role: UserRoleEnum::Contributor);
    expect($user->getPassword())->not->toBe($password);

    try {
        $page = $browser->request('GET', '/login');
        $browser->submit($page->filter('#user-login-submit')->form([
            '_username' => $email,
            '_password' => bin2hex(random_bytes(24)),
        ]));
        $page = $browser->followRedirect();
        expect($page->filter('#user-login-error')->count())->toBe(1);

        $browser->submit($page->filter('#user-login-submit')->form([
            '_username' => strtoupper($email),
            '_password' => $password,
        ]));
        self::assertResponseRedirects('/account');

        $page = $browser->followRedirect();
        self::assertResponseIsSuccessful();
        expect($page->filter('#user-account-email')->text())->toBe($email);

        $browser->submit($page->filter('#user-logout-submit')->form());
        self::assertResponseRedirects('/login');

        $browser->request('GET', '/account');
        self::assertResponseRedirects('/login');
    } finally {
        $connection = self::getContainer()->get(id: EntityManagerInterface::class)->getConnection();
        $connection->delete(table: 'site_user', criteria: ['email' => $email]);
    }
});
