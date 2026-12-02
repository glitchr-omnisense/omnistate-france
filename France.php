<?php

namespace Omnistate\France;

use Omnisense\Contracts\Policy\DeclaresUsagePolicyInterface;
use Omnisense\Contracts\Policy\UsagePolicy;
use Omnistate\Exception\NotSupportedException;
use Omnistate\Model\LegalForm;
use Omnistate\Model\Obligation;
use Omnistate\Model\ObligationKind;
use Omnistate\Model\ObligationQuery;
use Omnistate\Model\PartialDate;
use Omnistate\Model\Period;
use Omnistate\Model\TaxRegime;
use Omnistate\Model\VatRegime;
use Omnistate\Registry\ObligationRegistryInterface;

/**
 * The dated legal and tax obligations of a French company, from its
 * profile: its returns, payments, partners' decisions and filings within a
 * period. No service is asked: the rules are this package's, each checked
 * against the text it rests on and the DGFiP's published calendar
 * (docs/index.md, "Verified, and not").
 *
 *     $france = new France();
 *     $obligations = $france->obligations(new ObligationQuery(
 *         legalForm: new LegalForm('6540'),                 // INSEE's legal category: an SCI
 *         createdOn: new \DateTimeImmutable('2019-03-12'),
 *         within: Period::between(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31')),
 *         ownsProperty: true,
 *         options: ['unfurnished_homes_only' => true],
 *     ));
 *
 * The legal forms it knows (INSEE's categories): 6540 SCI (income tax by
 * default, corporate tax when it opted), 5499 SARL, 5498 EURL, 5710 SAS,
 * 5720 SASU - at corporate tax (an EURL's default is income tax, where its
 * results go on a return of the partner's own trade, which this package
 * does not know: supports() is false then).
 *
 * It writes in English and in French (ObligationQuery::$locale "fr", "fr-FR"...:
 * the administration's own terms - « Déclaration de résultats n° 2072 »,
 * « Service des impôts des entreprises »), English for any other language;
 * codes, forms and URLs are the same in both (Texts holds every text).
 *
 * The options it reads (ObligationQuery::$options), each optional - an
 * obligation that depends on one it is not given carries a $condition:
 *
 * - "turnover" (number): the last financial year's turnover excluding VAT, in euros
 *   (CVAE above 152,500 and 500,000; an SCI's CFE from 100,000 of receipts);
 * - "corporate_tax" (number): the corporate tax of the last financial year closed (instalments above 3,000);
 * - "vat_last_year" (number): last year's VAT due (simplified regime: no instalment under 1,000);
 * - "cfe_last_year" (number): last year's CFE (an instalment in June from 3,000);
 * - "cvae_last_year" (number): last year's CVAE (two instalments above 1,500);
 * - "vat_due_day" (integer 15 to 24): the day of the month the company's online professional
 *   account gives for its VAT; without it, the 15th - the earliest -, unconfirmed either way;
 * - "headcount" (integer): employees, for the DSN's day (the 5th from 50, the 15th below);
 * - "unfurnished_homes_only" (bool): the company only lets unfurnished homes (an SCI managing a
 *   private estate): outside the CFE and the CVAE, inside the declaration of occupation;
 * - "approval_months" (integer 1 to 12): the months the statutes give the partners to approve the
 *   accounts, where the law sets none (an SCI, a SAS with several partners);
 * - "capital_income" (bool): the company, at corporate tax, pays dividends or other income from
 *   movable capital (interest on its partners' current accounts...): the 2561 (IFU) each year;
 *   false: neither the 2561 nor the 2777;
 * - "capital_income_month" (integer 1 to 12): the month it pays them each year: the 2777 due the
 *   month after (without it, no 2777 is returned - its date is the payment's, an event).
 */
final class France implements ObligationRegistryInterface, DeclaresUsagePolicyInterface
{
    /** The usage policy its package declares (omnisense/contracts' schema). */
    public const POLICY = __DIR__.'/policy.json';

    /**
     * The legal forms it knows, by INSEE legal category: [short name, name, default tax regime].
     *
     * @var array<int|string, array{string, string, 'income_tax'|'corporate_tax'}>
     */
    public const LEGAL_FORMS = [
        '5498' => ['EURL', 'SARL unipersonnelle (EURL)', 'income_tax'],
        '5499' => ['SARL', 'Société à responsabilité limitée (SARL)', 'corporate_tax'],
        '5710' => ['SAS', 'Société par actions simplifiée (SAS)', 'corporate_tax'],
        '5720' => ['SASU', 'Société par actions simplifiée à associé unique (SASU)', 'corporate_tax'],
        '6540' => ['SCI', 'Société civile immobilière (SCI)', 'income_tax'],
    ];

    /** The last tax year of the CVAE: abolished from 2030 (the finance law for 2025, kept so by the one for 2026). */
    private const CVAE_LAST_YEAR = 2029;

