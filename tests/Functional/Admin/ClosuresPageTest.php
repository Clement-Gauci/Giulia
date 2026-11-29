<?php

namespace App\Tests\Functional\Admin;

use App\Opening\Domain\Closure;
use App\Opening\Domain\ClosureStoreInterface;
use App\Tests\Support\AdminTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class ClosuresPageTest extends AdminTestCase
{
    private function store(): ClosureStoreInterface
    {
        return static::getContainer()->get(ClosureStoreInterface::class);
    }

    private function add(KernelBrowser $client, string $from, string $until, string $reason = ''): void
    {
        $client->request('GET', '/admin/fermetures/nouvelle');
        $client->submit($client->getCrawler()->filter('form[data-closure-form]')->form(['from' => $from, 'until' => $until, 'reason' => $reason]));
    }

    public function test_the_screen_is_reserved_and_starts_empty(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/fermetures');
        self::assertResponseRedirects('/admin/connexion');
        self::ensureKernelShutdown();

        $client = $this->loggedIn();
        $client->request('GET', '/admin/fermetures');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Fermetures exceptionnelles');
        self::assertSelectorTextContains('.ui-empty h3', 'Aucune fermeture prévue');
        self::assertSelectorExists('.ui-sidebar a[href="/admin/fermetures"][aria-current="page"]');
    }

    public function test_adding_a_closure_lists_it_with_its_reopening_and_a_toast(): void
    {
        $client = $this->loggedIn();

        $this->add($client, '2030-12-24', '2030-12-26', 'Congés de Noël');

        self::assertResponseRedirects('/admin/fermetures');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Fermeture ajoutée : du 24 au 26 décembre.');
        self::assertSelectorTextContains('.ui-daterow-title', 'Du mar. 24 au jeu. 26 décembre 2030');
        self::assertSelectorTextContains('.ui-daterow-desc', '3 jours · réouverture le vendredi 27 décembre · Congés de Noël');
        self::assertCount(1, $this->store()->all());
    }

    public function test_an_overlapping_closure_is_refused_with_a_message_naming_the_other(): void
    {
        $client = $this->loggedIn();
        $this->add($client, '2030-12-24', '2030-12-26');

        $this->add($client, '2030-12-25', '2030-12-28');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error="closure"] .ui-alert-title', 'Ces dates chevauchent une autre fermeture.');
        self::assertSelectorTextContains('[data-error="closure"] .ui-alert-desc', 'Du mar. 24 au jeu. 26 décembre 2030 est déjà prévue. Modifiez-la plutôt.');
        self::assertSelectorExists('#au[aria-invalid="true"]');
        self::assertInputValueSame('from', '2030-12-25');
        self::assertCount(1, $this->store()->all());
    }

    public function test_the_end_before_the_start_is_refused(): void
    {
        $client = $this->loggedIn();

        $this->add($client, '2030-12-26', '2030-12-24');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('[data-error="closure"]');
    }

    public function test_editing_and_deleting_after_confirmation(): void
    {
        $client = $this->loggedIn();
        $this->add($client, '2030-12-24', '2030-12-26');
        $id = $this->store()->all()[0]->id;

        $client->request('GET', "/admin/fermetures/$id/modifier");
        self::assertInputValueSame('until', '2030-12-26');
        $client->submit($client->getCrawler()->filter('form[data-closure-form]')->form(['until' => '2030-12-27']));
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Fermeture modifiée');
        self::assertSame('2030-12-27', $this->store()->find($id)->until->format('Y-m-d'));

        $client->request('GET', "/admin/fermetures/$id/supprimer");
        self::assertSelectorTextContains('[role="alertdialog"] h2', 'Supprimer la fermeture du 24 au 27 décembre ?');
        $client->submit($client->getCrawler()->filter('[role="alertdialog"]')->form());
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Fermeture supprimée');
        self::assertSame([], $this->store()->all());
    }

    public function test_an_ongoing_closure_is_announced_and_past_ones_are_listed_apart(): void
    {
        $client = $this->loggedIn();
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
        $this->store()->save(new Closure(null, $today, $today->modify('+2 days'), 'Fuite au four'), $today, self::EMAIL);
        $this->store()->save(new Closure(null, $today->modify('-10 days'), $today->modify('-9 days'), 'Armistice'), $today, self::EMAIL);

        $client->request('GET', '/admin/fermetures');

        self::assertSelectorTextContains('.ui-alert--warning', 'Le site affiche « En congés » jusqu’au');
        self::assertSelectorTextContains('.ui-badge--warning', 'En cours');
        self::assertSelectorTextContains('#h-past + span', '1 · effacées 30 jours après la fin');
        self::assertSelectorExists('.ui-daterow.is-past');
    }

    public function test_the_preview_follows_the_schedule(): void
    {
        $client = $this->loggedIn();

        // Les lundis sont fermés : après un dimanche, réouverture le mardi.
        $client->request('GET', '/admin/fermetures/apercu?au=2030-12-29');

        self::assertSame(['label' => 'En congés · réouverture le mardi 31 décembre'], json_decode((string) $client->getResponse()->getContent(), true));
    }

    public function test_a_forged_submission_changes_nothing(): void
    {
        $client = $this->loggedIn();
        $client->request('POST', '/admin/fermetures/enregistrer', ['from' => '2030-12-24', 'until' => '2030-12-26', '_token' => 'faux'], server: ['HTTP_ORIGIN' => 'https://pirate.example', 'HTTP_REFERER' => 'https://pirate.example/', 'HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertSame([], $this->store()->all());
    }
}
