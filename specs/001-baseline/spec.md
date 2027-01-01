# Feature Specification: InstanceSettingsBundle baseline (100% code coverage)

**Feature Branch**: `001-baseline`  
**Created**: 2026-10-31  
**Status**: Active  

**Package**: `nowo-tech/instance-settings-bundle`  
**Configuration root**: `nowo_instance_settings`  
**Code inventory**: [`code-inventory.md`](code-inventory.md)  
**Integrator spec**: [`docs/SPEC-DRIVEN-DEVELOPMENT.md`](../../docs/SPEC-DRIVEN-DEVELOPMENT.md)

---

## Summary

The bundle gives Symfony apps one runtime settings store split into sections contributed by the host and by other
bundles (mailer, SMS, Mercure…): typed getters with defaults, secret fields encrypted at rest with
DoctrineEncryptBundle, a UiKit admin UI (one page per section, FormKit forms, CSRF, roles) and a versioned JSON
export / import (web and CLI) where secrets are left out or sealed with the instance key. Every read costs one query per
request and is safe in FrankenPHP worker mode.

---

## User Scenarios

### US-1 — Contribute a section (P1)

**Given** a service implementing `SettingsSectionInterface` (autoconfigured), **When** the container compiles,
**Then** the section gets a tab under `/admin/settings`, typed getters `<section>.<field>` and an export entry, ordered
by `#[AsSettingsSection(priority)]`; invalid or duplicate names fail on first use with the class in the message.

### US-2 — Read with defaults (P1)

**Given** a field with a default and no stored value, **When** code calls `get()` / `getString()` / `getInt()` /
`getFloat()` / `getBool()`, **Then** the default is returned; after a save the stored value is returned on the next
request in every worker; the first read of a request costs one query for all rows.

### US-3 — Edit a section (P1)

**Given** an admin (any role of `security.access_roles`, or the area roles of the section), **When** they submit the
section form with a valid CSRF token, **Then** the values are validated as a whole (types, required, e-mail / URL /
choice, field constraints) and stored, a success flash is shown and `SettingsChangedEvent` is dispatched; invalid
values are shown on their fields (422) and nothing is stored; a forged token gives 422 and nothing is stored.

### US-4 — Secrets (P1)

**Given** a `SettingField::secret()` field, **When** an admin types a value, **Then** it is stored encrypted at rest
(DoctrineEncrypt marker in the column), never rendered back in the form, kept when the field is left blank and removed
with the clear checkbox; `get()`, `getSection()` and Twig refuse it, `getSecret()` returns it decrypted.

### US-5 — Access (P1)

**Given** an anonymous user inside a firewall, **Then** the UI answers the firewall entry point (401 / login); a user
without the roles gets 403; tabs of sections the user may not open are hidden and their URLs answer 403; an empty role
list is refused at compile time; `allow_unauthenticated` is refused without `kernel.debug`.

### US-6 — Export (P1)

**Given** the import / export page or `nowo:instance-settings:export`, **When** an admin exports, **Then** a JSON
envelope (`schema`, `version`, `exported_at`, `settings`, `providers`) holds every portable plain value; secrets only
with `include_secrets`, only sealed (`enc:v1:`); the response is `private, no-store`, the CLI file mode 0600.

### US-7 — Import (P1)

**Given** an envelope, **When** it is uploaded (size-capped) or passed to `nowo:instance-settings:import`, **Then** it
is validated as a whole (schema, version, keys, sections, fields, portability, values, sealed secrets with this
instance key, provider data without credential-shaped keys, provider validation) and applied in one transaction; a
dry run only reports the keys; any refusal changes nothing and names the key, never the value.

### US-8 — Opt-in routes (P1)

**Given** a host whose routing is only `routing.controllers`, **When** the container is built, **Then** no bundle
route exists; the `nowo_instance_settings` loader import mounts them under `web_ui.path_prefix`.

---

## Functional Requirements

### Bundle and DI

