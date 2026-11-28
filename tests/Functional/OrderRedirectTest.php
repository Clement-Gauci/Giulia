<?php

namespace App\Tests\Functional;

use App\Shared\Infrastructure\Doctrine\SiteSettingsEntity;
use App\Tests\Support\PublicSiteTestCase;
use Doctrine\ORM\EntityManagerInterface;

/** /commander : point d'entrée stable de tous les boutons « Commander » (et des supports imprimés). */
final class OrderRedirectTest extends PublicSiteTestCase
{
    public function test_it_redirects_to_the_ordering_platform(): void
    {
        $client = static::createClient();
        $client->request('GET', '/commander');

        self::assertResponseStatusCodeSame(302);
        self::assertResponseRedirects('https://giuliapizzas.foxorders.com/carte-giulia-pizzas-gorges-44190.html');
    }

    public function test_changing_the_platform_in_the_settings_changes_the_redirect(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)->orderUrl = 'https://commande.example.test/giulia';
        $em->flush();

        $client->request('GET', '/commander');

        self::assertResponseRedirects('https://commande.example.test/giulia');
    }

    public function test_disabled_ordering_sends_to_the_contact_page(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)->orderActive = false;
        $em->flush();

        $client->request('GET', '/commander');

        self::assertResponseStatusCodeSame(302);
        self::assertResponseRedirects('/contact');
    }

    public function test_every_order_button_points_to_the_stable_route(): void
    {
        $client = static::createClient();
        foreach (['/', '/nos-pizzas', '/nos-pizzas/margherita'] as $path) {
            $crawler = $client->request('GET', $path);
            self::assertCount(0, $crawler->filter('a[href*="foxorders"]'), $path);
            self::assertGreaterThan(0, $crawler->filter('a[href="/commander"]')->count(), $path);
        }
    }
}
