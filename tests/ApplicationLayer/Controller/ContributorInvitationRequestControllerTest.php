<?php

declare(strict_types=1);

use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Service\Interfaces\UserServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

uses(WebTestCase::class);

it('queues requests for admins, issues a code on approval and blocks denied email addresses', function (): void {
    $browser = self::createClient(server: ['REMOTE_ADDR' => sprintf('198.19.%d.%d', random_int(0, 255), random_int(1, 254))]);
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $suffix = bin2hex(random_bytes(8));
    $approved = 'approved-' . $suffix . '@example.com';
    $denied = 'denied-' . $suffix . '@example.com';
    $accounts = $container->get(id: UserServiceInterface::class);
    $admin = $accounts->createUser(email: 'admin-' . $approved, password: bin2hex(random_bytes(24)), role: UserRoleEnum::Admin);
    $contributor = $accounts->createUser(
        email: 'contributor-' . $approved,
        password: bin2hex(random_bytes(24)),
        role: UserRoleEnum::Contributor,
    );
    $public = '/request-invitation';
    $dashboard = '/manage/invitations';

    try {
        $page = $browser->request('GET', '/login');
        $page = $browser->click($page->filter('#user-login-request-invitation')->link());
        foreach ([$approved, strtoupper($approved), $denied] as $email) {
            $browser->submit($page->filter('#invitation-request-submit')->form(['form[email]' => $email]));
            self::assertResponseRedirects($public, 303);
            $page = $browser->followRedirect();
            expect($page->filter('#invitation-request-confirmation-1')->count())->toBe(1);
        }

        $approvedId = $connection->fetchOne(
            query: 'SELECT id FROM contributor_invitation_request WHERE email = ?',
            params: [$approved],
        );
        $deniedId = $connection->fetchOne(
            query: 'SELECT id FROM contributor_invitation_request WHERE email = ?',
            params: [$denied],
        );
        expect($approvedId)->not->toBeFalse()->and($deniedId)->not->toBeFalse();
        $approveUrl = sprintf('%s/requests/%d/approve', $dashboard, $approvedId);
        $browser->request('POST', $approveUrl);
        self::assertResponseRedirects('/login');

        $browser->loginUser($contributor);
        $browser->request('GET', $dashboard);
        self::assertResponseStatusCodeSame(403);
        $browser->request('POST', $approveUrl);
        self::assertResponseStatusCodeSame(403);

        $browser->loginUser($admin);
        $browser->request('POST', $approveUrl);
        self::assertResponseStatusCodeSame(403);
        $page = $browser->request('GET', $dashboard);
        expect($page->filter('#contributor-invitation-request-' . $approvedId)->text())->toContain($approved);
        $approval = $page->filter('#contributor-invitation-request-approve-' . $approvedId)->form();
        $page = $browser->submit($approval);
        self::assertResponseIsSuccessful();
        $approvedCode = $page->filter('#contributor-invitation-code')->attr('value');
        expect($connection->fetchOne(
            query: 'SELECT code_hash FROM contributor_invitation WHERE email = ?',
            params: [$approved],
        ))->toBe(hash('sha256', $approvedCode))
            ->and($page->filter('#contributor-invitation-request-' . $approvedId)->count())->toBe(0);
        $browser->submit($approval);
        self::assertResponseStatusCodeSame(404);

        $page = $browser->request('GET', $dashboard);
        $page = $browser->submit($page->filter('#contributor-invitation-submit')->form(['form[email]' => $denied]));
        $oldCode = $page->filter('#contributor-invitation-code')->attr('value');
        $browser->submit($page->filter('#contributor-invitation-request-deny-' . $deniedId)->form());
        self::assertResponseRedirects($dashboard, 303);
        $page = $browser->followRedirect();
        expect($page->filter('#contributor-invitation-blocked-' . $deniedId)->text())->toBe($denied)
            ->and($page->filter('#contributor-invitation-request-' . $deniedId)->count())->toBe(0);

        $page = $browser->submit($page->filter('#contributor-invitation-submit')->form(['form[email]' => strtoupper($denied)]));
        self::assertResponseStatusCodeSame(422);
        expect($page->filter('#contributor-invitation-form')->text())->toContain('This email address is blocked.')
            ->and($page->filter('#contributor-invitation-code')->count())->toBe(0);

        $browser->restart();
        $page = $browser->request('GET', $public);
        $browser->submit($page->filter('#invitation-request-submit')->form(['form[email]' => strtoupper($denied)]));
        self::assertResponseRedirects($public, 303);
        $page = $browser->followRedirect();
        expect($page->filter('#invitation-request-confirmation-1')->count())->toBe(1);
        expect($connection->fetchOne(
            query: "SELECT status FROM contributor_invitation_request WHERE email = ?",
            params: [$denied],
        ))->toBe('denied');

        $page = $browser->request('GET', '/register');
        $password = bin2hex(random_bytes(24));
        $registration = [
            'form[email]' => $denied,
            'form[code]' => $oldCode,
            'form[password][first]' => $password,
            'form[password][second]' => $password,
        ];
        $page = $browser->submit($page->filter('#contributor-registration-submit')->form($registration));
        self::assertResponseStatusCodeSame(422);
        $registration['form[email]'] = $approved;
        $registration['form[code]'] = $approvedCode;
        $browser->submit($page->filter('#contributor-registration-submit')->form($registration));
        self::assertResponseRedirects('/login', 303);
    } finally {
        foreach ([$approved, $denied] as $email) {
            $connection->delete(table: 'contributor_invitation_request', criteria: ['email' => $email]);
            $connection->delete(table: 'contributor_invitation', criteria: ['email' => $email]);
            $connection->delete(table: 'site_user', criteria: ['email' => $email]);
        }
        foreach ([$admin, $contributor] as $user) {
            $connection->delete(table: 'site_user', criteria: ['id' => $user->getId()]);
        }
    }
});
