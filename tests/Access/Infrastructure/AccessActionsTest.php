<?php
namespace App\Tests\Access\Infrastructure;

use App\Access\Application\AddAccess;
use App\Access\Application\RemoveAccess;
use App\Access\Domain\AccessRejected;
use App\Access\Domain\EmailAddress;
use App\Access\Infrastructure\Doctrine\DoctrineAllowedEmailRepository;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FrozenClock;

final class AccessActionsTest extends DatabaseTestCase
{
    private DoctrineAllowedEmailRepository $repo;
    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris')));
        $this->repo = new DoctrineAllowedEmailRepository($this->em, $this->clock);
        $this->repo->add(EmailAddress::fromString('gerant@example.test'));
    }

    private function me(): EmailAddress
    {
        return EmailAddress::fromString('gerant@example.test');
    }

    public function add(string $email): EmailAddress
    {
        return (new AddAccess($this->repo, $this->clock))($email, $this->me());
    }

    public function remove(string $email): void
    {
        (new RemoveAccess($this->repo))($email, $this->me());
    }

    public function test_the_container_wires_the_dashboard_actions(): void
    {
        self::assertInstanceOf(AddAccess::class, self::getContainer()->get(AddAccess::class));
        self::assertInstanceOf(RemoveAccess::class, self::getContainer()->get(RemoveAccess::class));
    }

    public function test_an_address_is_added_normalised_and_traced_then_can_log_in(): void
    {
        self::assertSame('associee@example.test', $this->add('  Associee@Example.TEST ')->value);

        $entry = array_values(array_filter($this->repo->entries(), static fn ($e) => $e->email->value === 'associee@example.test'))[0];
        self::assertSame('gerant@example.test', $entry->addedBy);
        self::assertSame('2026-11-25 12:00', $entry->addedAt->format('Y-m-d H:i'));
        self::assertTrue($this->repo->contains(EmailAddress::fromString('associee@example.test')));
    }

    public function test_an_address_is_removed_and_loses_access(): void
    {
        $this->add('associee@example.test');
        $this->remove('associee@example.test');

        self::assertFalse($this->repo->contains(EmailAddress::fromString('associee@example.test')));
    }

    /** @return iterable<string, array{callable(self): void, string}> */
    public static function refusals(): iterable
    {
        yield 'adresse invalide' => [static fn (self $t) => $t->add('pas-une-adresse'), '« pas-une-adresse » n\'est pas une adresse e-mail valide.'];
        yield 'déjà autorisée' => [static fn (self $t) => $t->add('Gerant@example.test'), 'gerant@example.test a déjà accès au dashboard.'];
        yield 'soi-même' => [static function (self $t) { $t->add('autre@example.test'); $t->remove('gerant@example.test'); }, 'Vous ne pouvez pas retirer votre propre accès : demandez-le à une autre personne autorisée.'];
        yield 'inconnue' => [static fn (self $t) => $t->remove('inconnue@example.test'), 'inconnue@example.test n’a déjà plus accès.'];
        yield 'plafond' => [static function (self $t) { for ($i = 1; $i < AddAccess::MAX_ACCESSES; ++$i) { $t->add("a$i@example.test"); } $t->add('une-de-trop@example.test'); }, '20 adresses au maximum : retirez-en une avant d’en ajouter une autre.'];
    }

    /** @param callable(self): void $action */
    #[\PHPUnit\Framework\Attributes\DataProvider('refusals')]
    public function test_refusals_have_a_readable_message(callable $action, string $message): void
    {
        $this->expectException(AccessRejected::class);
        $this->expectExceptionMessage($message);
        $action($this);
    }

    public function test_the_last_address_cannot_be_removed(): void
    {
        $this->add('autre@example.test');
        (new RemoveAccess($this->repo))('gerant@example.test', EmailAddress::fromString('autre@example.test'));

        $this->expectException(AccessRejected::class);
        $this->expectExceptionMessage('C’est la dernière adresse autorisée : ajoutez-en une autre avant de la retirer.');
        // Seule reste autre@ ; quelqu'un d'autre (session encore ouverte) tente de la retirer.
        (new RemoveAccess($this->repo))('autre@example.test', EmailAddress::fromString('gerant@example.test'));
    }
}
