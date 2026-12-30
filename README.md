# Instance Settings Bundle

[![CI](https://github.com/nowo-tech/InstanceSettingsBundle/actions/workflows/ci.yml/badge.svg)](https://github.com/nowo-tech/InstanceSettingsBundle/actions/workflows/ci.yml) [![Packagist Version](https://img.shields.io/packagist/v/nowo-tech/instance-settings-bundle.svg?style=flat)](https://packagist.org/packages/nowo-tech/instance-settings-bundle) [![Packagist Downloads](https://img.shields.io/packagist/dt/nowo-tech/instance-settings-bundle.svg)](https://packagist.org/packages/nowo-tech/instance-settings-bundle) [![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE) [![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php)](https://php.net) [![Symfony](https://img.shields.io/badge/Symfony-7.4%20%7C%208.0%20%7C%208.1%2B-000000?logo=symfony)](https://symfony.com) [![GitHub stars](https://img.shields.io/github/stars/nowo-tech/InstanceSettingsBundle.svg?style=social&label=Star)](https://github.com/nowo-tech/InstanceSettingsBundle) [![Coverage](https://img.shields.io/badge/Coverage-100%25-brightgreen)](#tests-and-coverage)

> ⭐ **Found this useful?** [Install from Packagist](https://packagist.org/packages/nowo-tech/instance-settings-bundle) · Give it a **star** on [GitHub](https://github.com/nowo-tech/InstanceSettingsBundle) so more developers can find it.

**Instance Settings Bundle** — runtime settings an operator edits without a deploy: one database-backed store split into **sections** that the host and other bundles contribute (mailer, SMS provider, Mercure hub, feature flags…), typed getters with defaults, **secret fields encrypted at rest** with [DoctrineEncryptBundle](https://github.com/nowo-tech/DoctrineEncryptBundle), a UiKit admin UI (one page per section, FormKit forms, CSRF, roles), and a versioned **JSON export / import** (web page and CLI) with secrets left out or sealed with the instance key. Tested on Symfony **7.4**, **8.0** and **8.1** · PHP 8.2+ (Symfony 8.x requires PHP 8.4+).

![FrankenPHP Friendly Worker Mode](docs/images/frankenphp-friendly.png)

This bundle is **FrankenPHP worker mode friendly**.

Reads cost one query per request and are memoized for the current main request only, so a saved change applies on the next request in every worker, also when the kernel is not reset between requests. Since 1.27 an opt-in process cache (`process_cache.enabled`) keeps the committed rows between requests behind a shared generation token, deleted after every write ([HIGH-LOAD](docs/HIGH-LOAD.md#process-cache-127)). See [docs/FRANKENPHP-WORKER-AUDIT.md](docs/FRANKENPHP-WORKER-AUDIT.md).

## Features

- **Sections** — implement `SettingsSectionInterface` (or extend `AbstractSettingsSection`) and declare fields with types, defaults, labels, constraints and flags; autoconfigured, ordered by `#[AsSettingsSection(priority:)]`. Bundles such as a mailer or an SMS kit contribute their own section without depending on each other.
- **Typed reads with defaults** — `InstanceSettingsInterface::get('mailer.from')`, `getString()`, `getInt()`, `getFloat()`, `getBool()`, `getSection()`; the stored value, else the field default. Twig: `instance_setting('site.name')`.
- **Encrypted secrets** — `SettingField::secret()` values are stored in an `#[Encrypted]` column (DoctrineEncrypt, Halite / Defuse), read only through `getSecret()`, never rendered back in forms (blank keeps, a checkbox clears), refused by `get()` and by Twig.
- **Secret reveal, opt-in and audited (1.15)** — `SettingField::secret(..., revealable: true)` adds an explicit **Reveal** action (plus copy) to that row for users holding `security.reveal_roles` (`ROLE_DEVELOPER` by default) and the section's area: one POST endpoint, one field per call, byte-exact field name, CSRF, optional rate limiter, `private, no-store`, every reveal and refusal audited by name (`SecretRevealedEvent`) and never by value. Off by default, field by field — for an OAuth client secret, not for a signing key ([trade-off](docs/CONFIGURATION.md#revealing-a-stored-secret-115)).
- **Locked stored secrets, opt-in (1.17)** — `web_ui.reveal_in_input` (with `reveal_on_toggle`): every stored secret is read-only for every editor, the PasswordToggle eye shows it in the input itself (autofill, spell check and autocorrect off; hidden on every exit path), a new value needs "Replace the stored value", and the server refuses a value posted without it ([configuration](docs/CONFIGURATION.md#locked-stored-secrets-reveal-in-the-input-117)).
- **Expiring secrets, opt-in (1.17)** — `SettingField::secret(..., expires: true)` adds an expiry date next to the secret (a new secret clears it unless a new date is given), a warning on the section page from `warning_days` before the date, the read port `ExpiringSecretSourceInterface` and `nowo:instance-settings:check-expiring-secrets`, which dispatches `SecretExpiryThresholdReachedEvent` once per threshold per date for the host's reminders. Never the secret in a date, an event or a log ([usage](docs/USAGE.md#expiring-secrets-117)).
- **Expiry reminders, opt-in (1.21)** — `expiring_secrets.notify` mails (through MailKit) and rings (NotifyKit bell, or a host channel) the people holding the configured roles at 30 / 7 / 1 / 0 days, once per secret, threshold and recipient across workers and parallel cron runs; overridable templates in seven locales, never the secret ([usage](docs/USAGE.md#default-expiry-notifier-121)).
- **Test button for sections and field groups (1.18)** — a `SettingsSectionTesterInterface` service with `#[AsSettingsTester(section: …, group: …)]` adds **Test** beside **Save**: it checks the *stored* values (Save never waits), answers with translation keys only, redacts anything matching a stored secret, keeps the last report under the button and dispatches `SettingsTestedEvent`. CSRF, section roles (or `security.test_roles`), a per-actor rate limit and one test at a time; no new table. Hosts without a tester see no change ([guide](docs/USAGE.md#testing-the-stored-values-118)).
- **Built for high load (1.19)** — every write runs in one unit of work on the bundle's own runner, under a per-section write lock with a locking re-read; a section form keeps what another editor saved meanwhile (409 when both changed the same field); side effects and the audit line follow the commit; lock conflicts answer 409 with `CONFLICT_001` + `Retry-After` (or `CONFLICT_002` after a partial commit) on the bundle's routes. Tested on MySQL 8.4, MariaDB 11.4 and PostgreSQL 16 with DBAL 3 and 4 ([CONCURRENCY.md](docs/CONCURRENCY.md), [HIGH-LOAD.md](docs/HIGH-LOAD.md)).
- **Worker-safe cache** — every row is loaded with one query on the first read of a request, memoized for that main request, cleared by `kernel.reset` and after each save; `SettingsChangedEvent` (field names only) lets listeners reset their own caches.
- **Validation** — types, required fields, e-mail / http(s) URL / choice checks and your Symfony constraints run on every save and import, all-or-nothing; messages name fields, never values.
- **Admin UI** — UiKit settings scaffold (REQ-UI-003): a tab per section the user may open, FormKit form types, CSRF on every mutation, `security.access_roles` + per-section `security.area_roles` + custom access checker; extra section actions (e.g. "send a test e-mail").
- **Config portability** — versioned JSON envelope (`schema`, `version`, `exported_at`): every portable plain field, secrets only **sealed** with the instance key (only an instance with the same key can import them), tagged `PortabilityProviderInterface` services for data stored elsewhere; size-capped upload reader, credential-shaped keys refused, dry run, single transaction. Admin page plus `nowo:instance-settings:export` / `nowo:instance-settings:import`.
- **Seed from fallbacks (DB-only mode)** — sections expose their `%env()%` / YAML fallbacks (`SectionFallbackProviderInterface`); `nowo:instance-settings:seed-from-fallbacks` (or the public `FallbackSeeder`) copies them once where nothing is stored: idempotent, secrets encrypted, audited, names only in the output, safe-guarded against phantom MySQL migration transactions. Section notices show warnings (e.g. missing credentials) on the settings page.
- **Seed file with images (1.7)** — `nowo:instance-settings:seed` loads a committed, versioned seed file (values plus logo / icon paths) fill-only and idempotently; paths confined to `seed.base_dir`, images through the upload checks (no SVG), secrets refused. Optional `files.store: filesystem` keeps one stable image file per field (ready to commit) instead of database blobs.
- **Provider-dependent fields** — `SettingField::withVisibleWhen('provider', ['smtp'])` shows a field only for some values of another field (UiKit `visible-when` peer: hidden, never disabled or cleared); saves validate and write only the fields visible for the submitted provider, so the other providers' values survive a switch.
- **Image fields (1.4)** — `SettingField::image()` for logos and icons: PNG / JPEG / still WebP detected from the content, limits checked from the header before decoding, every upload re-encoded with GD (EXIF and polyglot payloads dropped), PNG variants, stored in the database content-addressed per field, served from an immutable hashed URL outside the admin prefix (`nosniff`, sandbox CSP, ETag / 304; anonymous only for `public` fields), exported in envelope version 2 and fully re-validated on import, replaced images purged after a retention. Opt-in (`files.enabled: true`): hosts without image fields keep the 1.3 schema. SVG uploads are refused. `getFile()` / `instance_setting_file()`.
- **Brand bridge (1.5)** — opt-in `brand.enabled: true`: `brand` and `appearance` sections (name, texts, logos, mark, app icon, favicon, extra images; presets and seven colours per mode with WCAG contrast notices), the `nowo-tech/brand-contracts` `BrandProviderInterface` / `BrandAssetReaderInterface` for UiKit, Pwa, mail, legal and SEO, `nowo_brand()`, and UiKit's appearance provider when the host set none. Committed default assets (SVG allowed) as fallbacks; uploads raster only.
- **Image input box (1.12)** — each image field is one card with UiKit 2.47's image input: the stored image or the default (badged), a local preview of a picked or dropped file before saving, Replace / Remove / Undo in the box, the help under it; works without JavaScript (file input + remove checkbox).
- **Error page illustrations (1.13)** — `nowo_instance_settings.brand.error_illustration_provider` gives UiKit 2.47's error pages the uploaded brand image `error_<N>`, else an uploaded base image (a mascot), else UiKit's own map; with `files.store: filesystem` read from disk only (no database, no HTTP), with `doctrine` (1.26) through the settings and UiKit's map while the database is down; worker-safe.
- **Crop step on image fields (1.8)** — opt-in `files.crop: true` or `SettingField::withCrop()`: UiKit 2.43's crop dialog on the file input, with the aspect, minimum size, format and byte limit derived from the field's own rules (square icons crop square at their minimum size, `max_bytes` 95 % of `maxBytes`). The server still checks and re-encodes every upload; off by default (byte-identical markup).
- **Attached sections (1.28)** — `attached_sections: {slack: [slack_import]}` shows and saves a host's own section inside another bundle's page (the host application's `slack_import.app_mode` on SlackKit's Slack page): each field keeps its own key, area, lock, audit line, event and validation; one CSRF token, one unit of work, all or nothing; a user without the attached area never sees or posts it ([usage](docs/USAGE.md#attached-sections-128)).
- **Env-locked fields (1.28)** — `SettingsSectionEnvLocksInterface::getEnvLocks()` yielding `SettingFallback::locked('app_mode', $envValue, 'SLACK_APP_MODE')`: while the variable is set, its value wins, the row is read-only with the source named and saves cannot change it; unset, the stored value applies (REQ-RUNTIME-004, [usage](docs/USAGE.md#env-locked-fields-128)).
- **Embeddable sections (1.6)** — `SettingsSectionEmbedder::handle()` shows and saves selected sections inside a host route and layout (nav allowlist, host redirect route, template / layout / header overrides) with exactly the bundle route's checks (UI gate, section role, CSRF, secrets, image pipeline). The allowlist only narrows; redirects go to host route names, never URLs.
- **Colour fields (1.12)** — `SettingField::color()` (`SettingType::Color`): a native swatch paired with the hex text input (the submitted value, works without JavaScript), kept in sync both ways, plus "Use the preset colour"; null follows the preset (the default, or another field with `withPresetFrom()`), and a colour equal to the preset is stored as null. CSP-safe deferred script with the request nonce, UiKit tokens; the brand appearance colours use it.
- **Theme cards (1.6)** — `brand.preset_picker: cards` (or `SettingField::withThemeCards()` on any choice field): an accessible radio group of cards with validated `#rrggbb` SVG swatches instead of a select.
- **Fail-closed wiring** — the container refuses to compile without DoctrineEncrypt, with the UI on but no form CSRF, with an empty role list, with `allow_unauthenticated` outside `kernel.debug`, or with `files.enabled` and no GD.
- **Doctrine** — table `instance_setting_value`, plus `instance_setting_file` with `files.enabled: true` (1.4, image fields), with a configurable `doctrine.table_prefix`, attribute mapping, migrations-friendly.

## Installation

```bash
composer require nowo-tech/instance-settings-bundle
```

With Symfony Flex the recipe adds `config/packages/nowo_instance_settings.yaml`, the route import and a `security.yaml` reminder. Without Flex, register `NowoDoctrineEncryptBundle`, `NowoUiKitBundle`, `NowoFormKitBundle` and `NowoInstanceSettingsBundle`, then import the routes — see [docs/INSTALLATION.md](docs/INSTALLATION.md).

```yaml
# config/routes/nowo_instance_settings.yaml
nowo_instance_settings:
    resource: .
    type: nowo_instance_settings
```

Create the table with a migration (`php bin/console doctrine:migrations:diff`), then protect the prefix in your firewall:

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/admin/settings, roles: ROLE_ADMIN }
```

## Quick start

```php
use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Symfony\Component\Validator\Constraints\Range;

final class SiteSettingsSection extends AbstractSettingsSection
{
    public function getName(): string { return 'site'; }

    public function getFields(): iterable
    {
        yield SettingField::string('name', 'Acme', 'site.name', required: true);
        yield SettingField::int('page_size', 25, 'site.page_size', constraints: [new Range(min: 5, max: 200)]);
        yield SettingField::secret('api_key', 'site.api_key');
    }
}
```

```php
public function __construct(private InstanceSettingsInterface $settings) {}

$name   = $this->settings->getString('site.name');   // 'Acme' until an admin changes it
$size   = $this->settings->getInt('site.page_size');
$apiKey = $this->settings->getSecret('site.api_key'); // decrypted, or null
```

Open `/admin/settings`: one tab per section, the form built from the fields.

## Requirements

- PHP **8.2+** (`>=8.2 <8.7`; Symfony 8.x requires PHP 8.4+)
- Symfony **7.4**, **8.0** or **8.1** (FrameworkBundle, Form, Validator, Security CSRF, TwigBundle; SecurityBundle for the admin UI)
- `ext-gd` with PNG, JPEG and WebP support, only with `files.enabled: true` (image fields, 1.4) or `brand.enabled: true` (1.5)
- `nowo-tech/brand-contracts` **^1.0**, only with `brand.enabled: true` (1.5)
- Doctrine ORM **3.3+** with DoctrineBundle, `nowo-tech/doctrine-encrypt-bundle` **^2.10** (secrets), `nowo-tech/ui-kit-bundle` **^2.43** and `nowo-tech/form-kit-bundle` **^2.17** (admin UI), `twig/extra-bundle`

## Configuration

Every key, its default and its validation are documented in [docs/CONFIGURATION.md](docs/CONFIGURATION.md). Safe defaults: UI under `/admin/settings` for `ROLE_ADMIN` only, sealed secrets in exports only when asked for, 1 MiB import cap, no table prefix.

## Usage

Contributing a section (the API a mailer or an SMS bundle builds on), typed getters, reacting to changes, secrets, export / import and portability providers: [docs/USAGE.md](docs/USAGE.md).

## Screenshots

<table>
  <tr>
    <td align="center" width="50%">
      <img src="docs/images/demo/settings-section.webp" alt="Mailer section of the settings UI: tabs per section, sender fields and an encrypted transport DSN shown only as saved" />
      <br /><sub>One tab per section; the encrypted DSN is never rendered back</sub>
    </td>
    <td align="center" width="50%">
      <img src="docs/images/demo/settings-portability.webp" alt="Import / export page: download a versioned JSON envelope, optionally with sealed secrets, and an all-or-nothing import with dry run" />
      <br /><sub>Versioned export (secrets sealed on request) and all-or-nothing import</sub>
    </td>
  </tr>
</table>

## Demo

- `demo/symfony8` — Symfony **8.1** (FrankenPHP PHP **8.5**, worker mode) with MySQL; host port **8079** by default. Sections Site, Mailer (encrypted DSN) and SMS (encrypted token); the home page reads them on every request.

Runtime mode is **`FRANKENPHP_MODE`** (`worker` default, or `classic`) — see [docs/DEMO-FRANKENPHP.md](docs/DEMO-FRANKENPHP.md).

```bash
make -C demo up-symfony8          # http://localhost:8079
make -C demo/symfony8 setup       # encryption key, schema, demo settings
make test-e2e                     # Playwright e2e against the running demo
make demo-screenshots             # refresh docs/images/demo/*.webp
make demo-smoke                   # boot, HTTP 200, down (REQ-TEST-011)
```

## Development

```bash
make up
make install
make test
make cs-check
make phpstan
make igor
make test-coverage-100
make release-check
```

## Documentation

- [Installation](docs/INSTALLATION.md)
- [Configuration](docs/CONFIGURATION.md)
- [Usage](docs/USAGE.md)
  - [Using it from a DDD / hexagonal application](docs/USAGE.md#using-it-from-a-ddd--hexagonal-application)
- [Contributing](docs/CONTRIBUTING.md)
- [Code of Conduct](CODE_OF_CONDUCT.md)
- [Changelog](docs/CHANGELOG.md)
- [Upgrading](docs/UPGRADING.md)
- [Release](docs/RELEASE.md)
- [Security](docs/SECURITY.md)
- [Engram](docs/ENGRAM.md)
- [Spec-driven development](docs/SPEC-DRIVEN-DEVELOPMENT.md)
- [GitHub Spec Kit](docs/SPEC-KIT.md)

### Additional documentation

- [Templates (UiKit page contract)](docs/TEMPLATES.md)
- [Architecture](docs/ARCHITECTURE.md)
- [PSR evaluation (REQ-CS-007)](docs/PSR.md)
- [Demo (FrankenPHP)](docs/DEMO-FRANKENPHP.md)
- [FrankenPHP worker audit (kernel not reset)](docs/FRANKENPHP-WORKER-AUDIT.md)
- [Concurrency (REQ-RUNTIME-003)](docs/CONCURRENCY.md)
- [High load](docs/HIGH-LOAD.md)
- [GitHub Actions CI requirements](docs/GITHUB_CI.md)

## Tests and coverage

- Tests: PHPUnit (PHP) — unit tests plus kernel integration tests (admin UI end to end with SecurityBundle, CSRF, encryption at rest on SQLite, import / export, opt-in routes, invalid configuration) and the UiKit page contract test; Playwright e2e on the demo
- PHP: 100% (1638/1638 statements, 1864/1864 elements; gate enforced in CI by `composer test-coverage-100`, no exclusions)
- TS/JS: N/A
- Python: N/A

## License and author

MIT · [Nowo.tech](https://nowo.tech) · [Héctor Franco Aceituno](https://github.com/HecFranco)
