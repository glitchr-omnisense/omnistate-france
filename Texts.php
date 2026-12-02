<?php

namespace Omnistate\France;

/**
 * Every text France writes into an obligation, in English and in French:
 * the French in the administration's own terms (impots.gouv.fr's
 * calendar, the forms' titles, service-public.fr, the codes), not a
 * translation of the English. "{shift}" stands for the rule that moves a
 * payment past a weekend or a bank holiday; "%s" and "%d" are filled in
 * the order given.
 *
 * @internal the texts France reads; their keys may change in a minor version
 */
final class Texts
{
    /** The languages written, the fallback first. */
    public const LANGUAGES = ['en', 'fr'];

    /** @var array<string, array{en: string, fr: string}> */
    public const TEXTS = [
        'shift' => [
            'en' => 'CGI, ann. IV, art. 199-0 (a payment due on a Saturday, a Sunday or a bank holiday is due on the next working day)',
            'fr' => 'CGI, ann. IV, art. 199-0 (date limite de paiement reportée au premier jour ouvrable suivant lorsqu\'elle tombe un samedi, un dimanche ou un jour férié)',
        ],

        // Offices.
        'office.sie' => ['en' => 'Service des impôts des entreprises (DGFiP)', 'fr' => 'Service des impôts des entreprises (SIE)'],
        'office.sie.local' => ['en' => 'Service des impôts des entreprises (DGFiP), for the local authorities', 'fr' => 'Service des impôts des entreprises (SIE), pour le compte des collectivités locales'],
        'office.greffe' => ['en' => 'Greffe du tribunal de commerce (through the guichet unique)', 'fr' => 'Greffe du tribunal de commerce (par le guichet unique)'],
        'office.tiers' => ['en' => 'DGFiP (the Tiers déclarants service of the professional account)', 'fr' => 'DGFiP (service « Tiers déclarants » de l\'espace professionnel)'],
        'office.urssaf' => ['en' => 'Urssaf and the social bodies (net-entreprises.fr)', 'fr' => 'Urssaf et organismes de protection sociale (net-entreprises.fr)'],
        'office.partners' => ['en' => 'The partners (ordinary general meeting)', 'fr' => 'Les associés (assemblée générale ordinaire)'],
        'office.sole' => ['en' => 'The sole partner', 'fr' => 'L\'associé unique'],
        'office.sas' => ['en' => 'The partners, as the statutes provide', 'fr' => 'Les associés, dans les conditions prévues par les statuts'],
        'office.sci' => ['en' => 'The partners (general meeting)', 'fr' => 'Les associés (assemblée générale)'],

        // Returns of the results.
        '2072.title' => [
            'en' => 'Return of the results of a property company not liable to corporate tax (2072-S, or 2072-C)',
            'fr' => 'Déclaration de résultats n° 2072 des sociétés civiles immobilières non soumises à l\'impôt sur les sociétés (2072-S ou 2072-C)',
        ],
        '2072.basis' => [
            'en' => 'CGI, ann. III, art. 46 B to 46 D; filed online (CGI, art. 1649 quater B quater, VI)',
            'fr' => 'CGI, ann. III, art. 46 B à 46 D ; télétransmission obligatoire (CGI, art. 1649 quater B quater, VI)',
        ],
        '2072.note' => [
            'en' => 'Due on the second working day after 1 May of the year after the one it covers; online filing is compulsory and the DGFiP grants online filers 15 calendar days more. The 2072-C instead of the 2072-S when a partner is a company or taxed on real trading or farming profits, or for the properties the form\'s notice lists.',
            'fr' => 'Au plus tard le 2e jour ouvré suivant le 1er mai de l\'année suivante ; la télétransmission est obligatoire, avec un délai supplémentaire de 15 jours calendaires accordé aux utilisateurs des téléprocédures. La 2072-C au lieu de la 2072-S lorsqu\'un associé est une société ou relève d\'un régime réel de BIC ou de BA, ou pour les immeubles que la notice énumère.',
        ],
        '2065.title' => [
            'en' => 'Corporate tax return and its annexes (2065 and the liasse fiscale)',
            'fr' => 'Déclaration de résultats n° 2065 et ses annexes (liasse fiscale) - impôt sur les sociétés',
        ],
        '2065.note' => [
            'en' => 'A 31 December closing: the second working day after 1 May at the latest (the date fixed by decree); another closing: within three months. Online filers are granted 15 calendar days more.',
            'fr' => 'Exercice clos le 31 décembre : au plus tard le 2e jour ouvré suivant le 1er mai (date fixée par décret) ; autre clôture : dans les trois mois. Délai supplémentaire de 15 jours calendaires accordé aux utilisateurs des téléprocédures.',
        ],

        // Corporate tax.
        'is.balance.title' => [
            'en' => 'Corporate tax balance and its social contribution (relevé de solde 2572)',
            'fr' => 'Solde de l\'impôt sur les sociétés et de la contribution sociale sur l\'IS (relevé de solde n° 2572)',
        ],
        'is.balance.basis' => ['en' => 'CGI, art. 1668, 2; {shift}', 'fr' => 'CGI, art. 1668, 2 ; {shift}'],
        'is.balance.note' => [
            'en' => 'On the 15th of the fourth month after the closing; 15 May for a 31 December closing. Paid online.',
            'fr' => 'Au plus tard le 15 du 4e mois qui suit la clôture ; le 15 mai pour un exercice clos le 31 décembre. Télépaiement.',
        ],
        'is.instalment.title' => [
            'en' => 'Corporate tax instalment %d of %d (relevé d\'acompte 2571)',
            'fr' => 'Acompte d\'impôt sur les sociétés %d sur %d (relevé d\'acompte n° 2571)',
        ],
        'is.instalment.basis' => [
            'en' => 'CGI, art. 1668, 1; CGI, ann. III, art. 358 to 360 bis; {shift}',
            'fr' => 'CGI, art. 1668, 1 ; CGI, ann. III, art. 358 à 360 bis ; {shift}',
        ],
        'is.instalment.condition' => [
            'en' => 'Due only if the corporate tax of the reference year (the last financial year closed, brought to twelve months) exceeded 3,000 € and that year made a taxable profit.',
            'fr' => 'Dû seulement si l\'impôt sur les sociétés de l\'exercice de référence (le dernier exercice clos, ramené à douze mois) dépasse 3 000 € et si cet exercice a dégagé un bénéfice imposable.',
        ],
        'is.instalment.note' => [
            'en' => 'Includes the instalment of %s: after a new company\'s first financial year, the first instalment is admitted with the second while that year\'s return is not yet due (BOI-IS-DECLA-20-30).',
            'fr' => 'Comprend l\'acompte du %s : après le premier exercice d\'une société nouvelle, il est admis que le premier acompte soit versé avec le deuxième lorsque le délai de dépôt de la déclaration de cet exercice n\'est pas expiré (BOI-IS-DECLA-20-30).',
        ],

        // VAT.
        'ca3.title' => ['en' => 'VAT return and payment for %s (CA3)', 'fr' => 'Déclaration et paiement de la TVA de %s (CA3)'],
        'ca3.basis' => [
            'en' => 'CGI, art. 287, 1; CGI, ann. IV, art. 39; {shift}',
            'fr' => 'CGI, art. 287, 1 ; CGI, ann. IV, art. 39 ; {shift}',
        ],
        'ca3.note.day' => [
            'en' => 'The day is the one the company\'s online professional account gives, between the 15th and the 24th (moved past weekends and bank holidays): the 15th here, the earliest - give the option vat_due_day.',
            'fr' => 'La date est celle qui figure dans l\'espace professionnel de l\'entreprise, entre le 15 et le 24 (reportée après un samedi, un dimanche ou un jour férié) : ici le 15, la plus précoce - donner l\'option vat_due_day.',
        ],
        'ca3.note.given' => [
            'en' => 'On the day the company\'s professional account gives (vat_due_day), moved past weekends and bank holidays.',
            'fr' => 'À la date figurant dans l\'espace professionnel de l\'entreprise (vat_due_day), reportée après un samedi, un dimanche ou un jour férié.',
        ],
        'ca3.note.rsi' => [
            'en' => ' The simplified regime ends on 1 January 2027: quarterly while the turnover stays within 1,000,000 € in the previous year and 1,100,000 € in the current one, monthly beyond or on request.',
            'fr' => ' Le régime simplifié est supprimé au 1er janvier 2027 : déclaration trimestrielle tant que le chiffre d\'affaires ne dépasse pas 1 000 000 € l\'année précédente et 1 100 000 € l\'année en cours, mensuelle au-delà ou sur option.',
        ],
        'ca3.note.offset' => [
            'en' => ' The first CA3 after a financial year not closed on 31 December covers "the first month or quarter following the closing of the 2026/2027 year" (impots.gouv.fr, 22 September 2026): whether a quarterly one starts on the day after the closing or with the next calendar quarter is not stated - the next calendar quarter here, unconfirmed; the months in between are to be asked of the SIE.',
            'fr' => ' La première CA3 après un exercice décalé porte sur le « premier mois ou trimestre suivant la clôture de l\'exercice 2026/2027 » (impots.gouv.fr, 22 septembre 2026) : le point de départ d\'une première déclaration trimestrielle (lendemain de la clôture ou trimestre civil suivant) n\'est pas précisé - ici le trimestre civil suivant, non confirmé ; les mois intermédiaires sont à voir avec le SIE.',
        ],
        'ca12.title' => ['en' => 'Annual VAT return of the simplified regime (CA12)', 'fr' => 'Déclaration annuelle de TVA du régime simplifié (CA12)'],
        'ca12.basis' => [
            'en' => 'CGI, art. 287, 3; the regime abolished from 1 January 2027 (loi n° 2025-127 de finances pour 2025, art. 38)',
            'fr' => 'CGI, art. 287, 3 ; régime supprimé à compter du 1er janvier 2027 (loi n° 2025-127 du 14 février 2025 de finances pour 2025, art. 38)',
        ],
        'ca12.note' => [
            'en' => 'A 31 December closing: the second working day after 1 May; another closing: within three months. The last ones are those of the years closed until November 2027.',
            'fr' => 'Exercice clos le 31 décembre : le 2e jour ouvré suivant le 1er mai ; autre clôture : dans les trois mois. Les dernières sont celles des exercices clos jusqu\'en novembre 2027.',
        ],
        'ca12.note.last' => [
            'en' => ' This is the last one (CA12 E 2026/2027): the regime ends with this year, which stays under it until its closing; the July 2027 instalment is due for it when last year\'s VAT exceeded 1,000 €, December 2027\'s is not; then the normal regime\'s CA3 from the month or quarter following the closing (impots.gouv.fr, 22 September 2026).',
            'fr' => ' C\'est la dernière (CA12 E 2026/2027) : le régime prend fin avec cet exercice, qui y reste jusqu\'à sa clôture ; l\'acompte de juillet 2027 est dû si la TVA exigible de l\'exercice précédent excède 1 000 €, celui de décembre 2027 ne l\'est pas ; puis CA3 du régime réel normal à compter du premier mois ou trimestre suivant la clôture (impots.gouv.fr, 22 septembre 2026).',
        ],
        'ca12.instalment.title' => [
            'en' => 'VAT instalment of %s %d of the simplified regime (%s of last year\'s VAT)',
            'fr' => 'Acompte semestriel de TVA du régime simplifié de %s %d (%s de la taxe due au titre de l\'exercice précédent)',
        ],
        'ca12.instalment.basis' => ['en' => 'CGI, art. 287, 3; {shift}', 'fr' => 'CGI, art. 287, 3 ; {shift}'],
        'ca12.instalment.condition' => [
            'en' => 'Not due when last year\'s VAT (before the deduction for fixed assets) was under 1,000 €.',
            'fr' => 'Non dû lorsque la taxe due au titre de l\'exercice précédent (avant déduction de la TVA sur immobilisations) est inférieure à 1 000 €.',
        ],
        'ca12.instalment.note.day' => [
            'en' => 'The day is the one the professional account gives, between the 15th and the 24th: the 15th here, the earliest - give the option vat_due_day.',
            'fr' => 'La date est celle qui figure dans l\'espace professionnel, entre le 15 et le 24 : ici le 15, la plus précoce - donner l\'option vat_due_day.',
        ],
        'ca12.instalment.note.given' => [
            'en' => 'On the day the professional account gives (vat_due_day).',
            'fr' => 'À la date figurant dans l\'espace professionnel (vat_due_day).',
        ],
        'ca12.instalment.note.last' => [
            'en' => ' The last are those of July and December 2026; in 2027 only July\'s, for a year closing from July to November 2027.',
            'fr' => ' Les derniers sont ceux de juillet et décembre 2026 ; en 2027, seul celui de juillet, pour un exercice clos de juillet à novembre 2027.',
        ],
        'month.7' => ['en' => 'July', 'fr' => 'juillet'],
        'month.12' => ['en' => 'December', 'fr' => 'décembre'],

        // CFE and CVAE.
        'cfe.sci.condition' => [
            'en' => 'An SCI is liable to the CFE only for letting premises other than unfurnished homes, and only once those receipts reach 100,000 € excluding VAT (CGI, art. 1447, I).',
            'fr' => 'Une SCI n\'est redevable de la CFE que pour la location d\'immeubles autres que des immeubles nus à usage d\'habitation, et seulement lorsque ces recettes atteignent 100 000 € hors taxes (CGI, art. 1447, I).',
        ],
        '1447c.title' => [
            'en' => 'Initial declaration of the CFE (1447-C) for the year the activity started',
            'fr' => 'Déclaration initiale de cotisation foncière des entreprises n° 1447-C (année de création de l\'activité)',
        ],
        '1447c.note' => [
            'en' => 'Before 31 December of the year the activity started.',
            'fr' => 'Avant le 31 décembre de l\'année au cours de laquelle l\'activité a commencé.',
        ],
        'cfe.title' => ['en' => 'CFE %d: payment of its balance', 'fr' => 'Cotisation foncière des entreprises (CFE) %d : paiement du solde'],
        'cfe.basis' => [
            'en' => 'CGI, art. 1447 and 1679 quinquies; not due for the year of creation (CGI, art. 1478, II); {shift}',
            'fr' => 'CGI, art. 1447 et 1679 quinquies ; non due au titre de l\'année de création (CGI, art. 1478, II) ; {shift}',
        ],
        'cfe.note' => [
            'en' => 'The notice is in the professional account only (from early November). Paid online, by direct debit at the due date or monthly. A turnover of 5,000 € or less in the reference year exempts it from the minimum contribution (CGI, art. 1647 D).',
            'fr' => 'L\'avis d\'impôt n\'est consultable que dans l\'espace professionnel (à partir de début novembre). Paiement en ligne, par prélèvement à l\'échéance ou mensuel. Un chiffre d\'affaires de 5 000 € ou moins sur la période de référence exonère de la cotisation minimum (CGI, art. 1647 D).',
        ],
        'cfe.instalment.title' => ['en' => 'CFE %d: instalment of half of last year\'s', 'fr' => 'Cotisation foncière des entreprises (CFE) %d : acompte de 50 %% de la cotisation de l\'année précédente'],
        'cfe.instalment.basis' => ['en' => 'CGI, art. 1679 quinquies; {shift}', 'fr' => 'CGI, art. 1679 quinquies ; {shift}'],
        'cfe.instalment.condition' => [
            'en' => 'Due only if last year\'s CFE was 3,000 € or more.',
            'fr' => 'Dû seulement si la cotisation de l\'année précédente est au moins égale à 3 000 €.',
        ],
        'cfe.instalment.note' => [
            'en' => 'The notice is in the professional account from late May; none when paying monthly.',
            'fr' => 'L\'avis d\'acompte est consultable dans l\'espace professionnel à partir de fin mai ; aucun acompte en cas de prélèvement mensuel.',
        ],
        '1330.title' => [
            'en' => 'Return of the value added and the employees of %d (1330-CVAE)',
            'fr' => 'Déclaration de la valeur ajoutée et des effectifs salariés n° 1330-CVAE au titre de %d',
        ],
        '1330.condition' => [
            'en' => 'Due when the turnover exceeds 152,500 € excluding VAT.',
            'fr' => 'Due lorsque le chiffre d\'affaires hors taxes dépasse 152 500 €.',
        ],
        '1330.note' => [
            'en' => 'The second working day after 1 May, online; online filers are granted 15 calendar days more. The CVAE ends in 2030 (its rate unchanged for 2026 and 2027).',
            'fr' => 'Le 2e jour ouvré suivant le 1er mai, par voie dématérialisée ; délai supplémentaire de 15 jours calendaires accordé aux utilisateurs des téléprocédures. La CVAE est supprimée en 2030 (taux inchangé pour 2026 et 2027).',
        ],
        'cvae.balance.title' => [
            'en' => 'CVAE %d: liquidation and balance (1329-DEF)',
            'fr' => 'CVAE %d : déclaration de liquidation et de régularisation n° 1329-DEF',
        ],
        'cvae.balance.condition' => [
            'en' => 'Due when the turnover exceeds 500,000 € excluding VAT.',
            'fr' => 'Due lorsque le chiffre d\'affaires hors taxes dépasse 500 000 €.',
        ],
        'cvae.balance.note' => ['en' => 'The second working day after 1 May, online.', 'fr' => 'Le 2e jour ouvré suivant le 1er mai, par voie dématérialisée.'],
        'cvae.instalment.first' => ['en' => 'CVAE %d: first instalment of half (1329-AC)', 'fr' => 'CVAE %d : premier acompte de 50 %% (relevé d\'acompte n° 1329-AC)'],
        'cvae.instalment.second' => ['en' => 'CVAE %d: second instalment of half (1329-AC)', 'fr' => 'CVAE %d : second acompte de 50 %% (relevé d\'acompte n° 1329-AC)'],
        'cvae.instalment.basis' => ['en' => 'CGI, art. 1679 septies; {shift}', 'fr' => 'CGI, art. 1679 septies ; {shift}'],
        'cvae.instalment.condition' => [
            'en' => 'Due only if last year\'s CVAE exceeded 1,500 €.',
            'fr' => 'Dû seulement si la CVAE de l\'année précédente dépasse 1 500 €.',
        ],
        'cvae.instalment.turnover' => ['en' => 'And only above 500,000 € of turnover.', 'fr' => 'Et seulement au-delà de 500 000 € de chiffre d\'affaires.'],

        // Property.
        'property-tax.title' => ['en' => 'Property tax %d (taxes foncières): payment', 'fr' => 'Taxes foncières %d : paiement'],
        'property-tax.basis' => [
            'en' => 'CGI, art. 1380 and 1400, owed by the owner on 1 January (CGI, art. 1415); the date its notice gives',
            'fr' => 'CGI, art. 1380 et 1400, dues par le propriétaire au 1er janvier (CGI, art. 1415) ; date figurant sur l\'avis d\'impôt',
        ],
        'property-tax.note' => [
            'en' => 'For the properties it owned on 1 January. The notice (in the professional account) gives the date: mid-October, as the DGFiP\'s calendar publishes it (individuals paying online have until the 20th).',
            'fr' => 'Pour les biens détenus au 1er janvier. L\'avis d\'impôt (dans l\'espace professionnel) donne la date : mi-octobre, comme le publie le calendrier fiscal de la DGFiP (les particuliers qui paient en ligne ont jusqu\'au 20).',
        ],
        'occupation.title' => [
            'en' => 'Declaration of the occupation of residential premises on 1 January %d (Gérer mes biens immobiliers)',
            'fr' => 'Déclaration d\'occupation des biens immobiliers au 1er janvier %d (Gérer mes biens immobiliers)',
        ],
        'occupation.residential' => ['en' => 'For residential premises only. ', 'fr' => 'Pour les seuls locaux affectés à l\'habitation. '],
        'occupation.condition' => [
            'en' => 'Due only when the occupation of a home changed since its last declaration (a new tenant, a vacancy), or for a home never declared.',
            'fr' => 'Due seulement si l\'occupation d\'un local a changé depuis la dernière déclaration (nouveau locataire, vacance), ou pour un local jamais déclaré.',
        ],
        'occupation.note' => [
            'en' => 'Before 1 July, in the online service "Gérer mes biens immobiliers"; a fine of 150 € a premises when not filed (CGI, art. 1770 terdecies).',
            'fr' => 'Avant le 1er juillet, dans le service en ligne « Gérer mes biens immobiliers » ; amende de 150 € par local en cas de défaut de déclaration (CGI, art. 1770 terdecies).',
        ],

        // The accounts.
        'approval.title' => ['en' => 'Approval of the annual accounts', 'fr' => 'Approbation des comptes annuels'],
        'approval.basis.sas' => ['en' => 'The statutes (Code de commerce, art. L227-9)', 'fr' => 'Les statuts (Code de commerce, art. L227-9)'],
        'approval.basis.sci' => [
            'en' => 'The statutes; the managers render account to the partners at least once a year (Code civil, art. 1856)',
            'fr' => 'Les statuts ; les gérants rendent compte de leur gestion aux associés au moins une fois dans l\'année (Code civil, art. 1856)',
        ],
        'approval.condition' => [
            'en' => 'The statutes set the deadline: six months after the closing, the usual one, is assumed - give the option approval_months.',
            'fr' => 'Les statuts fixent le délai : celui d\'usage, six mois après la clôture, est retenu - donner l\'option approval_months.',
        ],
        'approval.note' => [
            'en' => 'Within six months of the closing; the president of the commercial court may extend it on a request filed before it ends.',
            'fr' => 'Dans les six mois de la clôture de l\'exercice ; prorogation possible par ordonnance du président du tribunal de commerce, sur requête présentée avant l\'expiration du délai.',
        ],
        'filing.title' => ['en' => 'Filing of the annual accounts with the registry (dépôt des comptes annuels)', 'fr' => 'Dépôt des comptes annuels au greffe du tribunal de commerce'],
        'filing.condition' => ['en' => 'Counted from the approval\'s assumed deadline.', 'fr' => 'Calculé à partir du délai d\'approbation retenu.'],
        'filing.note' => [
            'en' => 'Within a month of the approval, two months when filed online; counted here from the approval\'s deadline - an earlier approval brings it forward.',
            'fr' => 'Dans le mois qui suit l\'approbation des comptes, deux mois en cas de dépôt par voie électronique ; calculé ici à partir de la date limite d\'approbation - une approbation plus tôt l\'avance d\'autant.',
        ],

        // Employer.
        'dsn.title' => [
            'en' => 'DSN for %s (déclaration sociale nominative) and its contributions',
            'fr' => 'Déclaration sociale nominative (DSN) de %s et paiement des cotisations',
        ],
        'dsn.basis' => [
            'en' => 'Code de la sécurité sociale, art. L133-5-3 and R133-14',
            'fr' => 'Code de la sécurité sociale, art. L133-5-3 et R133-14',
        ],
        'dsn.condition' => [
            'en' => 'The 15th below 50 employees; the 5th from 50 - give the option headcount.',
            'fr' => 'Le 15 pour les entreprises de moins de 50 salariés ; le 5 à partir de 50 - donner l\'option headcount.',
        ],
        'dsn.note' => [
            'en' => 'Moved to the next working day when the day is not one.',
            'fr' => 'Reportée au jour ouvrable suivant lorsque la date tombe un jour non ouvrable.',
        ],

        // Fees paid, income from movable capital.
        'das2.title' => [
            'en' => 'Return of the fees, commissions, brokerage and other remunerations paid in %d (DAS2)',
            'fr' => 'Déclaration des honoraires, vacations, commissions, courtages, ristournes et autres rémunérations versés en %d (DAS2)',
        ],
        'das2.basis' => [
            'en' => 'CGI, art. 240 and 241; filed by computer (CGI, art. 89 A)',
            'fr' => 'CGI, art. 240 et 241 ; dépôt par procédé informatique (CGI, art. 89 A)',
        ],
        'das2.condition' => [
            'en' => 'Due only if the company paid one beneficiary more than 2,400 € in the year (fees, commissions, brokerage, rebates, attendance fees, copyright...): only those beneficiaries are declared.',
            'fr' => 'Due seulement si l\'entreprise a versé à un même bénéficiaire plus de 2 400 € dans l\'année (honoraires, vacations, commissions, courtages, ristournes, jetons de présence, droits d\'auteur...) : seuls ces bénéficiaires sont déclarés.',
        ],
        'das2.note' => [
            'en' => 'In January in principle; at the latest with the return of the results: the second working day after 1 May of the next year, or, for a company at corporate tax whose financial year is not the calendar year, within three months of the closing of the year closed in the next year (BOI-BIC-DECLA-30-70-20 § 400). No extension for online filers is stated. Online (Tiers déclarants: online form up to 50 beneficiaries, EDI beyond), or through the DSN until April\'s.',
            'fr' => 'En principe en janvier ; au plus tard avec la déclaration de résultats : le 2e jour ouvré suivant le 1er mai de l\'année suivante ou, pour une société à l\'IS dont l\'exercice ne coïncide pas avec l\'année civile, dans les trois mois de la clôture de l\'exercice clos l\'année suivante (BOI-BIC-DECLA-30-70-20 § 400). Aucun délai supplémentaire n\'est prévu pour les téléprocédures. En ligne (service « Tiers déclarants » : formulaire en ligne jusqu\'à 50 bénéficiaires, EDI au-delà), ou par la DSN, au plus tard celle d\'avril.',
        ],
        '2777.title' => [
            'en' => 'Prélèvement and withholding taxes on the income from movable capital paid in %s (2777)',
            'fr' => 'Prélèvements et retenues à la source sur les revenus de capitaux mobiliers payés en %s (déclaration n° 2777)',
        ],
        '2777.basis' => [
            'en' => 'CGI, art. 117 quater and 125 A; paid within the first fifteen days of the month after the payment of the income (CGI, art. 1671 C and 1678 quater); {shift}',
            'fr' => 'CGI, art. 117 quater et 125 A ; versement dans les quinze premiers jours du mois qui suit celui du paiement des revenus (CGI, art. 1671 C et 1678 quater) ; {shift}',
        ],
        '2777.note' => [
            'en' => 'Filed and paid online by the 15th of the month after the one the dividends or interest were paid in, with the social levies withheld; none for a month without such a payment. The prélèvement concerns individuals resident for tax in France (unless exempted at their request), the withholding taxes beneficiaries abroad. Another month of payment: the 15th of the month after it.',
            'fr' => 'Télédéclaration et télépaiement au plus tard le 15 du mois qui suit celui du paiement des dividendes ou intérêts, avec les prélèvements sociaux retenus ; aucune déclaration pour un mois sans paiement. Le prélèvement concerne les personnes physiques fiscalement domiciliées en France (sauf dispense à leur demande), les retenues à la source les bénéficiaires non résidents. Autre mois de paiement : le 15 du mois suivant.',
        ],
        '2561.title' => [
            'en' => 'Annual return of the income from movable capital paid in %d (IFU, 2561)',
            'fr' => 'Déclaration récapitulative des revenus de capitaux mobiliers de %d (imprimé fiscal unique - IFU n° 2561)',
        ],
        '2561.basis' => [
            'en' => 'CGI, art. 242 ter; CGI, ann. III, art. 49 D (before 16 February)',
            'fr' => 'CGI, art. 242 ter ; CGI, ann. III, art. 49 D (avant le 16 février)',
        ],
        '2561.condition' => [
            'en' => 'Due only if the company paid dividends or other income from movable capital (interest on its partners\' current accounts...) during %d.',
            'fr' => 'Due seulement si la société a versé des dividendes ou d\'autres revenus de capitaux mobiliers (intérêts de comptes courants d\'associés...) en %d.',
        ],
        '2561.note' => [
            'en' => 'By 15 February of the next year, online only (Tiers déclarants: TD-RCM file or online form; the paper sheets are not accepted); 16 February in 2026, the DGFiP\'s tolerance for a Sunday - another year whose 15th is not a working day is moved to the next one here, unconfirmed. Filed by the paying institution: the company that pays its partners itself, or the keeper of their securities accounts. Each beneficiary receives a copy for their own return.',
            'fr' => 'Au plus tard le 15 février de l\'année suivante, par procédé informatique uniquement (service « Tiers déclarants » : TD-RCM ou formulaire en ligne ; les feuillets papier ne sont pas acceptés) ; le 16 février en 2026, tolérance de la DGFiP pour un dimanche - une autre année où le 15 n\'est pas un jour ouvré, reporté ici au jour ouvré suivant, non confirmé. Déposée par l\'établissement payeur : la société qui paie elle-même ses associés, ou le teneur de leur compte-titres. Chaque bénéficiaire en reçoit un exemplaire pour sa propre déclaration.',
        ],
    ];

