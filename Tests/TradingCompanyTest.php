<?php

namespace Omnistate\France\Tests;

use Omnistate\Exception\NotSupportedException;
use Omnistate\France\France;
use Omnistate\Model\LegalForm;
use Omnistate\Model\ObligationKind;
use Omnistate\Model\ObligationQuery;
use Omnistate\Model\Period;
use Omnistate\Model\TaxRegime;
use Omnistate\Model\VatRegime;

/**
 * The second profile: a small company at corporate tax under VAT (SAS,
 * SASU, SARL, EURL), on a 31 December closing unless said otherwise.
 */
final class TradingCompanyTest extends ObligationsTestCase
{
    private const SMALL = ['turnover' => 400000, 'corporate_tax' => 10000];

    public function testASasUnderMonthlyVatIn2026(): void
    {
        $obligations = self::ask('5710', '2019-04-01', 2026, vat: VatRegime::NORMAL_MONTHLY, options: self::SMALL);

        self::assertSame([
            'fr.2065' => ['2026-05-05'],
            'fr.2561' => ['2026-02-16'],
            'fr.accounts.approval' => ['2026-06-30'],
            'fr.accounts.filing' => ['2026-07-30'],
            'fr.cfe' => ['2026-12-15'],
            'fr.cfe.instalment' => ['2026-06-15'],
            'fr.cvae.1330' => ['2026-05-05'],
            'fr.das2' => ['2026-05-05'],
            'fr.is.balance' => ['2026-05-15'],
            'fr.is.instalment.1' => ['2026-03-16'],
            'fr.is.instalment.2' => ['2026-06-15'],
            'fr.is.instalment.3' => ['2026-09-15'],
            'fr.is.instalment.4' => ['2026-12-15'],
            'fr.vat.ca3.monthly' => ['2026-01-15', '2026-02-16', '2026-03-16', '2026-04-15', '2026-05-15', '2026-06-15', '2026-07-15', '2026-08-17', '2026-09-15', '2026-10-15', '2026-11-16', '2026-12-15'],
        ], self::dates($obligations), 'no CVAE to pay under 500,000 € of turnover');

        $return = self::one($obligations, 'fr.2065');
        self::assertSame('2026-05-20', $return->onlineDueOn?->format('Y-m-d'));
        self::assertTrue($return->confirmed);
        self::assertSame('CGI, art. 223, 1', $return->legalBasis);
        self::assertSame('2025-01-01/2025-12-31', (string) $return->period);

        $august = self::one($obligations, 'fr.vat.ca3.monthly', '2026-08-17');
        self::assertSame('VAT return and payment for 2026-07 (CA3)', $august->title);
        self::assertSame('2026-07-01/2026-07-31', (string) $august->period);
        self::assertFalse($august->confirmed, 'the day is the company\'s own');

        self::assertSame(ObligationKind::PAYMENT, self::one($obligations, 'fr.is.balance')->kind);
        self::assertNull(self::one($obligations, 'fr.is.instalment', '2026-03-16')->condition, 'its corporate tax given');
        self::assertNotNull(self::one($obligations, 'fr.cfe.instalment')->condition, 'last year\'s CFE not given');
        self::assertNotNull(self::one($obligations, 'fr.accounts.approval')->condition, 'a SAS: the statutes set the deadline');
        self::assertSame('2026-08-30', self::one($obligations, 'fr.accounts.filing')->onlineDueOn?->format('Y-m-d'), 'two months online');
        self::assertStringContainsString('L232-23', self::one($obligations, 'fr.accounts.filing')->legalBasis);
    }

    public function testASasUnderMonthlyVatIn2027(): void
    {
        $obligations = self::ask('5710', '2019-04-01', 2027, vat: VatRegime::NORMAL_MONTHLY, options: self::SMALL + ['cfe_last_year' => 800]);

        self::assertSame([
            'fr.2065' => ['2027-05-04'],
            'fr.2561' => ['2027-02-15'],
            'fr.accounts.approval' => ['2027-06-30'],
            'fr.accounts.filing' => ['2027-07-30'],
            'fr.cfe' => ['2027-12-15'],
            'fr.cvae.1330' => ['2027-05-04'],
            'fr.das2' => ['2027-05-04'],
            'fr.is.balance' => ['2027-05-18'],
            'fr.is.instalment.1' => ['2027-03-15'],
            'fr.is.instalment.2' => ['2027-06-15'],
            'fr.is.instalment.3' => ['2027-09-15'],
            'fr.is.instalment.4' => ['2027-12-15'],
            'fr.vat.ca3.monthly' => ['2027-01-15', '2027-02-15', '2027-03-15', '2027-04-15', '2027-05-18', '2027-06-15', '2027-07-15', '2027-08-16', '2027-09-15', '2027-10-15', '2027-11-15', '2027-12-15'],
        ], self::dates($obligations), 'no CFE instalment under 3,000 € last year');

        self::assertSame('2027-05-19', self::one($obligations, 'fr.2065')->onlineDueOn?->format('Y-m-d'));
        self::assertTrue(self::one($obligations, 'fr.2065')->confirmed);
        self::assertFalse(self::one($obligations, 'fr.cvae.1330')->confirmed, 'the 2027 calendar does not list it yet');
        self::assertTrue(self::one($obligations, 'fr.is.balance')->confirmed, '15 May 2027 is a Saturday, 17 May Whit Monday: the 18th, as published');
    }

