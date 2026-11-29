<?php
namespace App\Tests\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Application\MonthlySpecialInput;
use App\Menu\Application\SaveMonthlySpecial;
use App\Menu\Domain\SpecialRejected;
use App\Menu\Domain\Tag;
use App\Tests\Menu\Support\InMemorySpecialStore;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\TestCase;

final class SaveMonthlySpecialTest extends TestCase
{
    private InMemorySpecialStore $store;
    private SaveMonthlySpecial $save;

    protected function setUp(): void
    {
        $this->store = new InMemorySpecialStore();
        $this->save = new SaveMonthlySpecial($this->store, new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris'))));
    }

    private function by(): EmailAddress
    {
        return EmailAddress::fromString('gerant@example.test');
    }

    /** @param array<string, mixed> $overrides */
    private function input(array $overrides = []): MonthlySpecialInput
    {
        $v = $overrides + [
            'active' => true, 'name' => 'L’Anatra', 'priceCents' => 1690, 'period' => 'Alerte au banger',
            'pitch' => 'Anatra, c’est « canard » en italien.', 'ingredients' => ['Crème onctueuse', 'Magret de canard fumé'], 'tags' => [],
        ];

        return new MonthlySpecialInput($v['active'], $v['name'], $v['priceCents'], $v['period'], $v['pitch'], $v['ingredients'], $v['tags']);
    }

    public function test_it_saves_the_special_and_traces_it(): void
    {
        ($this->save)($this->input(['name' => '  L’Anatra ', 'ingredients' => [' Crème ', '', '  ', 'Noix'], 'tags' => ['veg', 'spicy', 'veg']]), $this->by());

        $s = $this->store->saved;
        self::assertSame('L’Anatra', $s->name);
        self::assertSame(['Crème', 'Noix'], $s->ingredients);
        self::assertSame([Tag::Vegetarian, Tag::Spicy], $s->tags);
        self::assertSame(1690, $s->priceCents);
        self::assertSame('gerant@example.test', $this->store->by);
        self::assertSame('2026-11-25 12:00', $this->store->at->format('Y-m-d H:i'));
    }

    public function test_empty_optional_texts_become_null(): void
    {
        ($this->save)($this->input(['period' => '  ', 'pitch' => '']), $this->by());

        self::assertNull($this->store->saved->period);
        self::assertNull($this->store->saved->pitch);
    }

    public function test_an_accroche_of_40_characters_is_accepted(): void
    {
        ($this->save)($this->input(['period' => str_repeat('é', 40)]), $this->by());

        self::assertSame(40, mb_strlen($this->store->saved->period));
    }

    public function test_an_inactive_draft_may_have_no_ingredient(): void
    {
        ($this->save)($this->input(['active' => false, 'ingredients' => []]), $this->by());

        self::assertFalse($this->store->saved->active);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusals(): iterable
    {
        yield 'nom vide' => [['name' => '  '], 'Le nom de la pizza est obligatoire.'];
        yield 'nom trop long' => [['name' => str_repeat('a', 61)], 'Le nom ne peut pas dépasser 60 caractères.'];
        // 40 : elle tient au-dessus du nom dans la carte vedette de l'accueil.
        yield 'accroche trop longue' => [['period' => str_repeat('a', 41)], 'L’accroche ne peut pas dépasser 40 caractères.'];
        yield 'présentation trop longue' => [['pitch' => str_repeat('é', 401)], 'La présentation ne peut pas dépasser 400 caractères.'];
        yield 'prix nul' => [['priceCents' => 0], 'Le prix doit être compris entre 0,01 € et 999,99 €.'];
        yield 'prix aberrant' => [['priceCents' => 100000], 'Le prix doit être compris entre 0,01 € et 999,99 €.'];
        yield 'trop d’ingrédients' => [['ingredients' => array_fill(0, 13, 'Basilic')], '12 ingrédients au maximum.'];
        yield 'ingrédient trop long' => [['ingredients' => [str_repeat('a', 61)]], 'Chaque ingrédient ne peut pas dépasser 60 caractères.'];
        yield 'active sans ingrédient' => [['ingredients' => ['  ']], 'Une pizza du moment active a besoin d’au moins un ingrédient.'];
        yield 'étiquette inconnue' => [['tags' => ['halal']], 'Étiquette inconnue : « halal ».'];
    }

    /** @param array<string, mixed> $overrides */
    #[\PHPUnit\Framework\Attributes\DataProvider('refusals')]
    public function test_invalid_input_is_refused_with_a_readable_message(array $overrides, string $message): void
    {
        $this->expectException(SpecialRejected::class);
        $this->expectExceptionMessage($message);
        ($this->save)($this->input($overrides), $this->by());
    }
}
