<?php

namespace Omnistate\France\Tests;

use Omnistate\France\France;
use Omnistate\Model\LegalForm;
use Omnistate\Model\Obligation;
use Omnistate\Model\ObligationQuery;
use Omnistate\Model\Period;
use Omnistate\Model\TaxRegime;
use Omnistate\Model\VatRegime;
use PHPUnit\Framework\TestCase;

/** What the profile tests share: a query over a year, and the answer read as dates by code. */
abstract class ObligationsTestCase extends TestCase
{
    /**
     * @param array<string, scalar|null> $options
     *
     * @return list<Obligation>
     */
    protected static function ask(
        string $form, string $createdOn, int $year, string $closing = '12-31', ?TaxRegime $tax = null, VatRegime $vat = VatRegime::NONE,
        bool $employees = false, bool $property = false, array $options = [], ?string $firstClosing = null,
    ): array {
        return (new France())->obligations(new ObligationQuery(
            new LegalForm($form), new \DateTimeImmutable($createdOn),
            Period::between(new \DateTimeImmutable($year.'-01-01'), new \DateTimeImmutable($year.'-12-31')),
            $closing, $tax, $vat, $employees, $property, null === $firstClosing ? null : new \DateTimeImmutable($firstClosing), 'FR', $options,
        ));
    }

    /**
     * The due dates by code, each code's in date order.
     *
     * @param list<Obligation> $obligations
     *
     * @return array<string, list<string>>
     */
    protected static function dates(array $obligations): array
    {
        $dates = [];
        foreach ($obligations as $obligation) {
            $dates[$obligation->code][] = $obligation->dueOn->format('Y-m-d');
        }
        ksort($dates);

        return $dates;
    }

    /**
     * The due dates of a series of codes ("fr.is.instalment" for "fr.is.instalment.1", ".2"...), in date order.
     *
     * @param array<string, list<string>> $dates
     *
     * @return list<string>
     */
    protected static function series(array $dates, string $prefix): array
    {
        $found = [];
        foreach ($dates as $code => $days) {
            if (str_starts_with($code, $prefix.'.') && 1 === preg_match('/^\d+$/', substr($code, \strlen($prefix) + 1))) {
                array_push($found, ...$days);
            }
        }
        sort($found);

        return $found;
    }

    /** @param list<Obligation> $obligations the obligation of that code (or of that series' codes: "fr.is.instalment") */
    protected static function one(array $obligations, string $code, ?string $dueOn = null): Obligation
    {
        foreach ([false, true] as $series) {
            foreach ($obligations as $obligation) {
                $matches = $series ? 1 === preg_match('/^'.preg_quote($code, '/').'\.\d+$/', $obligation->code) : $obligation->code === $code;
                if ($matches && (null === $dueOn || $obligation->dueOn->format('Y-m-d') === $dueOn)) {
                    return $obligation;
                }
            }
        }
        self::fail(\sprintf('No %s%s.', $code, null === $dueOn ? '' : ' due on '.$dueOn));
    }
}
