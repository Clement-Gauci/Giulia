<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128050000 extends AbstractMigration
{
    private const DIRECTIONS_BEFORE = 'https://www.google.com/maps/place/Giulia+Pizza/@47.1002227,-1.3092444,17z/data=!3m1!4b1!4m5!3m4!1s0x4805df923be8ea77:0xf414c4590f3252a1!8m2!3d47.1002191!4d-1.3070557?hl=fr';
    private const DIRECTIONS_AFTER = 'https://www.google.com/maps/dir/?api=1&destination=47.1002191,-1.3070557&destination_place_id=ChIJd-roO5LfBUgRoVIyD1nEFPQ';
    private const REVIEWS_BEFORE = 'https://g.page/r/CaFSMg9ZxBT0EB0/review';
    private const REVIEWS_AFTER = 'https://search.google.com/local/writereview?placeid=ChIJd-roO5LfBUgRoVIyD1nEFPQ';

    public function getDescription(): string
    {
        return 'Directeur de la publication en base ; itinéraire et avis Google aux formats officiels et stables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE site_settings ADD COLUMN publication_director VARCHAR(120) DEFAULT '' NOT NULL");
        // Repris de config/giulia/legal.yaml, où il ne figure plus.
        $this->addSql("UPDATE site_settings SET publication_director = ? WHERE publication_director = ''", ['Clément GAUCI']);
        // Liens remplacés SEULEMENT s'ils n'ont pas été modifiés depuis le dashboard.
        $this->addSql('UPDATE site_settings SET directions_url = ? WHERE directions_url = ?', [self::DIRECTIONS_AFTER, self::DIRECTIONS_BEFORE]);
        $this->addSql('UPDATE site_settings SET google_reviews_url = ? WHERE google_reviews_url = ?', [self::REVIEWS_AFTER, self::REVIEWS_BEFORE]);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE site_settings SET directions_url = ? WHERE directions_url = ?', [self::DIRECTIONS_BEFORE, self::DIRECTIONS_AFTER]);
        $this->addSql('UPDATE site_settings SET google_reviews_url = ? WHERE google_reviews_url = ?', [self::REVIEWS_BEFORE, self::REVIEWS_AFTER]);
        $this->addSql('ALTER TABLE site_settings DROP COLUMN publication_director');
    }
}
