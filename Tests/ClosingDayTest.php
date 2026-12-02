<?php

namespace Omnistate\France\Tests;

use Omnistate\France\France;
use Omnistate\Model\LegalForm;
use Omnistate\Model\Obligation;
use Omnistate\Model\ObligationQuery;
use Omnistate\Model\Period;
use Omnistate\Model\TaxRegime;

/**
 * A SARL at corporate tax created on 3 July 2021, no VAT, no employees,
 * asked over twelve months from 30 November 2026, for closings that are not
 * 31 December. The instalments follow CGI, ann. III, art. 360 bis's table
 * (BOI-IS-DECLA-20-10 § 60); each has a code of its own, so that an
 * application finding an obligation by its code and period (its date
 * aside) keeps all four.
 */
final class ClosingDayTest extends ObligationsTestCase
{
    /** @return list<Obligation> */
    private static function sarl(string $closing): array
    {
        return (new France())->obligations(new ObligationQuery(
            new LegalForm('5499'), new \DateTimeImmutable('2021-07-03'),
            Period::between(new \DateTimeImmutable('2026-11-30'), new \DateTimeImmutable('2027-11-30')),
            $closing, TaxRegime::CORPORATE_TAX,
        ));
    }

    /**
     * Every obligation as "date code period".
     *
     * @param list<Obligation> $obligations
     *
     * @return list<string>
     */
    private static function lines(array $obligations): array
    {
        return array_map(static fn (Obligation $o): string => $o->dueOn->format('Y-m-d').' '.$o->code.' '.$o->period.(null === $o->onlineDueOn ? '' : ' online '.$o->onlineDueOn->format('Y-m-d')), $obligations);
    }

    public function testAYearClosingOn31August(): void
    {
        self::assertSame([
            '2026-11-30 fr.2065 2025-09-01/2026-08-31 online 2026-12-15',
            '2026-11-30 fr.das2 2025',
            '2026-12-15 fr.cfe 2026',
            '2026-12-15 fr.is.balance 2025-09-01/2026-08-31',
            '2026-12-15 fr.is.instalment.1 2026-09-01/2027-08-31',
            '2027-02-15 fr.2561 2026',
            '2027-02-28 fr.accounts.approval 2025-09-01/2026-08-31',
            '2027-03-15 fr.is.instalment.2 2026-09-01/2027-08-31',
            '2027-03-28 fr.accounts.filing 2025-09-01/2026-08-31 online 2027-04-28',
            '2027-05-04 fr.cvae.1330 2026 online 2027-05-19',
            '2027-05-04 fr.cvae.balance 2026',
            '2027-06-15 fr.cfe.instalment 2027',
            '2027-06-15 fr.cvae.instalment.1 2027',
            '2027-06-15 fr.is.instalment.3 2026-09-01/2027-08-31',
            '2027-09-15 fr.cvae.instalment.2 2027',
            '2027-09-15 fr.is.instalment.4 2026-09-01/2027-08-31',
            '2027-11-30 fr.2065 2026-09-01/2027-08-31 online 2027-12-15',
            '2027-11-30 fr.das2 2026',
        ], self::lines(self::sarl('08-31')));
        $first = self::one(self::sarl('08-31'), 'fr.2065', '2026-11-30');
        self::assertTrue($first->confirmed, 'the calendar of November 2026: "exercice clos le 31 août 2026"');
    }

    public function testFourInstalmentsWhateverTheClosingAndOneCodeEach(): void
    {
        foreach ([
            '08-31' => ['2026-12-15', '2027-03-15', '2027-06-15', '2027-09-15'],
            '09-01' => ['2026-12-15', '2027-03-15', '2027-06-15', '2027-09-15'],
            '03-31' => ['2026-12-15', '2027-03-15', '2027-06-15', '2027-09-15'],
            '06-30' => ['2026-12-15', '2027-03-15', '2027-06-15', '2027-09-15'],
        ] as $closing => $expected) {
            $obligations = self::sarl($closing);
            self::assertSame($expected, self::series(self::dates($obligations), 'fr.is.instalment'), $closing);
            $keys = array_map(static fn (Obligation $o): string => $o->code.'|'.$o->period, $obligations);
            self::assertSame($keys, array_values(array_unique($keys)), $closing.': one obligation per code and period');
        }
        // Which year each belongs to: the table by closing day.
        self::assertSame('2026-04-01/2027-03-31', (string) self::one(self::sarl('03-31'), 'fr.is.instalment', '2027-03-15')->period, '20 Feb-19 May: Jun, Sep, Dec, Mar');
        self::assertSame('2027-04-01/2028-03-31', (string) self::one(self::sarl('03-31'), 'fr.is.instalment', '2027-06-15')->period);
        self::assertSame('fr.is.instalment.4', self::one(self::sarl('06-30'), 'fr.is.instalment', '2027-06-15')->code, '20 May-19 Aug: Sep, Dec, Mar, Jun');
    }

    public function testTheReturnTheBalanceAndTheAccountsForOtherClosings(): void
    {
        $dates = self::dates(self::sarl('09-01'));
        self::assertSame(['2026-12-01'], $dates['fr.2065'], 'three months after 1 September 2026; 1 September 2027\'s is due on 1 December 2027, after the window');
        self::assertSame(['2027-01-15'], $dates['fr.is.balance'], 'the 15th of the fourth month after September');

        $dates = self::dates(self::sarl('03-31'));
        self::assertSame(['2027-06-30'], $dates['fr.2065']);
        self::assertSame(['2027-07-15'], $dates['fr.is.balance']);
        self::assertSame(['2027-09-30'], $dates['fr.accounts.approval']);
        self::assertSame(['2027-10-30'], $dates['fr.accounts.filing']);

        $dates = self::dates(self::sarl('06-30'));
        self::assertSame(['2027-09-30'], $dates['fr.2065']);
        self::assertSame('2027-10-15', self::one(self::sarl('06-30'), 'fr.2065')->onlineDueOn?->format('Y-m-d'), 'the 15 days the calendar grants online for every closing');
        self::assertSame(['2027-10-15'], $dates['fr.is.balance']);
        self::assertSame(['2026-12-30'], $dates['fr.accounts.approval']);
        self::assertSame(['2027-01-30'], $dates['fr.accounts.filing']);
        self::assertSame(['2026-12-15'], $dates['fr.cfe'], 'the CFE and the CVAE follow the calendar year, whatever the closing');
        self::assertSame(['2027-05-04'], $dates['fr.cvae.1330']);
    }
}
