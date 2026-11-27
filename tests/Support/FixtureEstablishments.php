<?php

namespace App\Tests\Support;

use App\Shared\Domain\Announcement;
use App\Shared\Domain\Establishment;
use App\Shared\Domain\EstablishmentRepositoryInterface;
use App\Shared\Domain\SocialLink;
use Symfony\Component\Yaml\Yaml;

/**
 * Établissement en mémoire, lu d'un fichier de fixture au format establishment.yaml complet.
 * Un lien désactivé s'écrit `~` ; `legal_phone`/`legal_email` le complètent alors.
 */
final readonly class FixtureEstablishments implements EstablishmentRepositoryInterface
{
    public function __construct(private string $file) {}

    public function get(): Establishment
    {
        $d = Yaml::parseFile($this->file);
        $a = $d['announcement'] ?? ['active' => false, 'title' => '', 'text' => ''];

        return new Establishment(
            $d['name'], $d['tagline'], $d['address'], (float) $d['latitude'], (float) $d['longitude'],
            $d['phone'], $d['phone_href'], $d['email'], $d['menu_pdf_url'], $d['order_url'],
            $d['directions_url'], $d['google_reviews_url'], $d['whatsapp_url'],
            array_map(static fn (array $l) => new SocialLink($l['label'], $l['url'], $l['icon']), $d['social_links'] ?? []),
            new Announcement((bool) $a['active'], $a['title'], $a['text']),
            $d['legal_phone'] ?? $d['phone'],
            $d['legal_email'] ?? $d['email'],
        );
    }
}
