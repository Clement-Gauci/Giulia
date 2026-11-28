<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128070000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Traçage des modifications des fermetures et de l’annonce (updated_at, updated_by)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE closure ADD COLUMN updated_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE closure ADD COLUMN updated_by VARCHAR(254) DEFAULT NULL');
        $this->addSql('ALTER TABLE announcement ADD COLUMN updated_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE announcement ADD COLUMN updated_by VARCHAR(254) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE closure DROP COLUMN updated_at');
        $this->addSql('ALTER TABLE closure DROP COLUMN updated_by');
        $this->addSql('ALTER TABLE announcement DROP COLUMN updated_at');
        $this->addSql('ALTER TABLE announcement DROP COLUMN updated_by');
    }
}
