<?php

namespace App\Tests\Functional\GoldenMaster;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Golden master du site public : chaque page, pour chaque scénario de contenu
 * et une horloge figée, doit produire exactement le HTML enregistré.
 *
 * Les instantanés ont été pris AVANT la bascule des sources de contenu (YAML
 * vers SQLite) : ce test garantit que la bascule ne change aucun rendu.
 *
 * Pages d'erreur réelles, envoi du formulaire et en-têtes HTTP :
 * voir PublicSiteExtrasGoldenMasterTest.
 *
 * Régénérer (seulement pour un changement de rendu VOULU et validé) :
 *   GOLDEN_MASTER_UPDATE=1 php bin/phpunit tests/Functional/GoldenMaster
 */
final class PublicSiteGoldenMasterTest extends WebTestCase
{
    /** Scénario => instant figé (Europe/Paris). */
    private const SCENARIOS = [
        // Données réelles du site, un mercredi midi : ouvert, pizza du moment.
        'actuel' => '2026-11-25 12:00',
        // Congés en cours, annonce active, pas de pizza du moment (signature).
        'conges' => '2026-12-24 19:00',
        // Lundi matin, fermé ; allergènes renseignés, pizza du moment avec tags.
        'ferme' => '2026-11-23 09:00',
        // Données réelles, tous les liens désactivés depuis le dashboard.
        'liens-desactives' => '2026-11-25 12:00',
        // Données réelles, un seul réseau, un seul contact (téléphone), sans commande en ligne.
        'un-seul-lien' => '2026-11-25 12:00',
    ];

    /**
     * Scénarios ciblés : seules les pages où leur cas se voit.
     * Scénario => [instant figé (Europe/Paris), pages].
     */
    private const PARTIAL_SCENARIOS = [
        // Annonce active hors de toute fermeture (le site est ouvert).
        'annonce' => ['2026-11-25 12:00', ['/', '/api/status']],
        // Mercredi 15h30, entre les deux services : « Ouvre aujourd’hui à 17h ».
        'ouvre-plus-tard' => ['2026-11-25 15:30', ['/', '/contact', '/api/status']],
        // Aucun supplément en base : la fiche pizza seule les affiche.
        'sans-supplement' => ['2026-11-25 12:00', ['/nos-pizzas/margherita']],
        // Phrase sous les horaires désactivée : le bloc disparaît sans laisser de trou.
        'note-desactivee' => ['2026-11-25 12:00', ['/', '/contact']],
        // Encadré « Horaires exceptionnels » : jour spécial le 24/12 et fermeture les 25–26/12,
        // vus le dimanche 20/12 (14 jours) ; la fermeture de février reste hors de l'encadré.
        'horaires-exceptionnels' => ['2026-12-20 12:00', ['/', '/contact', '/api/status']],
        // Jour spécial aujourd'hui (jeudi 24/12, 10h–14h30) : la ligne « (aujourd’hui) » du tableau
        // donne ces horaires, marqués « exceptionnel » ; fermeture des 25–26/12 dans l'encadré.
        'jour-special-aujourdhui' => ['2026-12-24 12:00', ['/', '/contact', '/api/status']],
    ];

    /** @return iterable<string, array{string, string}> */
    public static function pages(): iterable
    {
        foreach (array_keys(self::SCENARIOS) as $scenario) {
            $paths = ['/', '/nos-pizzas', '/contact', '/mentions-legales', '/sitemap.xml', '/api/status'];
            $menu = Yaml::parseFile(self::scenarioDir($scenario) . '/menu.yaml');
            foreach ($menu['categories'] as $category) {
                foreach ($category['pizzas'] as $pizza) {
                    $paths[] = '/nos-pizzas/' . self::slug($pizza['name']);
                }
            }
            $paths[] = '/nos-pizzas/pizza-inconnue';

            foreach ($paths as $path) {
                yield $scenario . ' ' . $path => [$scenario, $path];
            }
        }
        foreach (self::PARTIAL_SCENARIOS as $scenario => [, $paths]) {
            foreach ($paths as $path) {
                yield $scenario . ' ' . $path => [$scenario, $path];
            }
        }
    }

    private static function instant(string $scenario): \DateTimeImmutable
    {
        return new \DateTimeImmutable(
            self::SCENARIOS[$scenario] ?? self::PARTIAL_SCENARIOS[$scenario][0],
            new \DateTimeZone('Europe/Paris'),
        );
    }

    #[DataProvider('pages')]
    public function test_page_matches_its_snapshot(string $scenario, string $path): void
    {
        $client = static::createClient();
        $client->disableReboot();
        ContentScenario::install(
            static::getContainer(),
            self::scenarioDir($scenario),
            self::instant($scenario),
        );

        $client->request('GET', $path);
        $response = $client->getResponse();
        $actual = sprintf(
            "HTTP %d\nContent-Type: %s\n\n%s",
            $response->getStatusCode(),
            $response->headers->get('Content-Type'),
            // En test, une erreur s'affiche en trace de débogage : seul le code compte.
            $response->getStatusCode() >= 400 ? '' : Snapshot::normalize((string) $response->getContent()),
        );

        $file = sprintf('%s/snapshots/%s/%s.txt', __DIR__, $scenario, self::fileName($path));
        Snapshot::assertMatches($file, $actual, sprintf('Le rendu de %s (%s) a changé.', $path, $scenario));
    }

    private static function scenarioDir(string $scenario): string
    {
        return __DIR__ . '/scenarios/' . $scenario;
    }

    private static function slug(string $name): string
    {
        return strtolower((string) (new \Symfony\Component\String\Slugger\AsciiSlugger('fr'))->slug($name));
    }

    private static function fileName(string $path): string
    {
        $name = trim(str_replace('/', '_', $path), '_');

        return $name === '' ? 'accueil' : $name;
    }
}
