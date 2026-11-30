<?php
namespace App\Tests\Functional;

use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoStorageInterface;
use App\Shared\Domain\Photo\ProcessedPhoto;
use App\Tests\Support\PublicSiteTestCase;

final class PizzaPhotoTest extends PublicSiteTestCase
{
    public function test_home_renders_the_photo_of_a_pizza_that_has_one(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $img = $crawler->filter('.pizza-card--photo img')->first();
        self::assertCount(1, $img, 'Aucune carte photographiée sur la page d’accueil.');
        self::assertStringContainsString('images/pizzas/', $img->attr('src'));
        self::assertStringContainsString('Pizza ', $img->attr('alt'));
        self::assertNotEmpty($img->attr('width'), 'Les dimensions évitent un saut de mise en page au chargement.');
    }

    public function test_pizzas_without_photo_keep_their_placeholder(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        // La Regina n'a pas encore de photo : sa carte garde le gabarit vide.
        self::assertGreaterThan(0, $crawler->filter('.pizza-card--empty')->count());
    }

    public function test_pizza_page_shows_the_photo_as_a_banner(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/nos-pizzas/margherita');

        self::assertSelectorExists('.pizza-hero__photo--filled');
        self::assertStringContainsString(
            'margherita',
            $crawler->filter('.pizza-hero__photo--filled img')->attr('src'),
        );
    }

    public function test_pizza_page_without_photo_falls_back_to_the_label(): void
    {
        $client = static::createClient();
        $client->request('GET', '/nos-pizzas/regina');

        self::assertSelectorNotExists('.pizza-hero__photo--filled');
        self::assertSelectorExists('.pizza-hero__ph-label');
    }

    public function test_an_uploaded_photo_fills_the_frame_and_cutouts_keep_their_look(): void
    {
        $client = static::createClient();
        $photos = static::getContainer()->get(PhotoStorageInterface::class);
        // Une vraie photo envoyée depuis le dashboard pour la Diavola (/media) ;
        // la Margherita garde son détouré d'origine (assets/).
        $photos->save(PhotoKind::Pizza, 'diavola', new ProcessedPhoto('main', 'small', 'blur'));
        try {
            foreach (['/', '/nos-pizzas'] as $page) {
                $crawler = $client->request('GET', $page);
                $diavola = $crawler->filter('a[href$="/diavola"] .pizza-photo');
                self::assertStringContainsString('pizza-photo--plein', (string) $diavola->attr('class'), "$page : photo envoyée en plein cadre");
                $img = $diavola->filter('img')->first();
                self::assertStringContainsString('/media/pizzas/diavola', (string) ($img->attr('data-src') ?? $img->attr('src')));
                self::assertStringNotContainsString('pizza-photo--plein', (string) $crawler->filter('a[href$="/margherita"] .pizza-photo')->attr('class'), "$page : le détouré garde son rendu");
            }
            $client->request('GET', '/nos-pizzas/diavola');
            self::assertSelectorExists('.pizza-hero__photo--filled.pizza-hero__photo--plein .pizza-photo--plein');
            $client->request('GET', '/nos-pizzas/margherita');
            self::assertSelectorNotExists('.pizza-photo--plein, .pizza-hero__photo--plein');
        } finally {
            $photos->delete(PhotoKind::Pizza, 'diavola');
        }
    }
}
