<?php

declare(strict_types=1);

use App\Services\User\Domain\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

uses(KernelTestCase::class);

it('provisions an administrator from the hidden password prompts', function (): void {
    $application = new Application(kernel: self::bootKernel());
    $manager = self::getContainer()->get(id: EntityManagerInterface::class);
    $connection = $manager->getConnection();

    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $connection->beginTransaction();

    try {
        $email = sprintf('admin-%s@example.com', bin2hex(random_bytes(8)));
        $password = bin2hex(random_bytes(24));
        $command = new CommandTester(command: $application->find(name: 'app:user:create'));
        $command->setInputs(inputs: [$password, $password]);

        expect($command->execute(input: ['email' => strtoupper($email), 'role' => 'role_admin']))->toBe(0);
        $user = $manager->getRepository(className: User::class)->findOneBy(criteria: ['email' => $email]);

        expect($user?->getRoles())->toBe(['ROLE_ADMIN'])
            ->and($user?->getPassword())->not->toBe($password)
            ->and($command->getDisplay())->not->toContain($password);
    } finally {
        $connection->rollBack();
    }
});
