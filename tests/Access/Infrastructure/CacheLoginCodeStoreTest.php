<?php
namespace App\Tests\Access\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginCode;
use App\Access\Infrastructure\CacheLoginCodeStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class CacheLoginCodeStoreTest extends TestCase
{
    public function test_one_code_per_address(): void
    {
        $store = new CacheLoginCodeStore(new ArrayAdapter());
        $marco = EmailAddress::fromString('marco@exemple.fr');
        $anna = EmailAddress::fromString('anna@exemple.fr');
        $now = new \DateTimeImmutable();

        $store->save(LoginCode::issue($marco, '204815', $now));
        $store->save(LoginCode::issue($anna, '111111', $now));
        $store->save(LoginCode::issue($marco, '318264', $now));

        self::assertTrue($store->find($marco)?->matches('318264'));
        self::assertTrue($store->find($anna)?->matches('111111'));

        $store->remove($marco);
        self::assertNull($store->find($marco));
    }

    public function test_the_entry_disappears_with_the_code(): void
    {
        $store = new CacheLoginCodeStore(new ArrayAdapter());
        $marco = EmailAddress::fromString('marco@exemple.fr');

        $store->save(LoginCode::issue($marco, '204815', new \DateTimeImmutable('-11 minutes')));

        self::assertNull($store->find($marco));
    }
}
