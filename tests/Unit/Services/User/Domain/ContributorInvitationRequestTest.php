<?php

declare(strict_types=1);

use App\Services\User\Domain\ContributorInvitationRequest;
use App\Services\User\Domain\ContributorInvitationRequestStatusEnum;
use App\Services\User\Domain\Dto\ContributorInvitationRequestDto;

it('normalizes the email and only allows a single decision on a pending invitation request', function (): void {
    $date = new DateTimeImmutable('2026-12-08T12:00:00Z');
    $data = new ContributorInvitationRequestDto(email: ' Applicant@Example.com ', requestedAt: $date);
    $approved = ContributorInvitationRequest::make(data: $data);
    $denied = ContributorInvitationRequest::make(data: $data);

    expect($approved->getEmail())->toBe('applicant@example.com')
        ->and($approved->getRequestedAt())->toBe($date)
        ->and($approved->decide(status: ContributorInvitationRequestStatusEnum::Pending))->toBeFalse()
        ->and($approved->decide(status: ContributorInvitationRequestStatusEnum::Approved))->toBeTrue()
        ->and($approved->decide(status: ContributorInvitationRequestStatusEnum::Denied))->toBeFalse()
        ->and($approved->isBlocked())->toBeFalse()
        ->and($denied->decide(status: ContributorInvitationRequestStatusEnum::Denied))->toBeTrue()
        ->and($denied->decide(status: ContributorInvitationRequestStatusEnum::Approved))->toBeFalse()
        ->and($denied->isBlocked())->toBeTrue();
});
