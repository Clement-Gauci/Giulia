<?php

namespace App\Tests\Functional\Admin;

use App\Menu\Domain\PizzaRecord;
use App\Menu\Domain\PizzaStoreInterface;
use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoStorageInterface;
use App\Tests\Shared\Photo\Images;
use App\Tests\Support\AdminTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PizzasPageTest extends AdminTestCase
{
    private ?string $tmp = null;

    protected function tearDown(): void
    {
        if (static::$booted) {
            $photos = static::getContainer()->get(PhotoStorageInterface::class);
            foreach ($this->store()->pizzas() as $p) {
                if ($p->photo !== null && str_contains($p->photo, '-') && preg_match('/-[0-9a-f]{8}$/', $p->photo)) {
                    $photos->delete(PhotoKind::Pizza, $p->photo);
                }
            }
        }
        if ($this->tmp !== null) {
            (new Filesystem())->remove($this->tmp);
        }
        parent::tearDown();
    }

    private function store(): PizzaStoreInterface
    {
        return static::getContainer()->get(PizzaStoreInterface::class);
    }

    private function pizza(string $name): PizzaRecord
    {
        foreach ($this->store()->pizzas() as $p) {
            if ($p->details->name === $name) {
                return $p;
            }
        }
        self::fail("Pizza $name absente.");
    }

    /** @param array<string, mixed> $values */
    private function submit(KernelBrowser $client, string $url, array $values, array $files = []): void
    {
        $client->request('GET', $url);
        $form = $client->getCrawler()->filter('form[data-pizza-form]')->form();
        $post = $form->getPhpValues();
        foreach ($values as $name => $value) {
            if ($value === false) {
                unset($post[$name]);
            } else {
                $post[$name] = $value === true ? '1' : $value;
            }
        }
        $client->request('POST', $form->getUri(), $post, $files);
    }

    private function token(KernelBrowser $client): string
    {
        $client->request('GET', '/admin/pizzas');

        return (string) $client->getCrawler()->filter('[data-pizza-lists]')->attr('data-token');
    }

    public function test_the_list_shows_the_menu_by_category_with_badges(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/pizzas');
        self::assertResponseRedirects('/admin/connexion');
        self::ensureKernelShutdown();

        $client = $this->loggedIn();
        $client->request('GET', '/admin/pizzas');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.ui-sidebar a[href="/admin/pizzas"][aria-current="page"]');
        $total = count($this->store()->pizzas());
        self::assertSelectorCount($total, '[data-row]');
        self::assertSelectorCount(count($this->store()->sections()), 'section[data-section]');
        self::assertSelectorTextContains('[data-count="toutes"]', (string) $total);
        self::assertSelectorTextContains('#pizza-' . $this->pizza('Giulia')->id . ' .ui-row-title', 'Signature');
        self::assertSelectorTextContains('#pizza-' . $this->pizza('Camembert Rôti')->id . ' .ui-row-title', '20 cm');
        self::assertSelectorTextContains('#pizza-' . $this->pizza('Margherita')->id . ' .ui-row-title', 'Végé');
        self::assertSelectorExists('#pizza-' . $this->pizza('Margherita')->id . ' a.ui-row-main[href$="/modifier"]');
        self::assertSelectorExists('#pizza-' . $this->pizza('Margherita')->id . ' button.ui-switch[role="switch"][aria-checked="true"][aria-label="Margherita en ligne sur le site"]');
    }

    public function test_search_ignores_accents_and_case_and_the_filter_counts(): void
    {
        $client = $this->loggedIn();
        $client->request('GET', '/admin/pizzas?q=ROTI');

        self::assertSelectorNotExists('#pizza-' . $this->pizza('Camembert Rôti')->id . '[hidden]');
        self::assertSelectorExists('#pizza-' . $this->pizza('Margherita')->id . '[hidden]');

        $client->request('GET', '/admin/pizzas?q=burrata');
        self::assertSelectorTextContains('[data-filter-empty-title]', 'Aucune pizza ne correspond à « burrata »');
        self::assertSelectorNotExists('[data-filter-empty][hidden]');

        $client->request('GET', '/admin/pizzas?filtre=masquees');
        self::assertSelectorExists('[data-filter="masquees"][aria-pressed="true"]');
        self::assertSelectorCount(0, '[data-row]:not([hidden])');
    }

    public function test_a_new_pizza_with_two_errors_is_refused_and_kept(): void
    {
        $client = $this->loggedIn();

        $this->submit($client, '/admin/pizzas/nouvelle', ['name' => ' ', 'price' => 'abc', 'ingredients' => ['Tomate']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#sheet-title', 'Nouvelle pizza');
        self::assertSelectorTextContains('[data-error="pizza"]', '2 champs à corriger.');
        self::assertSelectorTextContains('#name-err', 'Saisissez le nom de la pizza.');
        self::assertSelectorTextContains('#price-err', 'Saisissez un prix, par exemple 14,50.');
        self::assertSelectorExists('#prix[aria-invalid="true"]');
        self::assertInputValueSame('price', 'abc');
    }

    public function test_creating_a_pizza_puts_it_online_with_33_cm_by_default(): void
    {
        $client = $this->loggedIn();
        $before = count($this->store()->pizzas());

        $this->submit($client, '/admin/pizzas/nouvelle', ['name' => 'Burrata', 'price' => '15.5', 'diameter' => '', 'ingredients' => ['Tomate', '', 'Burrata'], 'allergens' => ['lait', 'gluten'], 'tags' => ['veg'], 'active' => true]);

        $p = $this->pizza('Burrata');
        self::assertResponseRedirects('/admin/pizzas#pizza-' . $p->id);
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Burrata enregistrée.');
        self::assertCount($before + 1, $this->store()->pizzas());
        self::assertTrue($p->active);
        self::assertSame(1550, $p->details->priceCents);
        self::assertSame(33, $p->details->diameterCm);
        self::assertSame(['Tomate', 'Burrata'], $p->details->ingredients);
        self::assertSame(['gluten', 'lait'], array_map(static fn ($a) => $a->value, $p->details->allergens));
        self::assertSelectorTextNotContains('#pizza-' . $p->id . ' .ui-row-title', 'Allergènes à renseigner');
        $client->request('GET', '/nos-pizzas/burrata');
        self::assertResponseIsSuccessful();
    }

    public function test_editing_prefills_the_sheet_hides_the_pizza_and_moves_the_signature(): void
    {
        $client = $this->loggedIn();
        $regina = $this->pizza('Regina');

        $client->request('GET', '/admin/pizzas/' . $regina->id . '/modifier');
        self::assertSelectorTextContains('#sheet-title', 'Regina');
        self::assertSelectorExists('#pizza-' . $regina->id . '.is-selected');
        self::assertInputValueSame('diameter', '');
        self::assertSelectorTextContains('label[for="signature"] .ui-help', 'l’activer ici la retire de la Giulia');

        $this->submit($client, '/admin/pizzas/' . $regina->id . '/modifier', ['price' => '15,00', 'active' => false, 'signature' => true, 'diameter' => '40']);

        self::assertResponseRedirects();
        $regina = $this->store()->find($regina->id);
        self::assertFalse($regina->active);
        self::assertTrue($regina->details->signature);
        self::assertSame(40, $regina->details->diameterCm);
        self::assertSame('regina', $regina->slug);
        self::assertFalse($this->pizza('Giulia')->details->signature);
        $client->request('GET', '/nos-pizzas/regina');
        self::assertResponseRedirects('/nos-pizzas', 301);
    }

    public function test_the_list_switch_saves_at_once_with_json_or_a_redirect_and_undo(): void
    {
        $client = $this->loggedIn();
        $id = $this->pizza('Diavola')->id;
        $token = $this->token($client);

        $client->request('POST', "/admin/pizzas/$id/en-ligne", ['_token' => $token, 'active' => '0'], server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        self::assertSame(['active' => false, 'message' => 'Diavola masquée sur le site.'], json_decode((string) $client->getResponse()->getContent(), true));
        self::assertFalse($this->store()->find($id)->active);

        $client->request('POST', "/admin/pizzas/$id/en-ligne", ['_token' => $token, 'active' => '1']);
        self::assertResponseRedirects('/admin/pizzas#pizza-' . $id);
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Diavola de nouveau en ligne.');
        self::assertSelectorExists('[data-toast] form[action="/admin/pizzas/' . $id . '/en-ligne"] input[name="active"][value="0"]');
        self::assertTrue($this->store()->find($id)->active);
    }

    public function test_reordering_a_category(): void
    {
        $client = $this->loggedIn();
        $section = $this->pizza('Margherita')->details->sectionId;
        $ids = array_values(array_map(static fn ($p) => $p->id, array_filter($this->store()->pizzas(), static fn ($p) => $p->details->sectionId === $section)));
        $token = $this->token($client);

        $client->request('POST', '/admin/pizzas/ordre', ['_token' => $token, 'section' => $section, 'ids' => array_reverse($ids)]);
        self::assertResponseIsSuccessful();
        $after = array_values(array_map(static fn ($p) => $p->id, array_filter($this->store()->pizzas(), static fn ($p) => $p->details->sectionId === $section)));
        self::assertSame(array_reverse($ids), $after);

        $client->request('POST', '/admin/pizzas/ordre', ['_token' => $token, 'section' => $section, 'ids' => [$ids[0]]]);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('rechargez la page', (string) $client->getResponse()->getContent());
    }

    public function test_deleting_after_confirmation(): void
    {
        $client = $this->loggedIn();
        $id = $this->pizza('Miele')->id;

        $client->request('GET', "/admin/pizzas/$id/supprimer");
        self::assertSelectorTextContains('[role="alertdialog"] h2', 'Supprimer la Miele ?');
        $client->submit($client->getCrawler()->filter('[role="alertdialog"]')->form());

        self::assertResponseRedirects('/admin/pizzas');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Miele supprimée.');
        self::assertNull($this->store()->find($id));
        $client->request('GET', '/nos-pizzas/miele');
        self::assertResponseRedirects('/nos-pizzas', 301);
    }

    public function test_a_photo_is_stored_square_and_can_be_removed(): void
    {
        $client = $this->loggedIn();
        $id = $this->pizza('Tartufo')->id;
        $this->tmp = sys_get_temp_dir() . '/giulia-pizzas-' . bin2hex(random_bytes(4));
        $photo = new UploadedFile((new Images($this->tmp))->jpeg('envoi', 1600, 1200), 'IMG_4127.JPG', 'image/jpeg', test: true);

        $this->submit($client, "/admin/pizzas/$id/modifier", [], ['photo' => $photo]);

        self::assertResponseRedirects();
        $key = $this->store()->find($id)->photo;
        self::assertMatchesRegularExpression('/^tartufo-[0-9a-f]{8}$/', $key);
        $file = static::getContainer()->getParameter('kernel.project_dir') . "/public/media/pizzas/$key.webp";
        self::assertSame([760, 760], array_slice(getimagesize($file), 0, 2));

        $this->submit($client, "/admin/pizzas/$id/modifier", ['remove_photo' => true]);
        self::assertNull($this->store()->find($id)->photo);
        self::assertFileDoesNotExist($file);
    }

    public function test_forged_requests_change_nothing(): void
    {
        $client = $this->loggedIn();
        $id = $this->pizza('Diavola')->id;

        $client->request('POST', "/admin/pizzas/$id/en-ligne", ['active' => '0']);
        $client->request('POST', "/admin/pizzas/$id/supprimer");
        $client->request('POST', '/admin/pizzas/enregistrer', ['id' => (string) $id, 'name' => 'Pirate', 'price' => '1', 'ingredients' => ['x']]);

        $p = $this->store()->find($id);
        self::assertTrue($p->active);
        self::assertSame('Diavola', $p->details->name);
    }

    /** @return list<int> les pizzas d'une catégorie, dans l'ordre */
    private function sectionOrder(int $section): array
    {
        return array_values(array_map(static fn ($p) => $p->id, array_filter($this->store()->pizzas(), static fn ($p) => $p->details->sectionId === $section)));
    }

    public function test_the_reorder_mode_shows_arrows_and_hides_the_toolbar(): void
    {
        $client = $this->loggedIn();
        $client->request('GET', '/admin/pizzas?mode=reordonner&q=roti&filtre=masquees');

        self::assertSelectorExists('a.ui-reorder-btn[href="/admin/pizzas?mode=reordonner"]');
        self::assertSelectorExists('form[data-pizza-filter][hidden]');
        self::assertSelectorNotExists('[data-reorder-bar][hidden]');
        self::assertSelectorTextContains('[data-reorder-bar]', 'Réordonner la carte');
        self::assertSelectorExists('[data-pizza-lists].is-reordering');
        // Toute la carte, sans recherche ni filtre.
        self::assertSelectorCount(0, '[data-row][hidden]');
        $section = $this->pizza('Margherita')->details->sectionId;
        $ids = $this->sectionOrder($section);
        self::assertSelectorExists('#pizza-' . $ids[0] . ' [data-move="haut"][aria-disabled="true"]');
        self::assertSelectorNotExists('#pizza-' . $ids[0] . ' [data-move="bas"][aria-disabled]');
        self::assertSelectorExists('#pizza-' . end($ids) . ' [data-move="bas"][aria-disabled="true"]');
        self::assertSelectorExists('#pizza-' . $ids[1] . ' button[aria-label="Monter ' . $this->store()->find($ids[1])->details->name . '"]');
    }

    public function test_moving_down_saves_at_once_in_json_and_without_javascript(): void
    {
        $client = $this->loggedIn();
        $section = $this->pizza('Margherita')->details->sectionId;
        [$a, $b] = $this->sectionOrder($section);
        $token = $this->token($client);

        $client->request('POST', "/admin/pizzas/$a/deplacer", ['_token' => $token, 'direction' => 'bas'], server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        $json = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(2, $json['position']);
        self::assertStringContainsString('déplacée en position 2 sur', $json['message']);
        self::assertSame([$b, $a], array_slice($this->sectionOrder($section), 0, 2));
        // L'ordre est repris sur la carte du site.
        $nameA = $this->store()->find($a)->details->name;
        $nameB = $this->store()->find($b)->details->name;
        $client->request('GET', '/nos-pizzas');
        $html = (string) $client->getResponse()->getContent();
        self::assertLessThan(strpos($html, '>' . $nameA . '<'), strpos($html, '>' . $nameB . '<'), "$nameB doit précéder $nameA sur /nos-pizzas");

        $client->request('POST', "/admin/pizzas/$a/deplacer", ['_token' => $token, 'direction' => 'haut']);
        self::assertResponseRedirects('/admin/pizzas?mode=reordonner#pizza-' . $a);
        self::assertSame([$a, $b], array_slice($this->sectionOrder($section), 0, 2));
        $client->request('GET', '/nos-pizzas');
        $html = (string) $client->getResponse()->getContent();
        self::assertLessThan(strpos($html, '>' . $nameB . '<'), strpos($html, '>' . $nameA . '<'), "$nameA reprend sa place sur /nos-pizzas");
    }

    public function test_moving_past_the_edge_or_without_token_changes_nothing(): void
    {
        $client = $this->loggedIn();
        $section = $this->pizza('Margherita')->details->sectionId;
        $before = $this->sectionOrder($section);
        $token = $this->token($client);

        $client->request('POST', '/admin/pizzas/' . $before[0] . '/deplacer', ['_token' => $token, 'direction' => 'haut'], server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(1, json_decode((string) $client->getResponse()->getContent(), true)['position']);
        $client->request('POST', '/admin/pizzas/' . $before[0] . '/deplacer', ['direction' => 'bas']);

        self::assertSame($before, $this->sectionOrder($section));
    }

    /** @return array<string, mixed> la saisie du tiroir « Catégories » */
    private function categoryForm(KernelBrowser $client): array
    {
        $client->request('GET', '/admin/pizzas/categories');

        return $client->getCrawler()->filter('form[data-categories-form]')->form()->getPhpValues();
    }

    public function test_the_categories_drawer_lists_each_category_with_its_pizza_count(): void
    {
        $client = $this->loggedIn();
        $client->request('GET', '/admin/pizzas');
        self::assertSelectorExists('.ui-page-actions a[href="/admin/pizzas/categories"]');

        $client->request('GET', '/admin/pizzas/categories');
        self::assertSelectorTextContains('#cat-title', 'Catégories de la carte');
        self::assertSelectorCount(3, '[data-cat-rows] > [data-cat]');
        self::assertInputValueSame('cat[0][label]', 'Base sauce tomate');
        self::assertSelectorTextContains('[data-cat-rows] > [data-cat]:first-child .ui-cat-meta', '7 pizzas');
        self::assertSelectorExists('[data-cat-rows] > [data-cat]:first-child [data-cat-blocked][aria-disabled="true"]');
        self::assertSelectorTextContains('[data-cat-help]', '3 catégories sur 8 au plus.');
    }

    public function test_renaming_reordering_and_adding_categories_reaches_the_menu_page(): void
    {
        $client = $this->loggedIn();
        $post = $this->categoryForm($client);
        $post['cat'] = [
            ['id' => $post['cat'][2]['id'], 'label' => 'Nos créations', 'kicker' => 'Recettes de la maison'],
            $post['cat'][0],
            ['id' => $post['cat'][1]['id'], 'label' => 'Base crème fraîche', 'kicker' => ''],
            ['id' => '', 'label' => 'Desserts', 'kicker' => ''],
            ['id' => '', 'label' => '', 'kicker' => ''],
        ];

        $client->request('POST', '/admin/pizzas/categories', $post);

        self::assertResponseRedirects('/admin/pizzas');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Catégories enregistrées.');
        $client->request('GET', '/nos-pizzas');
        $html = (string) $client->getResponse()->getContent();
        self::assertLessThan(strpos($html, '>Base sauce tomate<'), strpos($html, '>Nos créations<'));
        self::assertStringContainsString('Recettes de la maison', $html);
        self::assertStringNotContainsString('>Desserts<', $html, 'Une catégorie sans pizza n’apparaît pas sur le site.');
        $client->request('GET', '/admin/pizzas/nouvelle');
        self::assertSelectorTextContains('#cat option:last-child', 'Desserts');
    }

    public function test_missing_title_duplicate_and_non_empty_removal_are_shown_on_their_line(): void
    {
        $client = $this->loggedIn();
        $post = $this->categoryForm($client);
        $post['cat'][0]['remove'] = '1';
        $post['cat'][1]['label'] = '';
        $post['cat'][] = ['id' => '', 'label' => 'base SPÉCIALE', 'kicker' => ''];

        $client->request('POST', '/admin/pizzas/categories', $post);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error="categories"]', '3 catégories à corriger.');
        self::assertSelectorNotExists('#cat-0-note[hidden]');
        self::assertSelectorTextContains('#cat-0-note', 'Elle contient 7 pizzas : déplacez-les d’abord dans une autre catégorie');
        self::assertSelectorTextContains('#cat-1-err', 'Saisissez le titre de la catégorie.');
        self::assertSelectorTextContains('#cat-3-err', 'Une autre catégorie porte déjà ce titre.');
        self::assertSelectorExists('input[name="cat[1][label]"][aria-invalid="true"]');
        $client->request('GET', '/nos-pizzas');
        self::assertStringContainsString('>Base sauce tomate<', (string) $client->getResponse()->getContent());
    }

    public function test_an_empty_category_can_be_removed_and_eight_is_the_limit(): void
    {
        $client = $this->loggedIn();
        $post = $this->categoryForm($client);
        foreach (range(1, 5) as $n) {
            $post['cat'][] = ['id' => '', 'label' => "Vide $n", 'kicker' => ''];
        }
        $client->request('POST', '/admin/pizzas/categories', $post);
        self::assertResponseRedirects('/admin/pizzas');

        $client->request('GET', '/admin/pizzas/categories');
        self::assertSelectorExists('[data-cat-add][aria-disabled="true"]');
        self::assertSelectorTextContains('[data-cat-help]', '8 catégories sur 8 : supprimez une catégorie vide pour en ajouter une autre.');

        $post = $this->categoryForm($client);
        $post['cat'][7]['remove'] = '1';
        $client->request('POST', '/admin/pizzas/categories', $post);
        self::assertResponseRedirects('/admin/pizzas');
        self::assertCount(7, static::getContainer()->get(\App\Menu\Domain\CategoryStoreInterface::class)->all());
    }
}
