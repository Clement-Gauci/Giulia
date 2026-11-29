<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Écrans Accès et Carte PDF : dernière connexion, nom du PDF envoyé';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE allowed_email ADD COLUMN last_login_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD COLUMN menu_pdf_name VARCHAR(200) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE allowed_email DROP COLUMN last_login_at');
        $this->addSql('ALTER TABLE site_settings DROP COLUMN menu_pdf_name');
    }
}
