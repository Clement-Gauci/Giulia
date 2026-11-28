<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128030000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Phrase sous les horaires modifiable (hours_note, hours_note_active), reprise de la phrase actuelle';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE site_settings ADD COLUMN hours_note VARCHAR(300) DEFAULT '' NOT NULL");
        $this->addSql('ALTER TABLE site_settings ADD COLUMN hours_note_active BOOLEAN DEFAULT 1 NOT NULL');
        // Une base déjà remplie garde la phrase affichée jusqu'ici, au caractère près.
        $this->addSql(
            'UPDATE site_settings SET hours_note = ?',
            ['Nous proposons les **grandes pizzas à la demande**, de 11h30 à 14h00 et de 18h00 jusqu’à la fermeture.'],
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE site_settings DROP COLUMN hours_note');
        $this->addSql('ALTER TABLE site_settings DROP COLUMN hours_note_active');
    }
}
