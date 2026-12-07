<?php

declare(strict_types=1);

namespace App\Command;

use App\Services\User\Domain\User;
use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Service\Interfaces\UserServiceInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'app:user:create', description: 'Create an account with a hidden password prompt.')]
final class CreateUserCommand extends Command
{
    public function __construct(
        private readonly UserServiceInterface $users,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Account email');
        $this->addArgument('role', InputArgument::OPTIONAL, 'Account role', UserRoleEnum::User->value);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle(input: $input, output: $output);
        $role = UserRoleEnum::tryFrom(strtoupper((string) $input->getArgument(name: 'role')));

        if ($role === null) {
            $io->error('Choose role_user, role_contributor, or role_admin.');

            return Command::INVALID;
        }

        if (!$input->isInteractive()) {
            $io->error('Run this command interactively to enter the password.');

            return Command::INVALID;
        }

        $question = new Question(question: 'Password (at least 15 characters)');
        $question->setHidden(hidden: true);
        $question->setHiddenFallback(fallback: false);
        $password = (string) $io->askQuestion(question: $question);

        $confirmation = new Question(question: 'Confirm password');
        $confirmation->setHidden(hidden: true);
        $confirmation->setHiddenFallback(fallback: false);

        if ($password !== (string) $io->askQuestion(question: $confirmation)) {
            $io->error('The passwords do not match.');

            return Command::INVALID;
        }

        $account = new CreateUserInput(
            email: User::normalizeEmail(email: (string) $input->getArgument(name: 'email')),
            password: $password,
        );
        $violations = $this->validator->validate(value: $account);

        if (count($violations) > 0) {
            foreach ($violations as $violation) {
                $io->error(sprintf('%s: %s', $violation->getPropertyPath(), $violation->getMessage()));
            }

            return Command::INVALID;
        }

        try {
            $user = $this->users->createUser(email: $account->email, password: $account->password, role: $role);
        } catch (UniqueConstraintViolationException) {
            $io->error('An account with that email already exists.');

            return Command::FAILURE;
        }

        $io->success(sprintf('Created %s with role %s.', $user->getUserIdentifier(), $role->value));

        return Command::SUCCESS;
    }
}