- **FR-BUNDLE-001**: The bundle class registers `TwigPathsPass`, `CsrfProtectionPass`, `UnauthenticatedAccessPass`, `SecretEncryptionPass` and `SettingsSectionPass` (before optimization, priority 10) and exposes the `nowo_instance_settings` extension.
- **FR-CFG-001**: Strict configuration tree with safe defaults (`/admin/settings`, `ROLE_ADMIN`, `allow_unauthenticated: false`, sealed secrets allowed, 1 MiB cap, no prefix); invalid prefix, path, template page id, empty role lists, schema and upload cap fail with the path in the message.
- **FR-CFG-002**: The extension registers the registry, repository, prefix listener, normalizer, store (`kernel.reset`, public alias `InstanceSettingsInterface`), Twig extension, sealer, reader, portability service, CLI commands and route loader; with the UI on also the form types, page factory, access checker / guard / listener and the controller (`autoconfigure: false`, `controller.service_arguments`, `container.service_subscriber`); security switches must be literal booleans; the UI requires SecurityBundle unless `allow_unauthenticated`.
- **FR-CFG-003**: Autoconfiguration: `SettingsSectionInterface` → `nowo_instance_settings.section`; `#[AsSettingsSection]` → tag priority; `PortabilityProviderInterface` → `nowo_instance_settings.portability_provider`; `SettingsSectionPass` collapses duplicate section tags to the highest priority.
- **FR-CFG-004**: Prepends the Doctrine attribute mapping of `Entity/` and the FormKit profile `instance_settings` (unless the host defines it).
- **FR-CFG-005**: Fail-closed passes: no DoctrineEncrypt subscriber; UI without form CSRF / token manager; `allow_unauthenticated` without `kernel.debug`.
- **FR-TWIG-001**: `TwigPathsPass` prepends `templates/bundles/NowoInstanceSettingsBundle` (when present) and appends the bundle views under `@NowoInstanceSettingsBundle`.

### Sections and store

- **FR-SEC-001**: `SettingField` (named constructors, `notPortable()`, `withFormOptions()`, `labelKey()`, `matchesType()`) validates name, secret type, secret default, choices and default type; `SettingType` lists the types and which are strings.
- **FR-SEC-002**: `SettingsSectionRegistry` keeps sections in tag order, validates unique lower-snake-case section names and unique field names, resolves `<section>.<field>` keys and throws `UnknownSettingException` for unknown names.
- **FR-SEC-003**: `AbstractSettingsSection` defaults (label `<name>.label`, domain `messages`, no intro, no icon); intros may be a key, a UiKit `Label` or a `TranslatableMessage` (parameters); `SettingsSectionActionsInterface::getActions(SectionActionContext)` adds UiKit actions after the submit button (context: section, request, user); `InstanceSettingsRoutes` publishes the route names; `#[AsSettingsSection(priority)]`.
- **FR-STORE-001**: `InstanceSettings` returns stored values else defaults (stale types fall back to the default), typed getters throw `LogicException` on a type mismatch, `get()` refuses secrets and `getSecret()` refuses plain fields, `getSection()` omits secrets.
- **FR-STORE-002**: Reads load every row in one query, memoized for the current main request (weak reference), reloaded for a new main request, cleared by `reset()` and after saves.
- **FR-STORE-003**: `save()` validates all values (`ValueNormalizer`) before writing, throws `InvalidSettingValueException` (field => messages, no values), removes rows for null values (default again), writes only changes with one flush, logs names, dispatches `SettingsChangedEvent` (section, changed fields, secret fields, origin).
- **FR-STORE-004**: `ValueNormalizer` trims strings (not text), maps blank to null, coerces numeric and boolean strings, enforces required-without-default, http(s) URLs, non-finite floats refused, e-mail / URL / choice constraints and field constraints (when a validator is present).
- **FR-ORM-001**: `SettingValue` (section, name, JSON value, `#[Encrypted]` secret value stored with a terminator so it never ends with `<ENC>` nor equals `''` / `'0'`, undecrypted values read as no secret, updated at, unique section+name) and `DoctrineSettingValueRepository` (EM per call, closed EM reset, `HINT_REFRESH`, single-flush apply, transactional).
- **FR-ORM-002**: `TablePrefixListener` prefixes the bundle table and index names only, no-op without prefix.
- **FR-TWIG-002**: `instance_setting()` returns plain values and refuses secrets.

### Admin UI

