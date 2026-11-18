<?php
namespace App\Tests\Access\Support;

use App\Access\Domain\CodeGenerator;

/** Rend les codes fournis, dans l'ordre. */
final class SequenceCodeGenerator implements CodeGenerator
{
    /** @var list<string> */
    private array $codes;

    public function __construct(string ...$codes)
    {
        $this->codes = array_values($codes);
    }

    public function generate(): string
    {
        return array_shift($this->codes) ?? throw new \LogicException('Plus de code prévu.');
    }
}
