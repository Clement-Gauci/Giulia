<?php

namespace App\Tests\Functional\Admin;

use App\Access\Domain\AccessStoreInterface;
use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;
use App\Access\Infrastructure\Security\AdminUser;
use App\Tests\Support\AdminTestCase;

final class AccessPageTest extends AdminTestCase
{
    private function emails(): array
    {
        return array_map(static fn ($e) => $e->email->value, static::getContainer()->get(AccessStoreInterface::class)->entries());
    }

    public function test_the_screen_is_reserved_and_lists_me_first_not_removable(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/acces');
        self::assertResponseRedirects('/admin/connexion');
        self::ensureKernelShutdown();

        $client = $this->loggedIn();
        $client->request('GET', '/admin/acces');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Accès');
        self::assertSelectorExists('.ui-sidebar a[href="/admin/acces"][aria-current="page"]');
        self::assertSelectorTextContains('.ui-member .ui-badge', 'Vous');
        self::assertSelectorExists('.ui-member button[disabled]');
        self::assertSelectorTextContains('.ui-help', 'Vous êtes la seule adresse autorisée');
    }

    public function test_adding_an_address_shows_a_toast_and_it_can_log_in(): void
    {
        $client = $this->loggedIn();
        $client->request('GET', '/admin/acces');
        $client->submit($client->getCrawler()->filter('form.ui-inline-form')->form(['email' => ' Associee@Example.TEST ']));

        self::assertResponseRedirects('/admin/acces');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'associee@example.test peut maintenant se connecter.');
        self::assertContains('associee@example.test', $this->emails());
        self::assertSelectorExists('a[href="/admin/acces/associee@example.test/retirer"]');
        self::assertSelectorNotExists('.ui-help:contains("seule adresse")');
    }

    public function test_an_address_already_allowed_is_refused_in_422_with_the_input_kept(): void
    {
        $client = $this->loggedIn();
        $client->request('GET', '/admin/acces');
        $client->submit($client->getCrawler()->filter('form.ui-inline-form')->form(['email' => self::EMAIL]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#new-err[data-error="access"]', 'Cette adresse a déjà accès.');
        self::assertSelectorExists('input#new[aria-invalid="true"][aria-describedby="new-err"][value="'.self::EMAIL.'"]');
    }

    public function test_removing_an_address_cuts_its_open_sessions_immediately(): void
    {
        $client = $this->loggedIn();
        static::getContainer()->get(AllowedEmailRepositoryInterface::class)->add(EmailAddress::fromString('associee@example.test'));

        $client->request('GET', '/admin/acces/associee@example.test/retirer');
        self::assertSelectorTextContains('[role="alertdialog"] h2', 'Retirer l’accès de associee@example.test ?');
        $client->submit($client->getCrawler()->filter('form[role="alertdialog"]')->form());
        self::assertResponseRedirects('/admin/acces');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'associee@example.test ne peut plus se connecter.');
        self::assertNotContains('associee@example.test', $this->emails());

        // Une session déjà ouverte par cette adresse est refusée dès la requête suivante.
        $client->loginUser(new AdminUser('associee@example.test'), 'admin');
        $client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/connexion');
    }

    public function test_one_cannot_remove_oneself_nor_post_without_token(): void
    {
        $client = $this->loggedIn();
        static::getContainer()->get(AllowedEmailRepositoryInterface::class)->add(EmailAddress::fromString('associee@example.test'));

        $client->request('GET', '/admin/acces/'.self::EMAIL.'/retirer');
        self::assertResponseRedirects('/admin/acces');

        $client->request('POST', '/admin/acces/'.self::EMAIL.'/retirer', ['_token' => 'faux']);
        self::assertResponseRedirects('/admin/acces');
        $client->request('POST', '/admin/acces/ajouter', ['email' => 'pirate@example.test', '_token' => 'faux']);
        self::assertResponseRedirects('/admin/acces');
        self::assertSame(['associee@example.test', self::EMAIL], $this->emails());
    }

    public function test_a_successful_login_is_shown_as_last_connection(): void
    {
        $client = $this->loggedIn();
        static::getContainer()->get(AccessStoreInterface::class)->recordLogin(EmailAddress::fromString(self::EMAIL), new \DateTimeImmutable('2026-11-26 18:42', new \DateTimeZone('Europe/Paris')));

        $client->request('GET', '/admin/acces');
        self::assertSelectorTextContains('.ui-member-main', 'Dernière connexion le 26/11/2026');
    }
}
