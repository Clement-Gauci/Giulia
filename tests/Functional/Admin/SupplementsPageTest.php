<?php

namespace App\Tests\Functional\Admin;

use App\Menu\Domain\SupplementStoreInterface;
use App\Tests\Support\AdminTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class SupplementsPageTest extends AdminTestCase
{
    private function lines(): array
    {
        return array_map(static fn ($l) => [$l->name, $l->priceCents, $l->detail], static::getContainer()->get(SupplementStoreInterface::class)->lines());
    }

    private function token(KernelBrowser $client): string
    {
        $client->request('GET', '/admin/supplements');

        return (string) $client->getCrawler()->filter('input[name="_token"]')->attr('value');
    }

    public function test_the_list_is_editable_in_place(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/supplements');
        self::assertResponseRedirects('/admin/connexion');
        self::ensureKernelShutdown();

        $client = $this->loggedIn();
        $client->request('GET', '/admin/supplements');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.ui-sidebar a[href="/admin/supplements"][aria-current="page"]');
        $count = count($this->lines());
        // Les lignes actuelles, plus une ligne vide pour ajouter sans JavaScript.
        self::assertSelectorCount($count + 1, '[data-supp-rows] > [data-sort-item]');
        self::assertInputValueSame('supp[0][name]', $this->lines()[0][0]);
        self::assertSelectorExists('[data-sort-handle][aria-label^="Déplacer "]');
    }

    public function test_saving_a_new_order_a_change_an_addition_and_a_removal(): void
    {
        $client = $this->loggedIn();
        $token = $this->token($client);

        $client->request('POST', '/admin/supplements', ['_token' => $token, 'supp' => [
            ['name' => 'Burrata', 'price' => '4.5', 'detail' => ''],
            ['name' => 'Œuf', 'price' => '1,50', 'detail' => ''],
            ['name' => '', 'price' => '', 'detail' => ''],
            ['name' => 'Truffe', 'price' => '5', 'detail' => 'copeaux · crème'],
        ]]);

        self::assertResponseRedirects('/admin/supplements');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Suppléments enregistrés.');
        self::assertSame([['Burrata', 450, null], ['Œuf', 150, null], ['Truffe', 500, 'copeaux · crème']], $this->lines());
    }

    public function test_missing_name_and_bad_price_are_refused_under_their_fields(): void
    {
        $client = $this->loggedIn();
        $before = $this->lines();
        $token = $this->token($client);

        $client->request('POST', '/admin/supplements', ['_token' => $token, 'supp' => [
            ['name' => 'Œuf', 'price' => 'gratuit', 'detail' => ''],
            ['name' => '', 'price' => '2', 'detail' => 'sans nom'],
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error="supplements"]', '2 champs à corriger.');
        self::assertSelectorTextContains('#s0-price-err', 'Saisissez un prix, par exemple 2,50.');
        self::assertSelectorTextContains('#s1-name-err', 'Saisissez le nom du supplément.');
        self::assertSelectorExists('input[name="supp[0][price]"][aria-invalid="true"]');
        self::assertInputValueSame('supp[0][price]', 'gratuit');
        self::assertSame($before, $this->lines());
    }

    public function test_a_duplicate_is_refused_by_the_business_rules(): void
    {
        $client = $this->loggedIn();
        $token = $this->token($client);

        $client->request('POST', '/admin/supplements', ['_token' => $token, 'supp' => [
            ['name' => 'Œuf', 'price' => '1', 'detail' => ''],
            ['name' => 'œuf', 'price' => '2', 'detail' => ''],
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('[data-error="supplements"]');
    }

    public function test_an_empty_list_is_allowed(): void
    {
        $client = $this->loggedIn();
        $token = $this->token($client);

        $client->request('POST', '/admin/supplements', ['_token' => $token]);

        self::assertResponseRedirects('/admin/supplements');
        self::assertSame([], $this->lines());
    }

    public function test_a_forged_request_changes_nothing(): void
    {
        $client = $this->loggedIn();
        $before = $this->lines();

        $client->request('POST', '/admin/supplements', ['supp' => [['name' => 'Pirate', 'price' => '1']]]);

        self::assertResponseRedirects('/admin/supplements');
        self::assertSame($before, $this->lines());
    }
}
