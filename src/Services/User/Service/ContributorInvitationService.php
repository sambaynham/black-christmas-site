<?php

declare(strict_types=1);

namespace App\Services\User\Service;

use App\Services\User\Domain\ContributorInvitation;
use App\Services\User\Domain\ContributorInvitationRequest;
use App\Services\User\Domain\ContributorInvitationRequestStatusEnum;
use App\Services\User\Domain\Dto\ContributorInvitationDto;
use App\Services\User\Domain\Dto\ContributorInvitationRequestDto;
use App\Services\User\Domain\Dto\IssuedContributorInvitationDto;
use App\Services\User\Domain\User;
use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Infrastructure\Interfaces\ContributorInvitationRepositoryInterface;
use App\Services\User\Infrastructure\Interfaces\ContributorInvitationRequestRepositoryInterface;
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
        private ContributorInvitationRequestRepositoryInterface $requests,
        private UserRepositoryInterface $users,
        private UserServiceInterface $accounts,
    ) {
    }

    public function issue(string $email): ?IssuedContributorInvitationDto
    {
        $email = User::normalizeEmail(email: $email);

        return $this->invitations->transactional(operation: function () use ($email): ?IssuedContributorInvitationDto {
            if ($this->requests->lockByEmail(email: $email)?->isBlocked()) {
                return null;
            }

            return $this->createInvitation(email: $email);
        });
    }

    public function requestInvitation(string $email): void
    {
        $email = User::normalizeEmail(email: $email);
        if ($this->requests->findByEmail(email: $email) !== null || $this->users->loadUserByIdentifier(identifier: $email) !== null) {
            return;
        }

        try {
            $this->requests->save(request: ContributorInvitationRequest::make(data: new ContributorInvitationRequestDto(
                email: $email,
                requestedAt: new DateTimeImmutable(),
            )));
        } catch (UniqueConstraintViolationException) {
            // A concurrent submission already recorded this email address.
        }
    }

    public function pendingRequests(): array
    {
        return $this->requests->findByStatus(status: ContributorInvitationRequestStatusEnum::Pending);
    }

    public function blockedEmails(): array
    {
        return $this->requests->findByStatus(status: ContributorInvitationRequestStatusEnum::Denied);
    }

    public function approveRequest(int $id): ?IssuedContributorInvitationDto
    {
        return $this->invitations->transactional(operation: function () use ($id): ?IssuedContributorInvitationDto {
            $request = $this->requests->lockById(id: $id);
            if ($request === null || !$request->decide(status: ContributorInvitationRequestStatusEnum::Approved)) {
                return null;
            }

            return $this->createInvitation(email: $request->getEmail());
        });
    }

    public function denyRequest(int $id): bool
    {
        return $this->invitations->transactional(operation: function () use ($id): bool {
            $request = $this->requests->lockById(id: $id);

            return $request?->decide(status: ContributorInvitationRequestStatusEnum::Denied) ?? false;
        });
    }

    private function createInvitation(string $email): IssuedContributorInvitationDto
    {
        $code = bin2hex(random_bytes(32));
        $invitation = ContributorInvitation::make(data: new ContributorInvitationDto(
            email: $email,
            codeHash: hash('sha256', $code),
            expiresAt: new DateTimeImmutable('+7 days'),
        ));
        $this->invitations->save(invitation: $invitation);

        return new IssuedContributorInvitationDto(email: $email, code: $code);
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
                if ($this->requests->lockByEmail(email: $email)?->isBlocked()) {
                    return false;
                }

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