    private const BOFIP_INSTALMENTS = 'https://bofip.impots.gouv.fr/bofip/3558-PGP.html';
    private const BOFIP_NEW_COMPANIES = 'https://bofip.impots.gouv.fr/bofip/3564-PGP.html/identifiant=BOI-IS-DECLA-20-30-20260121';
    private const RSI_ABOLISHED = 'https://www.impots.gouv.fr/actualite/le-regime-simplifie-dimposition-la-tva-est-supprime-compter-du-1er-janvier-2027';
    private const SCI_BOOKLET = 'https://www.impots.gouv.fr/sites/default/files/media/1_metier/2_professionnel/EV/1_creation_entreprise/livret_fiscal/nid_12250_sci_livret_fiscal_createur_dentreprise.pdf';
    private const CFE_PAGE = 'https://entreprendre.service-public.gouv.fr/vosdroits/F23547';
    private const CVAE_PAGE = 'https://entreprendre.service-public.gouv.fr/vosdroits/F23546';
    private const ACCOUNTS_PAGE = 'https://entreprendre.service-public.gouv.fr/vosdroits/F31214';
    private const DSN_PAGE = 'https://entreprendre.service-public.gouv.fr/vosdroits/F34059';
    private const OCCUPATION_PAGE = 'https://www.service-public.gouv.fr/particuliers/actualites/A16511';
    private const SCI_ACCOUNTS = 'https://bofip.impots.gouv.fr/bofip/1237-PGP.html';
    private const BOFIP_FEES = 'https://bofip.impots.gouv.fr/bofip/8661-PGP.html/identifiant=BOI-BIC-DECLA-30-70-20-20250212';
    private const IFU_NOTICE = 'https://www.impots.gouv.fr/sites/default/files/formulaires/2561/2025/2561_5246.pdf';

    /** The language the current call writes its texts in: "en" or "fr" (Texts::LANGUAGES). */
    private string $language = 'en';

    /** Its usage policy, as its package declares it: policy.json beside this class. */
    public function usagePolicy(): UsagePolicy
    {
        return UsagePolicy::fromFile(self::POLICY);
    }

    public function name(): string
    {
        return 'france';
    }

    public function countries(): array
    {
        return ['FR'];
    }

    /** A French company of a legal form it knows, at a tax regime it covers (an SCI at either, the others at corporate tax). */
    public function supports(ObligationQuery $query): bool
    {
        if ('FR' !== $query->country || !isset(self::LEGAL_FORMS[$query->legalForm->code])) {
            return false;
        }

        return $this->isSci($query) || TaxRegime::CORPORATE_TAX === $this->taxRegime($query);
    }

    /** The legal form as this package names it: its INSEE code, name and short name; null when it does not know the code. */
    public static function legalForm(string $code): ?LegalForm
    {
        $form = self::LEGAL_FORMS[$code] ?? null;

        return null === $form ? null : new LegalForm($code, $form[1], $form[0]);
    }

    /** The tax regime the profile gives, else the legal form's default (an SCI and an EURL: income tax; the others: corporate tax). */
    public function taxRegime(ObligationQuery $query): TaxRegime
    {
        return $query->taxRegime ?? TaxRegime::from(self::LEGAL_FORMS[$query->legalForm->code][2] ?? 'corporate_tax');
    }

    public function obligations(ObligationQuery $query): array
    {
        if (!$this->supports($query)) {
            throw new NotSupportedException(\sprintf('omnistate/france does not support that profile (%s, legal form %s, %s): its legal forms are %s, at corporate tax but for an SCI.', $query->country, $query->legalForm->code, $this->taxRegime($query)->value, implode(', ', array_keys(self::LEGAL_FORMS))));
        }
        $this->language = $query->languageAmong(Texts::LANGUAGES);
        $years = $this->financialYears($query);
        $all = [
            ...$this->resultsReturns($query, $years),
            ...$this->corporateTax($query, $years),
            ...$this->vat($query, $years),
            ...$this->localTaxes($query),
            ...$this->property($query),
            ...$this->accounts($query, $years),
            ...$this->payroll($query),
            ...$this->fees($query, $years),
            ...$this->capitalIncome($query),
        ];
        $due = array_values(array_filter($all, static fn (Obligation $obligation): bool => $query->covers($obligation->dueOn) && $obligation->dueOn >= $query->createdOn));
        usort($due, static fn (Obligation $a, Obligation $b): int => [$a->dueOn, $a->code, (string) $a->period] <=> [$b->dueOn, $b->code, (string) $b->period]);

        return $due;
    }

    /**
     * The company's financial years from its creation to a year past the
     * period asked: [index (0: the first), first day, closing day].
     *
     * @return list<array{int, \DateTimeImmutable, \DateTimeImmutable}>
     */
    private function financialYears(ObligationQuery $query): array
    {
        $years = [];
        $start = $query->createdOn;
        $end = $query->firstClosing();
        $last = (int) $query->to()->format('Y') + 1;
        for ($index = 0; (int) $end->format('Y') <= $last; ++$index) {
            $years[] = [$index, $start, $end];
            $start = $end->modify('+1 day');
            $next = $query->closingIn((int) $end->format('Y') + 1);
            // A first closing given on another day than the closing day: the next closing day at least a month after it.
            $end = $next > $end->modify('+1 month') ? $next : $query->closingIn((int) $end->format('Y') + 2);
        }

        return $years;
    }

