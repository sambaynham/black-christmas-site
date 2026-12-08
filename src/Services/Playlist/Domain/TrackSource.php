<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain;

use App\Services\Playlist\Domain\Dto\TrackSourceDto;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['track_id', 'provider', 'storefront'])]
class TrackSource
{
    public const string GLOBAL_STOREFRONT = '';
    public const string UK_STOREFRONT = 'gb';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    private function __construct(
        #[ORM\ManyToOne(inversedBy: 'sources')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private readonly Track $track,
        #[ORM\Column(length: 24, enumType: TrackSourceProviderEnum::class)]
        private readonly TrackSourceProviderEnum $provider,
        #[ORM\Column(length: 2)]
        private readonly string $storefront,
        #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
        private ?DateTimeImmutable $checkedAt,
        #[ORM\Column(length: 100, nullable: true)]
        private ?string $externalId,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $uri,
    ) {
    }

    public static function make(TrackSourceDto $data): self
    {
        return new self(
            track: $data->track,
            provider: $data->provider,
            storefront: $data->storefront,
            checkedAt: $data->checkedAt,
            externalId: $data->externalId,
            uri: $data->uri,
        );
    }

    public function matches(TrackSourceProviderEnum $provider, string $storefront): bool
    {
        return $this->provider === $provider && $this->storefront === $storefront;
    }

    public function getTrack(): Track
    {
        return $this->track;
    }

    public function getUri(): ?string
    {
        return $this->uri;
    }

    public function refresh(?DateTimeImmutable $checkedAt, ?string $externalId, ?string $uri): void
    {
        $this->checkedAt = $checkedAt;
        $this->externalId = $externalId;
        $this->uri = $uri;
    }
}
