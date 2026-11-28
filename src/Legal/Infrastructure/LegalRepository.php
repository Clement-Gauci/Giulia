<?php
namespace App\Legal\Infrastructure;

use App\Legal\Domain\Host;
use App\Legal\Domain\LegalNotice;
use App\Legal\Domain\LegalRepositoryInterface;
use App\Shared\Infrastructure\Doctrine\SiteSettingsEntity;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Mentions légales : l'identité de la société et l'hébergeur viennent de
 * legal.yaml (modifiés par un développeur) ; le directeur de la publication,
 * qui change avec le représentant légal, vient de la base (dashboard).
 */
final class LegalRepository implements LegalRepositoryInterface
{
    public function __construct(
        private string $file,
        private EntityManagerInterface $em,
    ) {}

    public function get(): LegalNotice
    {
        $d = Yaml::parseFile($this->file);
        $e = $d['editor'];
        $h = $d['host'];
        $settings = $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)
            ?? throw new \LogicException('Coordonnées absentes de la base : lancer « php bin/console app:contenus:importer ».');

        return new LegalNotice(
            $e['legal_name'], $e['legal_form'], $e['capital'], $e['siren'], $e['siret'],
            $e['rcs'], $e['vat'], $e['ape'], $settings->publicationDirector,
            new Host($h['name'], $h['address'], $h['phone'], $h['note'] ?? null),
        );
    }
}
