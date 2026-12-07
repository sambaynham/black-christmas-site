<?php

declare(strict_types=1);

namespace App\Command;

use App\Services\Playlist\Service\Interfaces\PlaylistCsvExportServiceInterface;
use Doctrine\DBAL\Exception;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:playlist:generate-csv', description: 'Generate pending playlist CSV downloads.')]
final class GeneratePlaylistCsvCommand extends Command
{
    public function __construct(private readonly PlaylistCsvExportServiceInterface $exports)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('watch', null, InputOption::VALUE_NONE, 'Wait for playlist changes and generate exports as they arrive.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $watch = (bool) $input->getOption(name: 'watch');
        $io = new SymfonyStyle(input: $input, output: $output);

        do {
            try {
                $count = $this->exports->generatePending();
                if ($count > 0 || !$watch) {
                    $io->writeln(sprintf('Generated %d playlist CSV exports.', $count));
                }
                if ($watch && $count === 0) {
                    sleep(2);
                }
            } catch (Exception $exception) {
                $io->error($exception->getMessage());
                if (!$watch) {
                    return Command::FAILURE;
                }

                sleep(5);
            }
        } while ($watch);

        return Command::SUCCESS;
    }
}