    /**
     * The return of the results: an SCI at income tax files the 2072, a
     * company at corporate tax the 2065 and its annexes (the liasse).
     *
     * @param list<array{int, \DateTimeImmutable, \DateTimeImmutable}> $years
     *
     * @return list<Obligation>
     */
    private function resultsReturns(ObligationQuery $query, array $years): array
    {
        $obligations = [];
        foreach ($years as [, $start, $end]) {
            $period = Period::between($start, $end);
            if (TaxRegime::INCOME_TAX === $this->taxRegime($query)) {
                $year = (int) $end->format('Y') + 1;
                [$due, $online, $confirmed] = $this->annualReturn($year, '2072');
                $obligations[] = $this->make(
                    'fr.2072', $this->t('2072.title'), $this->t('office.sie'), $due,
                    $this->t('2072.basis'), $period, ObligationKind::DECLARATION,
                    Calendar::url($year, 5), $confirmed, $online, '2072-S-SD',
                    note: $this->t('2072.note'),
                );
                continue;
            }
            [$due, $online, $confirmed] = $this->closingReturn($end, '2065');
            $obligations[] = $this->make(
                'fr.2065', $this->t('2065.title'), $this->t('office.sie'), $due,
                'CGI, art. 223, 1', $period, ObligationKind::DECLARATION,
                Calendar::url((int) $due->format('Y'), (int) $due->format('n')), $confirmed, $online, '2065-SD',
                note: $this->t('2065.note'),
            );
        }

        return $obligations;
    }

    /**
     * Corporate tax: the balance (2572) of each financial year, and the
     * instalments (2571) of each year but the first.
     *
     * @param list<array{int, \DateTimeImmutable, \DateTimeImmutable}> $years
     *
     * @return list<Obligation>
     */
    private function corporateTax(ObligationQuery $query, array $years): array
    {
        if (TaxRegime::CORPORATE_TAX !== $this->taxRegime($query)) {
            return [];
        }
        $obligations = [];
        $tax = $query->number('corporate_tax');
        foreach ($years as [$index, $start, $end]) {
            $period = Period::between($start, $end);
            $nominal = '12-31' === $end->format('m-d') ? self::date((int) $end->format('Y') + 1, 5, 15) : self::date((int) $end->format('Y'), (int) $end->format('n'), 15)->modify('+4 months');
            $balance = Holidays::nextWorkingDay($nominal);
            $obligations[] = $this->make(
                'fr.is.balance', $this->t('is.balance.title'), $this->t('office.sie'), $balance,
                $this->t('is.balance.basis'), $period, ObligationKind::PAYMENT,
                Calendar::url((int) $balance->format('Y'), (int) $balance->format('n')), true, null, '2572-SD',
                note: $this->t('is.balance.note'),
            );
            if (0 === $index || (null !== $tax && $tax <= 3000)) {
                continue; // A new company pays no instalment during its first financial year (CGI, art. 1668, 1).
            }
            $dates = $this->instalmentDates($start, $end);
            $skipped = [];
            $firstReturn = 1 === $index ? $this->closingReturn($years[0][2], '2065')[0] : null;
            foreach ($dates as $number => $date) {
                $dueOn = Holidays::nextWorkingDay($date);
                if (null !== $firstReturn && $dueOn < $firstReturn) {
                    $skipped[] = Texts::day($dueOn, $this->language);
                    continue;
                }
                $obligations[] = $this->make(
                    'fr.is.instalment.'.($number + 1), $this->t('is.instalment.title', $number + 1, \count($dates)), $this->t('office.sie'), $dueOn,
                    $this->t('is.instalment.basis'), $period, ObligationKind::PAYMENT,
                    [] === $skipped ? self::BOFIP_INSTALMENTS : self::BOFIP_NEW_COMPANIES, true, null, '2571-SD',
                    null === $tax ? $this->t('is.instalment.condition') : null,
                    [] === $skipped ? null : $this->t('is.instalment.note', implode(', ', $skipped)),
                );
                $skipped = [];
            }
        }

        return $obligations;
    }

    /**
     * The instalments' days of a financial year (CGI, ann. III, art. 360 bis):
     * the quarter's 15th (March, June, September, December) the closing day
     * names for the last one, as many as the year holds quarterly days.
     *
     * @return list<\DateTimeImmutable>
     *
     * @internal also how TaxAccount numbers the instalments it reads
     */
    public static function instalmentDates(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $day = (int) $end->format('nd');
        $lastMonth = match (true) {
            $day >= 1120 || $day <= 219 => 12,
            $day <= 519 => 3,
            $day <= 819 => 6,
            default => 9,
        };
        $last = self::date((int) $end->format('Y'), $lastMonth, 15);
        if ($last > $end->modify('+26 days')) {
            $last = $last->modify('-1 year');
        }
        $count = 0;
        for ($date = self::date((int) $start->format('Y'), 3, 15); $date <= $end; $date = $date->modify('+3 months')) {
            $count += $date >= $start ? 1 : 0;
        }
        $dates = [];
        for ($n = max(1, $count) - 1; $n >= 0; --$n) {
            $dates[] = $last->modify(\sprintf('-%d months', 3 * $n));
        }

        return $dates;
    }

