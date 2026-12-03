<?php

namespace Splicewire\Beam\Embed\Tests\OptionalIntegrations;

use Illuminate\Database\Eloquent\Model;
use Splicewire\Beam\Embed\Models\Embed;
use Splicewire\Beam\Embed\Tests\TestCase;

class EmbedOptionalityTest extends TestCase
{
    public function test_embed_uses_its_own_conversation_contract(): void
    {
        $this->assertTrue(interface_exists('Splicewire\\Beam\\Embed\\Contracts\\EmbedConversation'));
        $this->assertContains(
            'Splicewire\\Beam\\Embed\\Contracts\\EmbedConversation',
            class_implements(Embed::class),
        );
        $this->assertNotContains(
            'Splicewire\\Beam\\Threads\\Contracts\\Conversation',
            class_implements(Embed::class),
        );

        $this->assertTrue(method_exists(Embed::class, 'toVersionSnapshot'));
        $this->assertTrue(method_exists(Embed::class, 'versionableRecord'));

        $embed = new Embed;
        $embed->setRelation('source', new class extends Model
        {
            protected $guarded = [];
        });
        $embed->source->forceFill(['model' => 'fixture/model', 'instructions_text' => 'Keep this projection']);
        $this->assertSame('fixture/model', $embed->model);
        $this->assertSame('Keep this projection', $embed->instructions_text);
    }

    public function test_optional_integrations_are_suggested_and_kept_in_dev_for_package_tests(): void
    {
        $composer = json_decode(file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

        foreach ([
            'splicewire/laravel-beam-tenancy',
            'splicewire/laravel-beam-commerce',
            'splicewire/laravel-beam-threads',
        ] as $package) {
            $this->assertArrayNotHasKey($package, $composer['require']);
            $this->assertArrayHasKey($package, $composer['suggest']);
            $this->assertArrayHasKey($package, $composer['require-dev']);
        }
    }
}
