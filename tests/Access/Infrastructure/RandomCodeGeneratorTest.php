<?php
namespace App\Tests\Access\Infrastructure;

use App\Access\Infrastructure\RandomCodeGenerator;
use PHPUnit\Framework\TestCase;

final class RandomCodeGeneratorTest extends TestCase
{
    public function test_codes_have_six_digits_leading_zeros_included(): void
    {
        $generator = new RandomCodeGenerator();

        for ($i = 0; $i < 200; ++$i) {
            self::assertMatchesRegularExpression('/^\d{6}$/', $generator->generate());
        }
    }
}
