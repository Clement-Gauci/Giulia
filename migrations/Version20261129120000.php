<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adresses des pizzas supprimées (redirection 301 vers la carte)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE retired_pizza_slug (slug VARCHAR(80) NOT NULL, retired_at DATETIME NOT NULL, PRIMARY KEY (slug))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE retired_pizza_slug');
    }
}
