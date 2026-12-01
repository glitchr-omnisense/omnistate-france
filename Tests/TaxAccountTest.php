<?php

namespace Omnistate\France\Tests;

use Omnistate\Exception\NotSupportedException;
use Omnistate\Exception\OmnistateException;
use Omnistate\Exception\UnavailableException;
use Omnistate\France\TaxAccount;
use Omnistate\Model\Filing;
use Omnistate\Model\Period;
use Omnistate\Model\SignIn;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** The tax account signed in to and read, on pages written for the test: the shapes of impots.gouv.fr's, no company's data. */
final class TaxAccountTest extends TestCase
{
    private const FORM = '<html><head><title>Connexion</title></head><body><span trmsg="%s"></span><form id="lform" action="#" method="post"><input type="hidden" name="url" value="u"><input type="hidden" name="token" value="t1"><input name="user"><input type="password" name="password"><img id="captcha" src="data:image/png;base64,AAAA"><input name="captcha"></form></body></html>';
    private const HOME = '<html><head><title>Mes services</title></head><body><script>var other = "SIREN 732829320";</script><a>Choisir un SIREN 732829320</a><h2>Dossier sélectionné</h2><p>&nbsp;ACME - SIREN&nbsp;552032534</p> <a href="https://cfspro.impots.gouv.fr/mire/redirection.do?idth=consulter.adelie.le_compte_fiscal">Compte fiscal</a><script>injectTokens("token", "abcd1234efgh", ["redirection.do"]);</script></body></html>';

    /** @var list<array{string, string, array<mixed>}> */
    private array $calls = [];

    public function testASignInShowsTheImageThenSendsWhatThePersonTyped(): void
    {
        $account = $this->account();
        $challenge = $account->challenge();
        self::assertSame('data:image/png;base64,AAAA', $challenge->image);

        $account->signIn($challenge, new SignIn('me@example.test', 'p&ss', 'abcdef'));

        [$method, $url, $options] = $this->calls[2];
        self::assertSame(['POST', 'https://cfspro-idp.impots.gouv.fr/oauth2/authorize?x=1'], [$method, $url]);
        parse_str(\is_string($options['body'] ?? null) ? $options['body'] : '', $sent);
        self::assertSame(['me@example.test', 'p&ss', 'ABCDEF', 't1'], [$sent['user'] ?? null, $sent['password'] ?? null, $sent['captcha'] ?? null, $sent['token'] ?? null]);
        self::assertContains('Cookie: idp=1', (array) ($options['headers'] ?? []), 'the cookies of the sign-in\'s host, not the account\'s');
        foreach (\array_slice($this->calls, 3) as [, , $later]) {
            self::assertStringNotContainsString('p%26ss', serialize($later['body'] ?? ''), 'the password sent once');
        }
    }

    public function testARefusalSaysWhat(): void
    {
        foreach (['5' => 'the identifier or the password', '76' => 'the characters of the image'] as $code => $said) {
            $account = $this->account(['POST' => \sprintf(self::FORM, $code)]);
            try {
                $account->signIn($account->challenge(), new SignIn('me@example.test', 'secret', 'x'));
                self::fail('refused');
            } catch (OmnistateException $e) {
                self::assertStringContainsString($said, $e->getMessage());
                self::assertStringNotContainsString('secret', $e->getMessage());
            }
        }
    }

    public function testAStepItDoesNotKnowIsSaid(): void
    {
        $account = $this->account(['POST' => '<html><head><title>Code de sécurité</title></head><body>Un code</body></html>']);
        $this->expectException(OmnistateException::class);
        $this->expectExceptionMessage('Code de sécurité');
        $account->signIn($account->challenge(), new SignIn('a', 'b', 'c'));
    }

    public function testTheCredentialsNeverLeaveItsTwoHosts(): void
    {
        $account = $this->account(['start' => 'https://elsewhere.example/login']);
        $this->expectException(UnavailableException::class);
        $account->challenge();
    }

    public function testTheFilingsOfThePeriod(): void
    {
        $account = $this->account();
        $session = $account->signIn($account->challenge(), new SignIn('a', 'b', 'c'));
        $filings = $account->filings($session, '552 032 534', Period::between(new \DateTimeImmutable('2025-09-01'), new \DateTimeImmutable('2027-08-31')));

        self::assertSame([
            ['fr.vat.ca12.instalment.12', '2026-09-01/2027-08-31', '2026-11-20', null, '2026-12-21'],
            ['fr.vat.ca12', '2025-09-01/2026-08-31', '2026-11-18', null, '2026-11-30'],
            ['fr.2065', '2025-09-01/2026-08-31', '2026-11-25', null, null],
            ['fr.cfe', '2025', null, '2025-12-02', '2025-12-15'],
            ['fr.is.instalment.1', '2025-09-01/2026-08-31', '2025-12-10', null, '2025-12-15'],
        ], array_map(static fn (Filing $f): array => [$f->code, (string) $f->period, $f->filedOn?->format('Y-m-d'), $f->paidOn?->format('Y-m-d'), $f->dueOn?->format('Y-m-d')], $filings), 'the first deposit of each, a summary the system makes left out');
    }

