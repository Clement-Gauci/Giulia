<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127225951 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Contenus du site public en base : carte, suppléments, pizza du moment, horaires, fermetures, annonce, liens';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE announcement (
              id INTEGER NOT NULL,
              active BOOLEAN NOT NULL,
              title VARCHAR(120) NOT NULL,
              text CLOB NOT NULL,
              starts_on DATE DEFAULT NULL,
              ends_on DATE DEFAULT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE category (
              id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
              kicker VARCHAR(60) NOT NULL,
              label VARCHAR(60) NOT NULL,
              position INTEGER NOT NULL
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE closure (
              id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
              starts_on DATE NOT NULL,
              ends_on DATE NOT NULL,
              reason VARCHAR(120) DEFAULT NULL
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_48078DD14CAB5E53 ON closure (ends_on)');
        $this->addSql(<<<'SQL'
            CREATE TABLE monthly_special (
              id INTEGER NOT NULL,
              active BOOLEAN NOT NULL,
              name VARCHAR(60) NOT NULL,
              price_cents INTEGER NOT NULL,
              period VARCHAR(60) DEFAULT NULL,
              pitch CLOB DEFAULT NULL,
              ingredients CLOB NOT NULL,
              tags CLOB NOT NULL,
              photo VARCHAR(80) DEFAULT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE opening_slot (
              id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
              weekday SMALLINT NOT NULL,
              opens_at SMALLINT NOT NULL,
              closes_at SMALLINT NOT NULL
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_4A8BE64C4B8ED78F ON opening_slot (weekday)');
        $this->addSql(<<<'SQL'
            CREATE TABLE pizza (
              id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
              slug VARCHAR(80) NOT NULL,
              name VARCHAR(60) NOT NULL,
              position INTEGER NOT NULL,
              price_cents INTEGER NOT NULL,
              ingredients CLOB NOT NULL,
              tags CLOB NOT NULL,
              allergens CLOB NOT NULL,
              signature BOOLEAN NOT NULL,
              photo VARCHAR(80) DEFAULT NULL,
              diameter_cm SMALLINT NOT NULL,
              active BOOLEAN NOT NULL,
              category_id INTEGER NOT NULL,
              CONSTRAINT FK_CFDD826F12469DE2 FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CFDD826F989D9B62 ON pizza (slug)');
        $this->addSql('CREATE INDEX IDX_CFDD826F12469DE2 ON pizza (category_id)');
        $this->addSql('CREATE INDEX IDX_CFDD826F12469DE2462CE4F5 ON pizza (category_id, position)');
        $this->addSql(<<<'SQL'
            CREATE TABLE site_settings (
              id INTEGER NOT NULL,
              phone VARCHAR(30) NOT NULL,
              phone_href VARCHAR(20) NOT NULL,
              email VARCHAR(254) NOT NULL,
              order_url VARCHAR(500) NOT NULL,
              directions_url VARCHAR(500) NOT NULL,
              google_reviews_url VARCHAR(500) NOT NULL,
              whatsapp_url VARCHAR(500) NOT NULL,
              order_active BOOLEAN NOT NULL,
              directions_active BOOLEAN NOT NULL,
              google_reviews_active BOOLEAN NOT NULL,
              whatsapp_active BOOLEAN NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE social_link (
              id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
              label VARCHAR(40) NOT NULL,
              url VARCHAR(500) NOT NULL,
              icon VARCHAR(30) NOT NULL,
              position INTEGER NOT NULL,
              active BOOLEAN NOT NULL
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE supplement (
              id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
              name VARCHAR(60) NOT NULL,
              price_cents INTEGER NOT NULL,
              position INTEGER NOT NULL,
              detail VARCHAR(200) DEFAULT NULL
            )
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE announcement');
        $this->addSql('DROP TABLE category');
        $this->addSql('DROP TABLE closure');
        $this->addSql('DROP TABLE monthly_special');
        $this->addSql('DROP TABLE opening_slot');
        $this->addSql('DROP TABLE pizza');
        $this->addSql('DROP TABLE site_settings');
        $this->addSql('DROP TABLE social_link');
        $this->addSql('DROP TABLE supplement');
    }
}
