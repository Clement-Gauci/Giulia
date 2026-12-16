<?php

namespace App\Menu\Infrastructure;

/**
 * Impose le titre d'un PDF. Google affiche ce titre dans ses résultats, or
 * Canva y met un texte quelconque (« Votre texte de paragraphe »).
 *
 * Mise à jour incrémentale, prévue par le format : on ajoute à la fin du
 * fichier de nouvelles propriétés qui remplacent les anciennes ; aucun octet
 * d'origine n'est modifié, la carte s'affiche donc à l'identique. Un PDF à la
 * structure inattendue (ou chiffré) est rendu tel quel : mieux vaut une carte
 * en ligne avec un mauvais titre qu'un envoi refusé.
 */
final class PdfTitle
{
    private const REF = '(\d+)\s+(\d+)\s+R\b';

    public static function apply(string $pdf, string $title, string $author): string
    {
        if (!preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/', substr($pdf, -1024), $m)) {
            return $pdf;
        }
        $prev = (int) $m[1];
        // Table classique (« xref … trailer << … >> ») ou flux de références (PDF 1.5+).
        $table = substr($pdf, $prev, 4) === 'xref';
        if ($table) {
            $from = strpos($pdf, 'trailer', $prev);
            $to = $from === false ? false : strpos($pdf, 'startxref', $from);
        } else {
            $from = preg_match('/\G\s*\d+\s+\d+\s+obj\b/', $pdf, $m, 0, $prev) ? $prev : false;
            $to = $from === false ? false : strpos($pdf, 'stream', $from);
        }
        if ($from === false || $to === false) {
            return $pdf;
        }
        $trailer = substr($pdf, $from, $to - $from);
        if (str_contains($trailer, '/Encrypt')
            || !preg_match('/\/Root\s+' . self::REF . '/', $trailer, $root)
            || !preg_match('/\/Size\s+(\d+)/', $trailer, $size)) {
            return $pdf;
        }
        // /Size est parfois faux : on numérote après tout objet réellement présent.
        preg_match_all('/(?<!\d)(\d{1,7})\s+\d{1,5}\s+obj\b/', $pdf, $numbers);
        $next = max((int) $size[1], 1 + max([0, ...array_map(intval(...), $numbers[1])]));
        $id = preg_match('/\/ID\s*\[\s*<[0-9A-Fa-f\s]*>\s*<[0-9A-Fa-f\s]*>\s*\]/', $trailer, $m) ? ' ' . $m[0] : '';

        $info = $next++;
        $objects = [$info => [0, sprintf('<< /Title %s /Author %s >>', self::text($title), self::text($author))]];
        // Même titre dans les métadonnées XMP, que certains lecteurs préfèrent.
        $metadata = self::metadataRef($pdf, (int) $root[1], (int) $root[2]);
        if ($metadata !== null) {
            $xmp = self::xmp($title, $author);
            $objects[$metadata[0]] = [$metadata[1], sprintf("<< /Type /Metadata /Subtype /XML /Length %d >>\nstream\n%s\nendstream", strlen($xmp), $xmp)];
        }

        $out = $pdf . "\n";
        $offsets = [];
        foreach ($objects as $number => [$generation, $body]) {
            $offsets[$number] = [strlen($out), $generation];
            $out .= "$number $generation obj\n$body\nendobj\n";
        }
        $xref = strlen($out);
        $links = "/Root {$root[1]} {$root[2]} R /Info $info 0 R /Prev $prev$id";
        if ($table) {
            $out .= "xref\n";
            foreach ($offsets as $number => [$offset, $generation]) {
                $out .= sprintf("%d 1\n%010d %05d n\r\n", $number, $offset, $generation);
            }
            $out .= "trailer\n<< /Size $next $links >>\n";
        } else {
            $self = $next++;
            $offsets[$self] = [$xref, 0];
            $index = $rows = '';
            foreach ($offsets as $number => [$offset, $generation]) {
                $index .= "$number 1 ";
                $rows .= pack('CNn', 1, $offset, $generation);
            }
            $out .= sprintf("%d 0 obj\n<< /Type /XRef /Size %d /W [1 4 2] /Index [%s] %s /Length %d >>\nstream\n%s\nendstream\nendobj\n",
                $self, $next, rtrim($index), $links, strlen($rows), $rows);
        }

        return $out . "startxref\n$xref\n%%EOF\n";
    }

    /** @return array{int, int}|null objet des métadonnées XMP du document */
    private static function metadataRef(string $pdf, int $number, int $generation): ?array
    {
        // La dernière version du catalogue fait foi (fichier déjà mis à jour par ajout).
        $catalog = null;
        $at = 0;
        while (preg_match("/(?<!\\d)$number\\s+$generation\\s+obj\\b/", $pdf, $m, \PREG_OFFSET_CAPTURE, $at)) {
            $at = $m[0][1] + strlen($m[0][0]);
            $end = strpos($pdf, 'endobj', $at);
            $catalog = $end === false ? null : substr($pdf, $at, $end - $at);
        }

        if ($catalog !== null) {
            return preg_match('/\/Metadata\s+' . self::REF . '/', $catalog, $m) ? [(int) $m[1], (int) $m[2]] : null;
        }
        // Catalogue compressé : les métadonnées restent lisibles ; sans doute possible seulement s'il n'y en a qu'une.
        $count = preg_match_all('/(?<!\d)(\d+)\s+(\d+)\s+obj\s*<<[^>]*\/Type\s*\/Metadata\b/', $pdf, $m);

        return $count === 1 ? [(int) $m[1][0], (int) $m[2][0]] : null;
    }

    /** Chaîne PDF en UTF-16 : accents compris, rien à échapper. */
    private static function text(string $value): string
    {
        return '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($value, 'UTF-16BE', 'UTF-8'))) . '>';
    }

    private static function xmp(string $title, string $author): string
    {
        [$title, $author] = array_map(static fn (string $v): string => htmlspecialchars($v, \ENT_XML1 | \ENT_QUOTES, 'UTF-8'), [$title, $author]);

        return <<<XML
            <?xpacket begin="\u{FEFF}" id="W5M0MpCehiHzreSzNTczkc9d"?>
            <x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"><rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title><rdf:Alt><rdf:li xml:lang="x-default">$title</rdf:li></rdf:Alt></dc:title><dc:creator><rdf:Seq><rdf:li>$author</rdf:li></rdf:Seq></dc:creator></rdf:Description></rdf:RDF></x:xmpmeta>
            <?xpacket end="w"?>
            XML;
    }
}
