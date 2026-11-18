<?php
namespace App\Access\Domain;

/**
 * Adresse e-mail normalisée (espaces retirés, minuscules) : c'est sous cette
 * forme qu'elle est autorisée, comparée et utilisée comme clé de limitation.
 */
final readonly class EmailAddress
{
    private function __construct(public string $value) {}

    /** @throws InvalidEmailAddress */
    public static function fromString(string $raw): self
    {
        $normalized = mb_strtolower(trim($raw));

        if (false === filter_var($normalized, \FILTER_VALIDATE_EMAIL)) {
            throw new InvalidEmailAddress(sprintf('« %s » n\'est pas une adresse e-mail valide.', $raw));
        }

        return new self($normalized);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
