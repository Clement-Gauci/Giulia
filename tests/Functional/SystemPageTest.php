<?php

namespace App\Tests\Functional;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;
use App\Access\Infrastructure\Security\AdminUser;
use App\Maintenance\Infrastructure\SqliteBackup;
use App\Tests\Support\PublicSiteTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class SystemPageTest extends PublicSiteTestCase
{
    protected function tearDown(): void
    {
        (new Filesystem())->remove(static::getContainer()->getParameter('giulia.backup_dir'));
        parent::tearDown();
    }

    private function logIn(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client): void
    {
        static::getContainer()->get(AllowedEmailRepositoryInterface::class)->add(EmailAddress::fromString('hello@giulia-pizza-gorges.fr'));
        $client->loginUser(new AdminUser('hello@giulia-pizza-gorges.fr'), 'admin');
    }

    public function test_the_page_is_reserved_to_allowed_addresses(): void
    {
        $client = static::createClient();

        $client->request('GET', '/admin/systeme');
        self::assertResponseRedirects('/admin/connexion');

        $client->request('GET', '/admin/systeme/sauvegarde');
        self::assertResponseRedirects('/admin/connexion');
    }

    public function test_it_shows_the_site_health_in_plain_words(): void
    {
        $client = static::createClient();
        $this->logIn($client);

        $client->request('GET', '/admin/systeme');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Santé du site');
        self::assertSelectorExists('.sys-check[data-level="ok"]');
        self::assertSelectorTextContains('main', PHP_VERSION);
        self::assertSelectorTextContains('.sys-backup', 'Aucune sauvegarde pour l’instant');
        self::assertSelectorExists('.ui-sidebar a[href="/admin/systeme"][aria-current="page"]');
    }

    public function test_the_latest_backup_can_be_downloaded(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $client->request('GET', '/admin/systeme/sauvegarde');
        self::assertResponseStatusCodeSame(404);

        $file = static::getContainer()->get(SqliteBackup::class)->backup(new \DateTimeImmutable('2026-11-28 03:00'));
        $client->request('GET', '/admin/systeme');
        self::assertSelectorTextContains('main', basename($file));

        $client->request('GET', '/admin/systeme/sauvegarde');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/gzip');
        self::assertStringContainsString('attachment; filename=' . basename($file), (string) $client->getResponse()->headers->get('Content-Disposition'));
    }
}
