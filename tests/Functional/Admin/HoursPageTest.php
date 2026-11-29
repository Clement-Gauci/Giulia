<?php

namespace App\Tests\Functional\Admin;

use App\Opening\Domain\ScheduleStoreInterface;
use App\Shared\Domain\HoursNoteStoreInterface;
use App\Shared\Domain\Weekday;
use App\Tests\Support\AdminTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class HoursPageTest extends AdminTestCase
{
    /** @return array<string, mixed> la saisie actuelle du formulaire */
    private function values(KernelBrowser $client): array
    {
        $client->request('GET', '/admin/horaires');

        return $client->getCrawler()->filter('form[data-hours-form]')->form()->getPhpValues();
    }

    /** @param list<array{string, string}> $slots */
    private static function day(array &$post, int $day, bool $open, array $slots = []): void
    {
        $post['days'][$day] = $open ? ['open' => '1'] : [];
        $post['days'][$day]['slots'] = [];
        foreach ($slots as $i => [$from, $to]) {
            $post['days'][$day]['slots'][$i] = ['from' => $from, 'to' => $to];
        }
    }

    private function ranges(int $day): array
    {
        return array_map(static fn ($r) => $r->openLabel() . '-' . $r->closeLabel(), static::getContainer()->get(ScheduleStoreInterface::class)->load()->rangesFor(Weekday::from($day)));
    }

    public function test_the_screen_shows_the_week_as_a_timeline_with_the_site_recap(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/horaires');
        self::assertResponseRedirects('/admin/connexion');
        self::ensureKernelShutdown();

        $client = $this->loggedIn();
        $client->request('GET', '/admin/horaires');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.ui-sidebar a[href="/admin/horaires"][aria-current="page"]');
        self::assertSelectorCount(7, '.hx-row[data-day]');
        self::assertSelectorExists('.hx-block[role="slider"][aria-label^="Mardi, créneau 1 : "]');
        self::assertSelectorExists('input[type="time"][step="900"][name="days[2][slots][0][from]"]');
        self::assertSelectorTextContains('[data-recap] .hx-recap-label', 'Tel qu’affiché sur le site');
        self::assertSelectorTextContains('[data-recap] dl', 'Fermé');
        self::assertSelectorExists('[data-recap] dt.hx-off');
    }

    public function test_saving_the_week_and_the_note(): void
    {
        $client = $this->loggedIn();
        $post = $this->values($client);
        self::day($post, 1, true, [['11:00', '14:00'], ['18:00', '00:00']]);
        self::day($post, 7, false, [['18:00', '21:30']]);
        $post['note'] = 'Les **grandes pizzas** sur demande.';
        $post['note_active'] = '1';

        $client->request('POST', '/admin/horaires', $post);

        self::assertResponseRedirects('/admin/horaires');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Horaires enregistrés. Le site est à jour.');
        self::assertSame(['11h-14h', '18h-24h'], $this->ranges(1));
        self::assertSame([], $this->ranges(7));
        $note = static::getContainer()->get(HoursNoteStoreInterface::class)->load();
        self::assertSame('Les **grandes pizzas** sur demande.', $note->text);
        self::assertSelectorTextContains('[data-note-preview-text] strong', 'grandes pizzas');
        $client->request('GET', '/');
        self::assertSelectorTextContains('.hours', '18h – 24h');
    }

    public function test_an_overlap_is_refused_on_its_line_and_nothing_is_saved(): void
    {
        $client = $this->loggedIn();
        $before = $this->ranges(5);
        $post = $this->values($client);
        self::day($post, 5, true, [['10:00', '14:30'], ['14:00', '22:00']]);

        $client->request('POST', '/admin/horaires', $post);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error="hours"]', '1 créneau à corriger.');
        self::assertSelectorTextContains('#err-5', 'Ce créneau chevauche celui de 10:00 – 14:30. Décalez son début après 14:30.');
        self::assertSelectorExists('.hx-row[data-day="5"] .hx-block.is-error[aria-invalid="true"]');
        self::assertSelectorExists('input[name="days[5][slots][1][from]"][aria-invalid="true"][aria-describedby="err-5"]');
        self::assertSame($before, $this->ranges(5));
    }

    /** @return iterable<string, array{list<array{string, string}>, string}> */
    public static function refusals(): iterable
    {
        yield 'jour ouvert sans créneau' => [[], 'Ajoutez un créneau ou fermez ce jour.'];
        yield 'fin avant début' => [[['22:00', '18:00']], 'La fermeture doit être après l’ouverture.'];
        yield 'trop court' => [[['18:00', '18:15']], 'Un créneau dure au moins 30 minutes.'];
        yield 'heure illisible' => [[['18h', '22:00']], 'Indiquez l’ouverture et la fermeture, au format 18:00.'];
    }

    /** @param list<array{string, string}> $slots */
    #[\PHPUnit\Framework\Attributes\DataProvider('refusals')]
    public function test_invalid_slots_are_refused_with_the_screen_message(array $slots, string $message): void
    {
        $client = $this->loggedIn();
        $post = $this->values($client);
        self::day($post, 3, true, $slots);

        $client->request('POST', '/admin/horaires', $post);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#err-3', $message);
    }

    public function test_a_too_long_note_is_refused_and_measured(): void
    {
        $client = $this->loggedIn();
        $post = $this->values($client);
        $post['note'] = str_repeat('a', 334);
        $post['note_active'] = '1';

        $client->request('POST', '/admin/horaires', $post);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#note-err', 'Texte trop long : 334 caractères pour 300 au plus. Raccourcissez-le de 34 caractères.');
        self::assertSelectorTextContains('[data-error="hours"]', 'La note est à corriger.');
        // L'aperçu garde la dernière version valide : celle enregistrée.
        $saved = str_replace('**', '', static::getContainer()->get(HoursNoteStoreInterface::class)->load()->text);
        self::assertSelectorTextSame('[data-note-preview-text]', $saved);
    }

    public function test_a_hidden_note_keeps_its_text(): void
    {
        $client = $this->loggedIn();
        $post = $this->values($client);
        $post['note'] = 'Gardée';
        unset($post['note_active']);

        $client->request('POST', '/admin/horaires', $post);
        $client->followRedirect();

        self::assertSelectorTextContains('[data-note-help]', 'Masquée : le texte reste enregistré ici.');
        self::assertSelectorExists('[data-note-preview][hidden]');
        self::assertSame('Gardée', static::getContainer()->get(HoursNoteStoreInterface::class)->load()->text);
    }

    public function test_the_recap_preview_follows_the_unsaved_input(): void
    {
        $client = $this->loggedIn();
        $post = $this->values($client);
        foreach (range(1, 7) as $d) {
            self::day($post, $d, false);
        }
        self::day($post, 2, true, [['10:00', '14:30']]);
        self::day($post, 3, true, [['10:00', '14:30']]);

        $client->request('POST', '/admin/horaires/apercu', $post);
        $html = json_decode((string) $client->getResponse()->getContent(), true)['html'];

        self::assertStringContainsString('<dt>Mar – Mer</dt><dd>10h – 14h30</dd>', $html);
        self::assertStringContainsString('<dt class="hx-off">Lundi</dt>', $html);
    }

    public function test_a_forged_request_changes_nothing(): void
    {
        $client = $this->loggedIn();
        $before = $this->ranges(2);
        $post = $this->values($client);
        self::day($post, 2, false);
        unset($post['_token']);

        $client->request('POST', '/admin/horaires', $post);

        self::assertResponseRedirects('/admin/horaires');
        self::assertSame($before, $this->ranges(2));
    }
}
