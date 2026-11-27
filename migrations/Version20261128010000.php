<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Liens désactivables : interrupteurs du téléphone, du courriel et de la carte PDF (actifs par défaut)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE site_settings ADD COLUMN phone_active BOOLEAN DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE site_settings ADD COLUMN email_active BOOLEAN DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE site_settings ADD COLUMN menu_pdf_active BOOLEAN DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE site_settings DROP COLUMN phone_active');
        $this->addSql('ALTER TABLE site_settings DROP COLUMN email_active');
        $this->addSql('ALTER TABLE site_settings DROP COLUMN menu_pdf_active');
    }
}
