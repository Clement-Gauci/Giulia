<?php

namespace App\Tests\Functional\Admin;

use App\Menu\Application\ReplaceMenuPdf;
use App\Menu\Domain\MenuPdfStoreInterface;
use App\Tests\Support\AdminTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MenuPdfPageTest extends AdminTestCase
{
    private const ORIGINAL = '%PDF-1.4 carte d’origine';
    private string $pdf;
    private string $backup = self::ORIGINAL;

    /** En test, la carte est une copie dans le cache (services.yaml, when@test). */
    protected function loggedIn(): KernelBrowser
    {
        $client = parent::loggedIn();
        $this->pdf = static::getContainer()->getParameter('kernel.cache_dir').'/menu.pdf';
        file_put_contents($this->pdf, self::ORIGINAL);

        return $client;
    }

    private function upload(KernelBrowser $client, string $bytes, string $name): void
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, $bytes);
        $client->request('GET', '/admin/carte-pdf');
        $form = $client->getCrawler()->filter('form[data-pdf-form]')->form();
        $form['pdf']->upload($path);
        $client->request('POST', $form->getUri(), ['_token' => $form['_token']->getValue()], ['pdf' => new UploadedFile($path, $name, 'application/pdf', null, true)]);
    }

    public function test_the_screen_is_reserved_and_shows_the_online_menu(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/carte-pdf');
        self::assertResponseRedirects('/admin/connexion');
        self::ensureKernelShutdown();

        $client = $this->loggedIn();
        $client->request('GET', '/admin/carte-pdf');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Carte PDF');
        self::assertSelectorExists('.ui-sidebar a[href="/admin/carte-pdf"][aria-current="page"]');
        self::assertSelectorTextContains('[data-pdf-online] b', 'menu.pdf');
        self::assertSelectorExists('[data-pdf-online] a[href^="/menu.pdf"][target="_blank"]');
        self::assertSame(self::ORIGINAL, file_get_contents($this->pdf), 'la copie de test, pas public/menu.pdf');
    }

    public function test_a_pdf_replaces_the_menu_at_the_same_address_with_a_toast(): void
    {
        $client = $this->loggedIn();
        $this->upload($client, "%PDF-1.7 carte d'hiver", 'carte-hiver-2026.pdf');

        self::assertResponseRedirects('/admin/carte-pdf');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Nouvelle carte en ligne.');
        self::assertSelectorTextContains('[data-pdf-online] b', 'carte-hiver-2026.pdf');
        self::assertSelectorTextContains('[data-pdf-online] .ui-help', 'en ligne depuis aujourd’hui');
        self::assertSame("%PDF-1.7 carte d'hiver", file_get_contents($this->pdf));
        self::assertSame('carte-hiver-2026.pdf', static::getContainer()->get(MenuPdfStoreInterface::class)->info()->name);
    }

    public function test_a_file_that_is_not_a_pdf_is_refused_in_422_and_nothing_is_replaced(): void
    {
        $client = $this->loggedIn();
        $this->upload($client, 'PK… un document Word', 'carte-hiver.docx');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error="menu-pdf"] .ui-alert-title', 'Ce fichier n’est pas un PDF.');
        self::assertSelectorTextContains('[data-error="menu-pdf"] .ui-alert-desc', 'carte-hiver.docx n’a pas été envoyé.');
        self::assertSame($this->backup, file_get_contents($this->pdf));
    }

    /**
     * Le refus côté navigateur (admin.js) lit la limite et le message dans la
     * page : ce sont ceux du serveur, qui reste le garde-fou.
     */
    public function test_the_page_gives_the_browser_the_server_limit_and_message(): void
    {
        $client = $this->loggedIn();
        $client->request('GET', '/admin/carte-pdf');

        $form = $client->getCrawler()->filter('form[data-pdf-form]');
        self::assertSame((string) ReplaceMenuPdf::MAX_BYTES, $form->attr('data-pdf-max'));
        self::assertSame(ReplaceMenuPdf::TOO_BIG, $form->attr('data-pdf-too-big'));
        self::assertSame('Le PDF dépasse 10 Mo. %s fait %s Mo. Réduisez-le (export « taille réduite ») puis renvoyez-le.', $form->attr('data-pdf-too-big'));
        self::assertSelectorExists('template[data-pdf-alert]');
    }

    public function test_a_post_without_token_changes_nothing(): void
    {
        $client = $this->loggedIn();
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, '%PDF-1.7 pirate');
        $client->request('POST', '/admin/carte-pdf/remplacer', ['_token' => 'faux'], ['pdf' => new UploadedFile($path, 'x.pdf', 'application/pdf', null, true)]);

        self::assertResponseRedirects('/admin/carte-pdf');
        self::assertSame($this->backup, file_get_contents($this->pdf));
    }
}
