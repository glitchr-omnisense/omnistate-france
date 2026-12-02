<?php

namespace Omnistate\France\Tests;

use Omnistate\France\France;
use Omnistate\Model\LegalForm;
use Omnistate\Model\ObligationKind;
use Omnistate\Model\ObligationQuery;
use Omnistate\Model\Period;
use Omnistate\Model\TaxRegime;

/**
 * The returns of a small company beside its results: the DAS2 (fees paid,
 * CGI, art. 240; BOI-BIC-DECLA-30-70-20 § 140 and § 400), the 2777
 * (prélèvement on dividends and interest, CGI, art. 1671 C and 1678 quater;
 * the DGFiP's calendar, every month of 2025-2027) and the 2561 (IFU, CGI,
 * ann. III, art. 49 D; its notice for the income of 2025).
 */
final class SmallReturnsTest extends ObligationsTestCase
{
    public function testACalendarYearCompany(): void
    {
        $in2026 = self::ask('5499', '2019-04-01', 2026);
        $das2 = self::one($in2026, 'fr.das2');
        self::assertSame('2026-05-05', $das2->dueOn->format('Y-m-d'), 'with the 2065: the second working day after 1 May');
        self::assertTrue($das2->confirmed, 'the 2065\'s day, published');
        self::assertNull($das2->onlineDueOn, 'no extension stated for it');
        self::assertSame('2025', (string) $das2->period, 'the fees paid in the previous calendar year');
        self::assertSame(ObligationKind::DECLARATION, $das2->kind);
        self::assertSame('DAS2-T-SD', $das2->form);
        self::assertStringContainsString('2,400', (string) $das2->condition, 'only above 2,400 € a beneficiary');
        self::assertStringContainsString('art. 240', $das2->legalBasis);
        self::assertStringStartsWith('https://bofip.impots.gouv.fr/', (string) $das2->url);

        $ifu = self::one($in2026, 'fr.2561');
        self::assertSame('2026-02-16', $ifu->dueOn->format('Y-m-d'), '15 February 2026 a Sunday: the tolerance its notice published');
        self::assertTrue($ifu->confirmed);
        self::assertSame('2025', (string) $ifu->period);
        self::assertSame('2561', $ifu->form);
        self::assertStringContainsString('during 2025', (string) $ifu->condition, 'capital_income not given');
        self::assertStringContainsString('49 D', $ifu->legalBasis);
        self::assertArrayNotHasKey('fr.2777', self::dates($in2026), 'no month of payment given: an event the profile does not tell');

        $in2027 = self::dates(self::ask('5499', '2019-04-01', 2027));
        self::assertSame(['2027-05-04'], $in2027['fr.das2']);
        self::assertSame(['2027-02-15'], $in2027['fr.2561']);

        $in2031 = self::one(self::ask('5499', '2019-04-01', 2031), 'fr.2561');
        self::assertSame('2031-02-17', $in2031->dueOn->format('Y-m-d'), '15 February 2031 a Saturday: moved, no tolerance published');
        self::assertFalse($in2031->confirmed);
        self::assertTrue(self::one(self::ask('5499', '2019-04-01', 2028), 'fr.2561')->confirmed, '15 February 2028 a Tuesday: the text\'s day');
    }

    public function testAYearFrom1SeptemberTo31August(): void
    {
        $in2026 = self::ask('5499', '2019-09-01', 2026, '08-31');
        $das2 = self::one($in2026, 'fr.das2');
        self::assertSame('2026-11-30', $das2->dueOn->format('Y-m-d'), 'within three months of the closing of 31 August 2026, as the calendar published the 2065\'s');
        self::assertTrue($das2->confirmed);
        self::assertSame('2025', (string) $das2->period, 'the fees paid in calendar year 2025');
        self::assertSame(['2026-02-16'], self::dates($in2026)['fr.2561'], 'the IFU follows the calendar year, whatever the closing');

        self::assertSame(['2027-11-30'], self::dates(self::ask('5499', '2019-09-01', 2027, '08-31'))['fr.das2']);
        $in2028 = self::one(self::ask('5499', '2019-09-01', 2028, '08-31'), 'fr.das2');
        self::assertSame('2028-11-30', $in2028->dueOn->format('Y-m-d'), 'not published: the rule');
        self::assertFalse($in2028->confirmed);
        self::assertSame('2027', (string) $in2028->period);
    }

