<?php

namespace Splicewire\Beam\Embed\Integrations\Threads;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Splicewire\Beam\Embed\Models\EmbedSession;
use Splicewire\Beam\Threads\Enums\ParticipantRole;
use Splicewire\Beam\Threads\Enums\ThreadKind;

final class LegacyEmbedBackfill
{
    public static function run(): void
    {
        $threadClass = 'Splicewire\\Beam\\Threads\\Models\\Thread';
        $participantClass = 'Splicewire\\Beam\\Threads\\Models\\Participant';
        if (! class_exists($threadClass) || ! class_exists($participantClass)) {
            return;
        }

        $threads = (new $threadClass)->getTable();
        $participants = (new $participantClass)->getTable();
        $sessions = (new EmbedSession)->getTable();
        if (! Schema::hasTable($threads)) {
            return;
        }

        $templateKind = ThreadKind::EmbedTemplate->value;
        $ownerRole = ParticipantRole::Owner->value;
        DB::table($threads)->where('kind', $templateKind)->orderBy('id')->get(['id', 'visibility'])
            ->each(function (object $thread) use ($sessions, $participants, $ownerRole): void {
                $userId = Schema::hasTable($participants)
                    ? DB::table($participants)->where('thread_id', $thread->id)
                        ->where('role', $ownerRole)
                        ->where('actor_type', 'user')->value('actor_id')
                    : null;
                $session = Schema::hasTable($sessions)
                    ? DB::table($sessions)->where('thread_id', $thread->id)->first()
                    : null;
                DB::table('embeds')->insertOrIgnore([
                    'id' => $thread->id,
                    'type' => 'concierge',
                    'source_type' => 'thread',
                    'source_id' => $thread->id,
                    'user_id' => $userId,
                    'visibility' => $thread->visibility,
                    'embed_policy' => $session?->embed_policy,
                    'retention_days' => $session?->retention_days,
                    'created_at' => $session?->created_at ?? now(),
                    'updated_at' => $session?->updated_at ?? now(),
                ]);
            });
    }
}
