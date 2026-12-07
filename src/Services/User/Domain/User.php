<?php

declare(strict_types=1);

namespace App\Services\User\Domain;

use App\Services\User\Domain\Dto\UserDto;
use App\Services\User\Infrastructure\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use SensitiveParameter;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'site_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 254, unique: true)]
        private string $email,
        #[ORM\Column(length: 255)]
        #[SensitiveParameter]
        private string $passwordHash,
        #[ORM\Column(length: 32, enumType: UserRoleEnum::class)]
        private UserRoleEnum $role = UserRoleEnum::User,
    ) {
        $this->email = self::normalizeEmail(email: $email);
    }

    public static function make(UserDto $data): self
    {
        return new self(email: $data->email, passwordHash: $data->passwordHash, role: $data->role);
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        return [$this->role->value];
    }

    public function hasPermission(UserPermissionEnum $permission): bool
    {
        return in_array($permission, $this->role->permissions(), true);
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function replacePasswordHash(#[SensitiveParameter] string $passwordHash): void
    {
        $this->passwordHash = $passwordHash;
    }

    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0" . self::class . "\0passwordHash"] = hash('crc32c', $this->passwordHash);

        return $data;
    }
}
