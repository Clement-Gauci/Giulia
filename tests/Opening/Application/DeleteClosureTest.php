<?php
namespace App\Tests\Opening\Application;

use App\Access\Domain\EmailAddress;
use App\Opening\Application\DeleteClosure;
use App\Opening\Domain\ClosureNotFound;
use App\Tests\Opening\Support\InMemoryClosureStore;
use PHPUnit\Framework\TestCase;

final class DeleteClosureTest extends TestCase
{
    public function test_it_deletes_a_closure(): void
    {
        $store = new InMemoryClosureStore();
        $id = $store->add('2026-12-24', '2026-12-26');

        (new DeleteClosure($store))($id, EmailAddress::fromString('gerant@example.test'));

        self::assertSame([], $store->all());
    }

    public function test_deleting_a_missing_closure_is_reported(): void
    {
        $this->expectException(ClosureNotFound::class);
        (new DeleteClosure(new InMemoryClosureStore()))(42, EmailAddress::fromString('gerant@example.test'));
    }
}
