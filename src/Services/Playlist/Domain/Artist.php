<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain;

use App\Services\Playlist\Domain\Dto\ArtistDto;
use App\Services\Playlist\Infrastructure\ArtistRepository;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

#[ORM\Entity(repositoryClass: ArtistRepository::class)]
class Artist
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(type: 'text')]
        private string $name,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $spotifyArtistUri = null,
    ) {
        $this->rename(name: $name);
    }

    public static function make(ArtistDto $data): self
    {
        return new self(
            name: $data->name,
            spotifyArtistUri: $data->spotifyArtistUri,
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

    public function getSpotifyArtistUri(): ?string
    {
        return $this->spotifyArtistUri;
    }

    public function fillMissingSpotifyArtistUri(?string $uri): void
    {
        $this->spotifyArtistUri ??= $uri;
    }

    public function rename(string $name): void
    {
        $name = trim($name);

        if ($name === '') {
            throw new InvalidArgumentException('An artist name must not be blank.');
        }

        $this->name = $name;
    }
}
