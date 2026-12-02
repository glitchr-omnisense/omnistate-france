<?php

namespace Omnistate\France\Tests;

use Omnistate\Model\ObligationKind;
use Omnistate\Model\TaxRegime;

/**
 * The first profile: an SCI at income tax letting homes unfurnished, no
 * VAT, no employees, owning its properties (INSEE legal category 6540).
 */
final class PropertyCompanyTest extends ObligationsTestCase
{
    private const HOMES = ['unfurnished_homes_only' => true, 'approval_months' => 6];

    public function testItsYear2026(): void
    {
        $obligations = self::ask('6540', '2015-06-01', 2026, property: true, options: self::HOMES);

        self::assertSame([
            'fr.2072' => ['2026-05-05'],
            'fr.accounts.approval' => ['2026-06-30'],
            'fr.das2' => ['2026-05-05'],
            'fr.occupation' => ['2026-06-30'],
            'fr.property-tax' => ['2026-10-15'],
        ], self::dates($obligations), 'letting unfurnished homes is outside the CFE: no CFE, no 1447-C, no CVAE');

        $return = self::one($obligations, 'fr.2072');
        self::assertSame('2026-05-20', $return->onlineDueOn?->format('Y-m-d'), 'the 15 days granted online');
        self::assertTrue($return->confirmed, 'the DGFiP published it');
        self::assertSame('2025-01-01/2025-12-31', (string) $return->period);
        self::assertSame(ObligationKind::DECLARATION, $return->kind);
        self::assertSame('2072-S-SD', $return->form);
        self::assertStringContainsString('46 B', $return->legalBasis);
        self::assertSame('https://www.impots.gouv.fr/professionnel/calendrier-fiscal/2026-05', $return->url);
        self::assertNull($return->condition);

        self::assertTrue(self::one($obligations, 'fr.property-tax')->confirmed);
        self::assertNotNull(self::one($obligations, 'fr.occupation')->condition, 'due only when an occupation changed');
        self::assertStringContainsString('1856', self::one($obligations, 'fr.accounts.approval')->legalBasis);
        self::assertNull(self::one($obligations, 'fr.accounts.approval')->condition, 'the statutes\' months given');
    }

    public function testItsYear2027(): void
    {
        $obligations = self::ask('6540', '2015-06-01', 2027, property: true, options: self::HOMES);

        self::assertSame([
            'fr.2072' => ['2027-05-04'],
            'fr.accounts.approval' => ['2027-06-30'],
            'fr.das2' => ['2027-05-04'],
            'fr.occupation' => ['2027-06-30'],
            'fr.property-tax' => ['2027-10-15'],
        ], self::dates($obligations));
        self::assertSame('2027-05-19', self::one($obligations, 'fr.2072')->onlineDueOn?->format('Y-m-d'));
        self::assertTrue(self::one($obligations, 'fr.2072')->confirmed, 'the 2027 calendar is out');
    }

    public function testAYearWhoseCalendarIsNotPublishedIsTheRulesUnconfirmed(): void
    {
        $obligations = self::ask('6540', '2015-06-01', 2028, property: true, options: self::HOMES);
        $return = self::one($obligations, 'fr.2072');
        self::assertSame('2028-05-03', $return->dueOn->format('Y-m-d'), 'the second working day after 1 May 2028');
        self::assertSame('2028-05-18', $return->onlineDueOn?->format('Y-m-d'));
        self::assertFalse($return->confirmed);
        self::assertFalse(self::one($obligations, 'fr.property-tax')->confirmed);
        self::assertSame('2028-10-16', self::one($obligations, 'fr.property-tax')->dueOn->format('Y-m-d'), 'the usual 15 October, a Sunday in 2028');
    }

    public function testWithoutTheStatutesMonthsTheApprovalSaysItIsAssumed(): void
    {
        $approval = self::one(self::ask('6540', '2015-06-01', 2026, property: true, options: ['unfurnished_homes_only' => true]), 'fr.accounts.approval');
        self::assertSame('2026-06-30', $approval->dueOn->format('Y-m-d'));
        self::assertNotNull($approval->condition);
    }

    public function testTheFirstYear(): void
    {
        self::assertSame([], self::dates(self::ask('6540', '2026-03-12', 2026, property: true, options: self::HOMES)), 'nothing is due in its first year: its first return, its first property tax are next year\'s');

        self::assertSame([
            'fr.2072' => ['2027-05-04'],
            'fr.accounts.approval' => ['2027-06-30'],
            'fr.das2' => ['2027-05-04'],
            'fr.occupation' => ['2027-06-30'],
            'fr.property-tax' => ['2027-10-15'],
        ], self::dates(self::ask('6540', '2026-03-12', 2027, property: true, options: self::HOMES)));
        self::assertSame('2026-03-12/2026-12-31', (string) self::one(self::ask('6540', '2026-03-12', 2027, property: true, options: self::HOMES), 'fr.2072')->period, 'the first year from its creation');
    }

    public function testAnSciLettingOtherPremisesMayOweTheCfe(): void
    {
        $first = self::ask('6540', '2026-03-12', 2026, property: true);
        self::assertSame(['fr.cfe.1447-c' => ['2026-12-31']], self::dates($first), 'the declaration of its first year, no CFE for it');
        self::assertStringContainsString('100,000', (string) self::one($first, 'fr.cfe.1447-c')->condition);
        self::assertStringContainsString('residential premises only', (string) self::one(self::ask('6540', '2015-06-01', 2026, property: true), 'fr.occupation')->condition);

        $next = self::dates(self::ask('6540', '2026-03-12', 2027, property: true));
        self::assertSame(['2027-12-15'], $next['fr.cfe']);
        self::assertSame(['2027-05-04'], $next['fr.cvae.1330'], 'its value added return, conditional');
        self::assertArrayNotHasKey('fr.cfe.instalment', $next, 'no instalment the year after the first');

        self::assertArrayNotHasKey('fr.cfe', self::dates(self::ask('6540', '2020-01-01', 2027, property: true, options: ['turnover' => 60000])), 'under 100,000 € of receipts');
    }

    public function testAnSciAtCorporateTax(): void
    {
        $dates = self::dates(self::ask('6540', '2015-06-01', 2026, tax: TaxRegime::CORPORATE_TAX, property: true, options: self::HOMES + ['corporate_tax' => 5000]));
        self::assertSame(['2026-05-05'], $dates['fr.2065']);
        self::assertSame(['2026-05-15'], $dates['fr.is.balance']);
        self::assertSame(['2026-03-16', '2026-06-15', '2026-09-15', '2026-12-15'], self::series($dates, 'fr.is.instalment'));
        self::assertArrayNotHasKey('fr.2072', $dates);
    }
}
