<?php
namespace App\Access\Domain;

interface CodeGenerator
{
    /** @return string exactement 6 chiffres */
    public function generate(): string;
}