    public function testASasuAndASarlAndAnEurlApproveWithinSixMonthsByLaw(): void
    {
        foreach (['5720' => 'L227-9', '5499' => 'L223-26', '5498' => 'L223-31'] as $form => $article) {
            $obligations = self::ask((string) $form, '2019-04-01', 2026, tax: TaxRegime::CORPORATE_TAX, vat: VatRegime::NORMAL_QUARTERLY, options: self::SMALL);
            $approval = self::one($obligations, 'fr.accounts.approval');
            self::assertSame('2026-06-30', $approval->dueOn->format('Y-m-d'));
            self::assertStringContainsString($article, $approval->legalBasis);
            self::assertNull($approval->condition);
            self::assertSame(['2026-01-15', '2026-04-15', '2026-07-15', '2026-10-15'], self::dates($obligations)['fr.vat.ca3.quarterly']);
        }
    }

    public function testTheVatDayTheProfessionalAccountGives(): void
    {
        $dates = self::dates(self::ask('5499', '2019-04-01', 2026, vat: VatRegime::NORMAL_MONTHLY, options: self::SMALL + ['vat_due_day' => 24]));
        self::assertSame('2026-05-26', $dates['fr.vat.ca3.monthly'][4], '24 May 2026 a Sunday, 25 Whit Monday: the published range ends on the 26th');
        self::assertSame('2026-01-26', $dates['fr.vat.ca3.monthly'][0], '24 January 2026 a Saturday');
    }

    public function testTheSimplifiedRegimeEndsIn2027(): void
    {
        $in2026 = self::ask('5499', '2020-02-01', 2026, vat: VatRegime::SIMPLIFIED, options: self::SMALL + ['vat_last_year' => 5000]);
        $dates = self::dates($in2026);
        self::assertSame(['2026-05-05'], $dates['fr.vat.ca12']);
        self::assertTrue(self::one($in2026, 'fr.vat.ca12')->confirmed);
        self::assertSame(['2026-07-15', '2026-12-15'], self::series($dates, 'fr.vat.ca12.instalment'), 'its last two instalments');
        self::assertArrayNotHasKey('fr.vat.ca3.quarterly', $dates);

        $in2027 = self::ask('5499', '2020-02-01', 2027, vat: VatRegime::SIMPLIFIED, options: self::SMALL + ['vat_last_year' => 5000]);
        $dates = self::dates($in2027);
        self::assertSame(['2027-05-04'], $dates['fr.vat.ca12'], 'the last CA12, for 2026 (impots.gouv.fr, 22 September 2026)');
        self::assertTrue(self::one($in2027, 'fr.vat.ca12')->confirmed);
        self::assertSame([], self::series($dates, 'fr.vat.ca12.instalment'), 'no instalment in 2027 for a calendar year');
        self::assertSame(['2027-04-15', '2027-07-15', '2027-10-15'], $dates['fr.vat.ca3.quarterly'], 'quarterly CA3s from the first quarter of 2027');

        $none = self::dates(self::ask('5499', '2020-02-01', 2026, vat: VatRegime::SIMPLIFIED, options: self::SMALL + ['vat_last_year' => 600]));
        self::assertSame([], self::series($none, 'fr.vat.ca12.instalment'), 'under 1,000 € of VAT last year');
    }

    public function testAYearClosingOn30June(): void
    {
        $obligations = self::ask('5710', '2019-07-01', 2026, '06-30', vat: VatRegime::NORMAL_MONTHLY, options: self::SMALL + ['approval_months' => 6]);
        $dates = self::dates($obligations);
        self::assertSame(['2026-09-30'], $dates['fr.2065'], 'within three months of the closing, as published');
        self::assertTrue(self::one($obligations, 'fr.2065')->confirmed);
        self::assertSame('2026-10-15', self::one($obligations, 'fr.2065')->onlineDueOn?->format('Y-m-d'));
        self::assertSame(['2026-10-15'], $dates['fr.is.balance'], 'the 15th of the fourth month');
        self::assertSame(['2026-03-16', '2026-06-15', '2026-09-15', '2026-12-15'], self::series($dates, 'fr.is.instalment'), 'two years\' instalments: September to June each');
        self::assertSame('2025-07-01/2026-06-30', (string) self::one($obligations, 'fr.is.instalment', '2026-06-15')->period);
        self::assertSame('2026-07-01/2027-06-30', (string) self::one($obligations, 'fr.is.instalment', '2026-09-15')->period);
        self::assertSame(['2026-12-30'], $dates['fr.accounts.approval']);
        self::assertSame(['2026-01-30'], $dates['fr.accounts.filing'], 'the previous year\'s');
    }

