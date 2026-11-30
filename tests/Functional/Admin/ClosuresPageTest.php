<?php

namespace App\Tests\Functional\Admin;

use App\Opening\Domain\Closure;
use App\Opening\Domain\ClosureStoreInterface;
use App\Opening\Domain\SpecialDayStoreInterface;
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
        self::assertSelectorTextContains('h1', 'Fermetures et jours spéciaux');
        self::assertSelectorTextContains('.ui-empty h2', 'Aucun jour fermé ni horaire spécial à venir');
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
        self::assertSelectorTextContains('#h-past + span', '1 · effacés 30 jours après la fin');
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

    private function specials(): SpecialDayStoreInterface
    {
        return static::getContainer()->get(SpecialDayStoreInterface::class);
    }

    /** @param list<array{string, string}> $slots */
    private function addSpecial(KernelBrowser $client, string $from, string $until, array $slots): void
    {
        $client->request('GET', '/admin/fermetures/nouvelle?type=special');
        $form = $client->getCrawler()->filter('form[data-closure-form]')->form();
        $post = $form->getPhpValues();
        $post['from'] = $from;
        $post['until'] = $until;
        $post['slots'] = [];
        foreach ($slots as $i => [$a, $b]) {
            $post['slots'][$i] = ['from' => $a, 'to' => $b];
        }
        $client->request('POST', $form->getUri(), $post);
    }

    public function test_the_type_choice_switches_the_dialog(): void
    {
        $client = $this->loggedIn();

        $client->request('GET', '/admin/fermetures/nouvelle');
        self::assertSelectorTextContains('#f-title', 'Nouveau jour fermé');
        self::assertSelectorExists('[data-kind-choice="closed"][aria-pressed="true"]');
        self::assertSelectorExists('[data-slots-fieldset][hidden][disabled]');
        self::assertSelectorTextContains('[data-closure-submit]', 'Ajouter la fermeture');

        $client->request('GET', '/admin/fermetures/nouvelle?type=special');
        self::assertSelectorTextContains('#f-title', 'Jour aux horaires spéciaux');
        self::assertSelectorExists('[data-kind-choice="special"][aria-pressed="true"]');
        self::assertSelectorNotExists('[data-slots-fieldset][hidden]');
        self::assertSelectorExists('input[type="time"][step="900"][name="slots[0][from]"][value="18:00"]');
        self::assertSelectorCount(1, '[data-slot]:not([hidden])');
        self::assertSelectorTextContains('[data-closure-submit]', 'Ajouter le jour');
    }

    public function test_a_special_day_is_saved_listed_with_its_pill_and_previewed_like_the_site(): void
    {
        $client = $this->loggedIn();

        $this->addSpecial($client, '2030-12-24', '2030-12-24', [['18:00', '22:00'], ['12:00', '14:00']]);

        self::assertResponseRedirects('/admin/fermetures');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Jour spécial ajouté');
        self::assertSelectorTextContains('[data-kind="special"] .ui-kind--special', 'Horaires spéciaux');
        self::assertSelectorTextContains('[data-kind="special"] .ui-daterow-desc', '12:00 – 14:00 · 18:00 – 22:00');
        self::assertCount(1, $this->specials()->all());
        $id = $this->specials()->all()[0]->id;
        self::assertSelectorExists('a[href="/admin/fermetures/jour/' . $id . '/modifier"]');

        $client->request('GET', "/admin/fermetures/jour/$id/modifier");
        self::assertSelectorTextContains('#f-title', 'Modifier le jour aux horaires spéciaux');
        self::assertSelectorTextContains('[data-preview]', 'Horaires exceptionnels · mar. 24 déc. : 12h – 14h · 18h – 22h');
        self::assertSelectorCount(2, '[data-slot]:not([hidden])');
        self::assertSelectorCount(2, '[data-minitrack] i');

        $client->request('GET', '/admin/fermetures/apercu?type=special&du=2030-12-24&au=2030-12-26&c[]=10:00-14:30');
        self::assertSame('Horaires exceptionnels · du mar. 24 déc. au jeu. 26 déc. : 10h – 14h30', json_decode((string) $client->getResponse()->getContent(), true)['label']);
    }

    /** @return iterable<string, array{list<array{string, string}>, string}> */
    public static function badSlots(): iterable
    {
        yield 'chevauchement' => [[['12:00', '14:00'], ['13:30', '22:00']], 'Ce créneau chevauche le précédent (12:00 – 14:00).'];
        yield 'trop court' => [[['18:00', '18:15']], 'Un créneau dure au moins 30 minutes.'];
        yield 'passage minuit' => [[['22:00', '01:00']], 'L’heure de fermeture doit être après l’ouverture (pas de passage après minuit).'];
    }

    /** @param list<array{string, string}> $slots */
    #[\PHPUnit\Framework\Attributes\DataProvider('badSlots')]
    public function test_slot_errors_are_shown_under_their_line(array $slots, string $message): void
    {
        $client = $this->loggedIn();

        $this->addSpecial($client, '2030-12-24', '2030-12-24', $slots);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error="closure"] .ui-alert-title', '1 créneau à corriger.');
        self::assertSelectorTextContains('[data-error="closure"] .ui-alert-desc', 'Le jour spécial n’est pas enregistré.');
        $last = count($slots) - 1;
        self::assertSelectorTextContains("#slot-$last-err", $message);
        self::assertSelectorExists("input[name=\"slots[$last][from]\"][aria-invalid=\"true\"]");
        self::assertCount(0, $this->specials()->all());
    }

    public function test_a_special_day_over_a_closure_is_refused_in_two_levels(): void
    {
        $client = $this->loggedIn();
        $this->add($client, '2030-12-25', '2030-12-26');

        self::assertCount(1, $this->store()->all(), 'fermeture créée');
        $this->addSpecial($client, '2030-12-25', '2030-12-25', [['18:00', '22:00']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error="closure"] .ui-alert-title', 'Ces dates chevauchent une fermeture.');
        self::assertSelectorTextContains('[data-error="closure"] .ui-alert-desc', 'Du mer. 25 au jeu. 26 décembre 2030 est déjà fermé. Modifiez cette fermeture, ou choisissez d’autres dates.');
        self::assertSelectorExists('#du[aria-invalid="true"]');
        self::assertSelectorExists('#au[aria-invalid="true"]');
        self::assertSelectorExists('[data-preview-block][hidden]');
        self::assertCount(0, $this->specials()->all());
    }

    public function test_a_closure_over_a_special_day_is_refused_and_a_special_day_can_be_deleted(): void
    {
        $client = $this->loggedIn();
        $this->addSpecial($client, '2030-12-24', '2030-12-24', [['18:00', '22:00']]);

        $this->add($client, '2030-12-23', '2030-12-25');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error="closure"] .ui-alert-title', 'Ces dates chevauchent un jour spécial.');

        $id = $this->specials()->all()[0]->id;
        $client->request('GET', "/admin/fermetures/jour/$id/supprimer");
        self::assertSelectorTextContains('[role="alertdialog"] h2', 'Supprimer le jour spécial');
        $client->submit($client->getCrawler()->filter('[role="alertdialog"]')->form());
        self::assertResponseRedirects('/admin/fermetures');
        self::assertCount(0, $this->specials()->all());
    }

    public function test_a_closed_day_becomes_a_special_day_and_back_atomically(): void
    {
        $client = $this->loggedIn();
        $this->add($client, '2030-12-25', '2030-12-25', 'Noël');
        $id = $this->store()->all()[0]->id;

        // « Fermé le 25 » devient « ouvert le soir », motif gardé.
        $client->request('GET', "/admin/fermetures/$id/modifier?type=special");
        self::assertSelectorExists('[data-kind-choice="special"][aria-pressed="true"]');
        $form = $client->getCrawler()->filter('form[data-closure-form]')->form();
        $post = $form->getPhpValues();
        $post['slots'] = [['from' => '18:00', 'to' => '22:00']];
        $client->request('POST', $form->getUri(), $post);

        self::assertResponseRedirects('/admin/fermetures');
        self::assertCount(0, $this->store()->all());
        $special = $this->specials()->all();
        self::assertCount(1, $special);
        self::assertSame('Noël', $special[0]->reason);
        $client->followRedirect();
        self::assertSelectorTextContains('[data-kind="special"] .ui-daterow-desc', '18:00 – 22:00 · Noël');

        // Et retour à « Fermé ».
        $client->request('GET', '/admin/fermetures/jour/' . $special[0]->id . '/modifier?type=ferme');
        $form = $client->getCrawler()->filter('form[data-closure-form]')->form();
        $client->request('POST', $form->getUri(), $form->getPhpValues());

        self::assertResponseRedirects('/admin/fermetures');
        self::assertCount(0, $this->specials()->all());
        self::assertSame('Noël', $this->store()->all()[0]->reason);
    }

    public function test_the_reason_of_a_special_day_is_saved_and_shown(): void
    {
        $client = $this->loggedIn();
        $client->request('GET', '/admin/fermetures/nouvelle?type=special');
        self::assertSelectorNotExists('[data-reason-field][hidden]');
        $form = $client->getCrawler()->filter('form[data-closure-form]')->form();
        $post = $form->getPhpValues();
        $post['from'] = $post['until'] = '2030-12-24';
        $post['reason'] = 'Réveillon';
        $post['slots'] = [['from' => '10:00', 'to' => '14:30']];
        $client->request('POST', $form->getUri(), $post);

        $client->followRedirect();
        self::assertSelectorTextContains('[data-kind="special"] .ui-daterow-desc', '10:00 – 14:30 · Réveillon');
    }
}