    /**
     * VAT: the returns of the profile's regime - monthly or quarterly CA3, or
     * the simplified regime's annual CA12 and its two instalments until it
     * ends (1 January 2027: its companies go to quarterly CA3s).
     *
     * @param list<array{int, \DateTimeImmutable, \DateTimeImmutable}> $years
     *
     * @return list<Obligation>
     */
    private function vat(ObligationQuery $query, array $years): array
    {
        $obligations = [];
        $day = $query->integer('vat_due_day');
        if (null !== $day && ($day < 15 || $day > 24)) {
            throw new \InvalidArgumentException('The option "vat_due_day" is the day of the month the professional account gives, from 15 to 24.');
        }
        $quarterlyFrom = null;
        if (VatRegime::SIMPLIFIED === $query->vatRegime) {
            [$simplified, $quarterlyFrom] = $this->simplifiedVat($query, $years, $day);
            array_push($obligations, ...$simplified);
        }
        $monthly = VatRegime::NORMAL_MONTHLY === $query->vatRegime;
        if (!$monthly && VatRegime::NORMAL_QUARTERLY !== $query->vatRegime && null === $quarterlyFrom) {
            return $obligations;
        }
        $step = $monthly ? 1 : 3;
        $created = self::date((int) $query->createdOn->format('Y'), (int) $query->createdOn->format('n'), 1);
        $last = self::date((int) $query->to()->format('Y'), 12, 1);
        for ($month = self::date((int) $query->from()->format('Y') - 1, 1, 1); $month <= $last; $month = $month->modify(\sprintf('+%d months', $step))) {
            $periodEnd = $month->modify(\sprintf('+%d months', $step))->modify('-1 day');
            if ($periodEnd < $created || (null !== $quarterlyFrom && $month < $quarterlyFrom)) {
                continue;
            }
            $dueMonth = $periodEnd->modify('+1 day');
            $dueOn = Holidays::nextWorkingDay(self::date((int) $dueMonth->format('Y'), (int) $dueMonth->format('n'), $day ?? 15));
            $start = $month < $query->createdOn ? $query->createdOn : $month;
            $obligations[] = $this->make(
                $monthly ? 'fr.vat.ca3.monthly' : 'fr.vat.ca3.quarterly',
                $this->t('ca3.title', $monthly ? Texts::month($month, $this->language) : Texts::quarter($month, $this->language)),
                $this->t('office.sie'), $dueOn,
                $this->t('ca3.basis'), Period::between($start, $periodEnd), ObligationKind::DECLARATION,
                null !== $quarterlyFrom && $month < self::date(2028, 1, 1) ? self::RSI_ABOLISHED : Calendar::url((int) $dueOn->format('Y'), (int) $dueOn->format('n')), false, null, '3310-CA3-SD',
                note: $this->t(null === $day ? 'ca3.note.day' : 'ca3.note.given').(null !== $quarterlyFrom ? $this->t('ca3.note.rsi') : '')
                    .(null !== $quarterlyFrom && $month->format('Y-m-d') === $quarterlyFrom->format('Y-m-d') && $quarterlyFrom > self::date(2027, 1, 1) ? $this->t('ca3.note.offset') : ''),
            );
        }

        return $obligations;
    }

    /**
     * The simplified regime until its end: the annual CA12 (3517-S) of each
     * financial year closed until November 2027, the instalments of July and
     * December until December 2026 (July 2027 for a year closing from July to
     * November 2027), and the first day of its quarterly CA3s.
     *
     * @param list<array{int, \DateTimeImmutable, \DateTimeImmutable}> $years
     *
     * @return array{list<Obligation>, \DateTimeImmutable}
     */
    private function simplifiedVat(ObligationQuery $query, array $years, ?int $day): array
    {
        $obligations = [];
        $quarterlyFrom = self::date(2027, 1, 1);
        $vat = $query->number('vat_last_year');
        foreach ($years as [$index, $start, $end]) {
            if ($end > self::date(2027, 11, 30)) {
                break;
            }
            if ($end >= self::date(2027, 1, 1)) {
                // A year not closed on 31 December keeps the regime until its closing in 2027; the quarterly CA3s start with the next calendar quarter.
                $after = $end->modify('+1 day');
                $quarterlyFrom = self::date((int) $after->format('Y'), 3 * intdiv((int) $after->format('n') - 1, 3) + 1, 1);
                if ($quarterlyFrom < $after) {
                    $quarterlyFrom = $quarterlyFrom->modify('+3 months');
                }
            }
            [$due, , $confirmed] = $this->closingReturn($end, 'ca12');
            $obligations[] = $this->make(
                'fr.vat.ca12', $this->t('ca12.title'), $this->t('office.sie'), $due,
                $this->t('ca12.basis'), Period::between($start, $end), ObligationKind::DECLARATION,
                $end >= self::date(2026, 1, 1) ? self::RSI_ABOLISHED : Calendar::url((int) $due->format('Y'), (int) $due->format('n')), $confirmed, null, '3517-S-SD',
                note: $this->t('ca12.note').($end >= self::date(2027, 1, 1) ? $this->t('ca12.note.last') : ''),
            );
            if (0 === $index || (null !== $vat && $vat < 1000)) {
                continue; // The first year's instalments are not returned (docs, "Verified, and not").
            }
            foreach ([7 => '55 %', 12 => '40 %'] as $month => $share) {
                for ($year = (int) $start->format('Y'); $year <= (int) $end->format('Y'); ++$year) {
                    $date = self::date($year, $month, $day ?? 15);
                    $stillDue = $year <= 2026 || (2027 === $year && 7 === $month && $end >= self::date(2027, 7, 1));
                    if ($date < $start || $date > $end || !$stillDue) {
                        continue;
                    }
                    $dueOn = Holidays::nextWorkingDay($date);
                    $obligations[] = $this->make(
                        'fr.vat.ca12.instalment.'.\sprintf('%02d', $month), $this->t('ca12.instalment.title', $this->t('month.'.$month), $year, $share), $this->t('office.sie'), $dueOn,
                        $this->t('ca12.instalment.basis'), Period::between($start, $end), ObligationKind::PAYMENT,
                        $year >= 2026 ? self::RSI_ABOLISHED : Calendar::url($year, $month), false, null, '3514-SD',
                        null === $vat ? $this->t('ca12.instalment.condition') : null,
                        $this->t(null === $day ? 'ca12.instalment.note.day' : 'ca12.instalment.note.given').$this->t('ca12.instalment.note.last'),
                    );
                }
            }
        }

        return [$obligations, $quarterlyFrom];
    }

