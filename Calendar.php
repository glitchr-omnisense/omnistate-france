<?php

namespace Omnistate\France;

/**
 * The dates the administration fixes each year, as it published them: the
 * DGFiP's professional calendar (impots.gouv.fr/professionnel/calendrier-fiscal,
 * every month of 2025, 2026 and 2027 read on 2026-11-29) and, for the
 * property tax, its calendar for individuals. A rule gives the usual date;
 * a date found here is confirmed for that year. A year not here is computed
 * from the rule and returned unconfirmed.
 *
 * @internal the data France reads; its shape may change in a minor version
 */
final class Calendar
{
    public const URL = 'https://www.impots.gouv.fr/professionnel/calendrier-fiscal/';

    /**
     * The annual returns of a financial year closed on 31 December (2065, 2072,
     * 2031, 1330-CVAE...), due on the second working day after 1 May: the date
     * published, and the one granted to online filers ("délai supplémentaire de
     * 15 jours calendaires accordé aux utilisateurs des téléprocédures").
     *
     * @var array<int, array{string, string}>
     */
    public const ANNUAL_RETURNS = [
        2025 => ['2025-05-05', '2025-05-20'],
        2026 => ['2026-05-05', '2026-05-20'],
        2027 => ['2027-05-04', '2027-05-19'],
    ];

    /**
     * The years whose calendar lists that return on ANNUAL_RETURNS' date. The
     * 2027 calendar lists neither the 1330-CVAE nor the 1329-DEF (read on
     * 2026-11-29): computed, unconfirmed. The last CA12 (financial years closed
     * on 31 December 2026) is due on 4 May 2027 (impots.gouv.fr, 22 September
     * 2026), with no extension for online filers.
     *
     * @var array<int|string, list<int>>
     */
    public const ANNUAL_RETURNS_LISTED = [
        '2072' => [2025, 2026, 2027],
        '2065' => [2025, 2026, 2027],
        'ca12' => [2025, 2026, 2027],
        '1330-cvae' => [2025, 2026],
        '1329-def' => [2025, 2026],
    ];

    /**
     * The 2065 return and the CA12 E of a financial year not closed on 31
     * December, by closing date: "dans les trois mois de la clôture", on the
     * day the calendar published (2026 moved a weekend back to the Friday
     * before - 30 January, 27 February, 29 May, 30 October -, 2025 and 2027
     * forward to the Monday after). Online filers have 15 days more.
     *
     * @var array<string, string>
     */
    public const CLOSING_RETURNS = [
        '2024-10-31' => '2025-01-31',
        '2024-11-30' => '2025-02-28',
        '2025-01-31' => '2025-04-30',
        '2025-02-28' => '2025-06-02',
        '2025-03-31' => '2025-06-30',
        '2025-04-30' => '2025-07-31',
        '2025-05-31' => '2025-09-01',
        '2025-06-30' => '2025-09-30',
        '2025-07-31' => '2025-10-31',
        '2025-08-31' => '2025-12-01',
        '2025-09-30' => '2025-12-31',
        '2025-10-31' => '2026-01-30',
        '2025-11-30' => '2026-02-27',
        '2026-01-31' => '2026-04-30',
        '2026-02-28' => '2026-05-29',
        '2026-03-31' => '2026-06-30',
        '2026-04-30' => '2026-07-31',
        '2026-05-31' => '2026-08-31',
        '2026-06-30' => '2026-09-30',
        '2026-07-31' => '2026-10-30',
        '2026-08-31' => '2026-11-30',
        '2026-09-30' => '2026-12-31',
        '2026-10-31' => '2027-02-01',
        '2026-11-30' => '2027-03-01',
        '2027-01-31' => '2027-04-30',
        '2027-02-28' => '2027-05-31',
        '2027-03-31' => '2027-06-30',
        '2027-04-30' => '2027-08-02',
        '2027-05-31' => '2027-08-31',
        '2027-06-30' => '2027-09-30',
        '2027-07-31' => '2027-11-02',
        '2027-08-31' => '2027-11-30',
        '2027-09-30' => '2027-12-31',
    ];

    /**
     * The property tax (taxes foncières), by year: the payment's deadline the
     * calendar for individuals publishes (the 20th for those who pay online);
     * the notice (avis d'imposition) gives the company's own.
     *
     * @var array<int, string>
     */
    public const PROPERTY_TAX = [
        2025 => '2025-10-15',
        2026 => '2026-10-15',
        2027 => '2027-10-15',
    ];

    /**
     * The 2561 (IFU), by the year it is filed in: "avant le 16 février" (CGI,
     * ann. III, art. 49 D), the 15th; the day the DGFiP admitted when the 15th
     * is not a working day - its notice for the income of 2025 ("par mesure de
     * tolérance administrative ... au plus tard le lundi 16 février 2026").
     *
     * @var array<int, string>
     */
    public const IFU = [
        2026 => '2026-02-16',
    ];

    /** The calendar's page for that month. */
    public static function url(int $year, int $month): string
    {
        return self::URL.\sprintf('%04d-%02d', $year, $month);
    }
}
