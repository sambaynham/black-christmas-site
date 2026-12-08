<?php

declare(strict_types=1);

namespace App\Services\User\Domain;

use App\Services\User\Domain\Dto\ContributorInvitationDto;
use App\Services\User\Infrastructure\ContributorInvitationRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ContributorInvitationRepository::class)]
class ContributorInvitation
{
    private const string PENDING = 'Pending';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    private function __construct(
        #[ORM\Column(length: 254)]
        private string $email,
        #[ORM\Column(length: 64, unique: true)]
        private string $codeHash,
        #[ORM\Column]
        private DateTimeImmutable $expiresAt,
        #[ORM\Column(nullable: true)]
        private ?DateTimeImmutable $redeemedAt = null,
        #[ORM\Column(nullable: true)]
        private ?DateTimeImmutable $revokedAt = null,
    ) {
    }

    public static function make(ContributorInvitationDto $data): self
    {
        return new self(
            email: User::normalizeEmail(email: $data->email),
            codeHash: $data->codeHash,
            expiresAt: $data->expiresAt,
        );
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function status(DateTimeImmutable $now): string
    {
        return match (true) {
            $this->redeemedAt !== null => 'Used',
            $this->revokedAt !== null => 'Revoked',
            $this->expiresAt <= $now => 'Expired',
            default => self::PENDING,
        };
    }

    public function redeem(DateTimeImmutable $now): bool
    {
        if ($this->status(now: $now) !== self::PENDING) {
            return false;
        }

        $this->redeemedAt = $now;

        return true;
    }

    public function revoke(DateTimeImmutable $now): bool
    {
        if ($this->status(now: $now) !== self::PENDING) {
            return false;
        }

        $this->revokedAt = $now;

        return true;
    }
}
