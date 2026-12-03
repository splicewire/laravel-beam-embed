<?php

namespace Splicewire\Beam\Embed\Contracts;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Rushing\Versioning\Contracts\Versionable;
use Rushing\Versioning\Models\Version;

/** Conversation-shaped projection owned by an Embed, independent of optional Threads. */
interface EmbedConversation extends Versionable
{
    /** The primary key of the embed record. */
    public function getKey();

    public function isPublished(): bool;

    public function headVersion(): ?Version;

    public function snapshotVersion(?string $label = null): Version;

    public function versionable(): mixed;

    public function versionableRecord(): mixed;

    /** The source conversation's messages relation when Threads is installed. */
    public function messages(): HasMany;

    /** @param array<string, mixed> $attributes */
    public function update(array $attributes = [], array $options = []);

    /**
     * @return array<string, mixed>
     *
     * @deprecated Consumers should use the concrete Embed projection fields they need.
     */
    public function toVersionSnapshot(): array;

    /** @param array<string, mixed> $snapshot */
    public function restoreVersionSnapshot(array $snapshot): void;

    public function versionPinAttribute(): string;
}
