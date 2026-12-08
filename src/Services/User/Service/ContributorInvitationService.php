<?php

declare(strict_types=1);

namespace App\Services\User\Service;

use App\Services\User\Domain\Dto\ContributorInvitationDto;
use App\Services\User\Domain\ContributorInvitation;
use App\Services\User\Domain\User;
use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Infrastructure\Interfaces\ContributorInvitationRepositoryInterface;
use App\Services\User\Infrastructure\Interfaces\UserRepositoryInterface;
use App\Services\User\Service\Interfaces\ContributorInvitationServiceInterface;
use App\Services\User\Service\Interfaces\UserServiceInterface;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use SensitiveParameter;

final readonly class ContributorInvitationService implements ContributorInvitationServiceInterface
{
    public function __construct(
        private ContributorInvitationRepositoryInterface $invitations,
        private UserRepositoryInterface $users,
        private UserServiceInterface $accounts,
    ) {
    }

    public function issue(string $email): string
    {
        $code = bin2hex(random_bytes(32));
        $invitation = ContributorInvitation::make(data: new ContributorInvitationDto(
            email: $email,
            codeHash: hash('sha256', $code),
            expiresAt: new DateTimeImmutable('+7 days'),
        ));
        $this->invitations->save(invitation: $invitation);

        return $code;
    }

    public function recent(): array
    {
        return $this->invitations->recent();
    }

    public function register(
        string $email,
        #[SensitiveParameter] string $code,
        #[SensitiveParameter] string $password,
    ): bool {
        $email = User::normalizeEmail(email: $email);
        $codeHash = hash('sha256', $code);

        try {
            return $this->invitations->transactional(operation: function () use ($email, $codeHash, $password): bool {
                $invitation = $this->invitations->lockByEmailAndHash(email: $email, codeHash: $codeHash);

                if ($invitation === null || $this->users->loadUserByIdentifier(identifier: $email) !== null) {
                    return false;
                }

                if (!$invitation->redeem(now: new DateTimeImmutable())) {
                    return false;
                }

                $this->accounts->createUser(email: $email, password: $password, role: UserRoleEnum::Contributor);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    public function revoke(int $id): bool
    {
        return $this->invitations->transactional(operation: function () use ($id): bool {
            $invitation = $this->invitations->lockById(id: $id);

            return $invitation?->revoke(now: new DateTimeImmutable()) ?? false;
        });
    }
}
