<?php

declare(strict_types=1);

namespace App\Command;

use App\Services\Playlist\Service\Exceptions\AppleMusicLookupException;
use App\Services\Playlist\Service\Interfaces\AppleMusicSourceServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:track:refresh-apple-music', description: 'Look up tracks by ISRC in the UK Apple Music storefront.')]
final class RefreshAppleMusicSourcesCommand extends Command
{
    private const int IDLE_SECONDS = 60;
    private const int RETRY_SECONDS = 120;

    public function __construct(private readonly AppleMusicSourceServiceInterface $sources)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('watch', null, InputOption::VALUE_NONE, 'Keep checking for tracks that need a lookup');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle(input: $input, output: $output);
        if (!$this->sources->isConfigured()) {
            $io->error('Set APPLE_MUSIC_DEVELOPER_TOKEN before running this command.');

            return Command::INVALID;
        }

        $watch = (bool) $input->getOption(name: 'watch');
        do {
            try {
                $checked = $this->sources->refreshBatch();
                if ($checked > 0) {
                    $io->writeln(sprintf('Checked %d tracks against Apple Music UK.', $checked));
                } elseif ($watch) {
                    sleep(self::IDLE_SECONDS);
                }
            } catch (AppleMusicLookupException $exception) {
                $io->error($exception->getMessage());
                if (!$watch) {
                    return Command::FAILURE;
                }
                $checked = 0;
                sleep(self::RETRY_SECONDS);
            }
        } while ($watch || $checked > 0);

        return Command::SUCCESS;
    }
}
