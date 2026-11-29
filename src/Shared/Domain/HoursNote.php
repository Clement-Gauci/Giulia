<?php
namespace App\Shared\Domain;

/**
 * La phrase sous les horaires : 300 caractères au plus, seul balisage
 * `**gras**` (filtre Twig « gras », tout autre HTML est échappé à l'affichage).
 */
final readonly class HoursNote
{
    public const MAX_LENGTH = 300;

    public string $text;

    /** @throws HoursNoteRejected */
    public function __construct(string $text, public bool $active)
    {
        $this->text = trim($text);
        if (mb_strlen($this->text) > self::MAX_LENGTH) {
            throw new HoursNoteRejected(sprintf('La phrase ne peut pas dépasser %d caractères.', self::MAX_LENGTH));
        }
        if ($this->active && $this->text === '') {
            throw new HoursNoteRejected('Une phrase affichée ne peut pas être vide : écrivez-la, ou masquez-la.');
        }
    }
}
