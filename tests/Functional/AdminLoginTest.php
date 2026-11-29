<?php
namespace App\Tests\Functional;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;
use App\Tests\Support\ContentFixtures;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Mime\Email;

final class AdminLoginTest extends WebTestCase
{
    private const string ALLOWED = 'hello@giulia-pizza-gorges.fr';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Jetons CSRF sans état : un navigateur envoie l'en-tête Origin avec
        // chaque POST, c'est lui que Symfony vérifie.
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');

        $container = static::getContainer();
        // Le pied de l'e-mail affiche l'adresse de l'établissement.
        ContentFixtures::seed($container);
        $container->get(AllowedEmailRepositoryInterface::class)->add(EmailAddress::fromString(self::ALLOWED));
        // Codes et limiteurs vivent dans le cache : on repart net à chaque test.
        /** @var CacheItemPoolInterface $pool */
        foreach (['cache.app', 'cache.rate_limiter'] as $pool) {
            $container->get($pool)->clear();
        }
    }

    private function requestCode(string $email = self::ALLOWED): void
    {
        $crawler = $this->client->request('GET', '/admin/connexion');
        $this->client->submit($crawler->filter('form[data-step="email"] button[type="submit"]')->form(['email' => $email]));
    }

    /** Le code du dernier mail parti, lu comme le ferait la personne. */
    private function receivedCode(): string
    {
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        preg_match('/^\s+(\d{6})$/m', (string) $email->getTextBody(), $m);

        return $m[1] ?? self::fail('Aucun code dans le mail.');
    }

    private function enterCode(string $code, bool $remember = false): void
    {
        if ($this->client->getResponse()->isRedirect()) {
            $this->client->followRedirect();
        }
        if ('/admin/connexion/code' !== $this->client->getRequest()->getPathInfo()) {
            $this->client->request('GET', '/admin/connexion/code');
        }
        $form = $this->client->getCrawler()->filter('form[data-step="code"] .ui-btn--primary')->form(['code' => $code]);
        if ($remember) {
            $form['_remember_me']->tick();
        }
        $this->client->submit($form);
    }

    public function test_an_anonymous_visitor_is_sent_to_the_login_screen(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('/admin/connexion');
    }

    public function test_the_login_screen_is_not_indexed(): void
    {
        $this->client->request('GET', '/admin/connexion');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('meta[name="robots"][content="noindex, nofollow"]');
        self::assertSelectorExists('input[name="email"][type="email"][autocomplete="email"]');
    }

    public function test_the_dashboard_loads_its_own_assets_only(): void
    {
        $this->client->request('GET', '/admin/connexion');
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('import \'admin\'', $html);
        self::assertStringNotContainsString('import \'app\'', $html, 'Ni CSS public ni mesure d\'audience au back-office.');
        self::assertSelectorNotExists('meta[name="ga-measurement-id"]');
    }

    public function test_an_allowed_address_logs_in_with_the_code_it_receives(): void
    {
        $this->requestCode('  Hello@Giulia-Pizza-Gorges.fr ');
        self::assertResponseRedirects('/admin/connexion/code');
        self::assertEmailCount(1);
        $code = $this->receivedCode();

        $this->client->followRedirect();
        self::assertSelectorTextContains('.ui-card-desc', 'Si hello@giulia-pizza-gorges.fr est autorisée');
        self::assertSelectorExists('input[name="code"][inputmode="numeric"][autocomplete="one-time-code"]');
        self::assertSelectorExists('input[name="_remember_me"]:not([checked])');

        // Collé avec une espace, comme le proposent certains claviers.
        $this->enterCode(substr($code, 0, 3).' '.substr($code, 3));
        self::assertResponseRedirects('/admin');
        self::assertBrowserNotHasCookie('REMEMBERME', '/admin');

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-user]', self::ALLOWED);
        self::assertSelectorTextContains('h1', 'Bonjour hello@giulia-pizza-gorges.fr');
        self::assertSelectorCount(0, '.ui-tile[aria-disabled="true"]');
        self::assertSelectorExists('form[action="/admin/deconnexion"][method="post"] input[name="_csrf_token"]');
    }

    public function test_an_unknown_address_gets_the_same_answer_and_no_mail(): void
    {
        $this->requestCode(self::ALLOWED);
        $known = $this->client->getResponse();
        $knownPage = $this->client->followRedirect()->filter('main')->html();

        $this->client->getCookieJar()->clear();
        $this->requestCode('inconnu@exemple.fr');
        $unknown = $this->client->getResponse();
        self::assertEmailCount(0);
        $unknownPage = $this->client->followRedirect()->filter('main')->html();

        self::assertSame($known->getStatusCode(), $unknown->getStatusCode());
        self::assertSame($known->headers->get('Location'), $unknown->headers->get('Location'));
        self::assertSame(
            $knownPage,
            str_replace('inconnu@exemple.fr', self::ALLOWED, $unknownPage),
            'Seule l\'adresse affichée diffère.',
        );
    }

    public function test_the_mail_leaves_after_the_response(): void
    {
        // Le mail part sur kernel.terminate : au moment où la réponse est
        // prête, rien n'est encore parti. C'est ce qui égalise les temps de
        // réponse entre adresse connue et inconnue.
        $this->client->request('GET', '/admin/connexion');
        $this->client->disableReboot();
        $sentWhenResponding = null;
        /** @var MessageLoggerListener $logger */
        $logger = static::getContainer()->get('mailer.message_logger_listener');
        static::getContainer()->get('event_dispatcher')->addListener(
            KernelEvents::RESPONSE,
            static function (ResponseEvent $event) use ($logger, &$sentWhenResponding): void {
                $sentWhenResponding = \count($logger->getEvents()->getMessages());
            },
            -1024,
        );

        $this->client->submit($this->client->getCrawler()->filter('form[data-step="email"] button')->form(['email' => self::ALLOWED]));

        self::assertSame(0, $sentWhenResponding, 'Aucun mail ne doit partir avant la réponse.');
        self::assertEmailCount(1, message: 'Le mail est bien parti en fin de requête.');
    }

    public function test_an_incomplete_address_is_pointed_out(): void
    {
        $this->requestCode('marco@');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('[data-error="email"]', 'Adresse incomplète, par exemple prenom@exemple.fr.');
        self::assertInputValueSame('email', 'marco@');
        self::assertEmailCount(0);
    }

    public function test_wrong_codes_count_down_then_block_for_fifteen_minutes(): void
    {
        $this->requestCode();
        $code = $this->receivedCode();
        $wrong = '000000' === $code ? '111111' : '000000';

        $this->enterCode($wrong);
        self::assertResponseRedirects('/admin/connexion/code');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-error="code"]', 'Code incorrect. 4 essais restants.');

        foreach (['3 essais restants', '2 essais restants', 'Code incorrect. Dernier essai avant une suspension de 15 minutes.'] as $message) {
            $this->enterCode($wrong);
            $this->client->followRedirect();
            self::assertSelectorTextContains('[data-error="code"]', $message);
        }

        $this->enterCode($wrong);
        $this->client->followRedirect();
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertSelectorTextContains('h1', 'Connexion suspendue');
        self::assertSelectorTextContains('.ui-card-header', 'cette adresse ou cet appareil');
        self::assertSelectorTextContains('[data-step="blocked"]', 'Réessayez à');

        // Pendant le blocage, une nouvelle demande ramène ici sans envoyer de code.
        $this->client->getCookieJar()->clear();
        $this->requestCode();
        self::assertEmailCount(0);
        $this->client->followRedirect();
        self::assertSelectorExists('[data-step="blocked"]');
    }

    public function test_deleting_the_session_cookie_does_not_reset_the_attempts(): void
    {
        $this->requestCode();
        for ($i = 0; $i < 3; ++$i) {
            $this->enterCode('999999');
        }

        // Le visiteur efface ses cookies et recommence : le limiteur, rangé
        // côté serveur sous la clé adresse + IP, se souvient des 3 échecs.
        $this->client->getCookieJar()->clear();
        $this->requestCode();
        $code = $this->receivedCode();
        $this->client->followRedirect();

        $this->enterCode('999999' === $code ? '888888' : '999999');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-error="code"]', 'Dernier essai avant une suspension de 15 minutes.');

        $this->enterCode('999999' === $code ? '888888' : '999999');
        $this->client->followRedirect();
        self::assertSelectorExists('[data-step="blocked"]');

        // Et même le bon code ne passe plus.
        $this->client->getCookieJar()->clear();
        $this->requestCode();
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/connexion');
    }

    public function test_a_new_code_invalidates_the_previous_one(): void
    {
        $this->requestCode();
        $first = $this->receivedCode();
        $this->client->followRedirect();

        $this->client->submitForm('Renvoyer le code');
        self::assertResponseRedirects('/admin/connexion/code');
        $second = $this->receivedCode();
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-notice="resent"]', 'Le précédent ne fonctionne plus.');

        if ($first !== $second) {
            $this->enterCode($first);
            $this->client->followRedirect();
            self::assertSelectorTextContains('[data-error="code"]', 'Code incorrect.');
        }

        $this->enterCode($second);
        self::assertResponseRedirects('/admin');
    }

    public function test_an_expired_code_asks_for_a_new_one(): void
    {
        $this->requestCode();
        $code = $this->receivedCode();
        // Dix minutes plus tard, le cache a oublié le code.
        static::getContainer()->get('cache.app')->clear();

        $this->enterCode($code);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-notice="expired"]', 'Ce code n’est plus valable.');
        self::assertSelectorTextContains('h1', 'Code expiré');

        $this->client->submit($this->client->getCrawler()->filter('form[data-step="expired"] button')->form());
        $this->enterCode($this->receivedCode());
        self::assertResponseRedirects('/admin');
    }

    public function test_an_ip_may_ask_five_codes_per_quarter_hour(): void
    {
        foreach (['a', 'b', 'c', 'd', 'e'] as $who) {
            $this->client->getCookieJar()->clear();
            $this->requestCode($who.'@exemple.fr');
            self::assertResponseRedirects('/admin/connexion/code');
        }

        $this->client->getCookieJar()->clear();
        $this->requestCode();
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertSelectorTextContains('[data-notice="too_many_requests"]', 'Trop de demandes depuis cet appareil.');
        self::assertSelectorTextContains('button[disabled]', 'Réessayer à');
        self::assertEmailCount(0);
    }

    public function test_an_address_cannot_be_flooded_from_several_ips(): void
    {
        $mails = 0;
        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3', '10.0.0.4'] as $ip) {
            $this->client->getCookieJar()->clear();
            $this->client->setServerParameter('REMOTE_ADDR', $ip);
            $this->requestCode();
            self::assertResponseRedirects('/admin/connexion/code', message: 'Réponse neutre, même au-delà du quota.');
            $mails += \count(array_filter(self::getMailerEvents(), static fn ($event) => !$event->isQueued()));
        }

        self::assertSame(3, $mails);
    }

    public function test_remember_me_keeps_the_session_for_ninety_days(): void
    {
        $this->requestCode();
        $this->enterCode($this->receivedCode(), remember: true);
        self::assertResponseRedirects('/admin');

        $cookie = $this->client->getCookieJar()->get('REMEMBERME', '/admin');
        self::assertNotNull($cookie);
        self::assertEqualsWithDelta(time() + 90 * 86400, (int) $cookie->getExpiresTime(), 5);

        // Navigateur rouvert : plus de session, seul le cookie reste.
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set($cookie);
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-user]', self::ALLOWED);
    }

    public function test_logging_out_requires_a_post_and_revokes_remember_me(): void
    {
        $this->requestCode();
        $this->enterCode($this->receivedCode(), remember: true);
        $setCookie = implode("\n", $this->client->getResponse()->headers->all('set-cookie'));
        self::assertMatchesRegularExpression('/^REMEMBERME=[^\n]*; secure; httponly; samesite=lax$/mi', $setCookie);
        $this->client->followRedirect();

        $this->client->request('GET', '/admin/deconnexion');
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);

        $this->client->request('GET', '/admin');
        $copy = $this->client->getCookieJar()->get('REMEMBERME', '/admin');
        $this->client->submit($this->client->getCrawler()->filter('form[action="/admin/deconnexion"] button[aria-label="Se déconnecter"]')->form());
        self::assertResponseRedirects('/admin/connexion');
        self::assertBrowserNotHasCookie('REMEMBERME', '/admin');

        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-notice="logged_out"]', 'Vous êtes déconnecté.');

        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/connexion');

        // Une copie du cookie gardée (ou volée) avant la déconnexion ne sert plus.
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set($copy);
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/connexion');
        $this->client->getCookieJar()->clear();
    }

    public function test_logging_out_without_a_valid_token_does_nothing(): void
    {
        $this->requestCode();
        $this->enterCode($this->receivedCode());

        $this->client->request('POST', '/admin/deconnexion', ['_csrf_token' => 'faux']);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function test_removing_an_address_cuts_its_access_at_once(): void
    {
        $this->requestCode();
        $this->enterCode($this->receivedCode(), remember: true);
        $remember = $this->client->getCookieJar()->get('REMEMBERME', '/admin');

        static::getContainer()->get(AllowedEmailRepositoryInterface::class)->remove(EmailAddress::fromString(self::ALLOWED));
        $tokens = static::getContainer()->get('doctrine.dbal.default_connection')->fetchOne('SELECT COUNT(*) FROM rememberme_token WHERE username = ?', [self::ALLOWED]);
        self::assertSame(0, (int) $tokens);

        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/connexion');

        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set($remember);
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/connexion');
    }

    public function test_changing_the_address_goes_back_to_step_one_prefilled(): void
    {
        $this->requestCode('marco@exemple.fr');
        $this->client->followRedirect();

        $this->client->clickLink('Changer d’adresse');
        $this->client->followRedirect();
        self::assertSelectorExists('[data-step="email"]');
        self::assertInputValueSame('email', 'marco@exemple.fr');
    }

    public function test_a_logged_in_visitor_skips_the_login_screen(): void
    {
        $this->requestCode();
        $this->enterCode($this->receivedCode());

        $this->client->request('GET', '/admin/connexion');
        self::assertResponseRedirects('/admin');
    }

    public function test_a_forged_code_submission_does_not_burn_attempts(): void
    {
        $this->requestCode();
        $code = $this->receivedCode();

        // Formulaire piégé sur un autre site, soumis par le navigateur de la
        // victime : il annonce une requête inter-sites.
        for ($i = 0; $i < 5; ++$i) {
            $this->client->request('POST', '/admin/connexion/code', ['code' => '000000', '_csrf_token' => 'csrf-token'], server: [
                'HTTP_ORIGIN' => 'https://pirate.example',
                'HTTP_REFERER' => 'https://pirate.example/piege',
                'HTTP_SEC_FETCH_SITE' => 'cross-site',
            ]);
            self::assertResponseRedirects('/admin/connexion');
        }

        $this->enterCode($code);
        self::assertResponseRedirects('/admin');
    }
}
