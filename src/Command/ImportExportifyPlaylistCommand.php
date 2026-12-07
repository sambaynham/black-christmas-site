<?php

declare(strict_types=1);

namespace App\Command;

use App\Services\Playlist\Service\Exceptions\InvalidExportifyFileException;
use App\Services\Playlist\Service\Interfaces\PlaylistImportServiceInterface;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:playlist:import', description: 'Add tracks from an Exportify CSV to an existing playlist.')]
final class ImportExportifyPlaylistCommand extends Command
{
    public function __construct(
        private readonly PlaylistServiceInterface $playlists,
        private readonly PlaylistImportServiceInterface $importer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('playlist', InputArgument::REQUIRED, 'Slug or ID of an existing playlist');
        $this->addArgument('csv', InputArgument::REQUIRED, 'Path to the Exportify CSV, or - for standard input');
        $this->addOption('slug', null, InputOption::VALUE_NONE, 'Treat a numeric playlist argument as a slug');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle(input: $input, output: $output);
        $identifier = (string) $input->getArgument(name: 'playlist');
        $id = filter_var($identifier, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 2147483647],
        ]);
        $playlist = $id === false || $input->getOption(name: 'slug')
            ? $this->playlists->findPlaylistBySlug(slug: $identifier)
            : $this->playlists->findPlaylist(id: $id);

        if ($playlist === null) {
            $io->error('Provide the slug or ID of an existing playlist.');

            return Command::INVALID;
        }

        $path = (string) $input->getArgument(name: 'csv');
        if ($path !== '-' && (!is_file($path) || !is_readable($path))) {
            $io->error('The CSV must be a readable file.');

            return Command::INVALID;
        }

        $stream = $path === '-' ? STDIN : @fopen($path, 'rb');
        if ($stream === false) {
            $io->error('The CSV could not be opened.');

            return Command::INVALID;
        }

        try {
            $result = $this->importer->import(playlist: $playlist, stream: $stream);
        } catch (InvalidExportifyFileException $exception) {
            $io->error($exception->getMessage());

            return Command::INVALID;
        } finally {
            if ($path !== '-') {
                fclose($stream);
            }
        }

        foreach ($result->warnings as $warning) {
            $io->warning($warning);
        }

        $io->success(sprintf('%d added, %d already present, %d skipped.', $result->added, $result->retained, count($result->warnings)));

        return Command::SUCCESS;
    }
}
