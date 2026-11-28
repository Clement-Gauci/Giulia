<?php

namespace App\Tests\Maintenance;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Maintenance\Infrastructure\DiskBudget;
use App\Maintenance\Infrastructure\HealthCheck;
use App\Maintenance\Infrastructure\Maintenance;
use App\Maintenance\Infrastructure\SchemaUpgrader;
use App\Maintenance\Infrastructure\SqliteBackup;
use App\Maintenance\UI\VerifyCommand;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;

final class VerifyCommandTest extends KernelTestCase
{
    private const PROD = [
        'APP_ENV' => 'prod',
        'APP_SECRET' => 'f3c1e0b2a9d84c7e6b5a4f3e2d1c0b9a8f7e6d5c4b3a2f1e',
        'DATABASE_URL' => 'sqlite:///var/data_prod.db',
        'MAILER_DSN' => 'smtp://hello%40giulia-pizza-gorges.fr:secret@ssl0.ovh.net:587',
        'CONTACT_FROM_EMAIL' => 'hello@giulia-pizza-gorges.fr',
        'CONTACT_TO_EMAIL' => 'hello@giulia-pizza-gorges.fr',
        'GA_MEASUREMENT_ID' => '',
        'DEFAULT_URI' => 'https://giulia-pizza-gorges.fr',
    ];

    private string $dir;
    private array $savedServer;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->savedServer = $_SERVER;
        $this->dir = sys_get_temp_dir() . '/giulia-verif-' . bin2hex(random_bytes(4));
        $project = self::getContainer()->getParameter('kernel.project_dir');
        $fs = new Filesystem();
        $fs->mkdir([$this->dir . '/var', $this->dir . '/public']);
        $fs->copy($project . '/composer.json', $this->dir . '/composer.json');
        $fs->copy($project . '/.env.local.dist', $this->dir . '/.env.local.dist');
        $fs->dumpFile($this->dir . '/public/menu.pdf', '%PDF');
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        (new Filesystem())->remove($this->dir);
        parent::tearDown();
    }

    private function command(): VerifyCommand
    {
        $c = self::getContainer();

        return new VerifyCommand(new HealthCheck(
            $this->dir, 'prod',
            $c->get(EntityManagerInterface::class),
            $c->get(AllowedEmailRepositoryInterface::class),
            $c->get(SqliteBackup::class),
            $c->get('doctrine.migrations.dependency_factory'),
            $c->get(DiskBudget::class),
            $c->get(Maintenance::class),
            $c->get(SchemaUpgrader::class),
            $c->get(\App\Access\Infrastructure\SymfonyLoginCodeMailer::class),
        ));
    }

    /** @return array{int, string} */
    private function verify(array $env, ?string $localFile = null): array
    {
        $local = $localFile ?? implode("\n", array_map(static fn ($k, $v) => "$k=$v", array_keys($env), $env));
        file_put_contents($this->dir . '/.env.local', $local);
        foreach ($env as $key => $value) {
            $_SERVER[$key] = $value;
        }

        $command = $this->command();
        $output = new BufferedOutput();
        $code = $command($output, beforeDeploy: true);

        return [$code, $output->fetch()];
    }

    public function test_a_complete_production_configuration_passes(): void
    {
        [$code, $out] = $this->verify(self::PROD);

        self::assertSame(0, $code, $out);
        self::assertStringContainsString('✔ Toutes les clés obligatoires sont renseignées.', $out);
        self::assertStringContainsString('✔ DEFAULT_URI en https', $out);
    }

    public function test_example_values_and_empty_secret_are_blocking(): void
    {
        [$code, $out] = $this->verify(['APP_SECRET' => '', 'MAILER_DSN' => 'smtp://UTILISATEUR:MOTDEPASSE@HOTE:587'] + self::PROD);

        self::assertSame(1, $code);
        self::assertStringContainsString('✖ Clés obligatoires vides : APP_SECRET.', $out);
        self::assertStringContainsString('✖ Valeurs d\'exemple à remplacer : MAILER_DSN.', $out);
    }

    public function test_production_needs_https_and_a_real_mailer(): void
    {
        [$code, $out] = $this->verify(['DEFAULT_URI' => 'http://localhost', 'MAILER_DSN' => 'null://null'] + self::PROD);

        self::assertSame(1, $code);
        self::assertStringContainsString('✖ DEFAULT_URI doit être l\'adresse publique en https', $out);
        self::assertStringContainsString('✖ MAILER_DSN vaut null', $out);
    }

    public function test_obsolete_keys_only_warn(): void
    {
        $env = self::PROD + ['MESSENGER_TRANSPORT_DSN' => 'doctrine://default'];

        [$code, $out] = $this->verify($env);

        self::assertSame(0, $code, $out);
        self::assertStringContainsString('⚠ Clés obsolètes dans .env.local : MESSENGER_TRANSPORT_DSN', $out);
    }

    public function test_a_non_sqlite_database_is_blocking(): void
    {
        [$code, $out] = $this->verify(['DATABASE_URL' => 'postgresql://app:secret@127.0.0.1:5432/giulia'] + self::PROD);

        self::assertSame(1, $code);
        self::assertStringContainsString('✖ DATABASE_URL n\'est pas une base SQLite', $out);
        self::assertStringNotContainsString('secret', $out, 'Aucune valeur affichée.');
    }

    public function test_a_missing_local_file_is_blocking(): void
    {
        $command = $this->command();
        $output = new BufferedOutput();

        self::assertSame(1, $command($output, beforeDeploy: true));
        self::assertStringContainsString('✖ .env.local absent : le créer avec « make env »', $output->fetch());
    }
}
