<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129030000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Traçage du remplacement de la carte PDF (menu_pdf_updated_at, menu_pdf_updated_by)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE site_settings ADD COLUMN menu_pdf_updated_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD COLUMN menu_pdf_updated_by VARCHAR(254) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE site_settings DROP COLUMN menu_pdf_updated_at');
        $this->addSql('ALTER TABLE site_settings DROP COLUMN menu_pdf_updated_by');
    }
}
