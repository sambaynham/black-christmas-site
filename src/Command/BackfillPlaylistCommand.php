<?php

declare(strict_types=1);

namespace App\Command;

use App\Services\Playlist\Domain\Dto\PlaylistDto;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:playlist:backfill', description: 'Create a past Black Christmas playlist from an existing playlist.')]
final class BackfillPlaylistCommand extends Command
{
    public function __construct(private readonly PlaylistServiceInterface $playlists)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('source', InputArgument::REQUIRED, 'Slug of the source playlist');
        $this->addArgument('year', InputArgument::REQUIRED, 'Year of the playlist to create');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle(input: $input, output: $output);
        $sourceSlug = (string) $input->getArgument(name: 'source');
        $source = $this->playlists->findPlaylistBySlug(slug: $sourceSlug);

        if ($source === null) {
            $io->error(sprintf('No playlist has the slug "%s".', $sourceSlug));

            return Command::INVALID;
        }

        $year = filter_var($input->getArgument(name: 'year'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => $source->getYear() - 1],
        ]);

        if ($year === false) {
            $io->error(sprintf('Enter a year earlier than the source playlist year (%d).', $source->getYear()));

            return Command::INVALID;
        }

        $slug = (string) $year;
        if ($this->playlists->findPlaylistBySlug(slug: $slug) !== null) {
            $io->error(sprintf('The playlist slug "%s" is already in use.', $slug));

            return Command::INVALID;
        }

        try {
            $playlist = $this->playlists->backfillPlaylist(source: $source, target: new PlaylistDto(
                name: sprintf('Black Christmas %d', $year),
                year: $year,
                slug: $slug,
            ));
        } catch (UniqueConstraintViolationException) {
            $io->error(sprintf('The playlist slug "%s" is already in use.', $slug));

            return Command::FAILURE;
        }

        $io->success(sprintf(
            'Created "%s" (slug: %s) with %d tracks.',
            $playlist->getName(),
            $playlist->getSlug(),
            count($playlist->getEntries()),
        ));

        return Command::SUCCESS;
    }
}
