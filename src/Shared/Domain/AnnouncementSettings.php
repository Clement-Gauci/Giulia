<?php
namespace App\Shared\Domain;

/**
 * L'annonce de l'accueil telle qu'on l'édite : une seule, active ou non,
 * éventuellement programmée du `from` au `until` INCLUS. Elle n'est affichée
 * que si elle est active ET dans sa période (voir EstablishmentRepository).
 * Les emoji sont permis : les longueurs se comptent en caractères.
 */
final readonly class AnnouncementSettings
{
    public const TITLE_MAX_LENGTH = 60;
    public const TEXT_MAX_LENGTH = 300;

    public string $title;
    public string $text;
    public ?\DateTimeImmutable $from;
    public ?\DateTimeImmutable $until;

    /** @throws AnnouncementRejected */
    public function __construct(
        public bool $active,
        string $title,
        string $text,
        ?\DateTimeImmutable $from = null,
        ?\DateTimeImmutable $until = null,
    ) {
        $this->title = trim($title);
        $this->text = trim($text);
        $this->from = $from === null ? null : CalendarDay::of($from);
        $this->until = $until === null ? null : CalendarDay::of($until);

        if (mb_strlen($this->title) > self::TITLE_MAX_LENGTH) {
            throw new AnnouncementRejected(sprintf('Le titre ne peut pas dépasser %d caractères.', self::TITLE_MAX_LENGTH));
        }
        if (mb_strlen($this->text) > self::TEXT_MAX_LENGTH) {
            throw new AnnouncementRejected(sprintf('Le texte ne peut pas dépasser %d caractères.', self::TEXT_MAX_LENGTH));
        }
        // Une annonce inactive peut rester en brouillon incomplet ; active, elle s'affiche.
        if ($this->active && ($this->title === '' || $this->text === '')) {
            throw new AnnouncementRejected('Une annonce active a besoin d’un titre et d’un texte.');
        }
        if ($this->from !== null && $this->until !== null && CalendarDay::key($this->until) < CalendarDay::key($this->from)) {
            throw new AnnouncementRejected('La date de fin doit être le même jour que la date de début, ou après.');
        }
    }
}
