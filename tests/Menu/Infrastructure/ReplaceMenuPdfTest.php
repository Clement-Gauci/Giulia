<?php
namespace App\Tests\Menu\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Menu\Application\ReplaceMenuPdf;
use App\Menu\Domain\MenuPdfRejected;
use App\Menu\Infrastructure\FilesystemMenuPdfStore;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FrozenClock;
use Symfony\Component\Filesystem\Filesystem;

final class ReplaceMenuPdfTest extends DatabaseTestCase
{
    private string $dir;
    private FilesystemMenuPdfStore $store;
    private ReplaceMenuPdf $replace;

    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
        $this->dir = sys_get_temp_dir() . '/giulia-pdf-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir . '/menu.pdf', "%PDF-1.4 ancienne carte");
        $this->store = new FilesystemMenuPdfStore($this->dir . '/menu.pdf', $this->em);
        $this->replace = new ReplaceMenuPdf($this->store, new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris'))));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
        parent::tearDown();
    }

    private function upload(string $bytes): string
    {
        $path = $this->dir . '/envoi-' . bin2hex(random_bytes(3));
        file_put_contents($path, $bytes);

        return $path;
    }

    public function test_the_container_wires_the_dashboard_action(): void
    {
        self::assertInstanceOf(ReplaceMenuPdf::class, self::getContainer()->get(ReplaceMenuPdf::class));
    }

    public function test_a_pdf_replaces_the_menu_at_the_same_address_and_is_traced(): void
    {
        ($this->replace)($this->upload("%PDF-1.7 nouvelle carte"), EmailAddress::fromString('gerant@example.test'));

        self::assertSame("%PDF-1.7 nouvelle carte", file_get_contents($this->dir . '/menu.pdf'));
        self::assertSame([], glob($this->dir . '/*.part'));
        $info = $this->store->info();
        self::assertTrue($info->exists);
        self::assertSame(23, $info->bytes);
        self::assertSame('gerant@example.test', $info->updatedBy);
        self::assertSame('2026-11-25 12:00', $info->updatedAt->format('Y-m-d H:i'));
    }

    public function test_the_title_chosen_by_canva_is_replaced_by_a_fixed_one(): void
    {
        $canva = PdfTitleTest::pdf('Votre texte de paragraphe');
        ($this->replace)($this->upload($canva), EmailAddress::fromString('gerant@example.test'));

        $saved = (string) file_get_contents($this->dir . '/menu.pdf');
        self::assertStringStartsWith($canva, $saved, 'La carte d’origine reste intacte.');
        self::assertSame('La carte Giulia', PdfTitleTest::titleOf($saved));
    }

    public function test_a_file_that_is_not_a_pdf_is_refused_whatever_its_name(): void
    {
        try {
            ($this->replace)($this->upload("\x89PNG\r\n faux pdf"), EmailAddress::fromString('gerant@example.test'));
            self::fail('Faux PDF accepté.');
        } catch (MenuPdfRejected $e) {
            self::assertSame('Ce fichier n’est pas un PDF. Il n’a pas été envoyé. Exportez la carte en PDF, puis renvoyez-la.', $e->getMessage());
        }
        self::assertSame("%PDF-1.4 ancienne carte", file_get_contents($this->dir . '/menu.pdf'));
    }

    public function test_an_empty_or_oversized_pdf_is_refused(): void
    {
        try {
            ($this->replace)($this->upload(''), EmailAddress::fromString('gerant@example.test'));
            self::fail('PDF vide accepté.');
        } catch (MenuPdfRejected $e) {
            self::assertSame('Le fichier est vide : renvoyez-le.', $e->getMessage());
        }

        $big = $this->upload('');
        $h = fopen($big, 'w');
        fwrite($h, '%PDF-');
        ftruncate($h, ReplaceMenuPdf::MAX_BYTES + 1);
        fclose($h);
        $this->expectException(MenuPdfRejected::class);
        $this->expectExceptionMessage('Le PDF dépasse 10 Mo. Il fait 10,0 Mo. Réduisez-le (export « taille réduite ») puis renvoyez-le.');
        ($this->replace)($big, EmailAddress::fromString('gerant@example.test'));
    }
}
