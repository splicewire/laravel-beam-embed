<?php

namespace Splicewire\Beam\Embed\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Rushing\SchemaConvergence\ConvergentTable;

/** Canonical, integration-free schema definitions shared by host-specific migration stubs. */
final class EmbedSchemas
{
    public static function embeds(): void
    {
        ConvergentTable::named('embeds')->define(function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('source_type');
            $table->uuid('source_id');
            $table->uuid('user_id')->nullable()->index();
            $table->string('visibility')->nullable()->index();
            $table->json('embed_policy')->nullable();
            $table->unsignedInteger('retention_days')->nullable();
            $table->timestamps();
            $table->index(['source_type', 'source_id']);
        })->assert();
    }

    public static function sessions(): void
    {
        ConvergentTable::named('embed_sessions')->define(function (Blueprint $table): void {
            $table->uuid('thread_id')->primary();
            $table->uuid('visitor_id')->nullable()->index();
            $table->uuid('published_from_id')->nullable()->index();
            $table->json('snapshot_config')->nullable();
            $table->unsignedInteger('template_version')->nullable();
            $table->json('embed_policy')->nullable();
            $table->unsignedInteger('retention_days')->nullable();
            $table->string('session_status')->nullable();
            $table->timestamps();
        })->assert();
    }

    public static function capabilityAudits(): void
    {
        ConvergentTable::named('embed_capability_audits')->define(function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('embed_key_id')->index();
            $table->uuid('session_id')->nullable()->index();
            $table->string('capability')->index();
            $table->string('tier');
            $table->boolean('allowed');
            $table->string('refusal_reason')->nullable();
            $table->json('request')->nullable();
            $table->timestamps();
        })->assert();
    }

    public static function spendReservations(): void
    {
        ConvergentTable::named('embed_spend_reservations')->define(function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('embed_key_id')->index();
            $table->uuid('session_id')->nullable()->index();
            $table->decimal('estimated_usd', 12, 4);
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        })->assert();
    }

    public static function keys(): void
    {
        ConvergentTable::named('embed_keys')->define(function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key_hash')->unique();
            $table->string('last_four', 4);
            $table->boolean('self_deliver')->default(false);
            $table->text('key_plaintext')->nullable();
            $table->uuid('tenant_id')->nullable()->index();
            $table->uuid('embed_id')->index();
            $table->json('allowed_origins')->nullable();
            $table->timestamp('revoked_at')->nullable()->index();
            $table->timestamps();
        })->assert();
    }

    public static function drop(string $table): void
    {
        Schema::dropIfExists($table);
    }
}
