<?php
namespace App\Tests\Legal\Infrastructure;

use App\Legal\Infrastructure\LegalRepository;
use App\Shared\Infrastructure\Doctrine\SiteSettingsEntity;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;

final class LegalRepositoryTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
    }

    private function repo(): LegalRepository
    {
        return new LegalRepository(__DIR__ . '/fixtures/legal.yaml', $this->em);
    }

    public function test_reads_editor_fields(): void
    {
        $notice = $this->repo()->get();
        self::assertSame('GIULIA PIZZAS', $notice->legalName());
        self::assertSame('SARL', $notice->legalForm());
        self::assertSame('918 159 211 00013', $notice->siret());
        self::assertSame('FR73918159211', $notice->vat());
    }

    public function test_reads_host(): void
    {
        $host = $this->repo()->get()->host();
        self::assertSame('OVH SAS', $host->name());
        self::assertSame('1007', $host->phone());
        self::assertStringContainsString('Gravelines', $host->note());
    }

    public function test_the_publication_director_comes_from_the_settings(): void
    {
        self::assertSame('Clément GAUCI', $this->repo()->get()->publicationDirector());

        $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)->publicationDirector = 'Marie Dupont';
        $this->em->flush();

        self::assertSame('Marie Dupont', $this->repo()->get()->publicationDirector());
    }

    public function test_the_publication_director_is_never_blank(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)->publicationDirector = '  ';
        $this->em->flush();

        $this->repo()->get();
    }
}