- **FR-UI-001**: `InstanceSettingsRouteLoader` (`type: nowo_instance_settings`) reads the controller `#[Route]`s, prepends the prefix, skips portability routes when disabled, loads once.
- **FR-UI-002**: `SettingsController`: index redirects to the first accessible section (empty state otherwise); section page builds `SettingsSectionType`, saves with CSRF, maps violations to fields, 404 for unknown sections, 403 per area; portability page; export (POST + CSRF, attachment, `private, no-store`, export failure flash); import (form validation, reader, dry run, reason-coded flashes); portability actions 404 when disabled.
- **FR-UI-003**: Form types are FormKit types (profile `instance_settings`): `SettingsSectionType` (widgets per type, secrets via DoctrineEncrypt `SecretType` with only a stored flag and `error_bubbling: false` so violations render on the field), `PortabilityExportType` (`include_secrets` when allowed), `PortabilityImportType` (JSON `FileType` with size cap, dry run).
- **FR-UI-004**: `SettingsPageFactory` / `SettingsPages` build UiKit `SettingsPage` view models (tabs, current form, actions, header portability action, empty state, portability page) and resolve layout / template overrides; templates extend the UiKit settings scaffold.
- **FR-ACC-001**: `ConfigurableInstanceSettingsAccessChecker` (any role; area roles replace; empty or anonymous deny), `AllowAllInstanceSettingsAccessChecker`, custom checker alias; `AccessGuard` trusts the token only with a firewall context and denies with a Security exception inside an enabled firewall, 403 otherwise (no firewall or `security: false`); the web export / import only covers the sections the user may open; `area_roles` restricting sections requires an explicit `_portability` area when the import / export page is on; `InstanceSettingsAccessListener` (kernel.request, priority 7) guards the prefix and bundle controllers anywhere.

### Portability

