<?php
namespace App\Tests\Menu\Support;

use App\Menu\Domain\SpecialSettings;
use App\Menu\Domain\SpecialStoreInterface;

final class InMemorySpecialStore implements SpecialStoreInterface
{
    public ?SpecialSettings $saved = null;
    public ?\DateTimeImmutable $at = null;
    public ?string $by = null;
    public ?string $photo = null;

    public function load(): ?SpecialSettings
    {
        return $this->saved;
    }

    public function save(SpecialSettings $special, \DateTimeImmutable $at, string $by): void
    {
        $this->saved = $special;
        $this->at = $at;
        $this->by = $by;
    }

    public function photo(): ?string
    {
        return $this->saved === null ? null : $this->photo;
    }

    public function setPhoto(?string $photo, \DateTimeImmutable $at, string $by): void
    {
        if ($this->saved !== null) {
            $this->photo = $photo;
        }
    }
}
