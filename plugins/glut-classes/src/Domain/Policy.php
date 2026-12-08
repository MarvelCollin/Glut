<?php

namespace Glut\Classes\Domain;

use DateTimeImmutable;
use DateTimeZone;

final class Policy
{
    public const BOOKED = 'booked';
    public const WAITLIST = 'waitlist';
    public const CANCELLED = 'cancelled';
    public const LATE_CANCEL = 'late_cancel';
    public const ATTENDED = 'attended';
    public const NO_SHOW = 'no_show';

    public const HOLDS_SPOT = [self::BOOKED, self::ATTENDED, self::NO_SHOW];
    public const ACTIVE = [self::BOOKED, self::WAITLIST, self::ATTENDED, self::NO_SHOW];

    public function __construct(private int $cutoffHours)
    {
    }

    public static function utc(string $mysql): DateTimeImmutable
    {
        return new DateTimeImmutable($mysql, new DateTimeZone('UTC'));
    }

    public function cutoffHours(): int
    {
        return $this->cutoffHours;
    }

    public function isOpenForBooking(DateTimeImmutable $now, DateTimeImmutable $startsAt, string $sessionStatus): bool
    {
        return $sessionStatus === 'scheduled' && $now < $startsAt;
    }

    public function freeCancellationUntil(DateTimeImmutable $startsAt): DateTimeImmutable
    {
        return $startsAt->modify(sprintf('-%d hours', $this->cutoffHours));
    }

    public function refundsOnCancel(DateTimeImmutable $now, DateTimeImmutable $startsAt): bool
    {
        return $now <= $this->freeCancellationUntil($startsAt);
    }

    public function canCancel(DateTimeImmutable $now, DateTimeImmutable $startsAt, string $bookingStatus): bool
    {
        if ($bookingStatus === self::WAITLIST) {
            return true;
        }
        return $bookingStatus === self::BOOKED && $now < $startsAt;
    }

    public function hasRoom(int $capacity, int $spotsTaken): bool
    {
        return $spotsTaken < $capacity;
    }

    public function entitlement(bool $isMember, int $balance, int $cost): ?string
    {
        if ($isMember) {
            return 'membership';
        }
        return $balance >= $cost ? 'credits' : null;
    }

    public function canPromote(DateTimeImmutable $now, DateTimeImmutable $startsAt): bool
    {
        return $now < $startsAt;
    }
}
