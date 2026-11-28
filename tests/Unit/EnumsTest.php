<?php

use App\Enums\BookingStatus;
use App\Enums\DayType;
use App\Enums\PaymentStatus;
use App\Enums\SportType;
use App\Enums\UserRole;
use Carbon\CarbonImmutable;

it('maps UserRole helpers and labels accurately', function () {
    expect(UserRole::Admin->isAdmin())->toBeTrue()
        ->and(UserRole::Admin->isCustomer())->toBeFalse()
        ->and(UserRole::Customer->isCustomer())->toBeTrue()
        ->and(UserRole::Customer->isAdmin())->toBeFalse()
        ->and(UserRole::Admin->label())->toBe('Admin')
        ->and(UserRole::Customer->label())->toBe('Pelanggan')
        ->and(UserRole::values())->toBe(['admin', 'customer']);
});

it('detects weekday and weekend from date in DayType', function () {
    // 2026-11-23 is Monday, 2026-11-28 is Saturday, 2026-11-29 is Sunday
    $monday = CarbonImmutable::parse('2026-11-23', 'Asia/Jakarta');
    $saturday = CarbonImmutable::parse('2026-11-28', 'Asia/Jakarta');
    $sunday = CarbonImmutable::parse('2026-11-29', 'Asia/Jakarta');

    expect(DayType::fromDate($monday))->toBe(DayType::Weekday)
        ->and(DayType::fromDate($saturday))->toBe(DayType::Weekend)
        ->and(DayType::fromDate($sunday))->toBe(DayType::Weekend)
        ->and(SportType::values())->toBe(['futsal', 'badminton']);
});

it('enforces valid BookingStatus state transitions and final flags', function () {
    expect(BookingStatus::Pending->isFinal())->toBeFalse()
        ->and(BookingStatus::Paid->isFinal())->toBeFalse()
        ->and(BookingStatus::Expired->isFinal())->toBeTrue()
        ->and(BookingStatus::Cancelled->isFinal())->toBeTrue()
        ->and(BookingStatus::Completed->isFinal())->toBeTrue()
        ->and(BookingStatus::Pending->holdsSlot())->toBeTrue()
        ->and(BookingStatus::Paid->holdsSlot())->toBeTrue()
        ->and(BookingStatus::Expired->holdsSlot())->toBeFalse()
        ->and(BookingStatus::Pending->canTransitionTo(BookingStatus::Paid))->toBeTrue()
        ->and(BookingStatus::Pending->canTransitionTo(BookingStatus::Expired))->toBeTrue()
        ->and(BookingStatus::Pending->canTransitionTo(BookingStatus::Cancelled))->toBeTrue()
        ->and(BookingStatus::Pending->canTransitionTo(BookingStatus::Completed))->toBeFalse()
        ->and(BookingStatus::Paid->canTransitionTo(BookingStatus::Completed))->toBeTrue()
        ->and(BookingStatus::Paid->canTransitionTo(BookingStatus::Cancelled))->toBeTrue()
        ->and(BookingStatus::Paid->canTransitionTo(BookingStatus::Pending))->toBeFalse()
        ->and(BookingStatus::Expired->canTransitionTo(BookingStatus::Paid))->toBeFalse();
});

it('enforces valid PaymentStatus transitions and final flags', function () {
    expect(PaymentStatus::Pending->isFinal())->toBeFalse()
        ->and(PaymentStatus::Settlement->isFinal())->toBeFalse()
        ->and(PaymentStatus::Failed->isFinal())->toBeTrue()
        ->and(PaymentStatus::Expired->isFinal())->toBeTrue()
        ->and(PaymentStatus::Refunded->isFinal())->toBeTrue()
        ->and(PaymentStatus::Pending->canTransitionTo(PaymentStatus::Settlement))->toBeTrue()
        ->and(PaymentStatus::Pending->canTransitionTo(PaymentStatus::Failed))->toBeTrue()
        ->and(PaymentStatus::Pending->canTransitionTo(PaymentStatus::Expired))->toBeTrue()
        ->and(PaymentStatus::Settlement->canTransitionTo(PaymentStatus::Refunded))->toBeTrue()
        ->and(PaymentStatus::Settlement->canTransitionTo(PaymentStatus::Pending))->toBeFalse()
        ->and(PaymentStatus::Expired->canTransitionTo(PaymentStatus::Settlement))->toBeFalse();
});
