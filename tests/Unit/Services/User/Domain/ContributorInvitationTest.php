<?php

declare(strict_types=1);

use App\Services\User\Domain\ContributorInvitation;
use App\Services\User\Domain\Dto\ContributorInvitationDto;

it('only redeems an invitation once while it is pending', function (): void {
    $now = new DateTimeImmutable('2026-12-08T12:00:00+00:00');
    $expires = $now->modify('+7 days');
    $data = new ContributorInvitationDto(email: ' Invitee@Example.com ', codeHash: hash('sha256', 'test'), expiresAt: $expires);
    $invitation = ContributorInvitation::make(data: $data);
    expect($invitation->getEmail())->toBe('invitee@example.com')
        ->and($invitation->status(now: $now))->toBe('Pending')
        ->and($invitation->redeem(now: $now))->toBeTrue()
        ->and($invitation->status(now: $expires))->toBe('Used')
        ->and($invitation->redeem(now: $now))->toBeFalse()
        ->and($invitation->revoke(now: $now))->toBeFalse();

    $expired = ContributorInvitation::make(data: $data);
    expect($expired->status(now: $expires))->toBe('Expired')
        ->and($expired->redeem(now: $expires))->toBeFalse()
        ->and($expired->revoke(now: $expires))->toBeFalse();

    $revoked = ContributorInvitation::make(data: $data);
    expect($revoked->revoke(now: $now))->toBeTrue()
        ->and($revoked->status(now: $now))->toBe('Revoked')
        ->and($revoked->redeem(now: $now))->toBeFalse();
});
