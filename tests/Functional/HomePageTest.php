<?php
namespace App\Tests\Functional;

use App\Menu\Domain\MonthlySpecial;
use App\Menu\Domain\SpecialRepositoryInterface;
use App\Menu\Infrastructure\Doctrine\DoctrineSpecialRepository;
use App\Shared\Domain\Money;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use App\Tests\Support\PublicSiteTestCase;

final class HomePageTest extends PublicSiteTestCase
{
    public function test_home_renders_key_blocks(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.badge'); // statut d'ouverture
        self::assertSelectorTextContains('body', 'Click & Collect');
    }

    public function test_click_and_collect_cta_points_to_the_order_route(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');
        self::assertSelectorExists('a#commander[href="/commander"]');
    }

    public function test_pizza_du_moment_block_shows_special(): void
    {
        $client = static::createClient();
        $this->useSpecial($client, self::aSpecial());

        $client->request('GET', '/');

        self::assertSelectorTextContains('.featured__label', 'Pizza du moment');
        self::assertSelectorTextContains('.featured__name', 'La Diavola');
        self::assertSelectorTextContains('.featured', 'Nduja de Calabre');
        self::assertSelectorExists('.featured a.featured__cta[href="/commander"]');
    }

    public function test_pizza_du_moment_shows_period_and_pitch(): void
    {
        $client = static::createClient();
        $this->useSpecial($client, self::aSpecial());

        $client->request('GET', '/');

        self::assertSelectorTextContains('.featured__period', 'Édition de printemps');
        self::assertSelectorTextContains('.featured__pitch', 'Le piquant qui réveille');
    }

    public function test_pizza_du_moment_shows_its_photo(): void
    {
        $client = static::createClient();
        $this->useSpecial($client, self::aSpecial('anatra'));

        $crawler = $client->request('GET', '/');

        self::assertSelectorExists('.featured__photo');
        $img = $crawler->filter('.featured__photo img');
        self::assertStringContainsString('images/specials/anatra', $img->attr('src'));
        self::assertStringContainsString('La Diavola', $img->attr('alt'));
        self::assertNotEmpty($img->attr('width'), 'Les dimensions évitent un saut de mise en page au chargement.');
        // Image LCP de l'accueil : prioritaire et préchargée, à la MÊME adresse (un seul téléchargement).
        self::assertSame('high', $img->attr('fetchpriority'));
        $preload = $crawler->filter('head link[rel="preload"][as="image"]');
        self::assertCount(1, $preload);
        self::assertSame($img->attr('src'), $preload->attr('href'));
        self::assertSame('high', $preload->attr('fetchpriority'));
    }

    public function test_pizza_du_moment_without_photo_keeps_the_watermark(): void
    {
        $client = static::createClient();
        $this->useSpecial($client, self::aSpecial());

        $client->request('GET', '/');

        self::assertSelectorNotExists('.featured__photo');
        self::assertSelectorExists('.featured__wm');
        self::assertSelectorNotExists('head link[rel="preload"][as="image"]', 'rien à précharger sans photo');
    }

    public function test_falls_back_to_the_signature_pizza_when_no_special(): void
    {
        $client = static::createClient();
        $this->useSpecial($client, null);

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.featured__label', 'La signature');
        self::assertSelectorNotExists('.featured__period');
        self::assertSelectorTextContains('.featured .featured__cta', 'Voir la fiche');
        self::assertSelectorNotExists('head link[rel="preload"][as="image"]', 'rien à précharger sans pizza du moment');
    }

    /** Remplace la source de la pizza du moment : les tests ne dépendent pas de special.yaml. */
    private function useSpecial(KernelBrowser $client, ?MonthlySpecial $special): void
    {
        // Le kernel est rebooté avant chaque requête : on le désactive pour que
        // le double survive jusqu'à l'appel HTTP.
        $client->disableReboot();
        // HomeController dépend de l'interface, aliasée vers le service concret :
        // c'est ce dernier qu'il faut remplacer.
        static::getContainer()->set(DoctrineSpecialRepository::class, new class($special) implements SpecialRepositoryInterface {
            public function __construct(private ?MonthlySpecial $special) {}

            public function current(): ?MonthlySpecial
            {
                return $this->special;
            }
        });
    }

    private static function aSpecial(?string $photo = null): MonthlySpecial
    {
        return new MonthlySpecial(
            'La Diavola',
            'Édition de printemps',
            'Le piquant qui réveille.',
            ['Nduja de Calabre', 'Mozzarella fior di latte'],
            Money::fromCents(1690),
            [],
            $photo,
        );
    }
}
