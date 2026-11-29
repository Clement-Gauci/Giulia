<?php
namespace App\Tests\Shared\Domain;

use App\Shared\Domain\LinkRules;
use App\Shared\Domain\SiteSettingsRejected;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LinkRulesTest extends TestCase
{
    private const GOOGLE = ['google.com', 'google.fr', 'g.page', 'goo.gl', 'app.goo.gl'];

    /** @return iterable<string, array{string}> */
    public static function sharedFromAPhone(): iterable
    {
        yield 'partage de l’appli Maps' => ['https://maps.app.goo.gl/AbCdEf123'];
        yield 'maps.google.com' => ['https://maps.google.com/?cid=17587148402470306465'];
        yield 'www.google.fr' => ['https://www.google.fr/maps/place/Giulia'];
        yield 'g.page' => ['https://g.page/r/CaFSMg9ZxBT0EB0/review'];
        yield 'search.google.com' => ['https://search.google.com/local/writereview?placeid=X'];
    }

    #[DataProvider('sharedFromAPhone')]
    public function test_google_subdomains_are_accepted(string $url): void
    {
        self::assertSame($url, LinkRules::url($url, 'Itinéraire', self::GOOGLE, required: true));
    }

    public function test_a_look_alike_domain_is_refused(): void
    {
        $this->expectException(SiteSettingsRejected::class);
        LinkRules::url('https://maps.app.goo.gl.example.com/x', 'Itinéraire', self::GOOGLE, required: true);
    }
}
