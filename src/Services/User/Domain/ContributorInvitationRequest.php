<?php

declare(strict_types=1);

namespace App\Services\User\Domain;

use App\Services\User\Domain\Dto\ContributorInvitationRequestDto;
use App\Services\User\Infrastructure\ContributorInvitationRequestRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ContributorInvitationRequestRepository::class)]
class ContributorInvitationRequest
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    private function __construct(
        #[ORM\Column(length: 254, unique: true)]
        private string $email,
        #[ORM\Column]
        private DateTimeImmutable $requestedAt,
        #[ORM\Column(length: 16, enumType: ContributorInvitationRequestStatusEnum::class)]
        private ContributorInvitationRequestStatusEnum $status = ContributorInvitationRequestStatusEnum::Pending,
    ) {
    }

    public static function make(ContributorInvitationRequestDto $data): self
    {
        return new self(email: User::normalizeEmail(email: $data->email), requestedAt: $data->requestedAt);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getRequestedAt(): DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function isBlocked(): bool
    {
        return $this->status === ContributorInvitationRequestStatusEnum::Denied;
    }

    public function decide(ContributorInvitationRequestStatusEnum $status): bool
    {
        if ($this->status !== ContributorInvitationRequestStatusEnum::Pending
            || $status === ContributorInvitationRequestStatusEnum::Pending) {
            return false;
        }

        $this->status = $status;

        return true;
    }
}
