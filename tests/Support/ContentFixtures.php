<?php

namespace App\Tests\Support;

use App\Content\Infrastructure\YamlContentImporter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** Base de test reconstruite et remplie avec des contenus au format de reprise. */
final class ContentFixtures
{
    /** Par défaut, les contenus réels du site (migrations/reprise). */
    public static function seed(ContainerInterface $container, ?string $dir = null): void
    {
        DatabaseTestCase::resetSchema($container->get(EntityManagerInterface::class));
        $container->get(YamlContentImporter::class)->import(
            $dir ?? $container->getParameter('kernel.project_dir') . '/migrations/reprise',
        );
    }
}
