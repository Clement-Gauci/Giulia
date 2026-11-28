<?php

namespace App\Tests\Maintenance;

use App\Maintenance\Infrastructure\EnvFile;
use App\Maintenance\Infrastructure\EnvSynchronizer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EnvSynchronizerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/giulia-env-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir . '/.env.local.dist', <<<'DIST'
            # En-tête du modèle.

            # obligatoire — environnement.
            APP_ENV=prod

            # obligatoire — clé secrète.
            APP_SECRET=

            # obligatoire — base.
            DATABASE_URL="sqlite:///%kernel.project_dir%/var/data_%kernel.environment%.db"

            # facultatif — suivi.
            GA_MEASUREMENT_ID=

            # obligatoire — adresse publique.
            DEFAULT_URI=https://giulia-pizza-gorges.fr
            DIST);
        file_put_contents($this->dir . '/.env', "APP_ENV=dev\nDATABASE_URL=sqlite:///defaut.db\nDEFAULT_URI=http://localhost\n");
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    private function sync(bool $clean = false): array
    {
        return (new EnvSynchronizer())->sync($this->dir . '/.env.local.dist', $this->dir . '/.env.local', $this->dir . '/.env', $clean);
    }

    private function local(): string
    {
        return (string) file_get_contents($this->dir . '/.env.local');
    }

    public function test_it_creates_the_local_file_from_the_template(): void
    {
        $report = $this->sync();

        self::assertFileEquals($this->dir . '/.env.local.dist', $this->dir . '/.env.local');
        self::assertStringContainsString('créé', $report[0]);
    }

    public function test_on_a_dev_machine_the_created_file_is_ready_for_development(): void
    {
        $report = (new EnvSynchronizer())->sync($this->dir . '/.env.local.dist', $this->dir . '/.env.local', $this->dir . '/.env', local: true);

        $local = EnvFile::parse($this->local());
        self::assertSame('dev', $local->entries['APP_ENV']['value']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $local->entries['APP_SECRET']['value']);
        self::assertStringContainsString('développement', $report[0]);
        self::assertStringContainsString('# obligatoire — environnement.', $this->local(), 'Les commentaires du modèle restent.');
    }

    public function test_with_the_real_template_a_fresh_install_sends_no_email_and_targets_the_dev_database(): void
    {
        copy(dirname(__DIR__, 2) . '/.env.local.dist', $this->dir . '/.env.local.dist');

        (new EnvSynchronizer())->sync($this->dir . '/.env.local.dist', $this->dir . '/.env.local', $this->dir . '/.env', local: true);

        $local = EnvFile::parse($this->local());
        self::assertSame('dev', $local->entries['APP_ENV']['value']);
        self::assertSame('null://null', $local->entries['MAILER_DSN']['value']);
        self::assertSame('sqlite:///%kernel.project_dir%/var/data_%kernel.environment%.db', $local->entries['DATABASE_URL']['value'], 'Base var/data_dev.db.');
    }

    public function test_it_adds_missing_keys_with_their_comment_and_example(): void
    {
        file_put_contents($this->dir . '/.env.local', "APP_ENV=prod\nAPP_SECRET=secret-de-prod\n");

        $report = $this->sync();

        self::assertStringContainsString("APP_SECRET=secret-de-prod\n", $this->local());
        self::assertStringContainsString("# obligatoire — adresse publique.\nDEFAULT_URI=https://giulia-pizza-gorges.fr", $this->local());
        self::assertStringContainsString('DATABASE_URL="sqlite:///%kernel.project_dir%/var/data_%kernel.environment%.db"', $this->local());
        self::assertCount(3, $report);
    }

    public function test_it_never_overwrites_an_existing_value(): void
    {
        file_put_contents($this->dir . '/.env.local', "APP_ENV=prod\nAPP_SECRET=garde-moi\nDATABASE_URL=sqlite:///ailleurs.db\nGA_MEASUREMENT_ID=G-REEL\nDEFAULT_URI=https://exemple.fr\n");
        $before = $this->local();

        self::assertSame(['✔ .env.local est à jour.'], $this->sync());
        self::assertSame($before, $this->local());
    }

    public function test_it_is_idempotent(): void
    {
        file_put_contents($this->dir . '/.env.local', "APP_ENV=prod\n");
        $this->sync();
        $once = $this->local();

        self::assertSame(['✔ .env.local est à jour.'], $this->sync());
        self::assertSame($once, $this->local());
    }

    public function test_on_a_dev_machine_keys_with_a_default_are_added_commented(): void
    {
        file_put_contents($this->dir . '/.env.local', "APP_ENV=dev\nAPP_SECRET=dev\n#GA_MEASUREMENT_ID=G-TEST\n");

        $this->sync();

        $local = EnvFile::parse($this->local());
        self::assertFalse($local->has('DEFAULT_URI'), 'La valeur de dev (.env) reste en vigueur.');
        self::assertTrue($local->mentions('DEFAULT_URI'));
        self::assertStringContainsString('#DEFAULT_URI=https://giulia-pizza-gorges.fr', $this->local());
        self::assertSame(1, substr_count($this->local(), 'GA_MEASUREMENT_ID'), 'Une clé commentée compte comme présente.');
    }

    public function test_obsolete_keys_are_reported_but_kept(): void
    {
        file_put_contents($this->dir . '/.env.local', "APP_ENV=prod\nMESSENGER_TRANSPORT_DSN=doctrine://default\n");

        $report = $this->sync();

        self::assertContains('⚠ MESSENGER_TRANSPORT_DSN n\'existe plus dans le modèle : à retirer (make env NETTOYER=1).', $report);
        self::assertStringContainsString("\nMESSENGER_TRANSPORT_DSN=doctrine://default\n", $this->local());
    }

    public function test_cleaning_comments_obsolete_keys_after_a_backup(): void
    {
        file_put_contents($this->dir . '/.env.local', "APP_ENV=prod\nMESSENGER_TRANSPORT_DSN=doctrine://default\n");

        $this->sync(clean: true);

        self::assertStringContainsString('# obsolète (make env) : MESSENGER_TRANSPORT_DSN=doctrine://default', $this->local());
        self::assertStringContainsString("MESSENGER_TRANSPORT_DSN=doctrine://default\n", (string) file_get_contents($this->dir . '/.env.local.bak'));
        self::assertSame(['✔ .env.local est à jour.'], array_slice($this->sync(), -1), 'Plus rien à signaler ensuite.');
    }

    public function test_markers_tell_required_from_optional_keys(): void
    {
        $dist = EnvFile::fromFile($this->dir . '/.env.local.dist');

        self::assertTrue($dist->entries['APP_SECRET']['required']);
        self::assertFalse($dist->entries['GA_MEASUREMENT_ID']['required']);
        self::assertSame('sqlite:///%kernel.project_dir%/var/data_%kernel.environment%.db', $dist->entries['DATABASE_URL']['value']);
    }

    public function test_the_script_runs_without_composer_dependencies(): void
    {
        file_put_contents($this->dir . '/.env.local', "APP_ENV=prod\nVIEILLE_CLE=1\n");
        $script = dirname(__DIR__, 2) . '/bin/env-sync.php';

        // -n : sans php.ini ni extensions ; aucun autoload Composer n'est chargé.
        exec(sprintf('%s -n %s --dossier=%s 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($script), escapeshellarg($this->dir)), $output, $code);

        self::assertSame(0, $code, implode("\n", $output));
        self::assertContains('⚠ VIEILLE_CLE n\'existe plus dans le modèle : à retirer (make env NETTOYER=1).', $output);
        self::assertStringContainsString('DEFAULT_URI=https://giulia-pizza-gorges.fr', $this->local());
    }
}
