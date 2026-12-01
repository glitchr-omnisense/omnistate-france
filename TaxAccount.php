<?php

namespace Omnistate\France;

use Omnistate\Exception\NotSupportedException;
use Omnistate\Exception\OmnistateException;
use Omnistate\Exception\UnavailableException;
use Omnistate\Model\Filing;
use Omnistate\Model\Period;
use Omnistate\Model\SignIn;
use Omnistate\Model\SignInChallenge;
use Omnistate\Registry\FilingStatusInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * What a French company has filed and paid, read in its « espace
 * professionnel » on impots.gouv.fr (the tax account, « compte fiscal »):
 * the CA12 and its instalments, the 2065, the corporate tax's balance and
 * instalments, the CFE. Pages meant for people, read as they are: read only,
 * one page after the other, only those two hosts ever called, the
 * credentials sent to the sign-in's alone. No documented service: a page
 * that changed is an UnavailableException, never a guess.
 */
final class TaxAccount implements FilingStatusInterface
{
    private const HOME = 'https://cfspro.impots.gouv.fr/mire/accueil.do';
    private const ACCOUNT_HOST = 'cfspro.impots.gouv.fr';
    private const SIGN_IN_HOST = 'cfspro-idp.impots.gouv.fr';
    private const UNREADABLE = 'impots.gouv.fr answered a page that does not read as expected (%s).';

    /** LemonLDAP's message numbers, those a person can act on. */
    private const REFUSALS = ['5' => 'the identifier or the password', '76' => 'the characters of the image', '86' => 'too many attempts: the access is suspended for a while', '1' => 'the sign-in expired'];

    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    public function name(): string
    {
        return 'france';
    }

    public function countries(): array
    {
        return ['FR'];
    }

    public function challenge(): SignInChallenge
    {
        $cookies = [];
        [$url, $html] = $this->open('GET', self::HOME, $cookies);
        $page = self::page($html);
        $fields = $this->signInFields($url, $page);
        if (null === $fields) {
            throw new UnavailableException(\sprintf(self::UNREADABLE, 'no sign-in form'));
        }
        $image = self::text($page, 'string(//img[@id="captcha"]/@src)');
        if ('' !== $image && 1 !== preg_match('#^data:image/(?:png|jpeg|gif);base64,[A-Za-z0-9+/=\s]+$#', $image)) {
            throw new UnavailableException(\sprintf(self::UNREADABLE, 'the image to copy'));
        }

        return new SignInChallenge(self::pack(['cookies' => $cookies, 'url' => $url, 'fields' => $fields]), '' === $image ? null : $image);
    }

