<?php
namespace App\Tests\Access\Domain;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\InvalidEmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmailAddressTest extends TestCase
{
    public function test_it_is_trimmed_and_lowercased(): void
    {
        self::assertSame('hello@giulia-pizza-gorges.fr', EmailAddress::fromString('  Hello@Giulia-Pizza-Gorges.FR ')->value);
    }

    public function test_two_spellings_of_the_same_address_are_equal(): void
    {
        self::assertTrue(EmailAddress::fromString('Marco@Exemple.fr')->equals(EmailAddress::fromString('marco@exemple.fr')));
    }

    #[DataProvider('invalid')]
    public function test_an_incomplete_address_is_rejected(string $raw): void
    {
        $this->expectException(InvalidEmailAddress::class);
        EmailAddress::fromString($raw);
    }

    /** @return iterable<array{string}> */
    public static function invalid(): iterable
    {
        yield 'vide' => [''];
        yield 'sans domaine' => ['marco@'];
        yield 'sans arobase' => ['marco.exemple.fr'];
        yield 'domaine incomplet' => ['marco@exemple.'];
    }
}
