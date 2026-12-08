<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain;

use App\Services\Playlist\Domain\Dto\PlaylistDto;
use App\Services\Playlist\Domain\Dto\PlaylistEntryDto;
use App\Services\Playlist\Infrastructure\PlaylistRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[ORM\Entity(repositoryClass: PlaylistRepository::class)]
class Playlist
{
    public const string SPOTIFY_PLAYLIST_URL_PATTERN = '~\Ahttps://open\.spotify\.com/playlist/[a-zA-Z0-9]{22}(?:\?[^\s]{1,470})?\z~';

    private const int FIRST_YEAR = 1;
    private const int LAST_YEAR = 9999;
    private const int MAX_SLUG_LENGTH = 100;
    private const string SLUG_DATABASE_DEFAULT = "('playlist-'::text || (gen_random_uuid())::text)";

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(
        length: self::MAX_SLUG_LENGTH,
        unique: true,
        options: ['default' => self::SLUG_DATABASE_DEFAULT],
        columnDefinition: 'VARCHAR(100) DEFAULT ' . self::SLUG_DATABASE_DEFAULT . ' NOT NULL',
    )]
    private string $slug;

    /** @var Collection<int, PlaylistEntry> */
    #[ORM\OneToMany(mappedBy: 'playlist', targetEntity: PlaylistEntry::class, cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $entries;

    public function __construct(
        #[ORM\Column(type: 'text')]
        private string $name,
        #[ORM\Column]
        private int $year,
        ?string $slug = null,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $blurb = null,
        #[ORM\Column(length: 550, nullable: true)]
        private ?string $spotifyPlaylistUrl = null,
    ) {
        self::validateYear(year: $year);
        $this->entries = new ArrayCollection();
        $this->rename(name: $name);
        $this->blurb = self::normalizeBlurb(blurb: $blurb);
        $this->spotifyPlaylistUrl = self::normalizeSpotifyPlaylistUrl(url: $spotifyPlaylistUrl);
        $this->slug = $slug ?? self::suggestSlug(name: $this->name);

        if (strlen($this->slug) > self::MAX_SLUG_LENGTH || preg_match('/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/D', $this->slug) !== 1) {
            throw new InvalidArgumentException('A playlist slug must use lowercase letters, numbers, or single hyphens and underscores, and be at most 100 characters.');
        }
    }

    public static function make(PlaylistDto $data): self
    {
        return new self(
            name: $data->name,
            year: $data->year,
            slug: $data->slug,
            blurb: $data->blurb,
            spotifyPlaylistUrl: $data->spotifyPlaylistUrl,
        );
    }

    public static function suggestSlug(string $name, int $sequence = 1): string
    {
        $nameSlug = (new AsciiSlugger())->slug(string: $name)->lower()->toString();
        $suffix = $sequence === 1 ? '' : sprintf('-%d', $sequence);
        $stem = rtrim(substr($nameSlug, 0, self::MAX_SLUG_LENGTH - strlen($suffix)), '-');

        return ($stem === '' ? 'playlist' : $stem) . $suffix;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function getBlurb(): ?string
    {
        return $this->blurb;
    }

    public function getSpotifyPlaylistUrl(): ?string
    {
        return $this->spotifyPlaylistUrl;
    }

    public function updateDetails(PlaylistDto $data): void
    {
        self::validateYear(year: $data->year);
        $spotifyPlaylistUrl = self::normalizeSpotifyPlaylistUrl(url: $data->spotifyPlaylistUrl);
        $this->rename(name: $data->name);
        $this->year = $data->year;
        $this->blurb = self::normalizeBlurb(blurb: $data->blurb);
        $this->spotifyPlaylistUrl = $spotifyPlaylistUrl;
    }

    private static function validateYear(int $year): void
    {
        if ($year < self::FIRST_YEAR || $year > self::LAST_YEAR) {
            throw new InvalidArgumentException('A playlist year must be between 1 and 9999.');
        }
    }

    private static function normalizeSpotifyPlaylistUrl(?string $url): ?string
    {
        $url = trim($url ?? '');

        if ($url === '') {
            return null;
        }

        if (preg_match(self::SPOTIFY_PLAYLIST_URL_PATTERN, $url) !== 1) {
            throw new InvalidArgumentException('Enter a Spotify playlist URL from open.spotify.com.');
        }

        return $url;
    }

    private static function normalizeBlurb(?string $blurb): ?string
    {
        $blurb = trim($blurb ?? '');

        return $blurb === '' ? null : $blurb;
    }

    public function addTrack(Track $track): PlaylistEntry
    {
        $lastEntry = $this->entries->last();
        $position = $lastEntry === false ? 1 : $lastEntry->getPosition() + 1;
        $entry = PlaylistEntry::make(data: new PlaylistEntryDto(playlist: $this, track: $track, position: $position));
        $this->entries->add($entry);

        return $entry;
    }

    public function removeEntry(PlaylistEntry $entry): void
    {
        $this->entries->removeElement(element: $entry);
    }

    /** @return list<PlaylistEntry> */
    public function getEntries(): array
    {
        return array_values($this->entries->toArray());
    }

    /** @return list<Track> */
    public function getTracks(): array
    {
        return array_values($this->entries->map(
            static fn (PlaylistEntry $entry): Track => $entry->getTrack(),
        )->toArray());
    }

    public function rename(string $name): void
    {
        $name = trim($name);

        if ($name === '') {
            throw new InvalidArgumentException('A playlist name must not be blank.');
        }

        $this->name = $name;
    }
}