    /**
     * The local business taxes: the CFE (its first-year declaration 1447-C,
     * its balance in December, its instalment in June from 3,000 €) and the
     * CVAE's returns and payments where the turnover makes them due.
     *
     * @return list<Obligation>
     */
    private function localTaxes(ObligationQuery $query): array
    {
        if ($this->isSci($query) && true === $query->flag('unfurnished_homes_only')) {
            return []; // Letting unfurnished homes is outside the CFE (CGI, art. 1447, I), so outside the CVAE.
        }
        $turnover = $query->number('turnover');
        $liable = null;
        if ($this->isSci($query)) {
            if (null !== $turnover && $turnover < 100000) {
                return [];
            }
            $liable = null === $turnover ? $this->t('cfe.sci.condition') : null;
        }
        $created = (int) $query->createdOn->format('Y');
        $obligations = [];
        $obligations[] = $this->make(
            'fr.cfe.1447-c', $this->t('1447c.title'), $this->t('office.sie'), self::date($created, 12, 31),
            'CGI, art. 1477, II', Period::between($query->createdOn, self::date($created, 12, 31)), ObligationKind::DECLARATION,
            self::SCI_BOOKLET, true, null, '1447-C-SD', $liable,
            $this->t('1447c.note'),
        );
        $cfe = $query->number('cfe_last_year');
        for ($year = max($created + 1, (int) $query->from()->format('Y')); $year <= (int) $query->to()->format('Y'); ++$year) {
            $dueOn = Holidays::nextWorkingDay(self::date($year, 12, 15));
            $obligations[] = $this->make(
                'fr.cfe', $this->t('cfe.title', $year), $this->t('office.sie'), $dueOn,
                $this->t('cfe.basis'), Period::year($year), ObligationKind::PAYMENT,
                self::CFE_PAGE, true, null, null, $liable,
                $this->t('cfe.note'),
            );
            if ($year >= $created + 2 && (null === $cfe || $cfe >= 3000)) {
                $obligations[] = $this->make(
                    'fr.cfe.instalment', $this->t('cfe.instalment.title', $year), $this->t('office.sie'), Holidays::nextWorkingDay(self::date($year, 6, 15)),
                    $this->t('cfe.instalment.basis'), Period::year($year), ObligationKind::PAYMENT,
                    Calendar::url($year, 6), true, null, null,
                    self::conditions($liable, null === $cfe ? $this->t('cfe.instalment.condition') : null),
                    $this->t('cfe.instalment.note'),
                );
            }
        }
        array_push($obligations, ...$this->cvae($query, $liable, $turnover));

        return $obligations;
    }

