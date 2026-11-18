<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261118195718 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adresses autorisées à se connecter au dashboard';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE allowed_email (email VARCHAR(254) NOT NULL, added_at DATETIME NOT NULL, PRIMARY KEY (email))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE allowed_email');
    }
}
