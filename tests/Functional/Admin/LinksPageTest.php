<?php

namespace App\Tests\Functional\Admin;

use App\Shared\Domain\SiteSettingsStoreInterface;
use App\Tests\Support\AdminTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class LinksPageTest extends AdminTestCase
{
    /** @return array<string, mixed> */
    private function values(KernelBrowser $client): array
    {
        $client->request('GET', '/admin/liens');

        return $client->getCrawler()->filter('form[data-links-form]')->form()->getPhpValues();
    }

    private function settings()
    {
        return static::getContainer()->get(SiteSettingsStoreInterface::class)->load();
    }

    public function test_every_link_has_its_switch_its_field_and_a_test_link(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/liens');
        self::assertResponseRedirects('/admin/connexion');
        self::ensureKernelShutdown();

        $client = $this->loggedIn();
        $client->request('GET', '/admin/liens');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.ui-sidebar a[href="/admin/liens"][aria-current="page"]');
        self::assertSelectorExists('input[role="switch"][name="order_active"][aria-label="Afficher Lien de commande sur le site"]');
        self::assertSelectorExists('a.ui-test[target="_blank"][rel="noopener"][href^="https://"]');
        self::assertInputValueSame('phone', $this->settings()->phone);
        self::assertInputValueSame('director', $this->settings()->publicationDirector);
        self::assertSelectorExists('[data-no-order][hidden]');
    }

    public function test_hiding_order_and_phone_warns_but_saves_and_keeps_the_addresses(): void
    {
        $client = $this->loggedIn();
        $post = $this->values($client);
        $order = $post['order_url'];
        unset($post['order_active'], $post['phone_active']);

        $client->request('POST', '/admin/liens', $post);

        self::assertResponseRedirects('/admin/liens');
        $client->followRedirect();
        self::assertSelectorTextContains('[data-toast]', 'Liens enregistrés.');
        self::assertSelectorNotExists('[data-no-order][hidden]');
        self::assertSelectorTextContains('[data-no-order]', 'Plus aucun moyen de commander n’apparaîtra sur le site.');
        self::assertSelectorExists('.ui-linkrow.is-off [name="order_url"]');
        $s = $this->settings();
        self::assertFalse($s->orderActive);
        self::assertFalse($s->phoneActive);
        self::assertSame($order, $s->orderUrl);
    }

    public function test_a_wrong_domain_is_refused_under_its_field(): void
    {
        $client = $this->loggedIn();
        $before = $this->settings()->googleReviewsUrl;
        $post = $this->values($client);
        $post['reviews_url'] = 'https://exemple.fr/avis';

        $client->request('POST', '/admin/liens', $post);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error="links"]', '1 lien à corriger.');
        self::assertSelectorTextContains('#reviews-err', 'Ce lien ne mène pas à Google. Copiez le lien « Partager le formulaire d’avis » depuis votre fiche Google.');
        self::assertSelectorExists('input[name="reviews_url"][aria-invalid="true"]');
        self::assertSame($before, $this->settings()->googleReviewsUrl);
    }

    public function test_phone_email_and_director_can_never_be_emptied(): void
    {
        $client = $this->loggedIn();
        foreach (['phone' => 'Téléphone invalide', 'email' => 'Courriel invalide', 'director' => 'directeur de la publication est obligatoire'] as $field => $message) {
            $post = $this->values($client);
            $post[$field] = '';
            unset($post[$field . '_active']);

            $client->request('POST', '/admin/liens', $post);

            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains("#$field-err", $message);
        }
    }

    public function test_a_hidden_link_may_stay_empty_and_the_director_is_saved(): void
    {
        $client = $this->loggedIn();
        $post = $this->values($client);
        $post['directions_url'] = '';
        unset($post['directions_active']);
        $post['director'] = 'Marco Rossi';

        $client->request('POST', '/admin/liens', $post);

        self::assertResponseRedirects('/admin/liens');
        self::assertSame('Marco Rossi', $this->settings()->publicationDirector);
        self::assertFalse($this->settings()->directionsActive);
    }

    public function test_a_forged_request_changes_nothing(): void
    {
        $client = $this->loggedIn();
        $post = $this->values($client);
        $post['director'] = 'Pirate';
        unset($post['_token']);

        $client->request('POST', '/admin/liens', $post);

        self::assertResponseRedirects('/admin/liens');
        self::assertNotSame('Pirate', $this->settings()->publicationDirector);
    }
}
