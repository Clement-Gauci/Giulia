<?php
namespace App\Tests\Shared\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Shared\Application\SaveSiteSettings;
use App\Shared\Application\SiteSettingsInput;
use App\Shared\Domain\SiteSettingsRejected;
use App\Shared\Infrastructure\Doctrine\DoctrineSiteSettingsStore;
use App\Shared\Infrastructure\Doctrine\SiteSettingsEntity;
use App\Shared\Infrastructure\EstablishmentRepository;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;

final class DoctrineSiteSettingsStoreTest extends DatabaseTestCase
{
    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
        $this->clock = new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris')));
    }

    /** @param array<string, mixed> $o */
    private static function input(array $o = []): SiteSettingsInput
    {
        $v = $o + [
            'phone' => '02 85 52 87 42', 'email' => 'hello@giulia-pizza-gorges.fr', 'director' => 'Clément GAUCI',
            'order' => 'https://giuliapizzas.foxorders.com/carte', 'directions' => 'https://www.google.com/maps/dir/?api=1&destination=47.1,-1.3',
            'reviews' => 'https://search.google.com/local/writereview?placeid=X', 'whatsapp' => 'https://chat.whatsapp.com/ABC',
            'orderActive' => true, 'whatsappActive' => true,
            'social' => [['label' => 'Instagram', 'url' => 'https://www.instagram.com/giulia/', 'icon' => 'instagram', 'active' => true]],
        ];

        return new SiteSettingsInput($v['phone'], $v['email'], $v['director'], $v['order'], $v['directions'], $v['reviews'], $v['whatsapp'],
            orderActive: $v['orderActive'], whatsappActive: $v['whatsappActive'], socialLinks: $v['social']);
    }

    private function save(SiteSettingsInput $input): void
    {
        (new SaveSiteSettings(new DoctrineSiteSettingsStore($this->em), $this->clock))($input, EmailAddress::fromString('gerant@example.test'));
    }

    public function test_the_container_wires_the_dashboard_action(): void
    {
        self::assertInstanceOf(SaveSiteSettings::class, self::getContainer()->get(SaveSiteSettings::class));
    }

    public function test_the_imported_settings_are_readable_for_the_screen(): void
    {
        $s = (new DoctrineSiteSettingsStore($this->em))->load();

        self::assertSame('02 85 52 87 42', $s->phone);
        self::assertSame('+33285528742', $s->phoneHref);
        self::assertSame('Clément GAUCI', $s->publicationDirector);
        self::assertSame(['Instagram', 'Facebook'], array_map(static fn ($l) => $l->label, $s->socialLinks));
    }

    public function test_saving_normalises_the_phone_traces_and_reaches_the_public_site(): void
    {
        $this->save(self::input(['phone' => '+33 6 12 34 56 78', 'email' => ' Contact@Giulia.FR ', 'whatsapp' => '', 'whatsappActive' => false]));
        $this->em->clear();

        $row = $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID);
        self::assertSame('06 12 34 56 78', $row->phone);
        self::assertSame('+33612345678', $row->phoneHref);
        self::assertSame('contact@giulia.fr', $row->email);
        self::assertSame('gerant@example.test', $row->updatedBy);

        $e = (new EstablishmentRepository(self::getContainer()->getParameter('kernel.project_dir') . '/config/giulia/establishment.yaml', $this->em, $this->clock))->get();
        self::assertNull($e->whatsappUrl());
        self::assertSame(['Instagram'], array_map(static fn ($l) => $l->label(), $e->socialLinks()));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusals(): iterable
    {
        yield 'téléphone vide' => [['phone' => ''], 'Téléphone invalide : 10 chiffres, par exemple 02 85 52 87 42. Il est obligatoire (mentions légales), même s’il n’est pas affiché.'];
        yield 'courriel invalide' => [['email' => 'giulia'], 'Courriel invalide : il est obligatoire (mentions légales), même s’il n’est pas affiché.'];
        yield 'directeur vide' => [['director' => ' '], 'Le directeur de la publication est obligatoire (120 caractères au plus).'];
        yield 'http' => [['order' => 'http://giuliapizzas.foxorders.com/'], 'Commande en ligne : l’adresse doit commencer par https:// (copiez-la depuis la barre d’adresse).'];
        yield 'commande active sans adresse' => [['order' => ''], 'Commande en ligne : adresse obligatoire (ou désactivez ce lien).'];
        yield 'mauvais domaine WhatsApp' => [['whatsapp' => 'https://wa.me/123'], 'Groupe WhatsApp : l’adresse doit mener à chat.whatsapp.com.'];
        yield 'mauvais domaine avis' => [['reviews' => 'https://avis-truques.example/giulia'], 'Avis Google : l’adresse doit mener à google.com ou google.fr ou g.page ou goo.gl ou app.goo.gl.'];
        yield 'Instagram ailleurs' => [['social' => [['label' => 'Instagram', 'url' => 'https://example.com/x', 'icon' => 'instagram', 'active' => true]]], 'Instagram : l’adresse doit mener à instagram.com.'];
        yield 'domaine piège' => [['whatsapp' => 'https://chat.whatsapp.com.evil.example/x'], 'Groupe WhatsApp : l’adresse doit mener à chat.whatsapp.com.'];
    }

    /** @param array<string, mixed> $o */
    #[DataProvider('refusals')]
    public function test_invalid_settings_are_refused_and_the_current_ones_kept(array $o, string $message): void
    {
        try {
            $this->save(self::input($o));
            self::fail('Saisie invalide acceptée.');
        } catch (SiteSettingsRejected $e) {
            self::assertSame($message, $e->getMessage());
        }
        $this->em->clear();

        self::assertSame('02 85 52 87 42', $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)->phone);
    }

    public function test_a_disabled_link_may_stay_empty(): void
    {
        $this->save(self::input(['order' => '', 'orderActive' => false]));
        $this->em->clear();

        self::assertSame('', $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)->orderUrl);
    }
}
