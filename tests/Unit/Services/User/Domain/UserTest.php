<?php

declare(strict_types=1);

use App\Services\User\Domain\User;
use App\Services\User\Domain\UserRoleEnum;

it('uses a normalized email as the user identifier', function (): void {
    $user = new User(email: '  Account@EXAMPLE.COM ', passwordHash: bin2hex(random_bytes(32)));

    expect($user->getUserIdentifier())->toBe('account@example.com');
});

it('defaults to the user role', function (): void {
    $user = new User(email: 'account@example.com', passwordHash: bin2hex(random_bytes(32)));

    expect($user->getRoles())->toBe(['ROLE_USER']);
});

it('exposes the selected Symfony role', function (UserRoleEnum $role): void {
    $user = new User(email: 'account@example.com', passwordHash: bin2hex(random_bytes(32)), role: $role);

    expect($user->getRoles())->toBe([$role->value]);
})->with(UserRoleEnum::cases());

it('keeps the password hash out of the serialized session user', function (): void {
    $hash = bin2hex(random_bytes(32));
    $user = new User(email: 'account@example.com', passwordHash: $hash);

    $serialized = serialize($user);

    expect($serialized)->not->toContain($hash)
        ->and(unserialize($serialized, ['allowed_classes' => [User::class]])->getPassword())->toBe(hash('crc32c', $hash));
});
