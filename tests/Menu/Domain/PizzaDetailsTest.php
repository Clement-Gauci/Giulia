<?php
namespace App\Tests\Menu\Domain;

use App\Menu\Domain\Allergen;
use App\Menu\Domain\PizzaDetails;
use App\Menu\Domain\PizzaRejected;
use App\Menu\Domain\Tag;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PizzaDetailsTest extends TestCase
{
    public function test_defaults_and_normalisation(): void
    {
        $d = new PizzaDetails(1, '  Regina ', 1390, [' Jambon ', '', 'Champignons'], ['veg', 'veg'], ['lait', 'gluten', 'lait']);

        self::assertSame('Regina', $d->name);
        self::assertSame(['Jambon', 'Champignons'], $d->ingredients);
        self::assertSame([Tag::Vegetarian], $d->tags);
        self::assertSame([Allergen::Gluten, Allergen::Milk], $d->allergens, 'ordre de l’annexe II, sans doublon');
        self::assertSame(33, $d->diameterCm);
        self::assertFalse($d->signature);
    }

    public function test_the_fourteen_inco_allergens_are_all_known(): void
    {
        self::assertCount(14, Allergen::cases());
        self::assertCount(14, (new PizzaDetails(1, 'Tout', 1000, ['a'], [], array_map(static fn (Allergen $a) => $a->value, Allergen::cases())))->allergens);
        self::assertSame('fruits à coque', Allergen::Nuts->label());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusals(): iterable
    {
        yield 'nom vide' => [['name' => ' '], 'Le nom de la pizza est obligatoire.'];
        yield 'nom trop long' => [['name' => str_repeat('a', 61)], 'Le nom ne peut pas dépasser 60 caractères.'];
        yield 'prix nul' => [['price' => 0], 'Le prix doit être compris entre 0,01 € et 999,99 €.'];
        yield 'sans ingrédient' => [['ingredients' => ['  ']], 'Une pizza a besoin d’au moins un ingrédient.'];
        yield 'trop d’ingrédients' => [['ingredients' => array_fill(0, 13, 'Basilic')], '12 ingrédients au maximum.'];
        yield 'ingrédient trop long' => [['ingredients' => [str_repeat('a', 61)]], 'Chaque ingrédient ne peut pas dépasser 60 caractères.'];
        yield 'étiquette inconnue' => [['tags' => ['halal']], 'Étiquette inconnue : « halal ».'];
        yield 'allergène inconnu' => [['allergens' => ['kiwi']], 'Allergène inconnu : « kiwi ».'];
        yield 'diamètre trop petit' => [['diameter' => 15], 'Le diamètre doit être compris entre 20 et 60 cm.'];
        yield 'diamètre trop grand' => [['diameter' => 61], 'Le diamètre doit être compris entre 20 et 60 cm.'];
    }

    /** @param array<string, mixed> $o */
    #[DataProvider('refusals')]
    public function test_invalid_details_are_refused(array $o, string $message): void
    {
        $this->expectException(PizzaRejected::class);
        $this->expectExceptionMessage($message);
        new PizzaDetails(1, $o['name'] ?? 'Regina', $o['price'] ?? 1390, $o['ingredients'] ?? ['Jambon'], $o['tags'] ?? [], $o['allergens'] ?? [], false, $o['diameter'] ?? null);
    }
}
