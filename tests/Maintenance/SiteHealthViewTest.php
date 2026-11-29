<?php

namespace App\Tests\Maintenance;

use App\Maintenance\Infrastructure\SqliteBackup;
use App\Maintenance\UI\SiteHealthView;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class SiteHealthViewTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
        (new Filesystem())->remove(self::getContainer()->getParameter('giulia.backup_dir'));
    }

    public function test_eleven_checks_in_three_groups_and_the_disk(): void
    {
        $health = self::getContainer()->get(SiteHealthView::class)->build();

        self::assertSame(['Serveur', 'Configuration', 'Données'], array_column($health['groups'], 'label'));
        self::assertCount(11, array_merge(...array_column($health['groups'], 'checks')));
        self::assertContains('Accélération PHP (OPcache)', array_column($health['groups'][0]['checks'], 'label'));
        self::assertSame(104857600, $health['disk']['quota'], 'Quota nominal de 100 Mo affiché même en développement.');
        self::assertSame(['code', 'photos', 'pdf', 'sauvegardes', 'journaux'], array_keys(array_intersect_key($health['disk']['parts'], array_flip(['code', 'photos', 'pdf', 'sauvegardes', 'journaux']))));
    }

    public function test_without_backup_there_is_a_point_to_check_in_plain_words(): void
    {
        $health = self::getContainer()->get(SiteHealthView::class)->build();
        $backup = $health['groups'][2]['checks'][0];

        self::assertSame('warn', $backup['status']);
        self::assertSame('aucune', $backup['value']);
        self::assertNotSame('ok', $health['status']);
        self::assertStringContainsString('à vérifier', $health['title']);
    }

    public function test_a_fresh_backup_is_green(): void
    {
        self::getContainer()->get(SqliteBackup::class)->backup(new \DateTimeImmutable());
        $backup = self::getContainer()->get(SiteHealthView::class)->build()['groups'][2]['checks'][0];

        self::assertSame('ok', $backup['status']);
        self::assertStringStartsWith('aujourd’hui, ', $backup['value']);
    }
}
