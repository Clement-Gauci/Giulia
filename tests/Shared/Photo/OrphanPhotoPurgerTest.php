<?php
namespace App\Tests\Shared\Photo;

use App\Menu\Infrastructure\Doctrine\MonthlySpecialEntity;
use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\ProcessedPhoto;
use App\Shared\Infrastructure\Photo\FilesystemPhotoStorage;
use App\Shared\Infrastructure\Photo\OrphanPhotoPurger;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use Doctrine\DBAL\Connection;
use Symfony\Component\Filesystem\Filesystem;

final class OrphanPhotoPurgerTest extends DatabaseTestCase
{
    private string $root;
    private FilesystemPhotoStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
        $this->root = sys_get_temp_dir() . '/giulia-orphans-' . bin2hex(random_bytes(4));
        $this->storage = new FilesystemPhotoStorage($this->root);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
        parent::tearDown();
    }

    private function photo(PhotoKind $kind, string $key, string $age): void
    {
        $this->storage->save($kind, $key, new ProcessedPhoto('a', $kind === PhotoKind::Pizza ? 'b' : null, 'c'));
        foreach (glob(sprintf('%s/%s/%s*', $this->root, $kind->value, $key)) as $file) {
            touch($file, (new \DateTimeImmutable($age))->getTimestamp());
        }
    }

    public function test_only_old_unused_photos_are_removed(): void
    {
        $this->em->getConnection()->executeStatement("UPDATE pizza SET photo = 'margherita-aaaaaaaa' WHERE slug = 'margherita'");
        $this->em->find(MonthlySpecialEntity::class, MonthlySpecialEntity::ID)->photo = 'anatra-bbbbbbbb';
        $this->em->flush();

        $this->photo(PhotoKind::Pizza, 'margherita-aaaaaaaa', '-10 days');  // utilisée
        $this->photo(PhotoKind::Pizza, 'regina-cccccccc', '-10 days');      // orpheline ancienne
        $this->photo(PhotoKind::Pizza, 'diavola-dddddddd', '-1 hour');      // orpheline récente
        $this->photo(PhotoKind::Special, 'anatra-bbbbbbbb', '-10 days');    // utilisée
        $this->photo(PhotoKind::Special, 'fresca-eeeeeeee', '-3 days');     // orpheline ancienne

        $purged = (new OrphanPhotoPurger($this->storage, self::getContainer()->get(Connection::class)))->purge(new \DateTimeImmutable());

        self::assertSame(2, $purged);
        self::assertTrue($this->storage->exists(PhotoKind::Pizza, 'margherita-aaaaaaaa'));
        self::assertFalse($this->storage->exists(PhotoKind::Pizza, 'regina-cccccccc'));
        self::assertTrue($this->storage->exists(PhotoKind::Pizza, 'diavola-dddddddd'));
        self::assertTrue($this->storage->exists(PhotoKind::Special, 'anatra-bbbbbbbb'));
        self::assertFalse($this->storage->exists(PhotoKind::Special, 'fresca-eeeeeeee'));
    }
}
