<?php

namespace Splicewire\Beam\Embed\Tests\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Splicewire\Beam\Embed\Integrations\Threads\LegacyEmbedBackfill;
use Splicewire\Beam\Embed\Tests\TestCase;
use Splicewire\Beam\Threads\Enums\ThreadKind;

class LegacyEmbedBackfillTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'beam.threads.tables.threads' => 'beam_threads',
            'beam.threads.tables.participants' => 'beam_thread_participants',
        ]);

        Schema::dropIfExists('embeds');
        Schema::dropIfExists('embed_sessions');
        Schema::dropIfExists('beam_thread_participants');
        Schema::dropIfExists('beam_threads');

        Schema::create('beam_threads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind');
            $table->string('visibility')->nullable();
        });
        Schema::create('beam_thread_participants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('thread_id');
            $table->string('role');
            $table->string('actor_type');
            $table->uuid('actor_id')->nullable();
        });
        Schema::create('embed_sessions', function (Blueprint $table): void {
            $table->uuid('thread_id')->primary();
            $table->json('embed_policy')->nullable();
            $table->unsignedInteger('retention_days')->nullable();
            $table->timestamps();
        });
        Schema::create('embeds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('source_type');
            $table->uuid('source_id');
            $table->uuid('user_id')->nullable();
            $table->string('visibility')->nullable();
            $table->json('embed_policy')->nullable();
            $table->unsignedInteger('retention_days')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('embeds');
        Schema::dropIfExists('embed_sessions');
        Schema::dropIfExists('beam_thread_participants');
        Schema::dropIfExists('beam_threads');

        parent::tearDown();
    }

    public function test_backfill_preserves_existing_post_split_embed_data_when_repeated(): void
    {
        $existingId = '4a253ef3-1395-479a-8836-6ee0ea3a194b';
        $missingId = '3cbbe4fb-a3fb-4054-8554-0ba120a9444c';
        foreach ([$existingId, $missingId] as $id) {
            DB::table('beam_threads')->insert([
                'id' => $id,
                'kind' => ThreadKind::EmbedTemplate->value,
                'visibility' => 'public',
            ]);
            DB::table('embed_sessions')->insert([
                'thread_id' => $id,
                'embed_policy' => json_encode(['legacy' => true]),
                'retention_days' => 90,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $livePolicy = ['allowed_origins' => ['https://example.test'], 'wallet_credit_usd' => 12.5];
        DB::table('embeds')->insert([
            'id' => $existingId,
            'type' => 'concierge',
            'source_type' => 'thread',
            'source_id' => $existingId,
            'visibility' => 'public',
            'embed_policy' => json_encode($livePolicy),
            'retention_days' => 17,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        LegacyEmbedBackfill::run();
        LegacyEmbedBackfill::run();

        $existing = DB::table('embeds')->where('id', $existingId)->first();
        $this->assertSame($livePolicy, json_decode($existing->embed_policy, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame(17, (int) $existing->retention_days);
        $this->assertSame(2, DB::table('embeds')->count());
        $this->assertSame($missingId, DB::table('embeds')->where('id', $missingId)->value('id'));
    }
}
