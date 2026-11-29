<?php

namespace Omnistate\France;

/**
 * France's bank holidays (jours fériés) and working days, computed: the
 * eleven days of the Code du travail (art. L3133-1) - eight fixed, three
 * from Easter (Easter Monday, Ascension Day, Whit Monday) - and, as an
 * option, the two Alsace-Moselle keeps besides (art. L3134-13: Good Friday,
 * 26 December). Easter is the Gregorian computus (Meeus/Jones/Butcher).
 *
 *     Holidays::of(2027);                    // ['2027-01-01' => "New Year's Day", '2027-03-29' => 'Easter Monday', ...]
 *     Holidays::isWorkingDay(new \DateTimeImmutable('2027-05-17'));  // false: Whit Monday
 *     Holidays::nextWorkingDay(new \DateTimeImmutable('2027-05-15')); // 2027-05-18
 *
 * A working day (jour ouvré) is Monday to Friday, not a bank holiday. The
 * DGFiP's national calendar shifts on the national days only, whatever the
 * company's département: Alsace-Moselle's two days are for an
 * application's own local deadlines.
 */
final class Holidays
{
    /**
     * The bank holidays of that year, by date (Y-m-d), in date order.
     *
     * @return array<string, string>
     */
    public static function of(int $year, bool $alsaceMoselle = false): array
    {
        $easter = self::easter($year);
        $days = [
            \sprintf('%04d-01-01', $year) => "New Year's Day",
            $easter->modify('+1 day')->format('Y-m-d') => 'Easter Monday',
            \sprintf('%04d-05-01', $year) => 'Labour Day',
            \sprintf('%04d-05-08', $year) => 'Victory in Europe Day',
            $easter->modify('+39 days')->format('Y-m-d') => 'Ascension Day',
            $easter->modify('+50 days')->format('Y-m-d') => 'Whit Monday',
            \sprintf('%04d-07-14', $year) => 'Bastille Day',
            \sprintf('%04d-08-15', $year) => 'Assumption Day',
            \sprintf('%04d-11-01', $year) => "All Saints' Day",
            \sprintf('%04d-11-11', $year) => 'Armistice Day',
            \sprintf('%04d-12-25', $year) => 'Christmas Day',
        ];
        if ($alsaceMoselle) {
            $days[$easter->modify('-2 days')->format('Y-m-d')] = 'Good Friday';
            $days[\sprintf('%04d-12-26', $year)] = "St Stephen's Day";
        }
        ksort($days);

        return $days;
    }

    /** Easter Sunday of that year (the Gregorian calendar's), at midnight. */
    public static function easter(int $year): \DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return self::date($year, $month, $day);
    }

    public static function isHoliday(\DateTimeInterface $date, bool $alsaceMoselle = false): bool
    {
        return isset(self::of((int) $date->format('Y'), $alsaceMoselle)[$date->format('Y-m-d')]);
    }

    /** Monday to Friday, and not a bank holiday. */
    public static function isWorkingDay(\DateTimeInterface $date, bool $alsaceMoselle = false): bool
    {
        return (int) $date->format('N') <= 5 && !self::isHoliday($date, $alsaceMoselle);
    }

    /** The day itself when it is a working day, else the first working day after it. */
    public static function nextWorkingDay(\DateTimeInterface $date, bool $alsaceMoselle = false): \DateTimeImmutable
    {
        $day = self::date((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));
        while (!self::isWorkingDay($day, $alsaceMoselle)) {
            $day = $day->modify('+1 day');
        }

        return $day;
    }

    /** The $n-th working day after that date (not counting the date itself): the second after 1 May is the deadline of France's annual returns. */
    public static function workingDayAfter(\DateTimeInterface $date, int $n, bool $alsaceMoselle = false): \DateTimeImmutable
    {
        $day = self::date((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));
        for ($counted = 0; $counted < $n;) {
            $day = $day->modify('+1 day');
            if (self::isWorkingDay($day, $alsaceMoselle)) {
                ++$counted;
            }
        }

        return $day;
    }

    private static function date(int $year, int $month, int $day): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('today'))->setDate($year, $month, $day);
    }
}
