<?php
namespace App\Shared\UI;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Filtre `gras` : les textes saisis dans le dashboard n'acceptent qu'un seul
 * balisage, `**texte**` pour le gras. Tout le HTML est d'abord échappé, PUIS
 * les paires `**…**` deviennent <strong> : aucun HTML saisi ne passe jamais.
 * Une paire non fermée reste du texte.
 */
final class BoldMarkupExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [new TwigFilter('gras', $this->bold(...), ['is_safe' => ['html']])];
    }

    public function bold(string $text): string
    {
        $escaped = htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');

        return preg_replace('/\*\*([^*]+?)\*\*/u', '<strong>$1</strong>', $escaped);
    }
}
