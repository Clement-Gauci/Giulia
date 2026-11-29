<?php
namespace App\Tests\Functional;

use App\Menu\Domain\PizzaDetails;
use App\Menu\Domain\PizzaStoreInterface;
use App\Tests\Support\PublicSiteTestCase;

/** Une pizza masquée ou supprimée : sa fiche mène à la carte (301) et quitte le sitemap. */
final class RetiredPizzaTest extends PublicSiteTestCase
{
    private function store(): PizzaStoreInterface
    {
        return static::getContainer()->get(PizzaStoreInterface::class);
    }

    private function idOf(string $slug): int
    {
        foreach ($this->store()->pizzas() as $p) {
            if ($p->slug === $slug) {
                return $p->id;
            }
        }
        self::fail("Pizza $slug absente.");
    }

    public function test_a_hidden_pizza_redirects_to_the_menu_and_leaves_the_sitemap(): void
    {
        $client = static::createClient();
        $this->store()->setActive($this->idOf('regina'), false, new \DateTimeImmutable(), 'test');

        $client->request('GET', '/nos-pizzas/regina');
        self::assertResponseRedirects('/nos-pizzas', 301);

        $client->request('GET', '/sitemap.xml');
        self::assertStringNotContainsString('/nos-pizzas/regina<', (string) $client->getResponse()->getContent());
    }

    public function test_a_deleted_pizza_redirects_to_the_menu(): void
    {
        $client = static::createClient();
        $this->store()->delete($this->idOf('regina'));

        $client->request('GET', '/nos-pizzas/regina');
        self::assertResponseRedirects('/nos-pizzas', 301);
        $client->request('GET', '/nos-pizzas/jamais-existee');
        self::assertResponseStatusCodeSame(404);
    }

    public function test_the_sitemap_dates_a_pizza_modified_from_the_dashboard(): void
    {
        $client = static::createClient();
        $id = $this->idOf('regina');
        $d = $this->store()->find($id)->details;
        $this->store()->update($id, new PizzaDetails($d->sectionId, $d->name, 1550, $d->ingredients), new \DateTimeImmutable('2026-11-29 10:00', new \DateTimeZone('Europe/Paris')), 'test');

        $client->request('GET', '/sitemap.xml');
        $xml = (string) $client->getResponse()->getContent();

        self::assertMatchesRegularExpression('#/nos-pizzas/regina</loc>\s*<lastmod>2026-11-29</lastmod>#', $xml);
        self::assertDoesNotMatchRegularExpression('#/nos-pizzas/giulia</loc>\s*<lastmod>#', $xml);
    }
}
