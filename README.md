# splicewire/laravel-beam-embed

The generic embed subsystem for Beam hosts: publishing an embed, spawning its sessions, budgeting and
metering its spend, retention, escalation, the groundedness signal and the humanity check, plus the
capability grant, token and tier value objects and the embed models (`Embed`, `Visitor`, `EmbedKey`,
`EmbedSpendReservation`, `EmbedCapabilityAudit`). Tenancy, Commerce and Threads are optional integrations.

An Embed is its own record. It stores its registered type and a morph to its source; the source keeps its
content. When Threads is installed, conversation operations on an Embed delegate to its Thread source.
A bare host can publish a registered non-conversation source and serve its config by key. Keys and spawned sessions
refer to the Embed ID, not the source ID.

Knowledge grounding sits behind two ports, `KnowledgePivotFreezer` and `ScopeResolver`. The package binds
no-op defaults, so a bare Beam site works, and a knowledge-aware host binds the real implementations. Routes,
controllers and config stay with the host.

## Install

Require `splicewire/laravel-beam-embed`, then run `php artisan splicewire:beam:install`. The install step
publishes migrations for the integrations present in the host. A tenant host publishes the tenant and
central stubs for its tenant and central passes; a host without tenancy publishes the ordinary schema
stubs, including its embed-key table, into its default migration pass.

## Create and publish

A host registers an `EmbedSourceResolver` for each supported source morph alias. The resolver returns a
display name and either a fixed type or `null`. A fixed type is derived when omitted and a conflicting
request is refused. For an open source, the requested type must be registered and its `sourceKinds()`
must include the source alias.

Tower exposes draft creation as `POST embeds`, with `sourceKind`, `sourceId`, and an optional `type`.
The first `POST embeds/{id}/publish` creates the key and returns its plaintext once; later calls republish
the source content without returning the plaintext again. The same `EmbedPublisher` path serves both HTTP
creation/publication and host provisioning commands.

## Example: serve your own embed type

An embed type is one flavour of remote embed, with the handlers behind the capabilities a widget can call.
The package registers `generic`, which refuses every capability. Register your own from a provider and make
it the default:

```php
use Splicewire\Beam\Embed\Types\EmbedTypeRegistry;

$this->callAfterResolving(EmbedTypeRegistry::class, function (EmbedTypeRegistry $registry) {
    $registry->register(new ConciergeEmbedType);
    $registry->setDefault(ConciergeEmbedType::Key);
});
```

## Registries

This package declares one registry:

- [`beam.embed.types`](docs/registries/beam.embed.types.mdx): the embed types a host serves. The package
  registers `generic` into it.

It registers into three registries `splicewire/laravel-beam` owns:

- [`beam.install.steps`](https://github.com/splicewire/laravel-beam/blob/main/docs/registries/beam.install.steps.mdx):
  the install step that publishes the migration stubs.
- [`beam.doctor.audits`](https://github.com/splicewire/laravel-beam/blob/main/docs/registries/beam.doctor.audits.mdx):
  the audit of the package's own published migrations.
- [`beam.particle.resource-contributions`](https://github.com/splicewire/laravel-beam/blob/main/docs/registries/beam.particle.resource-contributions.mdx):
  the `embed` slice of the `me` resource, which carries the support launcher's publishable key.

See [ADR-0001](docs/adr/0001-an-embed-is-a-record-that-points-to-a-source.md) for the record/source boundary.

## Testing

Run `composer test`.

## Central embed-key upgrades

The package publishes `central/rename_embed_key_pointer` with the `beam-embed-migrations` tag.
On a subsequent application boot, it registers only the host's published
`database/migrations/central/*_rename_embed_key_pointer.php` files for normal `migrate`.
It does not load the rest of the central directory or any tenant migration, and never runs
package-source stubs directly. A host must publish its migrations before that migrate invocation.

The rename preserves existing key rows while moving `published_chat_id` to `embed_id`.
With this version's published stub, it does nothing when `embed_id` already exists or `embed_keys`
is absent. Rollback is forward-only: it removes the migration's ledger entry without renaming a
current pointer back to the legacy name, including on a fresh schema where `up()` did nothing.

Existing hosts retain their old published migration copy and its old guard until they re-publish.
As part of the **held adoption step**, adopting hosts must re-publish this tag with
`XDEBUG_MODE=off herd php -d memory_limit=1G artisan vendor:publish --tag=beam-embed-migrations --force`
before their approved migration run. This updates the existing filename rather than adding a duplicate.
Adopting this version therefore changes what the next live migration will execute: hosts must obtain
their required migration/deployment approval before adopting it. The flagship's owner-held live step and its
host adoption/repin hold remain in force (owner-review-20261112 ticket 35).

The central migration fixture tests require the isolated PostgreSQL database supplied by the
native launch runner through beam-dev; outside that context they explicitly skip. The package's
`extra.splicewire.test-full.db-env` maps only its test connection and adds no runtime dependency.
