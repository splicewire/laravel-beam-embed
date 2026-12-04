<?php

namespace Splicewire\Beam\Embed\Tests\OptionalIntegrations;

use InvalidArgumentException;
use Mockery;
use Splicewire\Beam\Embed\Capability\CapabilityGrant;
use Splicewire\Beam\Embed\Capability\CapabilityToken;
use Splicewire\Beam\Embed\Capability\TrustTier;
use Splicewire\Beam\Embed\Contracts\ScopeResolver;
use Splicewire\Beam\Embed\Contracts\TenantContext;
use Splicewire\Beam\Embed\EmbedBudget;
use Splicewire\Beam\Embed\EmbedSpawner;
use Splicewire\Beam\Embed\Models\Embed;
use Splicewire\Beam\Embed\Models\Thread;
use Splicewire\Beam\Embed\Models\Visitor;
use Splicewire\Beam\Embed\NullKnowledgePivotFreezer;
use Splicewire\Beam\Embed\NullScopeResolver;
use Splicewire\Beam\Embed\NullTenantContext;
use Splicewire\Beam\Embed\Tests\TestCase;
use Splicewire\Beam\Threads\Contracts\Conversation;

class ConversationEntrypointsTest extends TestCase
{
    public function test_spawner_accepts_an_embed_and_keeps_the_threads_source_guard(): void
    {
        $source = Mockery::mock(Conversation::class);
        $source->shouldReceive('isPublished')->once()->andReturn(false);

        $embed = new class extends Embed
        {
            public Conversation $sourceRecord;

            public function versionableRecord(): Conversation
            {
                return $this->sourceRecord;
            }
        };
        $embed->sourceRecord = $source;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Can only spawn a session from a published embed source.');

        (new EmbedSpawner(new NullKnowledgePivotFreezer))->spawn($embed, new Visitor);
    }

    public function test_budget_reserve_accepts_an_embed_with_no_wallet_or_tenant(): void
    {
        config(['embed.default_wallet_credit_usd' => null]);
        $this->app->instance(TenantContext::class, new NullTenantContext);

        $embed = new Embed;
        $embed->forceFill(['embed_policy' => ['enabled' => true, 'wallet_credit_usd' => null]]);

        $verdict = (new EmbedBudget)->reserve($embed, 'embed-key');

        $this->assertTrue($verdict->allowed);
        $this->assertTrue($verdict->uncapped);
    }

    public function test_capability_entrypoints_accept_an_embed_and_scope_its_conversation_source(): void
    {
        $embed = new class extends Embed
        {
            public Conversation $sourceRecord;

            public function versionableRecord(): Conversation
            {
                return $this->sourceRecord;
            }
        };
        $embed->setAttribute('id', '4a253ef3-1395-479a-8836-6ee0ea3a194b');
        $embed->sourceRecord = new Thread;
        $this->app->instance(ScopeResolver::class, new NullScopeResolver);

        $grant = CapabilityGrant::forSession($embed, TrustTier::UntrustedPublisher, 'embed-key');
        $token = CapabilityToken::mint($embed, TrustTier::UntrustedPublisher, 'embed-key');

        $this->assertSame('4a253ef3-1395-479a-8836-6ee0ea3a194b', $grant->sessionId);
        $this->assertSame([], $grant->siloIds);
        $this->assertSame($grant->sessionId, $token->grant->sessionId);
    }
}
