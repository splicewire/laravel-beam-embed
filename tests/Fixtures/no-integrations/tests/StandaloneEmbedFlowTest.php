<?php

namespace NoIntegrations;

use Composer\InstalledVersions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Orchestra\Testbench\TestCase;
use ReflectionMethod;
use Splicewire\Beam\Embed\BeamEmbedServiceProvider;
use Splicewire\Beam\Embed\Capability\CapabilityBroker;
use Splicewire\Beam\Embed\Contracts\EmbedSourceResolver;
use Splicewire\Beam\Embed\EmbedBudget;
use Splicewire\Beam\Embed\EmbedPublisher;
use Splicewire\Beam\Embed\Models\Embed;
use Splicewire\Beam\Embed\Models\EmbedKey;
use Splicewire\Beam\Embed\Sources\EmbedSourceRegistry;
use Splicewire\Beam\Embed\Sources\EmbedSourceResolution;
use Splicewire\Beam\Embed\Types\EmbedType;
use Splicewire\Beam\Embed\Types\EmbedTypeRegistry;
use Symfony\Component\HttpFoundation\JsonResponse;

final class StandaloneEmbedFlowTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [BeamEmbedServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $name = getenv('BEAM_EMBED_TEST_DATABASE');
        $app['config']->set('database.default', 'default');
        $app['config']->set('database.connections.default', $name ? [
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertFalse(InstalledVersions::isInstalled('splicewire/laravel-beam-tenancy'));
        $this->assertFalse(InstalledVersions::isInstalled('splicewire/laravel-beam-commerce'));
        $this->assertFalse(InstalledVersions::isInstalled('splicewire/laravel-beam-threads'));
        $this->assertFalse(class_exists('Splicewire\\Beam\\Threads\\Contracts\\Conversation'));

        $method = new ReflectionMethod(BeamEmbedServiceProvider::class, 'migrationPublishTags');
        $this->assertSame(
            ['beam-embed-ordinary-migrations'],
            $method->invoke(new BeamEmbedServiceProvider($this->app)),
        );
    }

    public function test_a_no_integration_host_migrates_publishes_and_serves_an_embed_by_key(): void
    {
        Schema::create('fixture_sources', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->timestamps();
        });
        $source = new FixtureSource;
        $source->forceFill(['id' => '8e96dc73-ffb6-42ac-b38a-7cf6d96f6a36', 'title' => 'Standalone'])->save();
        Relation::morphMap(['fixture-source' => FixtureSource::class]);

        $sources = $this->app->make(EmbedSourceRegistry::class);
        $sources->register('fixture-source', new class implements EmbedSourceResolver
        {
            public function resolve(Model $source): EmbedSourceResolution
            {
                return new EmbedSourceResolution('Standalone fixture', 'fixture');
            }
        });
        $types = $this->app->make(EmbedTypeRegistry::class);
        $types->register(new FixtureType);

        $this->artisan('vendor:publish', ['--tag' => 'beam-embed-ordinary-migrations', '--force' => true])->assertExitCode(0);
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->assertTrue(Schema::hasTable('embeds'));
        $this->assertTrue(Schema::hasTable('embed_keys'));
        $this->assertTrue(Schema::hasTable('embed_sessions'));
        $this->assertTrue(Schema::hasTable('embed_capability_audits'));
        $this->assertTrue(Schema::hasTable('embed_spend_reservations'));
        $this->assertSame([], glob(database_path('migrations/tenant/*.php')) ?: []);

        $publisher = $this->app->make(EmbedPublisher::class);
        $embed = $publisher->create($source, 'fixture');
        $published = $publisher->publish($embed);
        $this->assertNull($published['key']->tenant_id);
        $this->assertSame('default', $published['key']->getConnection()->getName());

        Route::get('/embed/config/{key}', function (string $key): JsonResponse {
            $record = EmbedKey::findByPlaintext($key);
            abort_if($record === null || $record->isRevoked(), 404);
            $embed = Embed::query()->findOrFail($record->embed_id);
            $type = app(EmbedTypeRegistry::class)->get($embed->type);

            return response()->json([
                'type' => $type->key(),
                'label' => $type->label(),
                'schema' => $type->configSchema(),
                'client' => $type->clientScriptUrl(),
            ]);
        });

        $this->getJson('/embed/config/'.$published['plaintext'])
            ->assertOk()
            ->assertJsonPath('type', 'fixture')
            ->assertJsonPath('label', 'Standalone fixture')
            ->assertJsonPath('client', 'https://example.test/fixture.js');

        $budget = $this->app->make(EmbedBudget::class);
        $message = 'embed spend budgeting requires splicewire/laravel-beam-commerce';

        try {
            $budget->resolve($embed, null);
            $this->fail('Resolving an embed budget without Commerce must be refused.');
        } catch (LogicException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }

        try {
            $budget->reserve($embed, $published['key']->id, 'fixture-session');
            $this->fail('Reserving an embed budget without Commerce must be refused.');
        } catch (LogicException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }

        $this->assertSame(0, DB::table('embed_spend_reservations')->count());
        $this->assertSame(0, DB::table('embed_capability_audits')->count());
        $this->assertFalse(Schema::hasTable('token_transactions'), 'Without Commerce, no usage-meter ledger exists to write.');
    }
}

final class FixtureSource extends Model
{
    protected $table = 'fixture_sources';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    public function getMorphClass(): string
    {
        return 'fixture-source';
    }
}

final class FixtureType implements EmbedType
{
    public function key(): string
    {
        return 'fixture';
    }

    public function label(): string
    {
        return 'Standalone fixture';
    }

    public function sourceKinds(): array
    {
        return ['fixture-source'];
    }

    public function configSchema(): array
    {
        return ['type' => 'object'];
    }

    public function clientScriptUrl(): ?string
    {
        return 'https://example.test/fixture.js';
    }

    public function capabilityHandlers(): array
    {
        return [];
    }

    public function brokerClass(): string
    {
        return CapabilityBroker::class;
    }
}