- **FR-PORT-001**: `PortabilityEnvelope` header and validation (schema, version 1, known keys).
- **FR-PORT-002**: `ConfigPortability::export()` (portable plain values, providers, optional sealed secrets, section filter, logging).
- **FR-PORT-003**: `ConfigPortability::import()` (validate all — sections (optionally restricted to the caller's sections: `forbidden_section`, checked on the raw keys before any validation or unsealing), fields, secrets in clear, non-portable, values, sealed secrets, credential-shaped provider keys (normalised keys, words anywhere; also checked on provider exports), provider validation — then one transaction; dry run; `ImportResult`).
- **FR-PORT-004**: `DoctrineEncryptSecretSealer` seals `<schema>|<section>.<field>\n<plaintext>` with `EncryptUtil` (`enc:v2:`) and fails closed on malformed, unmarked, pass-through, foreign-key or other-context values and refuses a MysqlAes profile; `SecretSealerInterface`.
- **FR-PORT-005**: `JsonUploadReader` reads at most `max + 1` bytes from an upload or a path, depth 64, object root; `PortabilityException` reason codes with optional key.
- **FR-PORT-006**: CLI `nowo:instance-settings:export` (sections, sealed secrets, output file created 0600 in a private directory and renamed into place, symlinks refused, `--force` to replace a regular file) and `nowo:instance-settings:import` (dry run), non-zero exit with the reason code.

---

### Feature requirement groups

One line per requirement used by [`code-inventory.md`](code-inventory.md) whose full text is in a feature spec or in the product docs.

- **FR-IMG-001** ([spec 004 FR-001](../004-image-fields/spec.md)): `SettingType::Image`, `SettingField::image()`, `ImageSpec`; references `isf:<sha256>` only.
- **FR-IMG-002** ([spec 004 FR-002](../004-image-fields/spec.md)): Content sniffing (magic bytes + `getimagesizefromstring()`), header limits before decoding (4096 × 4096 px, field limits, memory budget), GD re-encode, PNG variants; fail closed without GD (compile time with the flag).
- **FR-IMG-003** ([spec 004 FR-003](../004-image-fields/spec.md)): `InstanceSettingsInterface::getFile()`, `instance_setting_file()`; `get()` never returns a reference.
- **FR-IMG-004** ([spec 004 FR-004](../004-image-fields/spec.md)): Database store behind `SettingFileStoreInterface`, content-addressed per field, orphan marking in the save transaction.
- **FR-IMG-005** ([spec 004 FR-005](../004-image-fields/spec.md)): File route outside the admin prefix, only when an image field exists; headers of contract §5.6; same 404 for every miss; area check for private fields; old hashes served until purged.
- **FR-IMG-006** ([spec 004 FR-006](../004-image-fields/spec.md)): Uploads only through the section form (CSRF, area role).
- **FR-IMG-007** ([spec 004 FR-007](../004-image-fields/spec.md)): Envelope v2 `files`, version 1 kept without image fields, full re-validation on import.
- **FR-IMG-008** ([spec 004 FR-008](../004-image-fields/spec.md)): `purge-files` with retention and dry run; fields removed from code orphan their images; referenced images are never deleted (marks heal, references re-read at delete time; audit IO-L1).
- **FR-IMG-009** ([spec 004 FR-009](../004-image-fields/spec.md)): Audit fields (log, event).
- **FR-SEED-001** ([spec 002](../002-seed-from-fallbacks/spec.md)): `SettingFallback` (plain / secret, validated field name, value held outside its properties: masked `__debugInfo()` / `jsonSerialize()`, serialization refused) and the optional `SectionFallbackProviderInterface::getFallbacks()`.
- **FR-SEED-002** ([spec 002](../002-seed-from-fallbacks/spec.md)): `FallbackSeeder::seed(?list $sections, bool $dryRun)`: only fields without a stored row; skips empty, unknown, secret-mismatch, invalid and duplicate fallbacks with a reason code; insert-only writes in one repository transaction with an in-transaction re-check (a concurrent row is kept, a unique-key race retries once); same validation and encryption as a save; `Instance settings saved.` log line and `SettingsChangedEvent` (`ORIGIN_SEED`) dispatched after the commit only; public service; one summary log line with names only.
- **FR-SEED-003** ([spec 002](../002-seed-from-fallbacks/spec.md)): `SeedReport`: examined sections, seeded keys, skipped keys + reasons, seeded secret keys, dry-run flag.
- **FR-SEED-004** ([spec 002](../002-seed-from-fallbacks/spec.md)): `nowo:instance-settings:seed-from-fallbacks` with `--section` (repeatable), `--dry-run`, `--strict`; prints names and reason codes only.
- **FR-SEED-005** ([spec 002](../002-seed-from-fallbacks/spec.md)): `TransactionStateGuard`: before a non-dry-run write, a DBAL nesting level > 0 with a native PDO connection not in a transaction throws; unknown native connections pass (best effort).
- **FR-SEED-006** ([spec 002](../002-seed-from-fallbacks/spec.md)): `SettingsSectionNoticesInterface::getNotices(SectionActionContext)`; `SettingsPageFactory::notices()` maps them to UiKit labels in the section domain; `section.html.twig` renders them as `flash_warning` alerts (`data-testid="instance-settings-notice"`).
- **FR-VIS-001** ([spec 003](../003-provider-dependent-fields/spec.md)): `SettingField::$visibleWhen` (`{field: string, in: list<string>}|null`), constructor argument `visibleWhen` and `withVisibleWhen(string $field, iterable $in)`; shape validated in the constructor (exactly `field` + `in`, field name pattern, not the field itself, at least one string / int / bool value; values normalized to strings, `true` → `'1'`, `false` → `''`, deduplicated). Kept by `notPortable()` and `withFormOptions()`.
- **FR-VIS-002** ([spec 003](../003-provider-dependent-fields/spec.md)): `SettingField::isVisibleFor(array $values)` and `SettingField::visibilityValue(mixed)`.
- **FR-VIS-003** ([spec 003](../003-provider-dependent-fields/spec.md)): `SettingsSectionRegistry` validates every `visible_when` when the definitions load: controlling field exists in the section, is not secret, is not provider-dependent; choice / bool controllers accept only their values.
- **FR-VIS-004** ([spec 003](../003-provider-dependent-fields/spec.md)): `SettingsSectionType` renders the option as `row_attr` with `Nowo\UiKitBundle\Form\VisibleWhen` (controlling input name `<form>[<field>]`), merged with a `row_attr` from `withFormOptions()`, for plain and secret fields. A `PRE_SUBMIT` listener replaces the submitted value of every field hidden for the submitted controlling value with its current view value; a hidden secret keeps only an explicit `clear`. The controlling value is normalized as the form type does (`submittedValue()`: `trim`, `empty_data` for an empty submission (1.3.1), then the view and model transformers in reverse), so the listener and the controller decide visibility on the same value.
- **FR-VIS-005** ([spec 003](../003-provider-dependent-fields/spec.md)): `SettingsController` saves only the fields visible for the submitted values (a hidden field is never validated, written or deleted), except a hidden secret with `clear` checked, whose stored row is deleted (audit SK-L1: remove an inactive provider's leaked credential; never writes a value).
- **FR-VIS-006** ([spec 003](../003-provider-dependent-fields/spec.md)): `SettingsPageFactory::hasVisibleWhenRows()`; the section page root gets `data-controller="visible-when"` only when a row carries the attributes (pages without `visible_when` unchanged).
- **FR-VIS-008** ([spec 003](../003-provider-dependent-fields/spec.md)): `InstanceSettings::save()` / `ValueNormalizer::normalize($field, $value, $enforceRequired)`: `required` is not enforced on a provider-dependent field hidden for the saved + effective values. Two passes: every value is normalized first, then visibility is decided on the normalized values merged over the stored ones (audit N1); a controlling value saved empty counts as its field default (1.3.1, audit CT N4).
- **FR-CHG-001** ([spec 006 FR-001](../006-change-set/spec.md)): `SettingsChangedEvent::$changes` (`array<string, array|true>`, default `[]`, trailing constructor argument): filled by every save (`save()`, `saveSince()`; form, API, import, runtime setting). Seed events keep an empty set.
- **FR-CHG-002** ([spec 006 FR-002](../006-change-set/spec.md)): Entry shape (same rules as the common change set): plain `{from, to}`; secret `{changed: true}`; long text (type `text`) or string over 500 characters `{changed: true, from_len, to_len}`; 16 KB cap of unescaped UTF-8 JSON, remaining entries cut to `{changed: true, truncated: true}`, then left out with `_truncated: true`. Strings scrubbed to valid UTF-8; NaN / INF as `NaN`, `INF`, `-INF`.
- **FR-CHG-004** ([spec 006 FR-004](../006-change-set/spec.md)): Masked (`{changed: true}`) whenever the value could be a secret: the field definition is a secret, the stored row held a secret before the save (a field switched from secret to plain, an encrypted value), the field is a registered secret runtime setting (env-backed, `RuntimeSettingAdminGuard::isSecret()`), or the field is unknown. A masked value never enters the before / after snapshots. Guard (audit ZEH): a plain field whose name matches `password|passwd|secret|token|key|dsn|credential` (case-insensitive) and a URL field whose old or new value has a user-info part (`scheme://user[:pass]@…`) are masked as well.
- **FR-CHG-006** ([spec 006 FR-006](../006-change-set/spec.md)): Worker mode (REQ-RUNTIME-003): `SettingsChanges` is static with no properties; `InstanceSettings` gains no state. REQ-RUNTIME-003 rule 6 is unchanged (no new lock, transaction or conflict path).
- **FR-RS-001** (1.20, [USAGE](../../docs/USAGE.md#runtime-settings-120)): the runtime-setting source reads the stored value of a setting.
- **FR-RS-002** (1.20): the runtime-setting writer stores a value and keeps the previous one.
- **FR-RS-003** (1.20, [HIGH-LOAD](../../docs/HIGH-LOAD.md#runtime-settings-120)): runtime-setting tables and section version tokens.
- **FR-RS-004** (1.20): the admin guard of runtime settings on the settings page.
- **FR-RS-005** (1.20): the compiler pass that binds the runtime-setting ports.

### Process cache (1.27, opt-in `process_cache.enabled`)

- **FR-CACHE-001**: a long-lived process keeps one snapshot of the committed rows as plain data (`SettingsProcessCache`, `SettingsSnapshot`, `CachedSettingRow`), re-validated per unit of work; a repository without `SettingsSnapshotReaderInterface` keeps the per-unit read.
- **FR-CACHE-002**: a shared generation token in a PSR-6 pool is deleted after every committed write; `InstanceSettingsCacheInvalidatorInterface`, `nowo:instance-settings:cache:invalidate` and the SiteBackup restore events delete it for changes the bundle cannot see.
- **FR-CACHE-003**: the snapshot holds secrets as stored (ciphertext); `StoredSecretDecoder` decrypts on each read and follows DoctrineEncrypt's `on_decrypt_failure`.
- **FR-CACHE-004**: `ProcessCachePoolPass` checks that the pool exists and warns about APCu or array based pools.

### Attached sections and env-locked fields (1.28)

- **FR-ATTACH-001**: `attached_sections` renders and saves another section inside its host section's page, all in one unit of work (`MultiSectionSettingsWriterInterface::saveAll()`, `SectionSave`, `InvalidSectionValuesException`), each section keeping its own access check, lock, validation and audit.
- **FR-ENVLOCK-001**: `SettingsSectionEnvLocksInterface::getEnvLocks()` locks a plain field while its environment source is set: that value is read, the form row is read-only and a different value is refused.

### Read-only fields, notice tones and secret groups (1.29)

- **FR-READONLY-001**: `SettingField::withReadOnly()` shows a plain field as text (a given text, or no row, while it is empty); no form and no import saves it, an export leaves it out, application code still writes it. Refused for secrets, images and controlling fields.
- **FR-NOTICE-001**: an item of `getNotices()` may be a `SettingsNotice` with a `NoticeTone`; items without one are warnings.
- **FR-SECRETGROUP-001**: a secret is drawn with its Replace box and expiry date as one named group; the input of every secret is named by its field label.

## Success Criteria

- **SC-001**: PHPUnit green on PHP 8.2–8.5 × Symfony 7.4 / 8.1 with 100% statement and element coverage of `src/` (`composer test-coverage-100`).
- **SC-002**: PHPStan level 8 with FrankenPHP rulesets, `ignoreErrors: []`, 0 errors; Igor 0 KO.
- **SC-003**: `AdminUiTest` proves US-3…US-7 in a real kernel (SecurityBundle, Doctrine on SQLite, DoctrineEncrypt Halite); `RoutesOptInTest` proves US-8; `InvalidConfigurationTest` the fail-closed checks; `PageContractTest` the UiKit page contract.
- **SC-004**: Demo Playwright e2e green (`make test-e2e`).
- **SC-005**: Code inventory maps **242/242** files under `src/`.

---

## Key Entities

`SettingField` · `SettingsSectionInterface` · `SettingValue` (table `instance_setting_value`) · `SettingsChangedEvent` · export envelope · `ImportResult`.

## Non-goals

Kit-specific sections (mailer, SMS, Mercure, ops defaults), per-user / per-tenant settings, history storage, cross-request caches, outbound HTTP.

## Assumptions

Hosts configure DoctrineEncrypt (default profile) and keep its key out of the repository, put the prefix behind a firewall with `access_control`, and create the table with migrations.

## Validation commands

```bash
composer test-coverage-100
composer phpstan
composer igor
make release-check
make test-e2e
```

### Requirements added by the inventory sweep (2026-11-16)

Areas introduced by releases after the baseline review; each requirement names the area and what its main source does (class docblock).

- **FR-BRAND-001** `src/Brand/`: The `appearance` settings section of the brand bridge (spec 220 §3.1, §6): the preset per mode, seven colours per mode, corner style, border strength and fixed footer.
- **FR-EMBED-001** `src/Embed/`: How a host page embeds settings sections (1.6, IS-1): which sections its nav shows, the host route of each section (tab links and the redirect after a save), and optional layout, template and header overrides.
- **FR-EXPIRY-001** `src/Expiry/`: Database store of the expiry dates (table `instance_setting_secret_expiry`, 1.17).
- **FR-EXPIRY-002** `src/Expiry/Notify/`: the default expiry notifier (1.21, KIT-88, `expiring_secrets.notify`): each threshold of `notify.days` once per secret, date, channel and recipient (sent-marker table claimed before the send), mail through MailKit / symfony/mailer, NotifyKit bell and host channels, recipients from the host port, never the secret in a reminder.
- **FR-FILE-001** `src/File/`: Runs a callback in a database transaction of the setting repository and, for a StagedSettingFileStoreInterface, in a file unit around it: the file changes are applied only once the transaction committed, discarded when it rolled back (1.7, audit JG-M1).
- **FR-SECTIONTEST-001** `src/SectionTest/`: Doctrine storage of the section test state (1.18): rows of the settings table (`instance_setting_value`, with `doctrine.table_prefix`) under the reserved sections, written through the bundle's private entity manager (rule 6).
- **FR-TRANSACTION-001** `src/Transaction/`: 1.19 (host application spec 239): the runner of every write unit of the settings store, registered as `nowo_instance_settings.transaction_runner` and injected into the bundle's services by its class.