    public function testALinkIsFollowedFromItsPageWithThatPathsCookies(): void
    {
        $account = $this->account();
        $session = $account->signIn($account->challenge(), new SignIn('a', 'b', 'c'));
        $account->filings($session, '552032534', Period::year(2026));
        $calls = array_column(array_map(static fn (array $c): array => [(string) parse_url($c[1], \PHP_URL_PATH), implode("\n", array_filter((array) ($c[2]['headers'] ?? []), \is_string(...)))], $this->calls), 1, 0);

        self::assertStringContainsString('Referer: https://cfspro.impots.gouv.fr/mire/accueil.do', $calls['/mire/redirection.do']);
        self::assertStringContainsString('Cookie: app=mire; app=1', $calls['/mire/redirection.do'], 'two of one name, the precise path first');
        self::assertStringNotContainsString('app=mire', $calls['/adelie2mapi/xhtml/impots/tva/declarations_tva.xhtml']);
        self::assertStringNotContainsString('Referer', $calls['/mire/accueil.do']);
        $link = array_values(array_filter($this->calls, static fn (array $c): bool => str_contains($c[1], 'redirection.do')))[0][1];
        self::assertStringEndsWith('le_compte_fiscal&token=abcd1234efgh', $link, 'the page\'s token, as its script adds it');
    }

    public function testTheCorporateTaxStatementsGoToTheirFinancialYear(): void
    {
        $account = $this->account();
        $session = $account->signIn($account->challenge(), new SignIn('a', 'b', 'c'));
        $filings = array_filter($account->filings($session, '552032534', Period::years(2024, 2027)), static fn (Filing $f): bool => str_starts_with($f->code, 'fr.is.'));

        self::assertSame([
            ['fr.is.instalment.1', '2025-09-01/2026-08-31', '2025-12-10'],
            ['fr.is.balance', '2024-09-01/2025-08-31', '2025-12-01'],
            ['fr.is.instalment.4', '2024-09-01/2025-08-31', '2025-09-12'],
        ], array_values(array_map(static fn (Filing $f): array => [$f->code, (string) $f->period, $f->filedOn?->format('Y-m-d')], $filings)), 'the balance of the year closed, the instalments numbered in theirs, a year no return was read for added');
    }

    public function testAnotherCompanysAccountIsRefused(): void
    {
        $account = $this->account();
        $session = $account->signIn($account->challenge(), new SignIn('a', 'b', 'c'));
        $this->expectException(NotSupportedException::class);
        $account->filings($session, '732829320', Period::year(2026));
    }

    public function testAPageThatChangedIsUnreadableNeverFiled(): void
    {
        $account = $this->account(['declarations_tva' => self::table(['Année', 'Autre'], [['2026', 'x']])]);
        $session = $account->signIn($account->challenge(), new SignIn('a', 'b', 'c'));
        $this->expectException(UnavailableException::class);
        $account->filings($session, '552032534', Period::year(2026));
    }

    public function testASessionOverIsSaid(): void
    {
        $account = $this->account(['later' => true]);
        $session = $account->signIn($account->challenge(), new SignIn('a', 'b', 'c'));
        $this->expectException(UnavailableException::class);
        $this->expectExceptionMessage('sign in again');
        $account->filings($session, '552032534', Period::year(2026));
    }

    public function testThePasswordIsNeverSerializedNorDumped(): void
    {
        $signIn = new SignIn('me@example.test', 'secret', 'x');
        self::assertStringNotContainsString('secret', print_r($signIn, true));
        $this->expectException(\LogicException::class);
        serialize($signIn);
    }

