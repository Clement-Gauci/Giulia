<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Jours spéciaux : horaires exceptionnels qui remplacent l'habituel (additive). */
final class Version20261129170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Jours spéciaux (table special_day)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE special_day (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, starts_on DATE NOT NULL, ends_on DATE NOT NULL, slots CLOB NOT NULL, updated_at DATETIME DEFAULT NULL, updated_by VARCHAR(254) DEFAULT NULL)');
        $this->addSql('CREATE INDEX IDX_BA55C3C64CAB5E53 ON special_day (ends_on)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE special_day');
    }
}
