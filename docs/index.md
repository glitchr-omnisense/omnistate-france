# omnistate/france

## Installation

```sh
composer require omnisense/omnistate omnistate/france
```

No HTTP client, no key, no configuration: `new France()`. In a Symfony application, the
omnistate bundle registers it when installed (tag `omnistate.obligation_registry`).

## What it answers

`Omnistate\France\France` implements omnistate's `ObligationRegistryInterface`
([omnistate's docs/obligations.md](https://github.com/glitchr-omnisense/omnistate/blob/1.x/docs/obligations.md)):
`obligations(ObligationQuery $query)` gives the company's obligations due within the query's
period, earliest first. `name()` is `france`, `countries()` `['FR']`.

| Legal form (INSEE category) | `France::LEGAL_FORMS` | Default tax regime | Supported |
|---|---|---|---|
| 6540 | SCI | income tax | at income tax and at corporate tax |
| 5499 | SARL | corporate tax | at corporate tax |
| 5498 | EURL | income tax | at corporate tax only: at income tax its results go on its partner's own return (BIC, BNC), which this package does not know |
| 5710 | SAS | corporate tax | at corporate tax |
| 5720 | SASU | corporate tax | at corporate tax |

Any other profile: `supports()` is false and `obligations()` throws `NotSupportedException`.
`France::legalForm($code)` gives the `LegalForm` with its name and short name;
`France::taxRegime($query)` the regime the rules apply (the query's, else the form's default).

## Codes

Each obligation of an answer is one code and one period: an application may find it again by them,
its date aside (a date corrected next year then updates it). The instalments of a series - the
corporate tax's four, the simplified VAT's July and December, the CVAE's two - each have their own
code (`fr.is.instalment.1` to `.4`, numbered in the year's order, the first after the closing day
the table names; `fr.vat.ca12.instalment.07` and `.12`; `fr.cvae.instalment.1` and `.2`), since
they share their period (the financial year, the tax year).

## Languages

It writes in English and in French: `ObligationQuery`'s `locale` (`fr`, `fr-FR`, `fr_FR`), English
for any other language, each obligation's `locale` saying which. In French, every text field -
`title`, `office`, `legalBasis`, `condition`, `note` - is in the administration's own terms, as the
DGFiP's calendar, the forms and the codes write them: « Déclaration de résultats n° 2072 »,
« Service des impôts des entreprises (SIE) », « Greffe du tribunal de commerce », « Cotisation
foncière des entreprises (CFE) », « relevé de solde n° 2572 ». `code`, `form`, `url`, the dates and
the period are the same in both. Every text is in `Texts` (internal), English and French side by
side; a month in a French title is written out (« avril 2027 »), a quarter « 1er trimestre 2027 », a
day in a note 15/03/2027.

## Options

`ObligationQuery::$options`, all optional. An obligation that depends on one it was not given is
returned with a `condition` saying so; given, the obligation is returned without it, or left out.

| Key | Type | |
|---|---|---|
| `turnover` | number | the last financial year's turnover excluding VAT, in euros: the CVAE's 152,500 € (return) and 500,000 € (payment); an SCI's CFE from 100,000 € of receipts |
| `corporate_tax` | number | the corporate tax of the last financial year closed: no instalment at 3,000 € or less |
| `vat_last_year` | number | last year's VAT (simplified regime): no instalment under 1,000 € |
| `cfe_last_year` | number | last year's CFE: an instalment in June from 3,000 € |
| `cvae_last_year` | number | last year's CVAE: two instalments above 1,500 € |
| `vat_due_day` | integer 15-24 | the day of the month the company's online professional account gives for its VAT; without it, the 15th, the earliest |
| `headcount` | integer | employees: the DSN on the 5th from 50, the 15th below |
| `unfurnished_homes_only` | bool | it only lets unfurnished homes (an SCI managing a private estate): outside the CFE and the CVAE (CGI, art. 1447, I) |
| `approval_months` | integer 1-12 | the months its statutes give to approve the accounts, where the law sets none (an SCI, a SAS with several partners); without it, six, with a `condition` |
| `capital_income` | bool | at corporate tax, it pays dividends or other income from movable capital (interest on its partners' current accounts...): the 2561 without its `condition`; `false`: neither the 2561 nor the 2777 |
| `capital_income_month` | integer 1-12 | the month it pays them each year: the 2777 due the 15th of the next month; without it, no 2777 is returned (its date is the payment's, an event the profile does not give) |

## The rules

Every date below was checked on 2026-11-29. "Calendar" is the DGFiP's professional calendar,
`https://www.impots.gouv.fr/professionnel/calendrier-fiscal/YYYY-MM`, read for every month of 2025,
2026 and 2027; `Calendar` holds what it published.

### Moving a date past a weekend or a bank holiday

- Bank holidays (`Holidays`): the eleven of the Code du travail, art. L3133-1 (1 January, Easter
  Monday, 1 May, 8 May, Ascension Day, Whit Monday, 14 July, 15 August, 1 November, 11 November,
  25 December); Easter by the Gregorian computus. Alsace-Moselle's Good Friday and 26 December
  (art. L3134-13) as an option of `Holidays::of()`: the DGFiP's national calendar does not shift on
  them, so `France` does not either.
- A payment due on a Saturday, a Sunday or a bank holiday is due on the next working day: CGI,
  ann. IV, art. 199-0 (Légifrance LEGIARTI000006301997, cited by entreprendre.service-public.fr,
  15 June 2026). Applied to the corporate tax, the CFE, the CVAE's instalments, the VAT's returns
  and payments, the DSN (Code de la sécurité sociale, R133-14, "reportée au jour ouvrable
  suivant"). The calendar agrees: 2572 on 18 May 2027 (15 May a Saturday, 17 May Whit Monday), the
  CA3 range ending on 26 May 2026 (24 May a Sunday, 25 Whit Monday).
- A return due "within three months of the closing" (2065, CA12 E) has no shifting rule in the
  law, and the DGFiP moved its weekends back to the Friday before in 2026 (30 January, 27 February,
  29 May, 30 October) and forward to the Monday after in 2025 and 2027: the published days are
  data (`Calendar::CLOSING_RETURNS`); another year is the rule moved forward, unconfirmed.
- Not moved: the 1447-C ("avant le 31 décembre"), the declaration of occupation ("avant le 1er
  juillet"), the approval and the filing of the accounts (Code de commerce deadlines).

### Returns of the results

| Code | Who | Due | Basis | Source |
|---|---|---|---|---|
| `fr.2072` | an SCI at income tax | the second working day after 1 May of the next year; +15 calendar days online (online filing compulsory since the years closed on 31 December 2019) | CGI, ann. III, art. 46 B to 46 D; CGI, art. 1649 quater B quater, VI | calendar May 2025, 2026, 2027; BOI-RFPI-CHAMP-30-20 § 230; the 2072-S notice |
| `fr.2065` | at corporate tax | 31 December closing: the second working day after 1 May (the decree's date), +15 days online; another closing: within three months, +15 days | CGI, art. 223, 1 | calendar (every month 2025-2027) |

Published: 5 May 2025 (20 May online), 5 May 2026 (20 May), 4 May 2027 (19 May). 2028 and after:
the rule (2028: 3 May, 18 May), unconfirmed. Amendments to the finance bill for 2027 propose a
fixed 15 May; none is law on 2026-11-29.

### Corporate tax

| Code | Due | Basis | Source |
|---|---|---|---|
| `fr.is.balance` (2572) | the 15th of the fourth month after the closing; 15 May for a 31 December closing | CGI, art. 1668, 2 | calendar; art. 1668 |
| `fr.is.instalment.1` to `.4` (2571; `.n` for a year holding more quarterly days) | 15 March, 15 June, 15 September, 15 December; which four by the closing day (20 Nov-19 Feb: Mar, Jun, Sep, Dec; 20 Feb-19 May: Jun, Sep, Dec, Mar; 20 May-19 Aug: Sep, Dec, Mar, Jun; 20 Aug-19 Nov: Dec, Mar, Jun, Sep); a year of another length: as many as the quarterly days it holds | CGI, art. 1668, 1; ann. III, art. 358 to 360 bis | BOI-IS-DECLA-20-10 § 60-70 |

None during a new company's first financial year (CGI, art. 1668, 1; BOI-IS-DECLA-20-30 § 1). After
it, the first instalment falling before that year's return is due is "admitted" with the second
(§ 10): left out, and named in the next one's `note`. No instalment when the reference year's tax
is 3,000 € or less (ann. III, art. 359, 3) or it made no taxable profit: a `condition` unless
`corporate_tax` is given.

### VAT

| Code | Regime | Due | Basis | Source |
|---|---|---|---|---|
| `fr.vat.ca3.monthly` | normal, monthly | in the next month, on the company's day between the 15th and the 24th (its professional account; the calendar gives the range each month) | CGI, art. 287, 1; ann. IV, art. 39 | calendar (every month 2025-2027) |
| `fr.vat.ca3.quarterly` | normal, quarterly; the simplified regime's companies from 2027 | the month after the quarter, same day | the same | the same; impots.gouv.fr, 22 September 2026 |
| `fr.vat.ca12` | simplified | 31 December closing: the second working day after 1 May (no extension online); another: within three months | CGI, art. 287, 3 | calendar May 2025, 2026; impots.gouv.fr: the last one, 4 May 2027 |
| `fr.vat.ca12.instalment.07`, `.12` | simplified | July (55 %) and December (40 %), on the company's day; none when last year's VAT was under 1,000 € | CGI, art. 287, 3 | calendar July and December 2025, 2026 |

The simplified regime ends on 1 January 2027 (loi n° 2025-127 de finances pour 2025, art. 38;
impots.gouv.fr, "Le régime simplifié d'imposition à la TVA est supprimé à compter du 1er janvier
2027", 22 September 2026): the last CA12s are those of the years closed until November 2027; the
instalments of July and December 2026 are the last, but July 2027's for a year closing from July
to November 2027; a calendar year's first CA3 is that of the first quarter of 2027, quarterly
while the turnover stays within 1,000,000 € (1,100,000 € in the current year). A CA3's day is the
company's own: always `confirmed: false`; without `vat_due_day`, the 15th (moved), the earliest of
the range.

A year not closed on 31 December (BOI-TVA-DECLA-20-20-30-20): its CA12 E within three months of
the closing (§ 160, CGI ann. II art. 242 septies A), with no extension online (the calendar grants
the 15 days to the 2065 alone); its instalments in July (55 %) and December (40 %) whatever the
closing (§ 170) - for a closing on 31 August, December's is the first of the year (§ 320). Across
the regime's end, impots.gouv.fr's notice of 22 September 2026 sets the transition (it, not the
general rule of a company leaving the regime, CGI ann. II art. 242 septies F, which would close a
period on 31 December 2026): a year closing from January to November 2027 stays under the regime
until its closing, files its last CA12 E 2026/2027 within three months, owes the July 2027
instalment when last year's VAT exceeded 1,000 € (January to June closings: none), no December
2027 instalment, then CA3s from "the first month or quarter following the closing". Whether a
first quarterly CA3 starts the day after the closing or with the next calendar quarter is not
stated: the next calendar quarter here, `confirmed: false`, with a note.

### CFE and CVAE

| Code | Due | Basis | Source |
|---|---|---|---|
| `fr.cfe.1447-c` | before 31 December of the year the activity started | CGI, art. 1477, II | the DGFiP's SCI booklet (October 2025); calendar December 2026 |
| `fr.cfe` | 15 December, from the year after the creation (none for the year of creation) | CGI, art. 1447, 1478, II, 1679 quinquies | entreprendre.service-public.fr F23547 (2 April 2026); calendar December 2026 |
| `fr.cfe.instalment` | 15 June, when last year's CFE was 3,000 € or more | CGI, art. 1679 quinquies | the SCI booklet; calendar June 2026 |
| `fr.cvae.1330` | the second working day after 1 May, for last year, +15 days online; when the turnover exceeds 152,500 € | CGI, art. 1586 octies | F23546 (22 July 2026); calendar May 2025, 2026 |
| `fr.cvae.balance` (1329-DEF) | the second working day after 1 May, for last year; above 500,000 € of turnover, not for the year of creation | CGI, art. 1679 septies | the same |
| `fr.cvae.instalment.1`, `.2` (1329-AC) | 15 June and 15 September, when last year's CVAE exceeded 1,500 € | CGI, art. 1679 septies | F23546; calendar June and September 2026 |

An SCI letting unfurnished homes is outside the CFE (and so the CVAE): CGI, art. 1447, I, the
DGFiP's SCI booklet ("autres que des immeubles nus à usage d'habitation"), F23547. Letting other
premises, it is liable from 100,000 € of receipts. The 2027 calendar does not list the 1330-CVAE
nor the 1329-DEF yet: unconfirmed. The CVAE ends in 2030 (finance law for 2025; the one for 2026,
19 February 2026, kept the rate for 2026 and 2027): no CVAE obligation for a tax year after 2029.
service-public.fr writes "4 mai 2026" for the 1330's deadline; the DGFiP's calendar gives 5 May
2026, which is the second working day after Friday 1 May: the calendar's is used.

### Property

| Code | Due | Basis | Source |
|---|---|---|---|
| `fr.property-tax` | mid-October, the date on its notice: 15 October 2025, 2026 and 2027 as the DGFiP's calendar publishes it (individuals paying online: the 20th); from the year after the creation (owed by the owner on 1 January) | CGI, art. 1380, 1400, 1415 | impots.gouv.fr/calendrier-fiscal/YYYY-10 |
| `fr.occupation` | before 1 July (30 June), the occupation on 1 January; only when it changed, or for a home never declared; residential premises only | CGI, art. 1418 | service-public.fr A16511 (20 April 2026) |

### The accounts

| Code | Form | Due | Basis | Source |
|---|---|---|---|---|
| `fr.accounts.approval` | SARL | within six months of the closing | Code de commerce, L223-26 | entreprendre.service-public.fr F31214 |
| | EURL | within six months (the sole partner) | L223-31 | the same |
| | SASU | within six months (the sole partner) | L227-9 | Légifrance (L227-9, in force since 1 October 2025: only its 4th paragraph repealed by ordonnance n° 2025-229) |
| | SAS | as the statutes say: six months assumed, with a `condition`, unless `approval_months` | the statutes; L227-1 does not apply L225-17 to L225-102-2 (so not L225-100's six months) to a SAS | F31214 ("les associés fixent librement") |
| | SCI | as the statutes say (the managers render account at least once a year) | Code civil, art. 1856 | BOI-RFPI-CHAMP-30-20 |
| `fr.accounts.filing` | SARL, EURL, SAS, SASU | a month after the approval, two months online; counted from the approval's deadline | L232-22 (SARL), L232-23 (SAS); R123-111 | F31214 |

Months are added on the same day or the month's last when it has fewer: 30 June + 1 month is
30 July (the earlier reading, never late).

### Employer

| Code | Due | Basis | Source |
|---|---|---|---|
| `fr.dsn` | the 15th of the next month (the 5th from 50 employees), moved to the next working day | Code de la sécurité sociale, L133-5-3, R133-14 | entreprendre.service-public.fr F34059 (4 May 2026); calendar (every month) |

### Fees paid, income from movable capital

Checked on 2026-12-02.

| Code | Who | Due | Basis | Source |
|---|---|---|---|---|
| `fr.das2` (DAS2-T-SD) | every profile, for the fees, commissions, brokerage, rebates, attendance fees, copyright... paid in a calendar year; only the beneficiaries paid more than 2,400 € in it: always a `condition` | in January in principle, at the latest with the return of the results (§ 400): the second working day after 1 May of the next year (the 2065's or the 2072's day, confirmed as theirs); a company at corporate tax whose financial year is not the calendar year: within three months of the closing of the year closed in the next year (the published 2065 day, else the rule) - a 31 August closing: the fees of 2025 by 30 November 2026; no extension online | CGI, art. 240, 241; art. 89 A (filed by computer) | BOI-BIC-DECLA-30-70-20 § 140 (2,400 € from the payments of 2024), § 360-365 (DSN, EDI, online form up to 50 beneficiaries), § 400; the DAS2-T-SD 2025 form; entreprendre.service-public.fr F31431 |
| `fr.2777` (2777-SD) | a company at corporate tax paying dividends or interest: the prélèvement (individuals resident for tax in France), the withholding taxes (beneficiaries abroad) and the social levies withheld; only with `capital_income_month` | the 15th of the month after the payment, moved to the next working day (as the calendar does: 17 February, 17 March, 16 June and 18 August 2025, 16 February 2026, 18 May 2027...); filed and paid online | CGI, art. 117 quater, 125 A; 1671 C and 1678 quater ("dans les quinze premiers jours du mois qui suit celui du paiement des revenus") | the 2777-SD form (01-2026); calendar (every month 2025-2027) |
| `fr.2561` (IFU) | a company at corporate tax that paid income from movable capital in the previous calendar year (the paying institution: itself when it pays its partners, else the keeper of their securities account); a `condition` unless `capital_income` or `capital_income_month` is given | "avant le 16 février" of the next year: the 15th; 16 February 2026 (a Sunday: the DGFiP's tolerance, `Calendar::IFU`); another 15th that is not a working day is moved to the next one, unconfirmed; online only (TD-RCM or online form) | CGI, art. 242 ter; ann. III, art. 49 D | the 2561 notice for the income of 2025 (2561-NOT); the 2561 form 2026 |

The register has no notion of an event: the 2777 is due after each month in which dividends or
interest were paid, which no profile tells. Returning a conditional 2777 every month would add
twelve reminders a year to every company, most never due; so it is returned only for the month the
profile gives (`capital_income_month`), once a year, and a payment in another month is the 15th of
the month after it (its note says so). An SCI at income tax distributes no income from movable
capital (its partners are taxed on its results): neither return.

## The tax account (impots.gouv.fr)

`Omnistate\France\TaxAccount` implements omnistate's `FilingStatusInterface`: it reads, in the
company's « espace professionnel », what was filed and paid, for an application to mark those
deadlines done. It takes any client of `symfony/http-client-contracts` (`symfony/http-client`'s `HttpClient::create()`).

```php
$account = new TaxAccount(HttpClient::create());
$challenge = $account->challenge();             // $challenge->image: a data: URI to show
$session = $account->signIn($challenge, new SignIn($email, $password, $typedCharacters));
$filings = $account->filings($session, '552032534', Period::between($from, $to));
```

- A person signs in, there and then: the image (captcha) is on every sign-in and is never solved by
  a program; the identifiers are posted once to `cfspro-idp.impots.gouv.fr` and kept nowhere
  (`SignIn` cannot be serialized; `#[SensitiveParameter]`). One attempt: a refusal is said (wrong
  identifiers, wrong characters, access suspended), never retried.
- Read only: plain GETs of the tax account's pages, the links taken from its menu, only the hosts
  `cfspro.impots.gouv.fr` and `cfspro-idp.impots.gouv.fr` over HTTPS; nothing filed, paid or changed.
- The company selected in the account must be the SIREN asked (`NotSupportedException` otherwise).
- What it reads: the VAT returns (CA12 `fr.vat.ca12`, its instalments `fr.vat.ca12.instalment.07`
  and `.12`), the 2065 (`fr.2065`), the corporate tax's statements (2572 `fr.is.balance`, 2571
  `fr.is.instalment.<n>`, under the financial year the 2065 and CA12 give), the CFE paid (`fr.cfe`).
  Several deposits of one obligation: the first day. A form it does not know is left out.
- A page that does not read as expected (a column moved, a table gone, a step it does not know) is
  an `UnavailableException`: nothing is returned from a page half read.
- Not read: the SCI's 2072, the CVAE, a CA3 (normal regime): not seen in an account yet.

## Verified, and not

Verified: every rule in the tables above, against the source named, on 2026-11-29; the dates of
both profiles for 2026 and 2027 in the tests.

Not returned - not verified, or due on an event rather than a date:

- The register of beneficial owners: filed at the registration and again on a change - an event,
  not a date a profile gives (its deadlines not verified here).
- The 1447-M (a change in the CFE's bases, the second working day after 1 May): an event.
- An EURL, a SARL de famille or any company at income tax but an SCI: their results go on the
  partners' own returns (2031, 2035...), whose rules depend on the activity.
- The simplified regime's instalments during a company's first year: set by the SIE, not verified.
- The first CA3 of a year closed from January to November 2027 under the simplified regime: the
  notice says "the first month or quarter following the closing" and no more; the next calendar
  quarter is returned, unconfirmed, and the months between the closing and it are not.
- The SAS's and the SCI's approval deadline in law: there is none (statutes); returned only as the
  statutes' (`approval_months`) or as six months with a `condition`.
- The VAT day of a given company (art. 39 of annex IV allots it by legal form, name and place):
  not computed; `vat_due_day`, or the 15th unconfirmed.
- The taxe sur les salaires, the taxe d'apprentissage and other payroll taxes paid through the
  DSN, the TVS, the CRL (an SCI with a partner at corporate
  tax), the e-invoicing and e-reporting calendar: not in the two profiles, not verified here.
- CVAE instalments' and CFE's amounts, the CFE minimum's exemption under 5,000 € of turnover
  (mentioned in the CFE's note, not applied).
- Alsace-Moselle's holidays applied to the national deadlines: the DGFiP does not apply them.
- The DAS2 of a company at corporate tax with no financial year closing in the year after the
  payments (a long first year): not returned, its day not stated. Its DSN route (fees declared in
  the DSN until April's) is in its note, not returned. A cession or a cessation (60 days, CGI,
  art. 89): an event.
- The 2777's rates (the prélèvement, the social levies) and the October instalment on the social
  levies (paying agents of savings plans): not kept; a 2777 for a month other than
  `capital_income_month`: an event.
- The 2561's day for a year whose 15 February is not a working day, but 2026: moved to the next
  working day, unconfirmed (the DGFiP publishes its tolerance in each year's notice).

## Errors

`TaxAccount`: `OmnistateException` (the sign-in refused, a step it does not know),
`UnavailableException` (impots.gouv.fr did not answer, a page unreadable, the session over),
`NotSupportedException` (another company selected, no tax account). `France`: none but `NotSupportedException` (a profile it does not support) and `InvalidArgumentException`
(an option of the wrong type, `vat_due_day` outside 15-24, `approval_months` outside 1-12): it asks
no service, so it is never unavailable.

## Usage policy

`policy.json`: no rate limit (`rateLimits: []`), commercial use, caching, storage and
redistribution allowed, no credit required, licence MIT; read on 2026-11-29 (Légifrance's open data
page: its content under the Licence Ouverte 2.0).
