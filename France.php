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
 *   accounts, where the law sets none (an SCI, a SAS with several partners).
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

    private const SIE = 'Service des impôts des entreprises (DGFiP)';
    private const PAYMENT_SHIFT = 'CGI, ann. IV, art. 199-0 (a payment due on a Saturday, a Sunday or a bank holiday is due on the next working day)';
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
        $years = $this->financialYears($query);
        $all = [
            ...$this->resultsReturns($query, $years),
            ...$this->corporateTax($query, $years),
            ...$this->vat($query, $years),
            ...$this->localTaxes($query),
            ...$this->property($query),
            ...$this->accounts($query, $years),
            ...$this->payroll($query),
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
                    'fr.2072', 'Return of the results of a property company not liable to corporate tax (2072-S, or 2072-C)', self::SIE, $due,
                    'CGI, ann. III, art. 46 B to 46 D; filed online (CGI, art. 1649 quater B quater, VI)', $period, ObligationKind::DECLARATION,
                    Calendar::url($year, 5), $confirmed, $online, '2072-S-SD',
                    note: 'Due on the second working day after 1 May of the year after the one it covers; online filing is compulsory and the DGFiP grants online filers 15 calendar days more. The 2072-C instead of the 2072-S when a partner is a company or taxed on real trading or farming profits, or for the properties the form\'s notice lists.',
                );
                continue;
            }
            [$due, $online, $confirmed] = $this->closingReturn($end, '2065');
            $obligations[] = $this->make(
                'fr.2065', 'Corporate tax return and its annexes (2065 and the liasse fiscale)', self::SIE, $due,
                'CGI, art. 223, 1', $period, ObligationKind::DECLARATION,
                Calendar::url((int) $due->format('Y'), (int) $due->format('n')), $confirmed, $online, '2065-SD',
                note: 'A 31 December closing: the second working day after 1 May at the latest (the date fixed by decree); another closing: within three months. Online filers are granted 15 calendar days more.',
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
                'fr.is.balance', 'Corporate tax balance and its social contribution (relevé de solde 2572)', self::SIE, $balance,
                'CGI, art. 1668, 2; '.self::PAYMENT_SHIFT, $period, ObligationKind::PAYMENT,
                Calendar::url((int) $balance->format('Y'), (int) $balance->format('n')), true, null, '2572-SD',
                note: 'On the 15th of the fourth month after the closing; 15 May for a 31 December closing. Paid online.',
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
                    $skipped[] = $dueOn->format('Y-m-d');
                    continue;
                }
                $obligations[] = $this->make(
                    'fr.is.instalment', \sprintf('Corporate tax instalment %d of %d (relevé d\'acompte 2571)', $number + 1, \count($dates)), self::SIE, $dueOn,
                    'CGI, art. 1668, 1; CGI, ann. III, art. 358 to 360 bis; '.self::PAYMENT_SHIFT, $period, ObligationKind::PAYMENT,
                    [] === $skipped ? self::BOFIP_INSTALMENTS : self::BOFIP_NEW_COMPANIES, true, null, '2571-SD',
                    null === $tax ? 'Due only if the corporate tax of the reference year (the last financial year closed, brought to twelve months) exceeded 3,000 € and that year made a taxable profit.' : null,
                    [] === $skipped ? null : \sprintf('Includes the instalment of %s: after a new company\'s first financial year, the first instalment is admitted with the second while that year\'s return is not yet due (BOI-IS-DECLA-20-30).', implode(', ', $skipped)),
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
     */
    private function instalmentDates(\DateTimeImmutable $start, \DateTimeImmutable $end): array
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
                \sprintf('VAT return and payment for %s (CA3)', $monthly ? $month->format('Y-m') : $month->format('Y').'-Q'.intdiv((int) $month->format('n') + 2, 3)),
                self::SIE, $dueOn,
                'CGI, art. 287, 1; CGI, ann. IV, art. 39; '.self::PAYMENT_SHIFT, Period::between($start, $periodEnd), ObligationKind::DECLARATION,
                null !== $quarterlyFrom && $month < self::date(2028, 1, 1) ? self::RSI_ABOLISHED : Calendar::url((int) $dueOn->format('Y'), (int) $dueOn->format('n')), false, null, '3310-CA3-SD',
                note: (null === $day ? 'The day is the one the company\'s online professional account gives, between the 15th and the 24th (moved past weekends and bank holidays): the 15th here, the earliest - give the option vat_due_day.' : 'On the day the company\'s professional account gives (vat_due_day), moved past weekends and bank holidays.')
                    .(null !== $quarterlyFrom ? ' The simplified regime ends on 1 January 2027: quarterly while the turnover stays within 1,000,000 € in the previous year and 1,100,000 € in the current one, monthly beyond or on request.' : ''),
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
                'fr.vat.ca12', 'Annual VAT return of the simplified regime (CA12)', self::SIE, $due,
                'CGI, art. 287, 3; the regime abolished from 1 January 2027 (loi n° 2025-127 de finances pour 2025, art. 38)', Period::between($start, $end), ObligationKind::DECLARATION,
                $end >= self::date(2026, 1, 1) ? self::RSI_ABOLISHED : Calendar::url((int) $due->format('Y'), (int) $due->format('n')), $confirmed, null, '3517-S-SD',
                note: 'A 31 December closing: the second working day after 1 May; another closing: within three months. The last ones are those of the years closed until November 2027.',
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
                        'fr.vat.ca12.instalment', \sprintf('VAT instalment of %s %d of the simplified regime (%s of last year\'s VAT)', 7 === $month ? 'July' : 'December', $year, $share), self::SIE, $dueOn,
                        'CGI, art. 287, 3; '.self::PAYMENT_SHIFT, Period::between($start, $end), ObligationKind::PAYMENT,
                        $year >= 2026 ? self::RSI_ABOLISHED : Calendar::url($year, $month), false, null, '3514-SD',
                        null === $vat ? 'Not due when last year\'s VAT (before the deduction for fixed assets) was under 1,000 €.' : null,
                        (null === $day ? 'The day is the one the professional account gives, between the 15th and the 24th: the 15th here, the earliest - give the option vat_due_day.' : 'On the day the professional account gives (vat_due_day).').' The last are those of July and December 2026; in 2027 only July\'s, for a year closing from July to November 2027.',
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
            $liable = null === $turnover ? 'An SCI is liable to the CFE only for letting premises other than unfurnished homes, and only once those receipts reach 100,000 € excluding VAT (CGI, art. 1447, I).' : null;
        }
        $created = (int) $query->createdOn->format('Y');
        $obligations = [];
        $obligations[] = $this->make(
            'fr.cfe.1447-c', 'Initial declaration of the CFE (1447-C) for the year the activity started', self::SIE, self::date($created, 12, 31),
            'CGI, art. 1477, II', Period::between($query->createdOn, self::date($created, 12, 31)), ObligationKind::DECLARATION,
            self::SCI_BOOKLET, true, null, '1447-C-SD', $liable,
            'Before 31 December of the year the activity started.',
        );
        $cfe = $query->number('cfe_last_year');
        for ($year = max($created + 1, (int) $query->from()->format('Y')); $year <= (int) $query->to()->format('Y'); ++$year) {
            $dueOn = Holidays::nextWorkingDay(self::date($year, 12, 15));
            $obligations[] = $this->make(
                'fr.cfe', \sprintf('CFE %d: payment of its balance', $year), self::SIE, $dueOn,
                'CGI, art. 1447 and 1679 quinquies; not due for the year of creation (CGI, art. 1478, II); '.self::PAYMENT_SHIFT, Period::year($year), ObligationKind::PAYMENT,
                self::CFE_PAGE, true, null, null, $liable,
                'The notice is in the professional account only (from early November). Paid online, by direct debit at the due date or monthly. A turnover of 5,000 € or less in the reference year exempts it from the minimum contribution (CGI, art. 1647 D).',
            );
            if ($year >= $created + 2 && (null === $cfe || $cfe >= 3000)) {
                $obligations[] = $this->make(
                    'fr.cfe.instalment', \sprintf('CFE %d: instalment of half of last year\'s', $year), self::SIE, Holidays::nextWorkingDay(self::date($year, 6, 15)),
                    'CGI, art. 1679 quinquies; '.self::PAYMENT_SHIFT, Period::year($year), ObligationKind::PAYMENT,
                    Calendar::url($year, 6), true, null, null,
                    self::conditions($liable, null === $cfe ? 'Due only if last year\'s CFE was 3,000 € or more.' : null),
                    'The notice is in the professional account from late May; none when paying monthly.',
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
                'fr.cvae.1330', \sprintf('Return of the value added and the employees of %d (1330-CVAE)', $taxYear), self::SIE, $due,
                'CGI, art. 1586 octies', Period::year($taxYear), ObligationKind::DECLARATION,
                self::CVAE_PAGE, $confirmed, $online, '1330-CVAE-SD',
                self::conditions($liable, null === $turnover ? 'Due when the turnover exceeds 152,500 € excluding VAT.' : null),
                'The second working day after 1 May, online; online filers are granted 15 calendar days more. The CVAE ends in 2030 (its rate unchanged for 2026 and 2027).',
            );
            if ($taxYear === $created || (null !== $turnover && $turnover <= 500000)) {
                continue; // No CVAE for the year of creation, nor under 500,000 € of turnover.
            }
            [$due, , $confirmed] = $this->annualReturn($year, '1329-def');
            $obligations[] = $this->make(
                'fr.cvae.balance', \sprintf('CVAE %d: liquidation and balance (1329-DEF)', $taxYear), self::SIE, $due,
                'CGI, art. 1679 septies', Period::year($taxYear), ObligationKind::PAYMENT,
                self::CVAE_PAGE, $confirmed, null, '1329-DEF-SD',
                self::conditions($liable, null === $turnover ? 'Due when the turnover exceeds 500,000 € excluding VAT.' : null),
                'The second working day after 1 May, online.',
            );
        }
        for ($year = (int) $query->from()->format('Y'); $year <= min((int) $query->to()->format('Y'), self::CVAE_LAST_YEAR); ++$year) {
            if ($year <= $created + 1 || (null !== $cvae && $cvae <= 1500) || (null !== $turnover && $turnover <= 500000)) {
                continue;
            }
            foreach ([6 => 'first', 9 => 'second'] as $month => $which) {
                $obligations[] = $this->make(
                    'fr.cvae.instalment', \sprintf('CVAE %d: %s instalment of half (1329-AC)', $year, $which), self::SIE, Holidays::nextWorkingDay(self::date($year, $month, 15)),
                    'CGI, art. 1679 septies; '.self::PAYMENT_SHIFT, Period::year($year), ObligationKind::PAYMENT,
                    self::CVAE_PAGE, true, null, '1329-AC-SD',
                    self::conditions($liable, null === $cvae ? 'Due only if last year\'s CVAE exceeded 1,500 €.' : null, null === $turnover ? 'And only above 500,000 € of turnover.' : null),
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
                'fr.property-tax', \sprintf('Property tax %d (taxes foncières): payment', $year), self::SIE.', for the local authorities',
                null === $published ? Holidays::nextWorkingDay(self::date($year, 10, 15)) : self::parse($published),
                'CGI, art. 1380 and 1400, owed by the owner on 1 January (CGI, art. 1415); the date its notice gives', Period::year($year), ObligationKind::PAYMENT,
                'https://www.impots.gouv.fr/calendrier-fiscal/'.$year.'-10', null !== $published, null, null, null,
                'For the properties it owned on 1 January. The notice (in the professional account) gives the date: mid-October, as the DGFiP\'s calendar publishes it (individuals paying online have until the 20th).',
            );
            $obligations[] = $this->make(
                'fr.occupation', \sprintf('Declaration of the occupation of residential premises on 1 January %d (Gérer mes biens immobiliers)', $year), self::SIE, self::date($year, 6, 30),
                'CGI, art. 1418', Period::day(new PartialDate($year, 1, 1)), ObligationKind::DECLARATION,
                self::OCCUPATION_PAGE, true, null, '1208-OD-SD',
                ($homes ? '' : 'For residential premises only. ').'Due only when the occupation of a home changed since its last declaration (a new tenant, a vacancy), or for a home never declared.',
                'Before 1 July, in the online service "Gérer mes biens immobiliers"; a fine of 150 € a premises when not filed (CGI, art. 1770 terdecies).',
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
            '5499' => ['Code de commerce, art. L223-26', 'The partners (ordinary general meeting)', true],
            '5498' => ['Code de commerce, art. L223-31', 'The sole partner', true],
            '5720' => ['Code de commerce, art. L227-9', 'The sole partner', true],
            '5710' => ['The statutes (Code de commerce, art. L227-9)', 'The partners, as the statutes provide', false],
            default => ['The statutes; the managers render account to the partners at least once a year (Code civil, art. 1856)', 'The partners (general meeting)', false],
        };
        $obligations = [];
        foreach ($years as [, $start, $end]) {
            $approval = self::addMonths($end, $law ? 6 : ($months ?? 6));
            $period = Period::between($start, $end);
            $obligations[] = $this->make(
                'fr.accounts.approval', 'Approval of the annual accounts', $who, $approval,
                $basis, $period, ObligationKind::MEETING,
                $this->isSci($query) ? self::SCI_ACCOUNTS : self::ACCOUNTS_PAGE, true, null, null,
                $law || null !== $months ? null : 'The statutes set the deadline: six months after the closing, the usual one, is assumed - give the option approval_months.',
                $law ? 'Within six months of the closing; the president of the commercial court may extend it on a request filed before it ends.' : null,
            );
            if ($this->isSci($query)) {
                continue; // A civil company files no accounts with a registry.
            }
            $obligations[] = $this->make(
                'fr.accounts.filing', 'Filing of the annual accounts with the registry (dépôt des comptes annuels)', 'Greffe du tribunal de commerce (through the guichet unique)', self::addMonths($approval, 1),
                ('5710' === $code || '5720' === $code ? 'Code de commerce, art. L232-23' : 'Code de commerce, art. L232-22').'; Code de commerce, art. R123-111', $period, ObligationKind::FILING,
                self::ACCOUNTS_PAGE, true, self::addMonths($approval, 2), null,
                $law || null !== $months ? null : 'Counted from the approval\'s assumed deadline.',
                'Within a month of the approval, two months when filed online; counted here from the approval\'s deadline - an earlier approval brings it forward.',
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
                'fr.dsn', \sprintf('DSN for %s (déclaration sociale nominative) and its contributions', $month->format('Y-m')), 'Urssaf and the social bodies (net-entreprises.fr)',
                Holidays::nextWorkingDay(self::date((int) $next->format('Y'), (int) $next->format('n'), $day)),
                'Code de la sécurité sociale, art. L133-5-3 and R133-14', Period::between($month, $next->modify('-1 day')), ObligationKind::DECLARATION,
                self::DSN_PAGE, true, null, null,
                null === $headcount ? 'The 15th below 50 employees; the 5th from 50 - give the option headcount.' : null,
                'Moved to the next working day when the day is not one.',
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
        return new Obligation($code, $title, $office, $dueOn, $legalBasis, $period, $kind, $this->name(), $url, $confirmed, $onlineDueOn, $form, $condition, $note);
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
