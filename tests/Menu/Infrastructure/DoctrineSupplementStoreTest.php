<?php
namespace App\Tests\Menu\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Menu\Application\SaveSupplements;
use App\Menu\Application\SupplementInput;
use App\Menu\Domain\SupplementsRejected;
use App\Menu\Infrastructure\Doctrine\DoctrineSupplementRepository;
use App\Menu\Infrastructure\Doctrine\SupplementEntity;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;

final class DoctrineSupplementStoreTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
    }

    private function save(): SaveSupplements
    {
        return new SaveSupplements(new DoctrineSupplementRepository($this->em), new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris'))));
    }

    private function by(): EmailAddress
    {
        return EmailAddress::fromString('gerant@example.test');
    }

    public function test_the_container_wires_the_dashboard_action(): void
    {
        self::assertInstanceOf(SaveSupplements::class, self::getContainer()->get(SaveSupplements::class));
    }

    public function test_the_imported_list_is_readable_for_the_screen(): void
    {
        $lines = (new DoctrineSupplementRepository($this->em))->lines();

        self::assertSame(['Œuf', 'Légumes', 'Fromages', 'Viandes', 'Burrata'], array_map(static fn ($l) => $l->name, $lines));
        self::assertSame(150, $lines[0]->priceCents);
    }

    /** Reprise : les 3 listes à l'identique, Œuf et Burrata sans élément. */
    public function test_the_imported_lists_keep_exactly_their_items(): void
    {
        $items = array_map(static fn ($l) => $l->items, (new DoctrineSupplementRepository($this->em))->lines());

        self::assertSame([
            [],
            ['champignons', 'olives taggiasche', 'pommes de terre cuisinées', 'tomates séchées'],
            ['gorgonzola', 'chèvre cendré', 'taleggio', 'scamorza fumée', 'stracciatella'],
            ['jambon', 'jambon de Parme', 'spianata piquante', 'poulet', 'guanciale', 'boulettes de bœuf cuisinées'],
            [],
        ], $items);
    }

    /** L'ancienne colonne detail reste à jour : un retour à la version précédente du code ne casse rien. */
    public function test_the_legacy_detail_column_mirrors_the_items(): void
    {
        ($this->save())([new SupplementInput('Légumes', 200, ['champignons', 'olives'])], $this->by());
        $this->em->clear();

        self::assertSame('champignons · olives', $this->em->getRepository(SupplementEntity::class)->findAll()[0]->detail);
    }

    public function test_the_list_is_replaced_in_order_traced_and_shown_publicly(): void
    {
        ($this->save())([
            new SupplementInput('Burrata', 450),
            new SupplementInput(' Truffe ', 600, [' râpée ', 'en copeaux']),
        ], $this->by());
        $this->em->clear();

        $public = (new DoctrineSupplementRepository($this->em))->all();
        self::assertSame(['Burrata', 'Truffe'], array_map(static fn ($s) => $s->name(), $public));
        self::assertSame(['râpée', 'en copeaux'], $public[1]->items());
        self::assertSame('gerant@example.test', $this->em->getRepository(SupplementEntity::class)->findAll()[0]->updatedBy);
    }

    public function test_an_empty_list_is_allowed(): void
    {
        ($this->save())([], $this->by());

        self::assertSame([], (new DoctrineSupplementRepository($this->em))->all());
    }

    /** @return iterable<string, array{list<SupplementInput>, string}> */
    public static function refusals(): iterable
    {
        yield 'nom vide' => [[new SupplementInput(' ', 100)], 'Chaque supplément a besoin d’un nom.'];
        yield 'prix nul' => [[new SupplementInput('Œuf', 0)], '« Œuf » : le prix doit être compris entre 0,01 € et 99,99 €.'];
        yield 'trop d’éléments' => [[new SupplementInput('Légumes', 200, array_map(static fn ($i) => "légume $i", range(1, 16)))], '« Légumes » : 15 éléments au plus.'];
        yield 'élément vide' => [[new SupplementInput('Légumes', 200, ['olives', '  '])], '« Légumes » : un élément est vide.'];
        yield 'élément trop long' => [[new SupplementInput('Légumes', 200, [str_repeat('a', 61)])], '« Légumes » : « aaaaaaaaaaaaaaaaaaaa… » dépasse 60 caractères.'];
        yield 'élément en double' => [[new SupplementInput('Légumes', 200, ['Olives', 'olives'])], '« Légumes » : « olives » figure deux fois.'];
        yield 'doublon' => [[new SupplementInput('Œuf', 100), new SupplementInput('œuf', 150)], '« œuf » figure deux fois dans la liste.'];
        yield 'trop nombreux' => [array_map(static fn ($i) => new SupplementInput("S$i", 100), range(1, 31)), '30 suppléments au maximum.'];
    }

    /** @param list<SupplementInput> $lines */
    #[DataProvider('refusals')]
    public function test_an_invalid_list_is_refused_and_the_current_one_kept(array $lines, string $message): void
    {
        try {
            ($this->save())($lines, $this->by());
            self::fail('Liste invalide acceptée.');
        } catch (SupplementsRejected $e) {
            self::assertSame($message, $e->getMessage());
        }
        $this->em->clear();

        self::assertCount(5, (new DoctrineSupplementRepository($this->em))->all());
    }
}
