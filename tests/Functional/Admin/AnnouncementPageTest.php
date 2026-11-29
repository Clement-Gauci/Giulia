<?php

namespace App\Tests\Functional\Admin;

use App\Shared\Domain\AnnouncementStoreInterface;
use App\Tests\Support\AdminTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class AnnouncementPageTest extends AdminTestCase
{
    private function store(): AnnouncementStoreInterface
    {
        return static::getContainer()->get(AnnouncementStoreInterface::class);
    }

    /** @param array<string, string|bool> $values */
    private function submit(KernelBrowser $client, array $values): void
    {
        $client->request('GET', '/admin/annonce');
        $form = $client->getCrawler()->filter('form[data-announcement-form]')->form();
        foreach ($values as $name => $value) {
            if (is_bool($value)) {
                $value ? $form[$name]->tick() : $form[$name]->untick();
            } else {
                $form[$name] = $value;
            }
        }
        $client->submit($form);
    }

    public function test_the_screen_is_reserved_and_linked_from_the_menu(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/annonce');
        self::assertResponseRedirects('/admin/connexion');
        self::ensureKernelShutdown();

        $client = $this->loggedIn();
        $client->request('GET', '/admin/annonce');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Annonce');
        self::assertSelectorExists('.ui-sidebar a[href="/admin/annonce"][aria-current="page"]');
        self::assertSelectorExists('input#active[type="checkbox"][role="switch"]');
        self::assertSelectorTextContains('#titre-count', '/60');
        self::assertSelectorTextContains('#texte-count', '/300');
        // Sans JavaScript, la barre d'enregistrement reste là pour envoyer le formulaire.
        self::assertSelectorExists('[data-savebar-bar] button[type="submit"]');
    }

    public function test_an_active_announcement_is_saved_and_goes_online(): void
    {
        $client = $this->loggedIn();

        $this->submit($client, ['active' => true, 'title' => 'Nouveau', 'text' => 'La pizza du moment est arrivée.', 'scheduled' => false]);

        self::assertResponseRedirects('/admin/annonce');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Annonce enregistrée.');
        self::assertSelectorTextContains('[data-badge]', 'En ligne');
        self::assertSelectorTextContains('[data-preview]', 'Nouveau · La pizza du moment est arrivée.');
        $saved = $this->store()->current();
        self::assertTrue($saved->active);
        self::assertSame('Nouveau', $saved->title);
        self::assertNull($saved->from);
    }

    public function test_a_future_window_shows_the_scheduled_badge(): void
    {
        $client = $this->loggedIn();

        $this->submit($client, ['active' => true, 'title' => 'Noël', 'text' => 'Ouvert le 24.', 'scheduled' => true, 'from' => '2030-12-01', 'until' => '2030-12-31']);

        $client->followRedirect();
        self::assertSelectorTextContains('[data-badge]', 'Programmée · 1er – 31 déc.');
        self::assertInputValueSame('from', '2030-12-01');
        self::assertSelectorNotExists('[data-dates][hidden]');
    }

    public function test_an_active_announcement_without_text_is_refused_and_keeps_the_input(): void
    {
        $client = $this->loggedIn();

        $this->submit($client, ['active' => true, 'title' => 'Sans texte', 'text' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error="announcement"]', 'Une annonce active a besoin d’un titre et d’un texte.');
        self::assertInputValueSame('title', 'Sans texte');
        self::assertNull($this->store()->current()?->title === 'Sans texte' ? 'enregistrée' : null);
    }

    public function test_an_inactive_draft_may_stay_incomplete_and_unscheduling_clears_the_dates(): void
    {
        $client = $this->loggedIn();
        $this->submit($client, ['active' => true, 'title' => 'Noël', 'text' => 'Ouvert le 24.', 'scheduled' => true, 'from' => '2030-12-01', 'until' => '2030-12-31']);

        $this->submit($client, ['active' => false, 'text' => '', 'scheduled' => false]);

        self::assertResponseRedirects('/admin/annonce');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-badge]', 'Inactive');
        self::assertSelectorTextContains('[data-preview]', 'Aucune annonce');
        $saved = $this->store()->current();
        self::assertFalse($saved->active);
        self::assertNull($saved->from);
        self::assertNull($saved->until);
    }

    public function test_the_end_before_the_start_is_refused(): void
    {
        $client = $this->loggedIn();

        $this->submit($client, ['active' => true, 'title' => 'A', 'text' => 'B', 'scheduled' => true, 'from' => '2030-12-31', 'until' => '2030-12-01']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('[data-error="announcement"]');
    }

    public function test_a_forged_request_without_token_changes_nothing(): void
    {
        $client = $this->loggedIn();
        $before = $this->store()->current();

        $client->request('POST', '/admin/annonce', ['active' => '1', 'title' => 'Pirate', 'text' => 'x']);

        self::assertResponseRedirects('/admin/annonce');
        self::assertEquals($before, $this->store()->current());
    }
}
