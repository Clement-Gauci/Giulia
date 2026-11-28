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
    }

    #[DataProvider('pages')]
    public function test_page_matches_its_snapshot(string $scenario, string $path): void
    {
        $client = static::createClient();
        $client->disableReboot();
        ContentScenario::install(
            static::getContainer(),
            self::scenarioDir($scenario),
            new \DateTimeImmutable(self::SCENARIOS[$scenario], new \DateTimeZone('Europe/Paris')),
        );

        $client->request('GET', $path);
        $response = $client->getResponse();
        $actual = sprintf(
            "HTTP %d\nContent-Type: %s\n\n%s",
            $response->getStatusCode(),
            $response->headers->get('Content-Type'),
            // En test, une erreur s'affiche en trace de débogage : seul le code compte.
            $response->getStatusCode() >= 400 ? '' : self::normalize((string) $response->getContent()),
        );

        $file = sprintf('%s/snapshots/%s/%s.txt', __DIR__, $scenario, self::fileName($path));
        if (getenv('GOLDEN_MASTER_UPDATE') === '1') {
            @mkdir(dirname($file), 0777, true);
            file_put_contents($file, $actual);
            self::markTestSkipped('Instantané régénéré : ' . $file);
        }

        self::assertFileExists($file, 'Instantané manquant : lancer avec GOLDEN_MASTER_UPDATE=1.');
        self::assertSame(file_get_contents($file), $actual, sprintf('Le rendu de %s (%s) a changé.', $path, $scenario));
    }

    /**
     * Neutralise ce qui varie sans que le contenu change : empreintes des
     * assets, date de modification du PDF, jeton anti-spam horodaté, année
     * courante du pied de page, profiler.
     */
    private static function normalize(string $html): string
    {
        $html = preg_replace('#(/assets/[^"\'\s]+?)-[A-Za-z0-9_-]{7,}(\.[a-z0-9]+)#', '$1-EMPREINTE$2', $html);
        $html = preg_replace('#(menu\.pdf)\?v=\d+#', '$1?v=MTIME', $html);
        $html = preg_replace('#(name="contact\[ts\]"[^>]*value=")[^"]*"#', '$1JETON"', $html);
        $html = preg_replace('#(value=")[^"]*("[^>]*name="contact\[ts\]")#', '$1JETON$2', $html);
        // Le nom du champ leurre de l'anti-spam change chaque jour.
        $html = preg_replace('#contact(_|\[)site_[0-9a-f]{8}#', 'contact$1site_LEURRE', $html);
        $html = str_replace('© ' . date('Y') . ' ', '© ANNEE ', $html);
        $html = preg_replace('#<div id="sfwdt.*$#s', '', $html);

        return $html;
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
