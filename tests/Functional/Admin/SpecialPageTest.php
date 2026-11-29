<?php

namespace App\Tests\Functional\Admin;

use App\Menu\Domain\SpecialStoreInterface;
use App\Menu\UI\SpecialController;
use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoStorageInterface;
use App\Tests\Shared\Photo\Images;
use App\Tests\Support\AdminTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class SpecialPageTest extends AdminTestCase
{
    private ?string $tmp = null;

    protected function tearDown(): void
    {
        // Les photos envoyées par les tests vont dans public/media/specials : on les retire.
        if (static::$booted && ($key = $this->store()->photo()) !== null) {
            static::getContainer()->get(PhotoStorageInterface::class)->delete(PhotoKind::Special, $key);
        }
        if ($this->tmp !== null) {
            (new Filesystem())->remove($this->tmp);
        }
        parent::tearDown();
    }

    private function store(): SpecialStoreInterface
    {
        return static::getContainer()->get(SpecialStoreInterface::class);
    }

    /** @param array<string, mixed> $values */
    private function submit(KernelBrowser $client, array $values, array $files = []): void
    {
        $client->request('GET', '/admin/pizza-du-moment');
        $form = $client->getCrawler()->filter('form[data-special-form]')->form();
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

    private function photo(int $width = 1600, int $height = 1200): UploadedFile
    {
        $this->tmp ??= sys_get_temp_dir() . '/giulia-special-' . bin2hex(random_bytes(4));
        $path = (new Images($this->tmp))->jpeg('envoi', $width, $height);

        return new UploadedFile($path, 'IMG_5012.JPG', 'image/jpeg', test: true);
    }

    public function test_the_screen_is_reserved_linked_from_the_menu_and_prefilled(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/pizza-du-moment');
        self::assertResponseRedirects('/admin/connexion');
        self::ensureKernelShutdown();

        $client = $this->loggedIn();
        $this->submit($client, ['active' => true, 'name' => 'L’Anatra', 'price' => '16,90', 'period' => 'Alerte au banger', 'ingredients' => ['Crème', 'Noix']]);
        $client->request('GET', '/admin/pizza-du-moment');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Pizza du moment');
        self::assertSelectorExists('.ui-sidebar a[href="/admin/pizza-du-moment"][aria-current="page"]');
        self::assertSelectorTextContains('.ui-page-head .ui-badge', 'En ligne');
        self::assertInputValueSame('price', '16,90');
        self::assertSelectorTextContains('#accroche-count', '16/40');
        self::assertSelectorCount(2, '[data-itemlist] input[name="ingredients[]"]');
        self::assertSelectorExists('label.ui-dropzone[for="photo"]');
    }

    public function test_saving_traces_the_special_and_shows_a_toast_with_the_site_link(): void
    {
        $client = $this->loggedIn();

        $this->submit($client, ['active' => true, 'name' => 'Tartufata', 'price' => '17.5', 'period' => '', 'pitch' => 'Truffe.', 'ingredients' => ['Crème de truffe', '', 'Champignons'], 'tags' => ['veg']]);

        self::assertResponseRedirects('/admin/pizza-du-moment');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Pizza du moment enregistrée.');
        self::assertSelectorExists('[data-toast] a[href="/"]');
        $s = $this->store()->load();
        self::assertSame('Tartufata', $s->name);
        self::assertSame(1750, $s->priceCents);
        self::assertSame(['Crème de truffe', 'Champignons'], $s->ingredients);
        self::assertSame('veg', $s->tags[0]->value);
        self::assertNull($s->period);
    }

    public function test_an_unreadable_price_is_refused_next_to_the_field(): void
    {
        $client = $this->loggedIn();
        $this->submit($client, ['active' => true, 'name' => 'Avant', 'price' => '12', 'ingredients' => ['Tomate']]);

        $this->submit($client, ['name' => 'Après', 'price' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error="special"]', '1 champ à corriger.');
        self::assertSelectorTextContains('#price-err', 'Saisissez un prix, par exemple 16,90.');
        self::assertSelectorExists('#prix[aria-invalid="true"][aria-describedby="price-err"]');
        self::assertInputValueSame('name', 'Après');
        self::assertSame('Avant', $this->store()->load()->name);
    }

    public function test_an_active_special_needs_an_ingredient_and_a_draft_does_not(): void
    {
        $client = $this->loggedIn();

        $this->submit($client, ['active' => true, 'name' => 'Vide', 'price' => '10', 'ingredients' => ['  ']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#ingredients-err', 'au moins un ingrédient');

        $this->submit($client, ['active' => false, 'name' => 'Brouillon', 'price' => '10', 'ingredients' => []]);
        self::assertResponseRedirects('/admin/pizza-du-moment');
        $client->followRedirect();
        self::assertSelectorTextContains('.ui-page-head .ui-badge', 'Masquée');
        self::assertSelectorTextContains('[data-active-help]', 'Les informations restent enregistrées ici.');
        self::assertFalse($this->store()->load()->active);
    }

    public function test_an_accroche_longer_than_40_characters_is_refused(): void
    {
        $client = $this->loggedIn();

        $this->submit($client, ['active' => true, 'name' => 'A', 'price' => '10', 'period' => str_repeat('a', 41), 'ingredients' => ['B']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#period-err', 'L’accroche ne peut pas dépasser 40 caractères.');
    }

    public function test_a_photo_is_stored_in_4_3_then_removed(): void
    {
        $client = $this->loggedIn();

        $this->submit($client, ['active' => true, 'name' => 'L’Anatra', 'price' => '16,90', 'ingredients' => ['Canard']], ['photo' => $this->photo()]);

        self::assertResponseRedirects('/admin/pizza-du-moment');
        $key = $this->store()->photo();
        self::assertMatchesRegularExpression('/^l-anatra-[0-9a-f]{8}$/', $key);
        $storage = static::getContainer()->get(PhotoStorageInterface::class);
        self::assertTrue($storage->exists(PhotoKind::Special, $key));
        $file = static::getContainer()->getParameter('kernel.project_dir') . "/public/media/specials/$key.webp";
        self::assertSame([1000, 750], array_slice(getimagesize($file), 0, 2));
        $client->followRedirect();
        self::assertSelectorExists('[data-photo-current] img[src*="/media/specials/' . $key . '.webp"]');
        self::assertSelectorTextContains('[data-sp-name]', 'L’Anatra');

        // Remplacer : la nouvelle prend la place, l'ancienne est effacée.
        $this->submit($client, [], ['photo' => $this->photo(2000, 1500)]);
        $first = $key;
        $key = $this->store()->photo();
        self::assertNotSame($first, $key);
        self::assertFalse($storage->exists(PhotoKind::Special, $first));

        $this->submit($client, ['remove_photo' => true]);

        self::assertResponseRedirects('/admin/pizza-du-moment');
        self::assertNull($this->store()->photo());
        self::assertFalse($storage->exists(PhotoKind::Special, $key));
    }

    public function test_a_rejected_photo_keeps_the_texts_and_says_so(): void
    {
        $client = $this->loggedIn();
        $this->tmp = sys_get_temp_dir() . '/giulia-special-' . bin2hex(random_bytes(4));
        $text = new UploadedFile((new Images($this->tmp))->text('pas-une-photo'), 'menu.jpg', 'image/jpeg', test: true);

        $this->submit($client, ['active' => true, 'name' => 'Texte gardé', 'price' => '10', 'ingredients' => ['B']], ['photo' => $text]);

        self::assertResponseRedirects('/admin/pizza-du-moment');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Pizza du moment enregistrée, mais pas la photo');
        self::assertSame('Texte gardé', $this->store()->load()->name);
        self::assertNull($this->store()->photo());
    }

    public function test_a_post_emptied_by_post_max_size_explains_itself(): void
    {
        $client = $this->loggedIn();

        $client->request('POST', '/admin/pizza-du-moment', server: ['CONTENT_LENGTH' => '60000000']);

        self::assertResponseRedirects('/admin/pizza-du-moment');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Photo trop lourde : rien n’a été enregistré.');
    }

    public function test_a_forged_request_without_token_changes_nothing(): void
    {
        $client = $this->loggedIn();
        $before = $this->store()->load();

        $client->request('POST', '/admin/pizza-du-moment', ['active' => '1', 'name' => 'Pirate', 'price' => '1', 'ingredients' => ['x']]);

        self::assertResponseRedirects('/admin/pizza-du-moment');
        self::assertEquals($before, $this->store()->load());
    }

    /** @return iterable<string, array{string, ?int}> */
    public static function prices(): iterable
    {
        yield 'virgule' => ['16,90', 1690];
        yield 'point' => ['16.9', 1690];
        yield 'entier' => ['16', 1600];
        yield 'avec euro et espace' => ['16,90 €', 1690];
        yield 'vide' => ['', null];
        yield 'zéro' => ['0', null];
        yield 'lettres' => ['seize', null];
        yield 'trois décimales' => ['16,905', null];
    }

    #[DataProvider('prices')]
    public function test_prices_are_read_the_french_way(string $typed, ?int $cents): void
    {
        self::assertSame($cents, SpecialController::cents($typed));
    }
}
