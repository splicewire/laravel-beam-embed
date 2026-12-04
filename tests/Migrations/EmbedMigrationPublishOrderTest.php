<?php

namespace Splicewire\Beam\Embed\Tests\Migrations;

use Illuminate\Filesystem\Filesystem;
use ReflectionMethod;
use Splicewire\Beam\Embed\BeamEmbedServiceProvider;
use Splicewire\Beam\Embed\Tests\TestCase;

class EmbedMigrationPublishOrderTest extends TestCase
{
    private string $fixtureDatabasePath;

    protected function setUp(): void
    {
        $this->fixtureDatabasePath = sys_get_temp_dir().'/beam-embed-publish-'.bin2hex(random_bytes(8));
        (new Filesystem)->makeDirectory($this->fixtureDatabasePath, 0755, true);
        parent::setUp();
    }

    protected function defineEnvironment($app): void
    {
        $app->useDatabasePath($this->fixtureDatabasePath);
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->fixtureDatabasePath);
        }
    }

    public function test_install_manifest_selects_tenant_tags_when_tenancy_is_installed(): void
    {
        $method = new ReflectionMethod(BeamEmbedServiceProvider::class, 'migrationPublishTags');
        $this->assertSame(
            ['beam-embed-tenant-migrations', 'beam-embed-central-migrations'],
            $method->invoke(new BeamEmbedServiceProvider($this->app)),
        );
    }

    public function test_tenant_backfill_publishes_after_the_embeds_table(): void
    {
        $this->artisan('vendor:publish', [
            '--tag' => 'beam-embed-tenant-migrations',
            '--force' => true,
        ])->assertExitCode(0);

        $migrations = database_path('migrations/tenant');
        $create = glob($migrations.'/*_create_embeds_table.php') ?: [];
        $backfill = glob($migrations.'/*_backfill_legacy_embeds.php') ?: [];
        $this->assertCount(1, $create);
        $this->assertCount(1, $backfill);
        $this->assertLessThan(basename($backfill[0]), basename($create[0]));
    }
}