    /** @return list<Obligation> */
    private function cvae(ObligationQuery $query, ?string $liable, ?float $turnover): array
    {
        if (null !== $turnover && $turnover <= 152500) {
            return [];
        }
        $obligations = [];
        $created = (int) $query->createdOn->format('Y');
        $cvae = $query->number('cvae_last_year');
        for ($year = (int) $query->from()->format('Y'); $year <= (int) $query->to()->format('Y'); ++$year) {
            $taxYear = $year - 1;
            if ($taxYear < $created || $taxYear > self::CVAE_LAST_YEAR) {
                continue;
            }
            [$due, $online, $confirmed] = $this->annualReturn($year, '1330-cvae');
            $obligations[] = $this->make(
                'fr.cvae.1330', $this->t('1330.title', $taxYear), $this->t('office.sie'), $due,
                'CGI, art. 1586 octies', Period::year($taxYear), ObligationKind::DECLARATION,
                self::CVAE_PAGE, $confirmed, $online, '1330-CVAE-SD',
                self::conditions($liable, null === $turnover ? $this->t('1330.condition') : null),
                $this->t('1330.note'),
            );
            if ($taxYear === $created || (null !== $turnover && $turnover <= 500000)) {
                continue; // No CVAE for the year of creation, nor under 500,000 € of turnover.
            }
            [$due, , $confirmed] = $this->annualReturn($year, '1329-def');
            $obligations[] = $this->make(
                'fr.cvae.balance', $this->t('cvae.balance.title', $taxYear), $this->t('office.sie'), $due,
                'CGI, art. 1679 septies', Period::year($taxYear), ObligationKind::PAYMENT,
                self::CVAE_PAGE, $confirmed, null, '1329-DEF-SD',
                self::conditions($liable, null === $turnover ? $this->t('cvae.balance.condition') : null),
                $this->t('cvae.balance.note'),
            );
        }
        for ($year = (int) $query->from()->format('Y'); $year <= min((int) $query->to()->format('Y'), self::CVAE_LAST_YEAR); ++$year) {
            if ($year <= $created + 1 || (null !== $cvae && $cvae <= 1500) || (null !== $turnover && $turnover <= 500000)) {
                continue;
            }
            foreach ([6 => 'first', 9 => 'second'] as $month => $which) {
                $number = 6 === $month ? 1 : 2;
                $obligations[] = $this->make(
                    'fr.cvae.instalment.'.$number, $this->t('cvae.instalment.'.$which, $year), $this->t('office.sie'), Holidays::nextWorkingDay(self::date($year, $month, 15)),
                    $this->t('cvae.instalment.basis'), Period::year($year), ObligationKind::PAYMENT,
                    self::CVAE_PAGE, true, null, '1329-AC-SD',
                    self::conditions($liable, null === $cvae ? $this->t('cvae.instalment.condition') : null, null === $turnover ? $this->t('cvae.instalment.turnover') : null),
                );
            }
        }

        return $obligations;
    }

    /**
     * What owning property brings: the property tax each October, and the
     * declaration of the occupation of residential premises before 1 July.
     *
     * @return list<Obligation>
     */
    private function property(ObligationQuery $query): array
    {
        if (!$query->ownsProperty) {
            return [];
        }
        $obligations = [];
        $homes = true === $query->flag('unfurnished_homes_only');
        $created = (int) $query->createdOn->format('Y');
        for ($year = max($created + 1, (int) $query->from()->format('Y')); $year <= (int) $query->to()->format('Y'); ++$year) {
            $published = Calendar::PROPERTY_TAX[$year] ?? null;
            $obligations[] = $this->make(
                'fr.property-tax', $this->t('property-tax.title', $year), $this->t('office.sie.local'),
                null === $published ? Holidays::nextWorkingDay(self::date($year, 10, 15)) : self::parse($published),
                $this->t('property-tax.basis'), Period::year($year), ObligationKind::PAYMENT,
                'https://www.impots.gouv.fr/calendrier-fiscal/'.$year.'-10', null !== $published, null, null, null,
                $this->t('property-tax.note'),
            );
            $obligations[] = $this->make(
                'fr.occupation', $this->t('occupation.title', $year), $this->t('office.sie'), self::date($year, 6, 30),
                'CGI, art. 1418', Period::day(new PartialDate($year, 1, 1)), ObligationKind::DECLARATION,
                self::OCCUPATION_PAGE, true, null, '1208-OD-SD',
                ($homes ? '' : $this->t('occupation.residential')).$this->t('occupation.condition'),
                $this->t('occupation.note'),
            );
        }

        return $obligations;
    }

    /**
     * The partners' approval of each year's accounts and, for a commercial
     * company, their filing with the commercial court's registry.
     *
     * @param list<array{int, \DateTimeImmutable, \DateTimeImmutable}> $years
     *
     * @return list<Obligation>
     */
    private function accounts(ObligationQuery $query, array $years): array
    {
        $code = $query->legalForm->code;
        $months = $query->integer('approval_months');
        if (null !== $months && ($months < 1 || $months > 12)) {
            throw new \InvalidArgumentException('The option "approval_months" is from 1 to 12.');
        }
        [$basis, $who, $law] = match ($code) {
            '5499' => ['Code de commerce, art. L223-26', $this->t('office.partners'), true],
            '5498' => ['Code de commerce, art. L223-31', $this->t('office.sole'), true],
            '5720' => ['Code de commerce, art. L227-9', $this->t('office.sole'), true],
            '5710' => [$this->t('approval.basis.sas'), $this->t('office.sas'), false],
            default => [$this->t('approval.basis.sci'), $this->t('office.sci'), false],
        };
        $obligations = [];
        foreach ($years as [, $start, $end]) {
            $approval = self::addMonths($end, $law ? 6 : ($months ?? 6));
            $period = Period::between($start, $end);
            $obligations[] = $this->make(
                'fr.accounts.approval', $this->t('approval.title'), $who, $approval,
                $basis, $period, ObligationKind::MEETING,
                $this->isSci($query) ? self::SCI_ACCOUNTS : self::ACCOUNTS_PAGE, true, null, null,
                $law || null !== $months ? null : $this->t('approval.condition'),
                $law ? $this->t('approval.note') : null,
            );
            if ($this->isSci($query)) {
                continue; // A civil company files no accounts with a registry.
            }
            $obligations[] = $this->make(
                'fr.accounts.filing', $this->t('filing.title'), $this->t('office.greffe'), self::addMonths($approval, 1),
                ('5710' === $code || '5720' === $code ? 'Code de commerce, art. L232-23' : 'Code de commerce, art. L232-22').('fr' === $this->language ? ' ; ' : '; ').'Code de commerce, art. R123-111', $period, ObligationKind::FILING,
                self::ACCOUNTS_PAGE, true, self::addMonths($approval, 2), null,
                $law || null !== $months ? null : $this->t('filing.condition'),
                $this->t('filing.note'),
            );
        }

        return $obligations;
    }