    public function testThePublishedDayOfAReturnWinsOverTheRule(): void
    {
        $dates = self::dates(self::ask('5710', '2019-08-01', 2026, '07-31', options: self::SMALL));
        self::assertSame(['2026-10-30'], $dates['fr.2065'], '31 October 2026 a Saturday: the DGFiP published Friday 30 October');

        $obligations = self::ask('5710', '2019-08-01', 2028, '07-31', options: self::SMALL);
        $return = self::one($obligations, 'fr.2065');
        self::assertSame('2028-10-31', $return->dueOn->format('Y-m-d'), 'not published: the rule, three months after the closing');
        self::assertFalse($return->confirmed);
    }

    public function testTheFirstYearOfACompany(): void
    {
        $first = self::ask('5720', '2026-03-02', 2026, vat: VatRegime::NORMAL_MONTHLY, employees: true);
        $dates = self::dates($first);
        self::assertSame(['2026-12-31'], $dates['fr.cfe.1447-c']);
        self::assertArrayNotHasKey('fr.cfe', $dates, 'no CFE for the year of creation');
        self::assertSame([], self::series($dates, 'fr.is.instalment'), 'no instalment in the first financial year');
        self::assertArrayNotHasKey('fr.2065', $dates);
        self::assertSame(['2026-04-15', '2026-05-15', '2026-06-15', '2026-07-15', '2026-08-17', '2026-09-15', '2026-10-15', '2026-11-16', '2026-12-15'], $dates['fr.vat.ca3.monthly'], 'from the month it was created');
        self::assertSame(['2026-04-15', '2026-05-15', '2026-06-15', '2026-07-15', '2026-08-17', '2026-09-15', '2026-10-15', '2026-11-16', '2026-12-15'], $dates['fr.dsn']);
        self::assertSame('2026-03-02/2026-03-31', (string) self::one($first, 'fr.vat.ca3.monthly', '2026-04-15')->period);

        $second = self::ask('5720', '2026-03-02', 2027, vat: VatRegime::NORMAL_MONTHLY, employees: true);
        $dates = self::dates($second);
        self::assertSame(['2027-05-04'], $dates['fr.2065']);
        self::assertSame('2026-03-02/2026-12-31', (string) self::one($second, 'fr.2065')->period);
        self::assertSame(['2027-05-18'], $dates['fr.is.balance']);
        self::assertSame(['2027-06-15', '2027-09-15', '2027-12-15'], self::series($dates, 'fr.is.instalment'), 'March\'s is admitted with June\'s: the first year\'s return is not due yet');
        self::assertStringContainsString('2027-03-15', (string) self::one($second, 'fr.is.instalment', '2027-06-15')->note);
        self::assertSame(['2027-12-15'], $dates['fr.cfe']);
        self::assertArrayNotHasKey('fr.cfe.instalment', $dates);
        self::assertArrayNotHasKey('fr.cvae.balance', $dates, 'no CVAE for the year of creation');
        self::assertSame(['2027-06-30'], $dates['fr.accounts.approval']);
        self::assertSame(['2027-07-30'], $dates['fr.accounts.filing']);
        self::assertSame('2027-05-18', $dates['fr.dsn'][4], 'April\'s DSN: 15 May 2027 a Saturday, 17 May Whit Monday');
        self::assertSame(12, \count($dates['fr.dsn']));
    }

    public function testALongFirstYear(): void
    {
        $dates = self::dates(self::ask('5710', '2026-10-01', 2027, vat: VatRegime::NORMAL_MONTHLY, options: self::SMALL, firstClosing: '2027-12-31'));
        self::assertArrayNotHasKey('fr.2065', $dates, 'its first year closes on 31 December 2027: its return is due in 2028');
        self::assertSame([], self::series($dates, 'fr.is.instalment'));
        self::assertSame(['2027-12-15'], $dates['fr.cfe']);
    }

    public function testWhatItDoesNotSupport(): void
    {
        $france = new France();
        $query = static fn (string $form, ?TaxRegime $tax = null, string $country = 'FR') => new ObligationQuery(new LegalForm($form), new \DateTimeImmutable('2020-01-01'), Period::between(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31')), taxRegime: $tax, country: $country);
        self::assertFalse($france->supports($query('5498')), 'an EURL at income tax by default: its partner\'s own return');
        self::assertTrue($france->supports($query('5498', TaxRegime::CORPORATE_TAX)));
        self::assertFalse($france->supports($query('5499', TaxRegime::INCOME_TAX)));
        self::assertFalse($france->supports($query('5599')), 'an SA');
        self::assertFalse($france->supports($query('6540', null, 'BE')));
        $this->expectException(NotSupportedException::class);
        $france->obligations($query('5599'));
    }
}
