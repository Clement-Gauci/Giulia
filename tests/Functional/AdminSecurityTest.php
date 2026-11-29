<?php

namespace App\Tests\Functional;

use App\Tests\Support\AdminTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Sécurité du dashboard, vérifiée sur le routeur entier : toute route /admin
 * hors connexion exige d'être connecté ; aucune écriture en GET ; en-têtes.
 */
final class AdminSecurityTest extends AdminTestCase
{
    private const PUBLIC = ['admin_login', 'admin_login_request', 'admin_login_code', 'admin_login_resend', 'admin_login_change', 'admin_logout', 'admin_recette'];

    /** @return iterable<string, array{string, string}> route → [méthode, chemin] */
    private function adminRoutes(): iterable
    {
        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/admin') || in_array($name, self::PUBLIC, true)) {
                continue;
            }
            $path = preg_replace(['/\{id[^}]*\}/', '/\{email[^}]*\}/', '/\{[^}]+\}/'], ['1', 'quelquun@exemple.fr', 'x'], $route->getPath());
            foreach ($route->getMethods() ?: ['GET'] as $method) {
                yield "$name $method" => [$method, $path];
            }
        }
    }

    public function test_every_admin_route_requires_a_login(): void
    {
        $client = static::createClient();
        $routes = iterator_to_array($this->adminRoutes());
        self::assertGreaterThan(30, count($routes));

        foreach ($routes as $label => [$method, $path]) {
            $client->request($method, $path);
            self::assertResponseRedirects('/admin/connexion', null, "$label doit exiger une connexion");
        }
    }

    public function test_no_admin_write_is_reachable_with_get(): void
    {
        $client = static::createClient();
        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/admin')) {
                continue;
            }
            $writes = (bool) preg_match('/_(save|add|remove|delete|toggle|reorder|replace|request|resend)$|_logout$/', $name);
            if ($writes) {
                self::assertSame(['POST'], $route->getMethods(), "$name : écriture en POST seulement");
            }
        }
        $client->request('GET', '/admin/deconnexion');
        self::assertResponseStatusCodeSame(405);
    }

    public function test_admin_pages_are_never_framed_cached_or_sniffed(): void
    {
        $client = $this->loggedIn();
        foreach (['/admin', '/admin/pizzas', '/admin/connexion'] as $path) {
            $client->request('GET', $path);
            $headers = $client->getResponse()->headers;
            self::assertSame('DENY', $headers->get('X-Frame-Options'), $path);
            self::assertSame("frame-ancestors 'none'", $headers->get('Content-Security-Policy'), $path);
            self::assertSame('nosniff', $headers->get('X-Content-Type-Options'), $path);
            self::assertSame('same-origin', $headers->get('Referrer-Policy'), $path);
            self::assertStringContainsString('no-store', (string) $headers->get('Cache-Control'), $path);
        }
    }

    public function test_the_backup_download_takes_no_path(): void
    {
        $route = static::getContainer()->get(RouterInterface::class)->getRouteCollection()->get('admin_system_backup');
        self::assertSame('/admin/systeme/sauvegarde', $route->getPath());
        self::assertSame([], $route->compile()->getVariables());
    }

    public function test_structured_data_cannot_close_its_script_tag(): void
    {
        $json = static::getContainer()->get(\App\Seo\UI\SeoExtension::class)->structuredData('</script><script>alert(1)</script>');

        self::assertStringNotContainsString('</script>', $json);
        self::assertStringContainsString('\\u003C/script\\u003E', $json);
    }
}