    /**
     * An employer's monthly DSN (déclaration sociale nominative) with its
     * contributions: the 15th of the next month, the 5th from 50 employees.
     *
     * @return list<Obligation>
     */
    private function payroll(ObligationQuery $query): array
    {
        if (!$query->hasEmployees) {
            return [];
        }
        $headcount = $query->integer('headcount');
        $day = null !== $headcount && $headcount >= 50 ? 5 : 15;
        $obligations = [];
        $created = self::date((int) $query->createdOn->format('Y'), (int) $query->createdOn->format('n'), 1);
        $last = $query->to();
        for ($month = self::date((int) $query->from()->format('Y'), (int) $query->from()->format('n'), 1)->modify('-1 month'); $month <= $last; $month = $month->modify('+1 month')) {
            if ($month < $created) {
                continue;
            }
            $next = $month->modify('+1 month');
            $obligations[] = $this->make(
                'fr.dsn', $this->t('dsn.title', Texts::month($month, $this->language)), $this->t('office.urssaf'),
                Holidays::nextWorkingDay(self::date((int) $next->format('Y'), (int) $next->format('n'), $day)),
                $this->t('dsn.basis'), Period::between($month, $next->modify('-1 day')), ObligationKind::DECLARATION,
                self::DSN_PAGE, true, null, null,
                null === $headcount ? $this->t('dsn.condition') : null,
                $this->t('dsn.note'),
            );
        }

        return $obligations;
    }

    /**
     * The DAS2: the fees, commissions, brokerage and other remunerations
     * paid in a calendar year, above 2,400 € a beneficiary (CGI, art. 240;
     * BOI-BIC-DECLA-30-70-20 § 140), filed with the return of the results:
     * the second working day after 1 May of the next year, or, for a company
     * at corporate tax whose financial year is not the calendar one, within
     * three months of the closing of the year closed in the next year (§ 400).
     *
     * @param list<array{int, \DateTimeImmutable, \DateTimeImmutable}> $years
     *
     * @return list<Obligation>
     */
    private function fees(ObligationQuery $query, array $years): array
    {
        $obligations = [];
        $calendarYear = TaxRegime::INCOME_TAX === $this->taxRegime($query) || '12-31' === $query->closing;
        for ($year = max((int) $query->createdOn->format('Y'), (int) $query->from()->format('Y') - 2); $year <= (int) $query->to()->format('Y'); ++$year) {
            if ($calendarYear) {
                [$due, , $confirmed] = $this->annualReturn($year + 1, TaxRegime::INCOME_TAX === $this->taxRegime($query) ? '2072' : '2065');
            } else {
                $closed = array_values(array_filter($years, static fn (array $financialYear): bool => (int) $financialYear[2]->format('Y') === $year + 1 && '12-31' !== $financialYear[2]->format('m-d')));
                if ([] === $closed) {
                    continue; // No financial year closes in the next year on the closing day (a long first one): not verified.
                }
                [$due, , $confirmed] = $this->closingReturn($closed[0][2], 'das2');
            }
            $obligations[] = $this->make(
                'fr.das2', $this->t('das2.title', $year), $this->t('office.tiers'), $due,
                $this->t('das2.basis'), Period::year($year), ObligationKind::DECLARATION,
                self::BOFIP_FEES, $confirmed, null, 'DAS2-T-SD',
                $this->t('das2.condition'),
                $this->t('das2.note'),
            );
        }

        return $obligations;
    }

