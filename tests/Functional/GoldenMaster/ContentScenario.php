<?php

namespace App\Tests\Functional\GoldenMaster;

use App\Menu\Infrastructure\YamlMenuRepository;
use App\Menu\Infrastructure\YamlSpecialRepository;
use App\Opening\Infrastructure\YamlClosureRepository;
use App\Opening\Infrastructure\YamlScheduleRepository;
use App\Shared\Domain\Clock;
use App\Shared\Infrastructure\SystemClock;
use App\Shared\Infrastructure\YamlEstablishmentRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Installe un scénario de contenu (dossier de fichiers YAML au format de
 * reprise) et une horloge figée dans le conteneur de test.
 *
 * C'est la seule pièce du golden master qui dépend de l'implémentation des
 * sources de contenu : les instantanés, eux, ne bougent pas.
 */
final class ContentScenario
{
    public static function install(ContainerInterface $container, string $dir, \DateTimeImmutable $now): void
    {
        $container->set(SystemClock::class, new class($now) implements Clock {
            public function __construct(private \DateTimeImmutable $now) {}

            public function now(): \DateTimeImmutable
            {
                return $this->now;
            }
        });

        // Avant la bascule, l'annonce vit dans establishment.yaml.
        $establishment = Yaml::parseFile($dir . '/establishment.yaml');
        $establishment['announcement'] = Yaml::parseFile($dir . '/announcement.yaml');
        $merged = sys_get_temp_dir() . '/golden-master-establishment-' . md5($dir) . '.yaml';
        file_put_contents($merged, Yaml::dump($establishment, 4));

        $container->set(YamlEstablishmentRepository::class, new YamlEstablishmentRepository($merged));
        $container->set(YamlMenuRepository::class, new YamlMenuRepository($dir . '/menu.yaml'));
        $container->set(YamlSpecialRepository::class, new YamlSpecialRepository($dir . '/special.yaml'));
        $container->set(YamlScheduleRepository::class, new YamlScheduleRepository($dir . '/hours.yaml'));
        $container->set(YamlClosureRepository::class, new YamlClosureRepository($dir . '/closures.yaml'));
    }
}
