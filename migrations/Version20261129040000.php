<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129040000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Accès : qui a ajouté chaque adresse depuis le dashboard (added_by)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE allowed_email ADD COLUMN added_by VARCHAR(254) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE allowed_email DROP COLUMN added_by');
    }
}
