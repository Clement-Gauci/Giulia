<?php

namespace App\Tests\Access\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Access\Infrastructure\BootstrapAllowedEmailRepository;
use App\Tests\Access\Support\InMemoryAllowedEmailRepository;
use PHPUnit\Framework\TestCase;

final class BootstrapAllowedEmailRepositoryTest extends TestCase
{
    private static function email(string $e): EmailAddress
    {
        return EmailAddress::fromString($e);
    }

    public function test_on_an_empty_list_the_bootstrap_address_is_registered_on_first_use(): void
    {
        $inner = new InMemoryAllowedEmailRepository();
        $repo = new BootstrapAllowedEmailRepository($inner, ' Hello@Giulia-Pizza-Gorges.fr ');

        self::assertTrue($repo->contains(self::email('hello@giulia-pizza-gorges.fr')));
        self::assertTrue($inner->contains(self::email('hello@giulia-pizza-gorges.fr')), 'Inscrite pour de bon.');
    }

    public function test_once_an_address_exists_the_variable_is_ignored(): void
    {
        $inner = new InMemoryAllowedEmailRepository('associe@exemple.fr');
        $repo = new BootstrapAllowedEmailRepository($inner, 'hello@giulia-pizza-gorges.fr');

        self::assertFalse($repo->contains(self::email('hello@giulia-pizza-gorges.fr')));
        self::assertCount(1, $inner->all());
    }

    public function test_another_address_is_never_admitted(): void
    {
        $repo = new BootstrapAllowedEmailRepository(new InMemoryAllowedEmailRepository(), 'hello@giulia-pizza-gorges.fr');

        self::assertFalse($repo->contains(self::email('pirate@exemple.fr')));
        self::assertSame([], $repo->all());
    }

    public function test_an_empty_or_invalid_variable_admits_nobody(): void
    {
        foreach (['', '   ', 'pas-une-adresse', null] as $value) {
            $repo = new BootstrapAllowedEmailRepository(new InMemoryAllowedEmailRepository(), $value);
            self::assertNull($repo->bootstrapEmail());
            self::assertFalse($repo->contains(self::email('hello@giulia-pizza-gorges.fr')));
        }
    }
}
