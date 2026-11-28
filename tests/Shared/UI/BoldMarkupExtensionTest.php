<?php

namespace App\Tests\Shared\UI;

use App\Shared\UI\BoldMarkupExtension;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class BoldMarkupExtensionTest extends TestCase
{
    private function render(string $text): string
    {
        $twig = new Environment(new ArrayLoader(['t' => '{{ text|gras }}']), ['autoescape' => 'html']);
        $twig->addExtension(new BoldMarkupExtension());

        return $twig->render('t', ['text' => $text]);
    }

    public function test_plain_text_is_unchanged(): void
    {
        self::assertSame('Ouvert tous les soirs', $this->render('Ouvert tous les soirs'));
    }

    public function test_double_stars_become_strong(): void
    {
        self::assertSame(
            'Nous proposons les <strong>grandes pizzas à la demande</strong>, jusqu’à la fermeture.',
            $this->render('Nous proposons les **grandes pizzas à la demande**, jusqu’à la fermeture.'),
        );
    }

    public function test_several_bold_spans(): void
    {
        self::assertSame('<strong>a</strong> et <strong>b</strong>', $this->render('**a** et **b**'));
    }

    public function test_unclosed_stars_stay_as_text(): void
    {
        self::assertSame('Pizza **géante', $this->render('Pizza **géante'));
    }

    public function test_empty_stars_are_left_alone(): void
    {
        self::assertSame('a **** b', $this->render('a **** b'));
    }

    public function test_html_is_always_escaped(): void
    {
        self::assertSame(
            '&lt;script&gt;alert(1)&lt;/script&gt; <strong>&lt;b&gt;gras&lt;/b&gt;</strong> &amp; &quot;guillemets&quot;',
            $this->render('<script>alert(1)</script> **<b>gras</b>** & "guillemets"'),
        );
    }

    public function test_html_attributes_cannot_be_injected_through_stars(): void
    {
        self::assertSame(
            '<strong>&quot; onmouseover=&quot;alert(1)</strong>',
            $this->render('**" onmouseover="alert(1)**'),
        );
    }
}
