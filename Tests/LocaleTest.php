<?php

namespace Omnistate\France\Tests;

use Omnistate\France\France;
use Omnistate\France\Texts;
use Omnistate\Model\LegalForm;
use Omnistate\Model\Obligation;
use Omnistate\Model\ObligationQuery;
use Omnistate\Model\Period;
use Omnistate\Model\TaxRegime;
use Omnistate\Model\VatRegime;

/** The same obligations in English and in French: every text field in the language asked, the rest unchanged. */
final class LocaleTest extends ObligationsTestCase
{
    /**
     * Every kind of obligation it writes, over 2026-2027.
     *
     * @return list<Obligation>
     */
    private static function everything(string $locale): array
    {
        $france = new France();
        $within = Period::between(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2027-12-31'));
        $sci = new ObligationQuery(new LegalForm('6540'), new \DateTimeImmutable('2026-03-12'), $within, ownsProperty: true, locale: $locale);
        $simplified = new ObligationQuery(new LegalForm('5499'), new \DateTimeImmutable('2019-04-01'), $within, vatRegime: VatRegime::SIMPLIFIED, hasEmployees: true, ownsProperty: true, locale: $locale);
        $sas = new ObligationQuery(new LegalForm('5710'), new \DateTimeImmutable('2026-03-02'), $within, taxRegime: TaxRegime::CORPORATE_TAX, vatRegime: VatRegime::NORMAL_MONTHLY, locale: $locale);
        $big = new ObligationQuery(new LegalForm('5720'), new \DateTimeImmutable('2019-04-01'), $within, vatRegime: VatRegime::NORMAL_QUARTERLY, options: ['capital_income_month' => 6], locale: $locale);

        return [...$france->obligations($sci), ...$france->obligations($simplified), ...$france->obligations($sas), ...$france->obligations($big)];
    }

    public function testEveryCodeComesInBothLanguagesWithTheSameDatesFormsAndUrls(): void
    {
        $english = self::everything('en');
        $french = self::everything('fr-FR');
        self::assertCount(\count($english), $french);
        $codes = [];
        foreach ($english as $i => $en) {
            $fr = $french[$i];
            $codes[$en->code] = true;
            self::assertSame('en', $en->locale);
            self::assertSame('fr', $fr->locale);
            self::assertSame([$en->code, $en->dueOn->format('Y-m-d'), $en->onlineDueOn?->format('Y-m-d'), $en->form, $en->url, $en->confirmed, $en->kind, (string) $en->period, null === $en->condition],
                [$fr->code, $fr->dueOn->format('Y-m-d'), $fr->onlineDueOn?->format('Y-m-d'), $fr->form, $fr->url, $fr->confirmed, $fr->kind, (string) $fr->period, null === $fr->condition], $en->code);
            self::assertNotSame($en->title, $fr->title, $en->code.': its title');
            self::assertNotSame($en->office, $fr->office, $en->code.': its office');
            if (null !== $en->note) {
                self::assertNotSame($en->note, $fr->note, $en->code.': its note');
            }
            if (null !== $en->condition) {
                self::assertNotSame($en->condition, $fr->condition, $en->code.': its condition');
            }
            foreach ([$fr->title, $fr->office, $fr->legalBasis, $fr->condition, $fr->note] as $text) {
                self::assertStringNotContainsString('%', str_replace(['50 %', '55 %', '40 %'], '', (string) $text), 'every placeholder filled');
                self::assertStringNotContainsString('{shift}', (string) $text);
            }
        }
        self::assertSame([
            'fr.2065', 'fr.2072', 'fr.2561', 'fr.2777', 'fr.accounts.approval', 'fr.accounts.filing', 'fr.cfe', 'fr.cfe.1447-c', 'fr.cfe.instalment', 'fr.cvae.1330', 'fr.cvae.balance', 'fr.cvae.instalment',
            'fr.das2', 'fr.dsn', 'fr.is.balance', 'fr.is.instalment', 'fr.occupation', 'fr.property-tax', 'fr.vat.ca12', 'fr.vat.ca12.instalment', 'fr.vat.ca3.monthly', 'fr.vat.ca3.quarterly',
        ], array_keys(self::sorted(array_fill_keys(array_map(static fn (string $code): string => (string) preg_replace('/^(.+\.instalment)\.\d+$/', '$1', $code), array_keys($codes)), true))), 'every code it writes was compared');
    }

    public function testTheAdministrationsOwnTerms(): void
    {
        $sci = self::ask('6540', '2015-06-01', 2026, property: true, options: ['unfurnished_homes_only' => true]);
        self::assertSame('Return of the results of a property company not liable to corporate tax (2072-S, or 2072-C)', self::one($sci, 'fr.2072')->title, 'English by default');

        $french = (new France())->obligations(new ObligationQuery(new LegalForm('6540'), new \DateTimeImmutable('2015-06-01'), Period::between(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31')), ownsProperty: true, options: ['unfurnished_homes_only' => true], locale: 'fr'));
        $return = self::one($french, 'fr.2072');
        self::assertSame('Déclaration de résultats n° 2072 des sociétés civiles immobilières non soumises à l\'impôt sur les sociétés (2072-S ou 2072-C)', $return->title);
        self::assertSame('Service des impôts des entreprises (SIE)', $return->office);
        self::assertSame('CGI, ann. III, art. 46 B à 46 D ; télétransmission obligatoire (CGI, art. 1649 quater B quater, VI)', $return->legalBasis);
        self::assertSame('Taxes foncières 2026 : paiement', self::one($french, 'fr.property-tax')->title);
        self::assertSame('Déclaration d\'occupation des biens immobiliers au 1er janvier 2026 (Gérer mes biens immobiliers)', self::one($french, 'fr.occupation')->title);

        $sas = (new France())->obligations(new ObligationQuery(new LegalForm('5710'), new \DateTimeImmutable('2026-03-02'), Period::between(new \DateTimeImmutable('2027-01-01'), new \DateTimeImmutable('2027-12-31')), vatRegime: VatRegime::NORMAL_QUARTERLY, hasEmployees: true, locale: 'fr'));
        self::assertSame('Cotisation foncière des entreprises (CFE) 2027 : paiement du solde', self::one($sas, 'fr.cfe')->title);
        self::assertSame('Greffe du tribunal de commerce (par le guichet unique)', self::one($sas, 'fr.accounts.filing')->office);
        self::assertSame('Code de commerce, art. L232-23 ; Code de commerce, art. R123-111', self::one($sas, 'fr.accounts.filing')->legalBasis);
        self::assertSame('Déclaration et paiement de la TVA de 1er trimestre 2027 (CA3)', self::one($sas, 'fr.vat.ca3.quarterly', '2027-04-15')->title);
        self::assertSame('Déclaration sociale nominative (DSN) de avril 2027 et paiement des cotisations', self::one($sas, 'fr.dsn', '2027-05-18')->title);
        self::assertStringContainsString('15/03/2027', (string) self::one($sas, 'fr.is.instalment', '2027-06-15')->note, 'the instalment admitted with it, as a French date');
        self::assertStringContainsString('jour ouvrable suivant', self::one($sas, 'fr.is.balance')->legalBasis);
    }

    public function testALanguageItDoesNotWriteIsEnglish(): void
    {
        $german = (new France())->obligations(new ObligationQuery(new LegalForm('6540'), new \DateTimeImmutable('2015-06-01'), Period::between(new \DateTimeImmutable('2026-05-01'), new \DateTimeImmutable('2026-05-31')), locale: 'de_DE'));
        self::assertSame('en', self::one($german, 'fr.2072')->locale);
        self::assertSame('Service des impôts des entreprises (DGFiP)', self::one($german, 'fr.2072')->office);
        self::assertSame(['en', 'fr'], Texts::LANGUAGES);
    }

    /**
     * @param array<string, true> $codes
     *
     * @return array<string, true>
     */
    private static function sorted(array $codes): array
    {
        ksort($codes);

        return $codes;
    }
}