    public function testTheMonthItPaysItsDividends(): void
    {
        $obligations = self::ask('5710', '2019-04-01', 2027, options: ['capital_income_month' => 4]);
        $return = self::one($obligations, 'fr.2777');
        self::assertSame('2027-05-18', $return->dueOn->format('Y-m-d'), '15 May 2027 a Saturday, 17 May Whit Monday: the 18th, as the calendar publishes it');
        self::assertTrue($return->confirmed);
        self::assertSame('2027-04-01/2027-04-30', (string) $return->period);
        self::assertSame('2777-SD', $return->form);
        self::assertNull($return->condition, 'the month given');
        self::assertSame('https://www.impots.gouv.fr/professionnel/calendrier-fiscal/2027-05', $return->url);
        self::assertStringContainsString('1678 quater', $return->legalBasis);
        self::assertNull(self::one($obligations, 'fr.2561')->condition, 'a month of payment given: it pays');

        $december = self::dates(self::ask('5710', '2019-04-01', 2026, '08-31', options: ['capital_income_month' => 12]));
        self::assertSame(['2026-01-15'], $december['fr.2777'], 'December 2025\'s, due in January; December 2026\'s in 2027');
        self::assertSame(['2026-11-30'], $december['fr.das2']);

        self::assertArrayNotHasKey('fr.2777', self::dates(self::ask('5720', '2026-03-02', 2026, options: ['capital_income_month' => 2])), 'February 2026, before its creation');
    }

    public function testTheCondition(): void
    {
        $none = self::dates(self::ask('5499', '2019-04-01', 2026, options: ['capital_income' => false, 'capital_income_month' => 6]));
        self::assertArrayNotHasKey('fr.2561', $none, 'it pays no income from movable capital');
        self::assertArrayNotHasKey('fr.2777', $none);
        self::assertArrayHasKey('fr.das2', $none, 'the fees are another matter');

        self::assertNull(self::one(self::ask('5499', '2019-04-01', 2026, options: ['capital_income' => true]), 'fr.2561')->condition);

        $sci = self::dates(self::ask('6540', '2015-06-01', 2026, options: ['capital_income' => true, 'capital_income_month' => 6]));
        self::assertArrayNotHasKey('fr.2561', $sci, 'an SCI at income tax: its partners are taxed on its results');
        self::assertArrayNotHasKey('fr.2777', $sci);
        self::assertSame(['2026-05-05'], $sci['fr.das2'], 'with its 2072');

        $atCorporateTax = self::dates(self::ask('6540', '2015-06-01', 2026, tax: TaxRegime::CORPORATE_TAX, options: ['capital_income_month' => 6]));
        self::assertSame(['2026-07-15'], $atCorporateTax['fr.2777']);
        self::assertSame(['2026-02-16'], $atCorporateTax['fr.2561']);

        $this->expectException(\InvalidArgumentException::class);
        self::ask('5499', '2019-04-01', 2026, options: ['capital_income_month' => 13]);
    }

    public function testTheFirstYear(): void
    {
        $first = self::dates(self::ask('5710', '2026-03-02', 2026));
        self::assertArrayNotHasKey('fr.das2', $first, 'nothing paid before its creation');
        self::assertArrayNotHasKey('fr.2561', $first);

        $second = self::ask('5710', '2026-03-02', 2027);
        self::assertSame(['2027-05-04'], self::dates($second)['fr.das2']);
        self::assertSame(['2027-02-15'], self::dates($second)['fr.2561']);
        self::assertSame('2026', (string) self::one($second, 'fr.das2')->period);
    }

    public function testInFrench(): void
    {
        $query = static fn (string $locale): ObligationQuery => new ObligationQuery(
            new LegalForm('5499'), new \DateTimeImmutable('2019-04-01'), Period::between(new \DateTimeImmutable('2027-01-01'), new \DateTimeImmutable('2027-12-31')),
            options: ['capital_income_month' => 6], locale: $locale,
        );
        $french = (new France())->obligations($query('fr'));
        self::assertSame('Prélèvements et retenues à la source sur les revenus de capitaux mobiliers payés en juin 2027 (déclaration n° 2777)', self::one($french, 'fr.2777')->title);
        self::assertSame('DGFiP (service « Tiers déclarants » de l\'espace professionnel)', self::one($french, 'fr.2561')->office);
        self::assertSame('Déclaration des honoraires, vacations, commissions, courtages, ristournes et autres rémunérations versés en 2026 (DAS2)', self::one($french, 'fr.das2')->title);
        self::assertSame('Prélèvement and withholding taxes on the income from movable capital paid in 2027-06 (2777)', self::one((new France())->obligations($query('en')), 'fr.2777')->title);
    }
}
