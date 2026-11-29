<?php

namespace Omnistate\France\Tests;

use Omnistate\France\Holidays;
use PHPUnit\Framework\TestCase;

/** France's bank holidays (Code du travail, art. L3133-1 and L3134-13) and working days. */
final class HolidaysTest extends TestCase
{
    public function testEaster(): void
    {
        foreach (['2024-03-31', '2025-04-20', '2026-04-05', '2027-03-28', '2028-04-16', '2038-04-25', '2285-03-22'] as $easter) {
            self::assertSame($easter, Holidays::easter((int) substr($easter, 0, 4))->format('Y-m-d'));
        }
    }

    public function testTheElevenDaysOf2026And2027(): void
    {
        self::assertSame([
            '2026-01-01', '2026-04-06', '2026-05-01', '2026-05-08', '2026-05-14', '2026-05-25',
            '2026-07-14', '2026-08-15', '2026-11-01', '2026-11-11', '2026-12-25',
        ], array_keys(Holidays::of(2026)));
        self::assertSame([
            '2027-01-01', '2027-03-29', '2027-05-01', '2027-05-06', '2027-05-08', '2027-05-17',
            '2027-07-14', '2027-08-15', '2027-11-01', '2027-11-11', '2027-12-25',
        ], array_keys(Holidays::of(2027)));
        self::assertSame('Whit Monday', Holidays::of(2027)['2027-05-17']);
    }

    public function testAlsaceMoselleKeepsGoodFridayAndStStephensDay(): void
    {
        $days = Holidays::of(2026, alsaceMoselle: true);
        self::assertCount(13, $days);
        self::assertSame('Good Friday', $days['2026-04-03']);
        self::assertSame("St Stephen's Day", $days['2026-12-26']);
        self::assertTrue(Holidays::isWorkingDay(new \DateTimeImmutable('2026-04-03')), 'a working day elsewhere');
        self::assertFalse(Holidays::isWorkingDay(new \DateTimeImmutable('2026-04-03'), alsaceMoselle: true));
    }

    public function testADayThatIsNoWorkingDayMovesToTheNextOne(): void
    {
        $next = static fn (string $day): string => Holidays::nextWorkingDay(new \DateTimeImmutable($day))->format('Y-m-d');
        self::assertSame('2026-05-15', $next('2026-05-15'), 'a Friday stays');
        self::assertSame('2026-03-16', $next('2026-03-15'), 'a Sunday: the Monday');
        self::assertSame('2026-08-17', $next('2026-08-15'), 'a Saturday that is a bank holiday: the Monday');
        self::assertSame('2027-05-18', $next('2027-05-15'), 'a Saturday before Whit Monday: the Tuesday');
        self::assertSame('2026-05-26', $next('2026-05-24'), 'a Sunday before Whit Monday: the Tuesday');
        self::assertSame('2027-11-02', $next('2027-10-31'), 'a Sunday before All Saints\' Day');
    }

    public function testTheSecondWorkingDayAfterTheFirstOfMay(): void
    {
        $second = static fn (int $year): string => Holidays::workingDayAfter(new \DateTimeImmutable($year.'-05-01'), 2)->format('Y-m-d');
        self::assertSame('2025-05-05', $second(2025), 'Friday 2 May, then Monday 5 May');
        self::assertSame('2026-05-05', $second(2026), 'Monday 4 May, Tuesday 5 May');
        self::assertSame('2027-05-04', $second(2027), 'Monday 3 May, Tuesday 4 May');
        self::assertSame('2028-05-03', $second(2028));
    }
}