    /** @param array<string, string|bool> $with */
    private function account(array $with = []): TaxAccount
    {
        $this->calls = [];
        $signedIn = false;

        return new TaxAccount(new MockHttpClient(function (string $method, string $url, array $options) use ($with, &$signedIn): MockResponse {
            $this->calls[] = [$method, $url, $options];
            $redirect = static fn (string $to, string $cookie): MockResponse => new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => $to, 'set-cookie' => $cookie.'; path=/; secure']]);
            $path = (string) parse_url($url, \PHP_URL_PATH);
            if ('POST' === $method) {
                if (\is_string($with['POST'] ?? null)) {
                    return new MockResponse($with['POST']);
                }
                $signedIn = true;

                return $redirect('https://cfspro.impots.gouv.fr/mire/accueil.do', 'session=2');
            }
            if ('/mire/accueil.do' === $path) {
                if (!$signedIn) {
                    return $redirect(\is_string($with['start'] ?? null) ? $with['start'] : 'https://cfspro-idp.impots.gouv.fr/oauth2/authorize?x=1', 'app=1');
                }
                $signedIn = !($with['later'] ?? false);

                return new MockResponse(self::HOME, ['response_headers' => ['set-cookie' => 'app=mire; Path=/mire; Secure']]);
            }
            if (str_starts_with($url, 'https://cfspro-idp.impots.gouv.fr/')) {
                return new MockResponse(\sprintf(self::FORM, '9'), ['response_headers' => ['set-cookie' => 'idp=1; path=/']]);
            }

            return new MockResponse(match (true) {
                '/mire/redirection.do' === $path => '<html><head><title>Accueil du compte fiscal</title></head><body>SIREN ou IDSP : 552032534'.implode('', array_map(static fn (string $p): string => '<a class="ui-menuitem-link" href="/adelie2mapi/xhtml/'.$p.'?n=1">x</a>', ['impots/tva/declarations_tva.xhtml', 'impots/rp/declarations/is/en-ligne.xhtml', 'impots/is/releves_is.xhtml', 'impots/cfe/paiements_cfe.xhtml'])).'</body></html>',
                str_contains($path, 'declarations_tva') => \is_string($with['declarations_tva'] ?? null) ? $with['declarations_tva'] : self::table(['Année', 'Période', 'Régime', 'Type de dépôt', 'Mode de transmission', 'Date de dépôt', 'Date limite de substitution', 'Date limite de dépôt', 'Montant', 'Visualiser', 'Télécharger', 'Télécharger', 'Date d\'enregistrement', 'Lot'], [
                    ['2027', '01/09/2026 au 31/08/2027', 'Simplifié', 'Déclaration initiale', 'Service en ligne', '20/11/2026 10:00:00', '', '21/12/2026', '0', '', '', '3514SD', '', ''],
                    ['2026', '01/09/2025 au 31/08/2026', 'Simplifié', 'Déclaration rectificative', 'Service en ligne', '22/11/2026 10:00:00', '', '30/11/2026', '0', '', '', '3517SCA12', '', ''],
                    ['2026', '01/09/2025 au 31/08/2026', 'Simplifié', 'Déclaration initiale', 'Service en ligne', '18/11/2026 10:00:00', '', '30/11/2026', '0', '', '', '3517SCA12', '', ''],
                ]),
                str_contains($path, 'en-ligne') => self::table(['Année', 'Période', 'Régime', 'Activité', 'Type de dépôt', 'Mode de transmission', 'Date de dépôt', 'Date limite de dépôt', 'Résultat', 'Télécharger'], [
                    ['2026', '01/09/2025 au 31/08/2026', 'Simplifié', '', 'Déclaration initiale', 'Echange', '25/11/2026 10:00:00', '', '0', ''],
                    ['2024', '01/09/2023 au 31/08/2024', 'Simplifié', '', 'Dépôt récapitulatif', 'Généré par le système', '01/12/2026 03:00:00', '', '0', ''],
                ]),
                str_contains($path, 'releves_is') => self::table(['Année', 'Echéance', 'Type de dépôt', 'Mode de transmission', 'Date de dépôt', 'Date limite de substitution', 'Date limite de dépôt', 'Montant', 'Télécharger un formulaire', 'Date d\'enregistrement', 'Lot'], [
                    ['2026', 'Décembre', 'Déclaration initiale', 'Service en ligne', '10/12/2025 10:00:00', '', '15/12/2025', '0', '2571', '', ''],
                    ['2025', 'Décembre', 'Déclaration initiale', 'Echange de données informatisé', '01/12/2025 10:00:00', '', '15/12/2025', '0', '2572', '', ''],
                    ['2025', 'Septembre', 'Déclaration initiale', 'Service en ligne', '12/09/2025 10:00:00', '', '15/09/2025', '0', '2571', '', ''],
                ]),
                default => self::table(['Année', 'Département', 'Commune', 'NIC', 'Rôle', 'Référence', 'Nature', 'Date mise en recouvrement', 'Date limite de paiement', 'Montant dû', 'Nature', 'Date', 'Montant', 'Solde'], [['2025', '67', 'X', '1', '', '', 'Principal', '31/10/2025', '15/12/2025', '0', 'Télérèglement', '02/12/2025', '0', '0']]),
            });
        }));
    }

    /**
     * @param list<string>       $heads
     * @param list<list<string>> $rows
     */
    private static function table(array $heads, array $rows): string
    {
        $html = '<html><head><title>Page</title></head><body><table><thead><tr><th>'.implode('</th><th>', array_map(htmlspecialchars(...), $heads)).'</th></tr></thead><tbody>';
        foreach ($rows as $i => $row) {
            $html .= '<tr data-ri="'.$i.'"><td>'.implode('</td><td>', array_map(htmlspecialchars(...), $row)).'</td></tr>';
        }

        return $html.'</tbody></table></body></html>';
    }
}