    /** @var array<int, string> */
    private const MONTHS_FR = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** The text in that language ("en" or "fr"), "{shift}" and its "%s"/"%d" filled. */
    public static function get(string $key, string $language, string|int ...$values): string
    {
        $texts = self::TEXTS[$key] ?? throw new \LogicException(\sprintf('No text "%s".', $key));
        $language = 'fr' === $language ? 'fr' : 'en';
        $text = str_replace('{shift}', self::TEXTS['shift'][$language], $texts[$language]);

        return [] === $values ? str_replace('%%', '%', $text) : \sprintf($text, ...$values);
    }

    /** A month as each language writes it in a title: "2026-07", "juillet 2026". */
    public static function month(\DateTimeImmutable $month, string $language): string
    {
        return 'fr' === $language ? self::MONTHS_FR[(int) $month->format('n')].' '.$month->format('Y') : $month->format('Y-m');
    }

    /** A quarter as each language writes it: "2027-Q1", "1er trimestre 2027". */
    public static function quarter(\DateTimeImmutable $month, string $language): string
    {
        $quarter = intdiv((int) $month->format('n') + 2, 3);

        return 'fr' === $language ? (1 === $quarter ? '1er' : $quarter.'e').' trimestre '.$month->format('Y') : $month->format('Y').'-Q'.$quarter;
    }

    /** A day as each language writes it in a note: "2027-03-15", "15/03/2027". */
    public static function day(\DateTimeImmutable $day, string $language): string
    {
        return $day->format('fr' === $language ? 'd/m/Y' : 'Y-m-d');
    }
}
