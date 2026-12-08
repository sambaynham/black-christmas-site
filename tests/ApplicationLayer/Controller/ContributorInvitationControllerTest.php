<?php

declare(strict_types=1);

use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Service\Interfaces\UserServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

uses(WebTestCase::class);

it('issues, redeems and revokes email-bound contributor invitations', function (): void {
    $browser = self::createClient(server: ['REMOTE_ADDR' => sprintf('198.18.%d.%d', random_int(0, 255), random_int(1, 254))]);
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $suffix = bin2hex(random_bytes(8));
    $invitee = $suffix . '@example.com';
    $admin = $container->get(id: UserServiceInterface::class)->createUser(
        email: 'admin-' . $invitee,
        password: bin2hex(random_bytes(24)),
        role: UserRoleEnum::Admin,
    );
    $password = bin2hex(random_bytes(24));
    $manage = '/manage/invitations';

    try {
        $browser->request('GET', $manage);
        self::assertResponseRedirects('/login');
        $browser->loginUser($admin);
        $page = $browser->request('GET', '/manage/playlists');
        $page = $browser->click($page->filter('#manage-contributor-invitations')->link());
        $page = $browser->submit($page->filter('#contributor-invitation-submit')->form(['form[email]' => $invitee]));
        self::assertResponseIsSuccessful();
        expect($browser->getResponse()->headers->get('Cache-Control'))->toContain('no-store');
        $code = $page->filter('#contributor-invitation-code')->attr('value');
        $invitation = $connection->fetchAssociative(
            query: 'SELECT id, code_hash FROM contributor_invitation WHERE email = ?',
            params: [$invitee],
        );
        expect($invitation['code_hash'])->toBe(hash('sha256', $code));
        $id = $invitation['id'];
        $page = $browser->request('GET', $manage);
        expect($page->filter('#contributor-invitation-code')->count())->toBe(0)
            ->and($page->filter('#contributor-invitation-status-' . $id)->text())->toBe('Pending');

        $browser->restart();
        $page = $browser->request('GET', '/register');
        $data = [
            'form[email]' => 'wrong-' . $invitee,
            'form[code]' => $code,
            'form[password][first]' => $password,
            'form[password][second]' => $password,
        ];
        $page = $browser->submit($page->filter('#contributor-registration-submit')->form($data));
        self::assertResponseStatusCodeSame(422);

        $data['form[email]'] = strtoupper($invitee);
        $browser->submit($page->filter('#contributor-registration-submit')->form($data));
        self::assertResponseRedirects('/login', 303);
        $page = $browser->followRedirect();
        expect($page->filter('#contributor-registered-1')->count())->toBe(1);
        $browser->submit($page->filter('#user-login-submit')->form(['_username' => $invitee, '_password' => $password]));
        self::assertResponseRedirects('/account');
        $browser->request('GET', $manage);
        self::assertResponseStatusCodeSame(403);
        $browser->request('POST', $manage, ['form' => ['email' => $invitee]]);
        self::assertResponseStatusCodeSame(403);
        expect($connection->fetchOne(query: 'SELECT role FROM site_user WHERE email = ?', params: [$invitee]))
            ->toBe(UserRoleEnum::Contributor->value);

        $browser->restart();
        $page = $browser->request('GET', '/register');
        $browser->submit($page->filter('#contributor-registration-submit')->form($data));
        self::assertResponseStatusCodeSame(422);

        $browser->loginUser($admin);
        $page = $browser->request('GET', $manage);
        expect($page->filter('#contributor-invitation-status-' . $id)->text())->toBe('Used');
        $page = $browser->submit($page->filter('#contributor-invitation-submit')->form(['form[email]' => 'revoked-' . $invitee]));
        $revokedCode = $page->filter('#contributor-invitation-code')->attr('value');
        $revokedId = $connection->fetchOne(
            query: 'SELECT id FROM contributor_invitation WHERE email = ?',
            params: ['revoked-' . $invitee],
        );
        $browser->request('POST', sprintf('/manage/invitations/%d/revoke', $revokedId));
        self::assertResponseStatusCodeSame(403);
        $page = $browser->request('GET', $manage);
        $browser->submit($page->filter('#contributor-invitation-revoke-' . $revokedId)->form());
        self::assertResponseRedirects($manage, 303);
        $page = $browser->followRedirect();
        expect($page->filter('#contributor-invitation-status-' . $revokedId)->text())->toBe('Revoked');

        $browser->restart();
        $page = $browser->request('GET', '/register');
        $data['form[email]'] = 'revoked-' . $invitee;
        $data['form[code]'] = $revokedCode;
        $browser->submit($page->filter('#contributor-registration-submit')->form($data));
        self::assertResponseStatusCodeSame(422);
    } finally {
        foreach ([$invitee, 'revoked-' . $invitee] as $email) {
            $connection->delete(table: 'contributor_invitation', criteria: ['email' => $email]);
            $connection->delete(table: 'site_user', criteria: ['email' => $email]);
        }
        $connection->delete(table: 'site_user', criteria: ['id' => $admin->getId()]);
    }
});
