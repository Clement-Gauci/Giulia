<?php
namespace App\Tests\Menu\Infrastructure;

use App\Menu\Infrastructure\PdfTitle;
use PHPUnit\Framework\TestCase;

final class PdfTitleTest extends TestCase
{
    public function test_the_new_title_replaces_the_old_one_without_touching_the_original_bytes(): void
    {
        $pdf = self::pdf('Votre texte de paragraphe');
        $out = PdfTitle::apply($pdf, 'La carte d’été', 'Giulia');

        self::assertStringStartsWith($pdf, $out);
        self::assertSame('La carte d’été', self::titleOf($out));
        self::assertStringContainsString('<rdf:li xml:lang="x-default">La carte d’été</rdf:li>', $out);
    }

    public function test_sending_back_an_already_titled_pdf_still_works(): void
    {
        $once = PdfTitle::apply(self::pdf('Canva'), 'Une', 'Giulia');

        self::assertSame('Deux', self::titleOf(PdfTitle::apply($once, 'Deux', 'Giulia')));
    }

    /** Certains exports annoncent moins d'objets qu'ils n'en ont : ne jamais en écraser un. */
    public function test_a_wrong_size_never_overwrites_an_existing_object(): void
    {
        $out = PdfTitle::apply(str_replace('/Size 6', '/Size 3', self::pdf('Canva')), 'Carte', 'Giulia');

        self::assertStringContainsString('/Info 6 0 R', $out);
        self::assertSame('Carte', self::titleOf($out));
    }

    public function test_a_pdf_with_a_reference_stream_gets_a_reference_stream(): void
    {
        $body = "%PDF-1.5\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $at = strlen($body);
        $out = PdfTitle::apply($body . "3 0 obj\n<< /Type /XRef /Size 4 /W [1 4 2] /Root 1 0 R /Length 0 >>\nstream\n\nendstream\nendobj\nstartxref\n$at\n%%EOF\n", 'Carte', 'Giulia');

        self::assertSame('Carte', self::titleOf($out));
        self::assertStringContainsString("/Type /XRef /Size 6 /W [1 4 2] /Index [4 1 5 1] /Root 1 0 R /Info 4 0 R /Prev $at", $out);
    }

    public function test_an_encrypted_or_unreadable_pdf_is_left_as_is(): void
    {
        $encrypted = str_replace('/Size 6', '/Size 6 /Encrypt 9 0 R', self::pdf('Canva'));

        self::assertSame($encrypted, PdfTitle::apply($encrypted, 'Carte', 'Giulia'));
        self::assertSame('%PDF-1.7 tronqué', PdfTitle::apply('%PDF-1.7 tronqué', 'Carte', 'Giulia'));
    }

    /** Un petit PDF valide, construit comme ceux de Canva. */
    public static function pdf(string $title): string
    {
        $xmp = "<x>$title</x>";
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ([
            1 => '<< /Type /Catalog /Pages 2 0 R /Metadata 5 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] >>',
            4 => "<< /Title ($title) /Creator (Canva) >>",
            5 => '<< /Type /Metadata /Subtype /XML /Length ' . strlen($xmp) . " >>\nstream\n$xmp\nendstream",
        ] as $n => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= "$n 0 obj\n$object\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f\r\n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n\r\n", $offset);
        }

        return $pdf . "trailer\n<< /Root 1 0 R /Info 4 0 R /Size 6 >>\nstartxref\n$xref\n%%EOF\n";
    }

    /** Lit le titre comme un lecteur : dernières propriétés déclarées, à l'adresse annoncée. */
    public static function titleOf(string $pdf): string
    {
        preg_match_all('/\/Info (\d+) 0 R/', $pdf, $m);
        $object = strrpos($pdf, "\n" . end($m[1]) . " 0 obj\n");
        preg_match('/\/Title <FEFF([0-9A-F]+)>/', substr($pdf, (int) $object), $t);

        return mb_convert_encoding((string) hex2bin($t[1] ?? ''), 'UTF-8', 'UTF-16BE');
    }
}
