<?php

namespace App\Tests\Functional\GoldenMaster;

use App\Content\Infrastructure\YamlContentImporter;
use App\Shared\Domain\Clock;
use App\Shared\Infrastructure\EstablishmentRepository;
use App\Shared\Infrastructure\SystemClock;
use App\Tests\Support\DatabaseTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Installe un scénario de contenu (dossier de fichiers YAML au format de
 * reprise) et une horloge figée dans le conteneur de test.
 *
 * C'est la seule pièce du golden master qui dépend de l'implémentation des
 * sources de contenu : les instantanés, eux, ne bougent pas. Depuis la bascule,
 * le scénario est importé en base comme le serait la reprise en production ;
 * seule l'identité fixe de l'établissement reste lue en YAML.
 */
final class ContentScenario
{
    public static function install(ContainerInterface $container, string $dir, \DateTimeImmutable $now): void
    {
        $clock = new class($now) implements Clock {
            public function __construct(private \DateTimeImmutable $now) {}

            public function now(): \DateTimeImmutable
            {
                return $this->now;
            }
        };
        $container->set(SystemClock::class, $clock);

        $em = $container->get(EntityManagerInterface::class);
        $container->set(EstablishmentRepository::class, new EstablishmentRepository($dir . '/establishment.yaml', $em, $clock));

        DatabaseTestCase::resetSchema($em);
        $container->get(YamlContentImporter::class)->import($dir);
    }
}
