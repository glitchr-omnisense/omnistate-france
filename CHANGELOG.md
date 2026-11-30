# Changelog

Every version of omnistate/france, newest first ([Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
[Semantic Versioning](https://semver.org/)). A release's notes are its section here: the release
workflow refuses a tag without one.

## Unreleased

## [1.0.0] - 2026-11-30

### Added
- `France`, omnistate's first obligation register: the dated legal and tax obligations of a French
  SCI (income tax or corporate tax), SARL, EURL, SAS or SASU (at corporate tax) from its profile -
  2072, 2065, corporate tax's balance and instalments, VAT (CA3 monthly and quarterly, CA12 and its
  instalments until the simplified regime ends on 1 January 2027), CFE and 1447-C, CVAE, property
  tax, declaration of occupation, approval and filing of the accounts, DSN - each with its legal
  basis, its official source, and whether its date is confirmed for that year. Its options:
  `turnover`, `corporate_tax`, `vat_last_year`, `cfe_last_year`, `cvae_last_year`, `vat_due_day`,
  `headcount`, `unfurnished_homes_only`, `approval_months`. `France::LEGAL_FORMS`,
  `France::legalForm()`, `France::taxRegime()`.
- `Holidays`: France's bank holidays (Code du travail, L3133-1; Alsace-Moselle's L3134-13 as an
  option), Easter, working days, the n-th working day after a date.
- `Calendar` (internal): the dates the DGFiP published for 2025, 2026 and 2027.
- `policy.json`: no service called, nothing limited.
- Each instalment has a code of its own - `fr.is.instalment.1` to `.4`, `fr.vat.ca12.instalment.07`
  and `.12`, `fr.cvae.instalment.1` and `.2` (they were `fr.is.instalment`, `fr.vat.ca12.instalment`,
  `fr.cvae.instalment`) - so that no two obligations of an answer share a code and a period: an
  application keying them so kept one instalment of four.
- The simplified VAT regime's last year when it is not a calendar one: its last CA12 E's note says
  so, the first CA3 after it carries a note and stays unconfirmed (where it starts is not stated by
  the DGFiP); `Tests/SimplifiedOffsetYearTest.php` pins a 31 August closing over 2026-2028.
- English and French: every obligation's title, office, legal basis, condition and note in the
  query's `locale` (`fr`, `fr-FR`), in the administration's own terms, English for any other
  language; codes, forms, URLs and dates unchanged. `Texts` (internal) holds both.
