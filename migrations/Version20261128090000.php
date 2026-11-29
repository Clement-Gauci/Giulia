<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Traçage des modifications des pizzas (updated_at, updated_by)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pizza ADD COLUMN updated_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE pizza ADD COLUMN updated_by VARCHAR(254) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pizza DROP COLUMN updated_at');
        $this->addSql('ALTER TABLE pizza DROP COLUMN updated_by');
    }
}
