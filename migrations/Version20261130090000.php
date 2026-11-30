<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Jours spéciaux : motif interne facultatif (additive). */
final class Version20261130090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Jours spéciaux : motif facultatif (special_day.reason)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE special_day ADD COLUMN reason VARCHAR(120) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE special_day DROP COLUMN reason');
    }
}
