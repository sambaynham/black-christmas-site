<?php

declare(strict_types=1);

use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

uses(KernelTestCase::class);

it('backfills a past playlist in source order up to the end of the requested UTC year', function (): void {
    $application = new Application(kernel: self::bootKernel());
    $container = self::getContainer();
    $manager = $container->get(id: EntityManagerInterface::class);
    $playlists = $container->get(id: PlaylistServiceInterface::class);
    $connection = $manager->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $connection->beginTransaction();
    try {
        $source = $playlists->createPlaylist(name: 'Backfill source', year: 9999, slug: '9999');
        $artist = $playlists->createArtist(name: 'Backfill artist');
        $lastDay = $playlists->createTrack(
            name: 'Just before the cutoff',
            artist: $artist,
            addedAt: new DateTimeImmutable('9999-01-01T00:59:59+01:00'),
        );
        $tooLate = $playlists->createTrack(
            name: 'Exactly at the cutoff',
            artist: $artist,
            addedAt: new DateTimeImmutable('9998-12-31T23:00:00-01:00'),
        );
        $unknown = $playlists->createTrack(name: 'Unknown date', artist: $artist);
        $earlier = $playlists->createTrack(
            name: 'From an earlier year',
            artist: $artist,
            addedAt: new DateTimeImmutable('9997-12-01T13:00:00Z'),
        );
        foreach ([$lastDay, $tooLate, $unknown, $earlier, $lastDay] as $track) {
            $playlists->createPlaylistEntry(playlist: $source, track: $track);
        }

        $command = new CommandTester(command: $application->find(name: 'app:playlist:backfill'));
        expect($command->execute(input: ['source' => 'missing', 'year' => '9998']))->toBe(Command::INVALID)
            ->and($command->getDisplay())->toContain('No playlist has the slug')
            ->and($command->execute(input: ['source' => '9999', 'year' => '9999']))->toBe(Command::INVALID)
            ->and($command->getDisplay())->toContain('earlier than the source');

        $input = ['source' => '9999', 'year' => '9998'];
        expect($command->execute(input: $input))->toBe(Command::SUCCESS)
            ->and($command->getDisplay())->toContain('Black Christmas 9998', 'with 3 tracks')
            ->and($command->execute(input: $input))->toBe(Command::INVALID)
            ->and($command->getDisplay())->toContain('already in use');

        $sourceId = $source->getId();
        $expectedTrackIds = [$lastDay->getId(), $earlier->getId(), $lastDay->getId()];
        $manager->clear();
        $target = $playlists->findPlaylistBySlug(slug: '9998');
        expect($target?->getYear())->toBe(9998)
            ->and($target?->getName())->toBe('Black Christmas 9998')
            ->and(array_map(static fn ($track): ?int => $track->getId(), $target->getTracks()))->toBe($expectedTrackIds)
            ->and($playlists->findPlaylist(id: $sourceId)?->getTracks())->toHaveCount(5)
            ->and((int) $connection->fetchOne(
                query: 'SELECT COUNT(*) FROM playlist_csv_job WHERE playlist_id = ?',
                params: [$target->getId()],
            ))->toBe(1);
    } finally {
        $connection->rollBack();
    }
});