    public function signIn(SignInChallenge $challenge, #[\SensitiveParameter] SignIn $signIn): string
    {
        $state = self::unpack($challenge->state);
        $cookies = $state['cookies'];
        $url = $state['url'];
        if (self::SIGN_IN_HOST !== parse_url($url, \PHP_URL_HOST)) {
            throw new OmnistateException('That sign-in was not begun on impots.gouv.fr.');
        }
        $fields = ['user' => trim($signIn->identifier), 'password' => $signIn->password, 'timezone' => (string) (int) ((new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->getOffset() / 3600)] + $state['fields'];
        if (null !== $challenge->image) {
            $fields['captcha'] = strtoupper(trim((string) $signIn->answer));
        }
        [$url, $html] = $this->open('POST', $url, $cookies, $fields);
        $page = self::page($html);

        if (self::ACCOUNT_HOST !== parse_url($url, \PHP_URL_HOST)) {
            if (null === $this->signInFields($url, $page)) {
                throw new OmnistateException(\sprintf('impots.gouv.fr asks for a step this package does not know (« %s »): sign in on its site.', mb_substr(self::text($page, 'string(//title)'), 0, 80)));
            }
            $code = self::text($page, 'string(//*[@trmsg][1]/@trmsg)');

            throw new OmnistateException(\sprintf('impots.gouv.fr refused the sign-in: %s.', self::REFUSALS[$code] ?? ('' === $code ? 'it did not say why' : 'its message '.(int) $code)));
        }
        if (!str_contains(self::text($page, 'string(//body)'), 'Dossier sélectionné')) {
            throw new UnavailableException(\sprintf(self::UNREADABLE, 'the home of the account'));
        }

        return self::pack(['cookies' => $cookies, 'url' => $url, 'fields' => []]);
    }

    public function filings(#[\SensitiveParameter] string $session, string $company, Period $within): array
    {
        $cookies = self::unpack($session)['cookies'];
        $company = (string) preg_replace('/\D/', '', $company);

        [$url, $html] = $this->open('GET', self::HOME, $cookies);
        $home = $this->account($url, $html, 'the home of the account');
        // The company selected: the first identifier after that heading, scripts and menus aside.
        $said = implode(' ', array_map(self::clean(...), self::nodes($home, '//body//text()[not(ancestor::script or ancestor::style or ancestor::noscript)]')));
        if (1 !== preg_match('/Dossier sélectionné.*?SIREN\W*(\d{3})\W?(\d{3})\W?(\d{3})(?!\d)/su', $said, $m)) {
            throw new UnavailableException(\sprintf(self::UNREADABLE, 'the company selected'));
        }
        if ($m[1].$m[2].$m[3] !== $company) {
            throw new NotSupportedException('The company selected on impots.gouv.fr is not that one.');
        }
        $link = self::text($home, 'string(//a[contains(@href, "idth=consulter.adelie.le_compte_fiscal")]/@href)');
        if ('' === $link) {
            throw new NotSupportedException('The tax account is not among this account\'s services.');
        }
        $link = self::withToken($home, $link);
        [$menuUrl, $html] = $this->open('GET', self::absolute($link, $url), $cookies, null, $url);
        $menu = $this->account($menuUrl, $html, 'the tax account');
        if (!str_contains(self::text($menu, 'string(//body)'), $company)) {
            throw new NotSupportedException('The tax account opened on impots.gouv.fr is not that company\'s.');
        }

        $read = [];
        $statements = [];
        foreach (self::PAGES as $path => $columns) {
            $href = self::text($menu, 'string(//a[contains(@href, "'.$path.'")]/@href)');
            if ('' === $href) {
                continue; // a tax the company does not have
            }
            [$pageUrl, $html] = $this->open('GET', self::absolute($href, $menuUrl), $cookies, null, $menuUrl);
            foreach ($this->rows($this->account($pageUrl, $html, $path), $columns, $path) as $row) {
                if (str_contains($path, 'releves_is')) {
                    if (null !== $statement = self::statement($row)) {
                        $statements[] = $statement;
                    }
                    continue;
                }
                $read[] = match (true) {
                    str_contains($path, 'tva') => self::vat($row),
                    str_contains($path, 'declarations/is') => self::result($row),
                    default => self::cfe($row),
                };
            }
        }
        $read = array_filter($read);
        $years = self::financialYears($read);
        foreach ($statements as [$form, $filed, $due]) {
            $read[] = self::corporateTax($form, $filed, $due, $years);
        }

        $filings = [];
        foreach (array_filter($read) as $filing) {
            if (!self::overlaps($filing->period, $within)) {
                continue;
            }
            $key = $filing->code.'|'.$filing->period;
            $known = $filings[$key] ?? null;
            // Several deposits for one obligation (the first, then corrections): the first day, the latest due date.
            $filings[$key] = null === $known ? $filing : new Filing($filing->code, $filing->period, $filing->source, self::first($known->filedOn, $filing->filedOn), self::first($known->paidOn, $filing->paidOn), $known->dueOn ?? $filing->dueOn);
        }

        return array_values($filings);
    }

    /**
     * The company's financial years, as its annual returns (2065, CA12) give them, the years around them added a
     * year at a time: no return read, none (its corporate tax's statements then left out rather than guessed).
     *
     * @param array<Filing> $read
     *
     * @return list<array{\DateTimeImmutable, \DateTimeImmutable}>
     */
    private static function financialYears(array $read): array
    {
        $known = [];
        foreach ($read as $filing) {
            if (\in_array($filing->code, ['fr.2065', 'fr.vat.ca12'], true) && null !== $filing->period->from && null !== $filing->period->to) {
                $from = $filing->period->from->earliest();
                $to = $filing->period->to->latest();
                if (null !== $from && null !== $to) {
                    $known[$from->format('Y-m-d')] = [$from, $to];
                }
            }
        }
        if ([] === $known) {
            return [];
        }
        ksort($known);
        $years = array_values($known);
        [$start] = $years[0];
        for ($n = 0; $n < 3; ++$n) { // the years before the first return read
            array_unshift($years, [$start->modify('-1 year'), $start->modify('-1 day')]);
            $start = $start->modify('-1 year');
        }
        $end = $years[\count($years) - 1][1];
        for ($n = 0; $n < 2; ++$n) { // the years open, their returns not filed yet
            $years[] = [$end->modify('+1 day'), self::lastOfMonth($end->modify('+1 day')->modify('+1 year -1 day'))];
            $end = $years[\count($years) - 1][1];
        }

        return $years;
    }

    private static function lastOfMonth(\DateTimeImmutable $day): \DateTimeImmutable
    {
        return $day->modify('last day of this month');
    }

    /**
     * A statement of the corporate tax under its obligation: the balance (2572) is the financial year's whose
     * balance falls in that month, an instalment (2571) the one whose instalments do, numbered as they are.
     *
     * @param list<array{\DateTimeImmutable, \DateTimeImmutable}> $years
     */
    private static function corporateTax(string $form, \DateTimeImmutable $filed, \DateTimeImmutable $due, array $years): ?Filing
    {
        $month = $due->format('Y-m');
        foreach ($years as [$start, $end]) {
            if ('2572' === $form) {
                $balance = '12-31' === $end->format('m-d') ? $end->modify('+5 months') : $end->modify('first day of +4 months');
                if ($balance->format('Y-m') === $month) {
                    return new Filing('fr.is.balance', Period::between($start, $end), 'france', $filed, null, $due);
                }
                continue;
            }
            foreach (France::instalmentDates($start, $end) as $number => $date) {
                if ($date->format('Y-m') === $month) {
                    return new Filing('fr.is.instalment.'.($number + 1), Period::between($start, $end), 'france', $filed, null, $due);
                }
            }
        }

        return null; // a financial year no return tells
    }

    /** @var array<string, array<int, string>> the pages read, with the columns each must show and where */
    private const PAGES = [
        'impots/tva/declarations_tva.xhtml' => [1 => 'Période', 3 => 'Type de dépôt', 5 => 'Date de dépôt', 7 => 'Date limite de dépôt', 11 => 'Télécharger'],
        'declarations/is/en-ligne.xhtml' => [1 => 'Période', 4 => 'Type de dépôt', 5 => 'Mode de transmission', 6 => 'Date de dépôt', 7 => 'Date limite de dépôt'],
        'impots/is/releves_is.xhtml' => [1 => 'Echéance', 2 => 'Type de dépôt', 4 => 'Date de dépôt', 6 => 'Date limite de dépôt', 8 => 'Télécharger un formulaire'],
        'impots/cfe/paiements_cfe.xhtml' => [8 => 'Date limite de paiement', 9 => 'Montant dû', 11 => 'Date', 12 => 'Montant'],
    ];

    /** @param list<string> $row */
    private static function vat(array $row): ?Filing
    {
        [$from, $to] = self::days($row[1]) ?? [null, null];
        $filed = self::day($row[5]);
        $due = self::day($row[7]);
        if (null === $from || null === $to || null === $filed || null === $due) {
            return null;
        }
        $form = $row[9].' '.$row[11];
        $code = match (true) {
            str_contains($form, '3517') => 'fr.vat.ca12',
            str_contains($form, '3514') => 'fr.vat.ca12.instalment.'.$due->format('m'),
            default => null, // a CA3, or a form this does not know
        };

        return null === $code ? null : new Filing($code, Period::between($from, $to), 'france', $filed, null, $due);
    }

    /** @param list<string> $row */
    private static function result(array $row): ?Filing
    {
        [$from, $to] = self::days($row[1]) ?? [null, null];
        $filed = self::day($row[6]);
        if (null === $from || null === $to || null === $filed || str_contains($row[5], 'Généré')) {
            return null; // a summary the system makes is no deposit
        }

        return new Filing('fr.2065', Period::between($from, $to), 'france', $filed, null, self::day($row[7]));
    }

    /**
     * A statement of the corporate tax: its form, the balance (2572) or an instalment (2571), filed on a day, due on another.
     *
     * @param list<string> $row
     *
     * @return array{string, \DateTimeImmutable, \DateTimeImmutable}|null
     */
    private static function statement(array $row): ?array
    {
        $filed = self::day($row[4]);
        $due = self::day($row[6]);
        $form = str_contains($row[8], '2572') ? '2572' : (str_contains($row[8], '2571') ? '2571' : null);

        return null === $filed || null === $due || null === $form ? null : [$form, $filed, $due];
    }

    /** @param list<string> $row */
    private static function cfe(array $row): ?Filing
    {
        $year = (int) $row[0];
        $due = self::day($row[8]);
        $paid = self::day($row[11]);

        return $year < 2000 || null === $due || null === $paid ? null : new Filing('fr.cfe', Period::year($year), 'france', null, $paid, $due);
    }

    /**
     * @param array<int, string> $columns
     *
     * @return list<list<string>>
     */
    private function rows(\DOMXPath $page, array $columns, string $path): array
    {
        $heads = [];
        foreach (self::nodes($page, '//thead[.//th]') as $head) {
            $lines = self::nodes($page, './tr[th]', $head);
            foreach (array_reverse($lines) as $line) {
                $heads[] = array_map(self::clean(...), self::nodes($page, './th', $line));
            }
        }
        $body = self::nodes($page, '//tbody/tr[@data-ri]');
        $said = self::text($page, 'string(//body)');
        if ([] === $body) {
            if (str_contains($said, 'Aucun') || str_contains($said, 'aucun')) {
                return [];
            }

            throw new UnavailableException(\sprintf(self::UNREADABLE, $path.': no table'));
        }
        // Every column read is still among the page's headings.
        $all = array_merge(...($heads ?: [[]]));
        foreach ($columns as $label) {
            if ([] === array_filter($all, static fn (string $head): bool => str_starts_with($head, $label))) {
                throw new UnavailableException(\sprintf(self::UNREADABLE, $path.': no column « '.$label.' »'));
            }
        }
        $rows = [];
        foreach ($body as $line) {
            $cells = array_map(self::clean(...), self::nodes($page, './td', $line));
            if (\count($cells) <= max([0, ...array_keys($columns)])) {
                throw new UnavailableException(\sprintf(self::UNREADABLE, $path.': its columns'));
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    /** A page of the account, as long as the session lasts. */
    private function account(string $url, string $html, string $what): \DOMXPath
    {
        $page = self::page($html);
        if (self::ACCOUNT_HOST !== parse_url($url, \PHP_URL_HOST)) {
            throw new UnavailableException('The session on impots.gouv.fr is over: sign in again.');
        }
        if ('' === trim(self::text($page, 'string(//title)'))) {
            throw new UnavailableException(\sprintf(self::UNREADABLE, $what));
        }

        return $page;
    }

    /** @return array<string, string>|null the sign-in form's hidden fields; null when the page is not the sign-in's */
    private function signInFields(string $url, \DOMXPath $page): ?array
    {
        if (self::SIGN_IN_HOST !== parse_url($url, \PHP_URL_HOST) || [] === self::nodes($page, '//form[@id="lform"]//input[@name="password"]')) {
            return null;
        }
        $fields = [];
        foreach (self::nodes($page, '//form[@id="lform"]//input[@type="hidden"][@name]') as $input) {
            if ($input instanceof \DOMElement) {
                $fields[$input->getAttribute('name')] = $input->getAttribute('value');
            }
        }

        return $fields;
    }

    /**
     * A page, its redirects followed on the account's two hosts alone, the cookies of each kept to it.
     *
     * @param array<string, array<string, string>> $cookies by host, under their path and name
     * @param array<string, string>|null           $body
     *
     * @return array{string, string} the address reached and the page
     */
    private function open(string $method, string $url, array &$cookies, #[\SensitiveParameter] ?array $body = null, ?string $from = null): array
    {
        for ($hop = 0; $hop < 12; ++$hop) {
            $host = parse_url($url, \PHP_URL_HOST);
            if ('https' !== parse_url($url, \PHP_URL_SCHEME) || !\in_array($host, [self::ACCOUNT_HOST, self::SIGN_IN_HOST], true)) {
                throw new UnavailableException(\sprintf(self::UNREADABLE, 'a redirect elsewhere'));
            }
            $headers = ['Accept' => 'text/html,application/xhtml+xml', 'Accept-Language' => 'fr'];
            if ('' !== $sent = self::cookies($cookies[$host] ?? [], $url)) {
                $headers['Cookie'] = $sent;
            }
            if (null !== $from) {
                $headers['Referer'] = $from; // a link of the account followed from its page, as the site checks
            }
            try {
                $response = $this->http->request($method, $url, ['headers' => $headers, 'max_redirects' => 0, 'timeout' => 30] + (null === $body ? [] : ['body' => $body]));
                $status = $response->getStatusCode();
                $answer = $response->getHeaders(false);
                $html = $response->getContent(false);
            } catch (ExceptionInterface) {
                // Without the client's own message: it may carry the address of a session.
                throw new UnavailableException('impots.gouv.fr did not answer.');
            }
            foreach ($answer['set-cookie'] ?? [] as $line) {
                self::keep($line, $url, $cookies);
            }
            if ($status >= 300 && $status < 400 && isset($answer['location'][0])) {
                $url = self::absolute($answer['location'][0], $url);
                [$method, $body] = ['GET', null];
                continue;
            }
            if ($status >= 400) {
                throw new UnavailableException(\sprintf('impots.gouv.fr answered %d.', $status), null, null, $status);
            }

            return [$url, $html];
        }

        throw new UnavailableException(\sprintf(self::UNREADABLE, 'too many redirects'));
    }

    /**
     * The home's links carry the page's token (its CSRF guard), added by the page's script in a browser: added here
     * from where the page holds it, a hidden field or that script.
     */
    private static function withToken(\DOMXPath $home, string $link): string
    {
        parse_str((string) parse_url($link, \PHP_URL_QUERY), $query);
        if (isset($query['token'])) {
            return $link;
        }
        $token = self::text($home, 'string(//input[@name="token"][1]/@value)');
        if ('' === $token) {
            foreach (self::nodes($home, '//script[not(@src)]') as $script) {
                // injectTokens("token", "<value>", [...]): the page's own call, or a plain assignment
                if (1 === preg_match('/injectTokens\(\s*["\']token["\']\s*,\s*["\']([^"\'\s]{8,200})["\']/', $script->textContent, $m)
                    || 1 === preg_match('/\btoken\b["\']?\s*[:=]\s*["\']([\w.~+\/=-]{8,})["\']/i', $script->textContent, $m)) {
                    $token = $m[1];
                    break;
                }
            }
        }
        if ('' === $token) {
            throw new UnavailableException(\sprintf(self::UNREADABLE, 'the token of its links'));
        }

        return $link.(str_contains($link, '?') ? '&' : '?').'token='.rawurlencode($token);
    }

    /**
     * The cookies an address is sent, the most precise path first (two may share a name under two paths).
     *
     * @param array<string, string> $jar
     */
    private static function cookies(array $jar, string $url): string
    {
        $path = (string) parse_url($url, \PHP_URL_PATH) ?: '/';
        $sent = [];
        foreach ($jar as $key => $value) {
            [$under, $name] = explode(' ', $key, 2) + [1 => ''];
            if ('' !== $name && ($path === $under || str_starts_with($path, rtrim($under, '/').'/'))) {
                $sent[$key] = $name.'='.$value;
            }
        }
        uksort($sent, static fn (string $a, string $b): int => \strlen(strtok($b, ' ') ?: '') <=> \strlen(strtok($a, ' ') ?: ''));

        return implode('; ', $sent);
    }

    /** @param array<string, array<string, string>> $cookies */
    private static function keep(string $line, string $url, array &$cookies): void
    {
        if (1 !== preg_match('/^\s*([^=;\s]+)=([^;]*)/', $line, $m)) {
            return;
        }
        $path = (string) parse_url($url, \PHP_URL_PATH);
        $path = 1 === preg_match('#;\s*path=(/[^;\s]*)#i', $line, $p) ? $p[1] : (substr($path, 0, (int) strrpos($path, '/')) ?: '/');
        $over = (1 === preg_match('/;\s*max-age=(-?\d+)/i', $line, $age) && (int) $age[1] <= 0)
            || (1 === preg_match('/;\s*expires=([^;]+)/i', $line, $until) && false !== ($at = strtotime($until[1])) && $at <= time());
        // A cookie of the whole domain goes to both hosts.
        $hosts = 1 === preg_match('/;\s*domain=\.?impots\.gouv\.fr/i', $line) ? [self::ACCOUNT_HOST, self::SIGN_IN_HOST] : [(string) parse_url($url, \PHP_URL_HOST)];
        foreach ($hosts as $host) {
            if ($over) {
                unset($cookies[$host][$path.' '.$m[1]]);
            } else {
                $cookies[$host][$path.' '.$m[1]] = $m[2];
            }
        }
    }

    private static function absolute(string $href, string $base): string
    {
        if (1 === preg_match('#^https?://#', $href)) {
            return $href;
        }
        $parts = parse_url($base);
        $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');
        if (str_starts_with($href, '//')) {
            return 'https:'.$href;
        }
        if (str_starts_with($href, '?')) {
            return $origin.($parts['path'] ?? '/').$href;
        }

        return $origin.(str_starts_with($href, '/') ? $href : rtrim(\dirname(($parts['path'] ?? '/').'x'), '/').'/'.$href);
    }

    private static function page(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        if ('' !== trim($html)) {
            @$document->loadHTML('<?xml encoding="utf-8"?>'.$html, \LIBXML_NONET | \LIBXML_NOERROR | \LIBXML_NOWARNING);
        }

        return new \DOMXPath($document);
    }

    private static function text(\DOMXPath $page, string $expression): string
    {
        $value = $page->evaluate($expression);

        return \is_string($value) ? trim($value) : '';
    }

    /** @return list<\DOMNode> */
    private static function nodes(\DOMXPath $page, string $expression, ?\DOMNode $within = null): array
    {
        $nodes = $page->query($expression, $within);

        return false === $nodes ? [] : array_values(array_filter(iterator_to_array($nodes), static fn (mixed $node): bool => $node instanceof \DOMNode));
    }

    private static function clean(\DOMNode $node): string
    {
        return trim((string) preg_replace('/[\s\x{00a0}\x{202f}]+/u', ' ', $node->textContent));
    }

    private static function day(string $text): ?\DateTimeImmutable
    {
        if (1 !== preg_match('#^(\d\d)/(\d\d)/(\d{4})\b#', $text, $m) || !checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return new \DateTimeImmutable($m[3].'-'.$m[2].'-'.$m[1]);
    }

    /** @return array{\DateTimeImmutable, \DateTimeImmutable}|null */
    private static function days(string $text): ?array
    {
        if (1 !== preg_match('#^(\d\d/\d\d/\d{4}) au (\d\d/\d\d/\d{4})#', $text, $m)) {
            return null;
        }
        $from = self::day($m[1]);
        $to = self::day($m[2]);

        return null === $from || null === $to ? null : [$from, $to];
    }

    private static function first(?\DateTimeImmutable $a, ?\DateTimeImmutable $b): ?\DateTimeImmutable
    {
        return null === $a ? $b : (null === $b ? $a : min($a, $b));
    }

    private static function overlaps(Period $a, Period $b): bool
    {
        return (null === $a->from || null === $b->to || $a->from->earliest() <= $b->to->latest())
            && (null === $a->to || null === $b->from || $a->to->latest() >= $b->from->earliest());
    }

    /** @param array{cookies: array<string, array<string, string>>, url: string, fields: array<string, string>} $state */
    private static function pack(#[\SensitiveParameter] array $state): string
    {
        return base64_encode(json_encode($state, \JSON_THROW_ON_ERROR));
    }

    /** @return array{cookies: array<string, array<string, string>>, url: string, fields: array<string, string>} */
    private static function unpack(#[\SensitiveParameter] string $state): array
    {
        $read = json_decode((string) base64_decode($state, true), true);
        if (!\is_array($read) || !\is_array($read['cookies'] ?? null) || !\is_string($read['url'] ?? null) || !\is_array($read['fields'] ?? null)) {
            throw new OmnistateException('That sign-in is not one this package began.');
        }
        /** @return array<string, string> */
        $strings = static function (array $values): array {
            $kept = [];
            foreach ($values as $key => $value) {
                if (\is_string($value)) {
                    $kept[(string) $key] = $value;
                }
            }

            return $kept;
        };
        $cookies = [];
        foreach ($read['cookies'] as $host => $jar) {
            if (\is_array($jar)) {
                $cookies[(string) $host] = $strings($jar);
            }
        }

        return ['cookies' => $cookies, 'url' => $read['url'], 'fields' => $strings($read['fields'])];
    }
}
