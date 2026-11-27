<?php

namespace App\Tests\Content;

use App\Menu\Infrastructure\Doctrine\PizzaEntity;
use App\Menu\Infrastructure\Doctrine\SupplementEntity;
use App\Opening\Infrastructure\Doctrine\OpeningSlotEntity;
use App\Shared\Infrastructure\Doctrine\SocialLinkEntity;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportContentCommandTest extends DatabaseTestCase
{
    private function console(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('app:contenus:importer'));
        $tester->execute($input);

        return $tester;
    }

    public function test_it_imports_the_real_site_contents(): void
    {
        $tester = $this->console([]);

        $tester->assertCommandIsSuccessful();
        self::assertSame(15, $this->em->getRepository(PizzaEntity::class)->count([]));
        self::assertSame(5, $this->em->getRepository(SupplementEntity::class)->count([]));
        self::assertSame(11, $this->em->getRepository(OpeningSlotEntity::class)->count([]));
        self::assertSame(2, $this->em->getRepository(SocialLinkEntity::class)->count([]));
    }

    public function test_it_refuses_to_overwrite_existing_contents(): void
    {
        $this->console([]);

        $tester = $this->console([]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('--force', $tester->getDisplay());
    }

    public function test_if_empty_does_nothing_when_contents_exist(): void
    {
        $this->console([]);
        $pizza = $this->em->getRepository(PizzaEntity::class)->findOneBy(['slug' => 'margherita']);
        $pizza->priceCents = 1234;
        $this->em->flush();

        $tester = $this->console(['--si-vide' => true]);

        $tester->assertCommandIsSuccessful();
        $this->em->clear();
        self::assertSame(1234, $this->em->getRepository(PizzaEntity::class)->findOneBy(['slug' => 'margherita'])->priceCents);
    }

    public function test_force_replaces_contents_without_duplicates(): void
    {
        $this->console([]);

        $this->console(['--force' => true])->assertCommandIsSuccessful();

        self::assertSame(15, $this->em->getRepository(PizzaEntity::class)->count([]));
    }
}
