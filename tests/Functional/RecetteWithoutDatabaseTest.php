<?php

namespace App\Tests\Functional;

use App\Recette\RecetteController;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * La recette visuelle marche sans aucune base : le designer n'en a pas, et
 * n'a pas le droit d'en créer. Chaque écran, dans chaque état, sur une base
 * vidée de toutes ses tables.
 */
final class RecetteWithoutDatabaseTest extends WebTestCase
{
    public function test_every_recette_screen_renders_with_an_empty_database(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        (new SchemaTool($em))->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $connection = $em->getConnection();
        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            $connection->executeStatement(sprintf('DROP TABLE "%s"', $table));
        }
        self::assertSame([], $connection->createSchemaManager()->listTableNames());

        $count = 0;
        foreach (RecetteController::SCREENS as $screen => $states) {
            foreach ($states as $state) {
                $client->request('GET', "/admin/_recette/$screen/$state");
                self::assertResponseIsSuccessful("/admin/_recette/$screen/$state doit s'afficher sans base");
                ++$count;
            }
        }
        self::assertGreaterThan(70, $count);
    }

    public function test_an_unknown_state_is_a_404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/_recette/pizzas/inconnu');

        self::assertResponseStatusCodeSame(404);
    }
}