    /**
     * A company at corporate tax paying dividends or interest: the 2777 (the
     * prélèvement and the withholding taxes on what it paid, by the 15th of
     * the next month) and the 2561 (IFU, the year's income from movable
     * capital by beneficiary, before 16 February of the next year).
     *
     * @return list<Obligation>
     */
    private function capitalIncome(ObligationQuery $query): array
    {
        $month = $query->integer('capital_income_month');
        if (null !== $month && ($month < 1 || $month > 12)) {
            throw new \InvalidArgumentException('The option "capital_income_month" is from 1 to 12.');
        }
        $pays = $query->flag('capital_income');
        if (TaxRegime::CORPORATE_TAX !== $this->taxRegime($query) || false === $pays) {
            return []; // An SCI at income tax distributes no income from movable capital: its partners are taxed on its results.
        }
        $obligations = [];
        $created = (int) $query->createdOn->format('Y');
        for ($year = max($created + 1, (int) $query->from()->format('Y')); $year <= (int) $query->to()->format('Y'); ++$year) {
            $published = Calendar::IFU[$year] ?? null;
            $rule = self::date($year, 2, 15);
            $due = null === $published ? Holidays::nextWorkingDay($rule) : self::parse($published);
            $obligations[] = $this->make(
                'fr.2561', $this->t('2561.title', $year - 1), $this->t('office.tiers'), $due,
                $this->t('2561.basis'), Period::year($year - 1), ObligationKind::DECLARATION,
                self::IFU_NOTICE, null !== $published || $due->format('Y-m-d') === $rule->format('Y-m-d'), null, '2561',
                null === $pays && null === $month ? $this->t('2561.condition', $year - 1) : null,
                $this->t('2561.note'),
            );
        }
        if (null === $month) {
            return $obligations;
        }
        for ($year = (int) $query->from()->format('Y') - 1; $year <= (int) $query->to()->format('Y'); ++$year) {
            $paid = self::date($year, $month, 1);
            $end = $paid->modify('last day of this month');
            if ($end < $query->createdOn) {
                continue;
            }
            $next = $paid->modify('+1 month');
            $start = $paid < $query->createdOn ? $query->createdOn : $paid;
            $dueOn = Holidays::nextWorkingDay(self::date((int) $next->format('Y'), (int) $next->format('n'), 15));
            $obligations[] = $this->make(
                'fr.2777', $this->t('2777.title', Texts::month($paid, $this->language)), $this->t('office.sie'), $dueOn,
                $this->t('2777.basis'), Period::between($start, $end), ObligationKind::DECLARATION,
                Calendar::url((int) $dueOn->format('Y'), (int) $dueOn->format('n')), true, null, '2777-SD',
                note: $this->t('2777.note'),
            );
        }

        return $obligations;
    }

    /**
     * An annual return due on the second working day after 1 May: the date,
     * the one granted online (none for the CA12 and the 1329-DEF), and
     * whether the calendar published it for that return.
     *
     * @return array{\DateTimeImmutable, ?\DateTimeImmutable, bool}
     */
    private function annualReturn(int $year, string $form): array
    {
        $published = Calendar::ANNUAL_RETURNS[$year] ?? null;
        $listed = null !== $published && \in_array($year, Calendar::ANNUAL_RETURNS_LISTED[$form] ?? [], true);
        $due = null !== $published ? self::parse($published[0]) : Holidays::workingDayAfter(self::date($year, 5, 1), 2);
        $online = null !== $published ? self::parse($published[1]) : $due->modify('+15 days');

        return [$due, \in_array($form, ['ca12', '1329-def'], true) ? null : $online, $listed];
    }

    /**
     * The 2065 or the CA12 of a financial year: on 31 December, the annual
     * returns' date; otherwise within three months of the closing - the day
     * the calendar published, or the rule's moved to the next working day.
     *
     * @return array{\DateTimeImmutable, ?\DateTimeImmutable, bool}
     */
    private function closingReturn(\DateTimeImmutable $end, string $form): array
    {
        if ('12-31' === $end->format('m-d')) {
            return $this->annualReturn((int) $end->format('Y') + 1, $form);
        }
        $published = Calendar::CLOSING_RETURNS[$end->format('Y-m-d')] ?? null;
        $rule = self::addMonths($end, 3);
        if ($end->format('d') === $end->format('t')) {
            $rule = $rule->modify('last day of this month');
        }
        $due = null === $published ? Holidays::nextWorkingDay($rule) : self::parse($published);

        return [$due, 'ca12' === $form ? null : $due->modify('+15 days'), null !== $published];
    }

    private function isSci(ObligationQuery $query): bool
    {
        return '6540' === $query->legalForm->code;
    }

    private function make(
        string $code, string $title, string $office, \DateTimeImmutable $dueOn, string $legalBasis, Period $period, ObligationKind $kind,
        ?string $url = null, bool $confirmed = true, ?\DateTimeImmutable $onlineDueOn = null, ?string $form = null, ?string $condition = null, ?string $note = null,
    ): Obligation {
        return new Obligation($code, $title, $office, $dueOn, $legalBasis, $period, $kind, $this->name(), $url, $confirmed, $onlineDueOn, $form, $condition, $note, $this->language);
    }

    /** That text in the current call's language. */
    private function t(string $key, string|int ...$values): string
    {
        return Texts::get($key, $this->language, ...$values);
    }

    private static function conditions(?string ...$parts): ?string
    {
        $parts = array_filter($parts, static fn (?string $part): bool => null !== $part && '' !== $part);

        return [] === $parts ? null : implode(' ', $parts);
    }

    /** That many months later, on the same day or the month's last when it has fewer days: 31 August + 6 months is the last day of February. */
    private static function addMonths(\DateTimeImmutable $date, int $months): \DateTimeImmutable
    {
        $first = self::date((int) $date->format('Y'), (int) $date->format('n'), 1)->modify(\sprintf('+%d months', $months));

        return self::date((int) $first->format('Y'), (int) $first->format('n'), min((int) $date->format('j'), (int) $first->format('t')));
    }

    private static function date(int $year, int $month, int $day): \DateTimeImmutable
    {
        return ObligationQuery::date($year, $month, $day);
    }

    private static function parse(string $date): \DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (false === $parsed) {
            throw new \LogicException(\sprintf('Calendar holds "%s", not a date.', $date));
        }

        return $parsed;
    }
}
