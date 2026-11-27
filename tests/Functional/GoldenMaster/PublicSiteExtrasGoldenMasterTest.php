<?php

namespace App\Tests\Functional\GoldenMaster;

use App\Contact\AntiSpam\FormSignature;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compléments du golden master, hors du simple GET d'une page :
 *  - pages d'erreur réelles, rendues sans mode débogage comme en production
 *    (le gabarit lit le téléphone en base : actif et désactivé) ;
 *  - envoi du formulaire de contact (succès avec message, et refus 422) ;
 *  - en-têtes HTTP de mise en cache et de préchargement des pages principales.
 *
 * Régénérer (rendu VOULU et validé seulement) :
 *   GOLDEN_MASTER_UPDATE=1 php bin/phpunit tests/Functional/GoldenMaster
 */
final class PublicSiteExtrasGoldenMasterTest extends WebTestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['APP_RUNTIME_MODE'], $_ENV['APP_RUNTIME_MODE']);
        parent::tearDown();
    }

    private const INSTANT = '2026-11-25 12:00';

    private const HEADERS = ['Cache-Control', 'Link', 'Vary'];

    private function client(string $scenario, bool $debug = true): KernelBrowser
    {
        // Sans débogage et en mode « web », comme en production : sinon Symfony
        // rend les erreurs pour la console (dump de l'exception) en CLI.
        $_SERVER['APP_RUNTIME_MODE'] = $_ENV['APP_RUNTIME_MODE'] = $debug ? 'web=0' : 'web=1';
        $client = static::createClient(['debug' => $debug]);
        $client->disableReboot();
        ContentScenario::install(
            static::getContainer(),
            __DIR__ . '/scenarios/' . $scenario,
            new \DateTimeImmutable(self::INSTANT, new \DateTimeZone('Europe/Paris')),
        );

        return $client;
    }

    private static function render(Response $response, bool $withHeaders = false): string
    {
        $head = sprintf("HTTP %d\nContent-Type: %s\n", $response->getStatusCode(), $response->headers->get('Content-Type'));
        if ($withHeaders) {
            foreach (self::HEADERS as $name) {
                $head .= sprintf("%s: %s\n", $name, $response->headers->get($name) ?? '(absent)');
            }
        }

        return $head . "\n" . Snapshot::normalize((string) $response->getContent());
    }

    /** @return iterable<string, array{string, string}> */
    public static function errorPages(): iterable
    {
        foreach (['actuel', 'liens-desactives'] as $scenario) {
            foreach (['/page-inexistante', '/nos-pizzas/pizza-inconnue'] as $path) {
                yield $scenario . ' ' . $path => [$scenario, $path];
            }
        }
    }

    #[DataProvider('errorPages')]
    public function test_error_page_matches_its_snapshot(string $scenario, string $path): void
    {
        $client = $this->client($scenario, debug: false);
        $client->request('GET', $path);

        Snapshot::assertMatches(
            sprintf('%s/snapshots/erreurs/%s_%s.txt', __DIR__, $scenario, trim(str_replace('/', '_', $path), '_')),
            self::render($client->getResponse()),
            sprintf('La page d’erreur de %s (%s) a changé.', $path, $scenario),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function mainPages(): iterable
    {
        foreach (['/', '/nos-pizzas', '/nos-pizzas/margherita', '/contact', '/mentions-legales', '/sitemap.xml', '/api/status'] as $path) {
            yield $path => [$path];
        }
    }

    #[DataProvider('mainPages')]
    public function test_http_headers_match_their_snapshot(string $path): void
    {
        $client = $this->client('actuel');
        $client->request('GET', $path);
        $response = $client->getResponse();

        $actual = sprintf("HTTP %d\nContent-Type: %s\n", $response->getStatusCode(), $response->headers->get('Content-Type'));
        foreach (self::HEADERS as $name) {
            $actual .= sprintf("%s: %s\n", $name, Snapshot::normalize($response->headers->get($name) ?? '(absent)'));
        }
        $name = trim(str_replace('/', '_', $path), '_');

        Snapshot::assertMatches(
            sprintf('%s/snapshots/en-tetes/%s.txt', __DIR__, $name === '' ? 'accueil' : $name),
            $actual,
            sprintf('Les en-têtes de %s ont changé.', $path),
        );
    }

    /** @param array<string, string> $values */
    private function submitContact(array $values): KernelBrowser
    {
        $client = $this->client('actuel');
        // Le quota par IP survit d'un test à l'autre via le cache : on repart net.
        /** @var CacheItemPoolInterface $pool */
        $pool = static::getContainer()->get('cache.rate_limiter');
        $pool->clear();
        /** @var FormSignature $signature */
        $signature = static::getContainer()->get(FormSignature::class);

        $form = $client->request('GET', '/contact')->selectButton('Envoyer')->form($values);
        // Jeton antidaté de 30 s : sans quoi l'anti-spam jugerait l'envoi trop rapide.
        $issuedAt = (int) explode('.', (string) $form['contact[ts]']->getValue())[0];
        $form['contact[ts]'] = $signature->issue($issuedAt - 30);
        $client->submit($form);

        return $client;
    }

    public function test_a_sent_message_shows_its_confirmation(): void
    {
        $client = $this->submitContact([
            'contact[name]' => 'Marie Dupont',
            'contact[email]' => 'marie@example.fr',
            'contact[phone]' => '0612345678',
            'contact[subject]' => 'cc',
            'contact[message]' => 'Bonjour, une question sur le click & collect.',
        ]);
        self::assertResponseRedirects('/contact');
        $client->followRedirect();

        Snapshot::assertMatches(
            __DIR__ . '/snapshots/contact/envoi-reussi.txt',
            self::render($client->getResponse()),
            'La page affichée après un envoi réussi a changé.',
        );
    }

    public function test_an_invalid_message_is_refused_with_its_errors(): void
    {
        $client = $this->submitContact([
            'contact[name]' => '',
            'contact[email]' => 'pas-une-adresse',
            'contact[subject]' => 'cc',
            'contact[message]' => '',
        ]);

        Snapshot::assertMatches(
            __DIR__ . '/snapshots/contact/envoi-refuse.txt',
            self::render($client->getResponse()),
            'La page affichée après un envoi refusé a changé.',
        );
    }
}
