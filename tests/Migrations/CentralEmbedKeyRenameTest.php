<?php

namespace Splicewire\Beam\Embed\Tests\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Splicewire\Beam\Embed\Tests\TestCase;

class CentralEmbedKeyRenameTest extends TestCase
{
    private string $fixtureDatabasePath;

    protected function setUp(): void
    {
        $this->fixtureDatabasePath = sys_get_temp_dir().'/beam-embed-central-'.bin2hex(random_bytes(8));
        (new Filesystem)->makeDirectory($this->fixtureDatabasePath, 0755, true);
        parent::setUp();

        if (! getenv('BEAM_EMBED_TEST_DATABASE')) {
            $this->markTestSkipped('Requires the beam-dev isolated database supplied by native test-full --pgsql.');
        }

        $this->artisan('vendor:publish', ['--tag' => 'beam-embed-migrations', '--force' => true])->assertExitCode(0);
        // A real host publishes once, then boots again for its normal migrate invocation.
        $this->refreshApplication();
        Schema::connection('central')->dropAllTables();
    }

    protected function defineEnvironment($app): void
    {
        $app->useDatabasePath($this->fixtureDatabasePath);
        $name = getenv('BEAM_EMBED_TEST_DATABASE');
        if ($name && ! str_starts_with($name, 'test_')) {
            throw new \RuntimeException('The migration fixture requires a beam-dev test_ database.');
        }
        $app['config']->set('database.default', 'central');
        $app['config']->set('database.connections.central', $name ? [
            'driver' => 'pgsql',
            'host' => getenv('BEAM_EMBED_TEST_HOST') ?: '127.0.0.1',
            'port' => getenv('BEAM_EMBED_TEST_PORT') ?: '5432',
            'database' => $name,
            'username' => getenv('BEAM_EMBED_TEST_USERNAME') ?: 'postgres',
            'password' => getenv('BEAM_EMBED_TEST_PASSWORD') ?: '',
            'charset' => 'utf8',
            'prefix' => '',
            'search_path' => 'public',
        ] : ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->fixtureDatabasePath);
        }
    }

    public function test_normal_migrate_renames_the_old_pointer_and_preserves_its_row(): void
    {
        Schema::connection('central')->create('embed_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('published_chat_id');
        });
        $id = '4a253ef3-1395-479a-8836-6ee0ea3a194b';
        $embed = '3cbbe4fb-a3fb-4054-8554-0ba120a9444c';
        DB::connection('central')->table('embed_keys')->insert(['id' => $id, 'published_chat_id' => $embed]);

        $this->artisan('migrate', ['--database' => 'central', '--force' => true])->assertExitCode(0);

        $this->assertTrue(Schema::connection('central')->hasColumn('embed_keys', 'embed_id'));
        $this->assertFalse(Schema::connection('central')->hasColumn('embed_keys', 'published_chat_id'));
        $this->assertSame($embed, DB::connection('central')->table('embed_keys')->where('id', $id)->value('embed_id'));
        $this->artisan('migrate', ['--database' => 'central', '--force' => true])->assertExitCode(0);
        $this->assertSame(1, DB::connection('central')->table('embed_keys')->count());
    }

    public function test_normal_migrate_keeps_a_fresh_schema_unchanged(): void
    {
        Schema::connection('central')->create('embed_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('embed_id');
        });
        $this->artisan('migrate', ['--database' => 'central', '--force' => true])->assertExitCode(0);
        $this->assertTrue(Schema::connection('central')->hasColumn('embed_keys', 'embed_id'));
        $this->assertFalse(Schema::connection('central')->hasColumn('embed_keys', 'published_chat_id'));
    }

    public function test_rollback_keeps_a_fresh_schema_and_its_pointer_intact(): void
    {
        Schema::connection('central')->create('embed_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('embed_id');
        });
        $id = '4a253ef3-1395-479a-8836-6ee0ea3a194b';
        $embed = '3cbbe4fb-a3fb-4054-8554-0ba120a9444c';
        DB::connection('central')->table('embed_keys')->insert(['id' => $id, 'embed_id' => $embed]);

        $this->artisan('migrate', ['--database' => 'central', '--force' => true])->assertExitCode(0);
        $this->artisan('migrate:rollback', ['--database' => 'central', '--force' => true])->assertExitCode(0);

        $this->assertTrue(Schema::connection('central')->hasColumn('embed_keys', 'embed_id'));
        $this->assertFalse(Schema::connection('central')->hasColumn('embed_keys', 'published_chat_id'));
        $this->assertSame($embed, DB::connection('central')->table('embed_keys')->where('id', $id)->value('embed_id'));
    }

    public function test_existing_embed_id_is_not_overwritten_even_if_the_legacy_column_remains(): void
    {
        Schema::connection('central')->create('embed_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('published_chat_id');
            $table->uuid('embed_id');
        });
        $this->artisan('migrate', ['--database' => 'central', '--force' => true])->assertExitCode(0);
        $this->assertTrue(Schema::connection('central')->hasColumn('embed_keys', 'embed_id'));
        $this->assertTrue(Schema::connection('central')->hasColumn('embed_keys', 'published_chat_id'));
    }

    public function test_normal_migrate_is_a_no_op_without_embed_keys_and_leaves_tenant_tables_unloaded(): void
    {
        $this->artisan('migrate', ['--database' => 'central', '--force' => true])->assertExitCode(0);
        $this->assertFalse(Schema::connection('central')->hasTable('embed_keys'));
        $this->assertFalse(Schema::connection('central')->hasTable('embeds'));
        $this->assertFalse(Schema::connection('central')->hasTable('embed_sessions'));
    }

    public function test_a_tenant_host_republishing_the_legacy_tag_never_gets_ordinary_schema_copies(): void
    {
        $this->artisan('vendor:publish', ['--tag' => 'beam-embed-migrations', '--force' => true])->assertExitCode(0);

        $this->assertNotEmpty(glob($this->fixtureDatabasePath.'/migrations/tenant/*_create_embeds_table.php') ?: []);
        $this->assertSame([], glob($this->fixtureDatabasePath.'/migrations/*_create_embeds_table.php') ?: []);
        $this->assertSame([], glob($this->fixtureDatabasePath.'/migrations/*_create_embed_keys_table.php') ?: []);
    }
}
