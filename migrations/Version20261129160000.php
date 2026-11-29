<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Suppléments : une catégorie de prix et sa LISTE d'éléments, au lieu d'un
 * texte libre. Reprise sans perte : items est rempli en découpant detail sur
 * « · » (trim, éléments vides ignorés). detail est GARDÉ et tenu à jour par
 * le code (éléments joints par « · ») : un retour à la version précédente du
 * code reste sans casse, et down() ne perd rien. Il sera supprimé plus tard.
 */
final class Version20261129160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suppléments : colonne items (liste JSON) reprise depuis detail';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE supplement ADD COLUMN items CLOB DEFAULT '[]' NOT NULL");
        foreach ($this->connection->fetchAllAssociative('SELECT id, detail FROM supplement') as $row) {
            $this->addSql('UPDATE supplement SET items = ? WHERE id = ?', [json_encode(self::split($row['detail']), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), (int) $row['id']]);
        }
    }

    public function down(Schema $schema): void
    {
        // detail est resté à jour : rien à recopier.
        $this->addSql('ALTER TABLE supplement DROP COLUMN items');
    }

    /** @return list<string> */
    private static function split(?string $detail): array
    {
        if ($detail === null) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode('·', $detail)), static fn (string $item): bool => $item !== ''));
    }
}
