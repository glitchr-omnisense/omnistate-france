<?php

namespace Omnistate\France\Tests;

use Omnistate\France\France;
use Omnistate\Model\LegalForm;
use Omnistate\Model\Obligation;
use Omnistate\Model\ObligationQuery;
use Omnistate\Model\Period;
use Omnistate\Model\TaxRegime;
use Omnistate\Model\VatRegime;

/**
 * The simplified VAT regime of a year closing on 31 August, across its end
 * on 1 January 2027. BOI-TVA-DECLA-20-20-30-20 § 160 (the CA12 E within three
 * months of the closing), § 170 (July's instalment 55 %, December's 40 %, of
 * last year's tax, whatever the closing), § 320 (closing on 31 August, "the
 * December instalment is the first of the year N/N+1"); impots.gouv.fr, 22
 * September 2026 (a year closing from July to November 2027 stays under the
 * regime until its closing: its CA12 E 2026/2027 within three months, the July
 * 2027 instalment due, December 2027's not, CA3s from the month or quarter
 * after the closing).
 */
final class SimplifiedOffsetYearTest extends ObligationsTestCase
{
    /** @return list<Obligation> the VAT's obligations only */
    private static function vat(string $from, string $to, ?float $vatLastYear = null, string $locale = 'en'): array
    {
        $obligations = (new France())->obligations(new ObligationQuery(
            new LegalForm('5499'), new \DateTimeImmutable('2021-07-03'),
            Period::between(new \DateTimeImmutable($from), new \DateTimeImmutable($to)), '08-31', TaxRegime::CORPORATE_TAX, VatRegime::SIMPLIFIED,
            options: null === $vatLastYear ? [] : ['vat_last_year' => $vatLastYear], locale: $locale,
        ));

        return array_values(array_filter($obligations, static fn (Obligation $o): bool => str_starts_with($o->code, 'fr.vat.')));
    }

    public function testTheTwelveMonthsFrom30November2026(): void
    {
        $vat = self::vat('2026-11-30', '2027-11-30');
        self::assertSame([
            '2026-11-30 fr.vat.ca12 2025-09-01/2026-08-31 confirmed',
            '2026-12-15 fr.vat.ca12.instalment.12 2026-09-01/2027-08-31 unconfirmed',
            '2027-07-15 fr.vat.ca12.instalment.07 2026-09-01/2027-08-31 unconfirmed',
            '2027-11-30 fr.vat.ca12 2026-09-01/2027-08-31 confirmed',
        ], array_map(static fn (Obligation $o): string => $o->dueOn->format('Y-m-d').' '.$o->code.' '.$o->period.' '.($o->confirmed ? 'confirmed' : 'unconfirmed'), $vat), 'no CA3 yet: the year stays under the simplified regime until its closing');

        self::assertSame('VAT instalment of December 2026 of the simplified regime (40 % of last year\'s VAT)', $vat[1]->title, 'the first of the year, December\'s 40 %');
        self::assertSame('VAT instalment of July 2027 of the simplified regime (55 % of last year\'s VAT)', $vat[2]->title);
        foreach ([$vat[0], $vat[3]] as $ca12) {
            self::assertNull($ca12->onlineDueOn, 'no extension online: the calendar grants the 15 days to the 2065 only');
            self::assertSame('3517-S-SD', $ca12->form);
        }
        self::assertStringContainsString('the last one (CA12 E 2026/2027)', (string) $vat[3]->note);
        self::assertStringNotContainsString('the last one', (string) $vat[0]->note);
        self::assertNotNull($vat[2]->condition, 'July 2027: only above 1,000 € of last year\'s VAT');
    }

    public function testNoDecember2027InstalmentAndTheFirstCa3Unconfirmed(): void
    {
        $vat = self::vat('2027-01-01', '2028-06-30', 5000);
        $dates = self::dates($vat);
        self::assertSame(['2027-07-15'], $dates['fr.vat.ca12.instalment.07']);
        self::assertArrayNotHasKey('fr.vat.ca12.instalment.12', $dates, 'December 2027: none, whatever the year');
        self::assertSame(['2028-01-17', '2028-04-18'], $dates['fr.vat.ca3.quarterly'], 'from the quarter after the closing (15 January 2028 a Saturday; 15 April a Saturday, 17 April Easter Monday)');
        $first = self::one($vat, 'fr.vat.ca3.quarterly', '2028-01-17');
        self::assertFalse($first->confirmed);
        self::assertStringContainsString('is not stated', (string) $first->note);
        self::assertStringNotContainsString('is not stated', (string) self::one($vat, 'fr.vat.ca3.quarterly', '2028-04-18')->note);
        self::assertStringContainsString('non confirmé', (string) self::one(self::vat('2027-01-01', '2028-06-30', 5000, 'fr'), 'fr.vat.ca3.quarterly', '2028-01-17')->note);
    }
}
