<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain;

use DateTimeImmutable;
use App\Services\Playlist\Domain\Dto\AlbumDto;
use App\Services\Playlist\Infrastructure\AlbumRepository;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

#[ORM\Entity(repositoryClass: AlbumRepository::class)]
class Album
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(type: 'text')]
        private string $name,
        #[ORM\Column(type: 'text')]
        private string $albumUri,
        #[ORM\Column(type: 'date_immutable')]
        private DateTimeImmutable $releaseDate,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $imageUrl = null,
        #[ORM\Column(length: 5, enumType: ReleaseDatePrecisionEnum::class, options: ['default' => 'day'])]
        private ReleaseDatePrecisionEnum $releaseDatePrecision = ReleaseDatePrecisionEnum::Day,
    ) {
        $this->rename(name: $name);
        $this->releaseDate = $releaseDate->setTime(hour: 0, minute: 0);

        $this->albumUri = trim($albumUri);

        if ($this->albumUri === '') {
            throw new InvalidArgumentException('An album URI must not be blank.');
        }
    }

    public static function make(AlbumDto $data): self
    {
        return new self(
            name: $data->name,
            albumUri: $data->albumUri,
            releaseDate: $data->releaseDate,
            imageUrl: $data->imageUrl,
            releaseDatePrecision: $data->releaseDatePrecision,
        );
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getAlbumUri(): string
    {
        return $this->albumUri;
    }

    public function getReleaseDate(): DateTimeImmutable
    {
        return $this->releaseDate;
    }

    public function getImageUrl(): ?string
    {
        return $this->imageUrl;
    }

    public function getReleaseDatePrecision(): ReleaseDatePrecisionEnum
    {
        return $this->releaseDatePrecision;
    }

    public function fillMissingImageUrl(?string $imageUrl): void
    {
        $this->imageUrl ??= $imageUrl;
    }

    public function rename(string $name): void
    {
        $name = trim($name);

        if ($name === '') {
            throw new InvalidArgumentException('An album name must not be blank.');
        }

        $this->name = $name;
    }
}
