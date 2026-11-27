<?php

namespace App\Tests\Functional;

use App\Shared\Infrastructure\Doctrine\SiteSettingsEntity;
use App\Tests\Support\PublicSiteTestCase;
use Doctrine\ORM\EntityManagerInterface;

/** Le QR code antigaspi est imprimé : son URL et sa redirection ne doivent pas changer. */
final class WhatsappRedirectTest extends PublicSiteTestCase
{
    public function test_the_printed_qr_code_url_redirects_to_the_whatsapp_group(): void
    {
        $client = static::createClient();

        $client->request('GET', '/join-whatsapp-group');

        self::assertResponseStatusCodeSame(302);
        self::assertResponseRedirects('https://chat.whatsapp.com/FzecMAws5b81lwGz9Ce7Fa');
    }

    public function test_query_parameters_of_the_qr_code_do_not_change_the_redirect(): void
    {
        $client = static::createClient();

        $client->request('GET', '/join-whatsapp-group?src=qr-comptoir');

        self::assertResponseRedirects('https://chat.whatsapp.com/FzecMAws5b81lwGz9Ce7Fa');
    }

    public function test_changing_the_group_in_the_settings_changes_the_redirect(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)->whatsappUrl = 'https://chat.whatsapp.com/NouveauGroupe';
        $em->flush();

        $client->request('GET', '/join-whatsapp-group');

        self::assertResponseRedirects('https://chat.whatsapp.com/NouveauGroupe');
    }

    public function test_a_disabled_whatsapp_link_sends_the_qr_code_to_the_home_page(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)->whatsappActive = false;
        $em->flush();

        $client->request('GET', '/join-whatsapp-group');

        self::assertResponseStatusCodeSame(302);
        self::assertResponseRedirects('/');
    }

    public function test_no_scan_log_is_written_any_more(): void
    {
        $client = static::createClient();
        $logFile = static::getContainer()->getParameter('kernel.logs_dir') . '/whatsapp_group_scans.log';
        @unlink($logFile);

        $client->request('GET', '/join-whatsapp-group');

        self::assertFileDoesNotExist($logFile);
    }
}
