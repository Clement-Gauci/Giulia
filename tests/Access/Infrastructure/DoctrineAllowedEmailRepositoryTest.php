<?php
namespace App\Tests\Access\Infrastructure;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;
use App\Tests\Support\DatabaseTestCase;

final class DoctrineAllowedEmailRepositoryTest extends DatabaseTestCase
{
    private AllowedEmailRepositoryInterface $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(AllowedEmailRepositoryInterface::class);
    }

    private static function email(string $email): EmailAddress
    {
        return EmailAddress::fromString($email);
    }

    public function test_an_added_address_is_allowed(): void
    {
        self::assertFalse($this->repository->contains(self::email('hello@giulia-pizza-gorges.fr')));

        self::assertTrue($this->repository->add(self::email('Hello@Giulia-Pizza-Gorges.fr')));
        $this->em->clear();

        self::assertTrue($this->repository->contains(self::email('hello@giulia-pizza-gorges.fr')));
    }

    public function test_adding_twice_is_harmless(): void
    {
        $this->repository->add(self::email('hello@giulia-pizza-gorges.fr'));

        self::assertFalse($this->repository->add(self::email('hello@giulia-pizza-gorges.fr')));
        self::assertCount(1, $this->repository->all());
    }

    public function test_a_removed_address_is_no_longer_allowed(): void
    {
        $this->repository->add(self::email('marco@exemple.fr'));

        self::assertTrue($this->repository->remove(self::email('marco@exemple.fr')));
        self::assertFalse($this->repository->contains(self::email('marco@exemple.fr')));
        self::assertFalse($this->repository->remove(self::email('marco@exemple.fr')));
    }

    public function test_addresses_are_listed_alphabetically(): void
    {
        $this->repository->add(self::email('marco@exemple.fr'));
        $this->repository->add(self::email('hello@giulia-pizza-gorges.fr'));
        $this->repository->add(self::email('anna@exemple.fr'));

        self::assertSame(
            ['anna@exemple.fr', 'hello@giulia-pizza-gorges.fr', 'marco@exemple.fr'],
            array_map(static fn (EmailAddress $e) => $e->value, $this->repository->all()),
        );
    }
}
