# Upgrading

## Table of contents

- [Unreleased](#unreleased)
- [To 1.29.0](#to-1290)
- [To 1.28.0](#to-1280)
  - [Opt in: attached sections (`attached_sections`)](#opt-in-attached-sections-attached_sections)
  - [Opt in: env-locked fields (`SettingFallback::locked()`)](#opt-in-env-locked-fields-settingfallbacklocked)
- [To 1.27.0](#to-1270)
  - [Opt in: process cache (`process_cache.enabled`)](#opt-in-process-cache-process_cacheenabled)
- [To 1.26.0](#to-1260)
- [To 1.25.1](#to-1251)
  - [`visible-when` moves from the page root into the section](#visible-when-moves-from-the-page-root-into-the-section)
- [To 1.25.0](#to-1250)
- [To 1.24.0](#to-1240)
- [To 1.23.1](#to-1231)
- [To 1.23.0](#to-1230)
- [To 1.22.0](#to-1220)
  - [Lock conflicts answer 409 + CONFLICT codes](#lock-conflicts-answer-409--conflict-codes)
- [To 1.21.0](#to-1210)
  - [Opt in: the default expiry notifier (`expiring_secrets.notify`)](#opt-in-the-default-expiry-notifier-expiring_secretsnotify)
- [To 1.20.0](#to-1200)
  - [Opt in: runtime settings (`runtime_setting.enabled`)](#opt-in-runtime-settings-runtime_settingenabled)
- [To 1.19.1](#to-1191)
  - [To 1.19.1](#to-1191-1)
- [To 1.19.0](#to-1190)
  - [To 1.19.0](#to-1190-1)
- [To 1.18.1](#to-1181)
- [To 1.18.0](#to-1180)
  - [To 1.18.0](#to-1180-1)
- [To 1.17.0](#to-1170)
- [To 1.16.1](#to-1161)
- [To 1.16.0](#to-1160)
- [To 1.16.0](#to-1160-1)
- [To 1.15.1](#to-1151)
- [To 1.15.0](#to-1150)
- [To 1.14.1](#to-1141)
- [To 1.14.0](#to-1140)
- [To 1.14.0](#to-1140-1)
- [To 1.13.1](#to-1131)
- [To 1.13.0](#to-1130)
- [To 1.12.0](#to-1120)
- [To 1.11.1](#to-1111)
- [To 1.11.0](#to-1110)
- [To 1.10.0](#to-1100)
- [To 1.10.0](#to-1100-1)
- [To 1.9.0](#to-190)
- [To 1.8.0](#to-180)
- [To 1.7.1](#to-171)
- [To 1.7.0](#to-170)
- [To 1.6.0](#to-160)
- [To 1.5.0](#to-150)
- [To 1.4.0](#to-140)
- [To 1.3.1](#to-131)
- [To 1.3.0](#to-130)
- [To 1.2.0](#to-120)
  - [To 1.2.0](#to-120-1)
- [To 1.1.1](#to-111)
- [To 1.1.0](#to-110)
- [To 1.0.0](#to-100)
  - [Requirements](#requirements)
  - [Enable and configure](#enable-and-configure)
  - [Migrating from an in-app settings entity](#migrating-from-an-in-app-settings-entity)
  - [Template contract](#template-contract)
  - [Breaking changes](#breaking-changes)

## Unreleased

## To 1.29.0

From **1.28.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Nothing to do for most host applications. Check these points if you customised the section page:

- **Rows of a secret.** A secret with a Replace box or an expiry date is now wrapped with those rows in
  `<div class="nowo-instance-settings-secret" data-nowo-instance-settings-secret="<field>">`. A stylesheet or a test that
  expects the Replace row as a direct child of the form must look inside that group. The class of the secret's
  `row_attr` is now on the group.
- **Own section template.** A template that extends the bundle's `settings/section.html.twig` and keeps its
  `nowo_ui_settings_section` block gets everything. One that draws the form or the notices itself works as before: the rows
  stay separate and every notice is drawn as it draws them. To adopt the group and the tones, see
  [TEMPLATES.md](TEMPLATES.md).
- **Own `section_form` partial.** If you replaced UiKit's `section_form` partial, its loop must skip rendered children
  (`{% if not child.rendered %}`, as UiKit's does). Otherwise a page with a grouped secret fails with "has already been
  rendered".
- **Name of the secret inputs.** Each input has `aria-labelledby` with its field label and "New value", and both labels
  have an `id`. A test that compares the whole markup, or finds an input by the exact name "New value", needs a change.
  In a browser test, `getByLabel('Bot token')` now finds both the group and the input of a grouped secret.
- **Own subtabs template.** An override of `settings/_section_form_tabs.html.twig` must print the errors of the form itself
  (`form_errors(form)`) above the tabs, as the bundle's now does.
- **Code that calls `getNotices()` of another bundle's section.** It can now receive a `SettingsNotice`: a closure typed
  `Label|string|TranslatableMessage` must accept it too (its `text` holds one of those).
- **Published assets.** The bundle stylesheet changed: run `php bin/console assets:install`.

Opt in, section by section: [read-only fields](USAGE.md#read-only-fields-129) and
[tones of the notices](USAGE.md#section-notices).

## To 1.28.0

From **1.27.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

No change is needed: both features are opt-in and 1.27 behaviour is unchanged. **No schema change** (no DDL on any
platform: SQLite, MySQL 8.4 / 9.7, MariaDB 11.4, PostgreSQL 16); the attached sections reuse the existing rows and
section-lock sentinels.

### Opt in: attached sections (`attached_sections`)

```yaml
# config/packages/nowo_instance_settings.yaml
nowo_instance_settings:
    attached_sections:
        slack: [slack_import]   # host section => sections shown and saved inside its page
```

- The attached section (`slack_import`) declares **plain fields only** (no secret, image or colour field).
- It has no tab of its own (it is added to `web_ui.navigation_hidden`); `/sections/slack_import` and
  `InstanceSettingsInterface::get('slack_import.app_mode')` keep working.
- Give it its own area if needed: `security.area_roles.slack_import`. A user without it sees the host page without the
  fieldset, and a POST carrying the fieldset is refused.
- A custom `InstanceSettingsInterface` alias must also implement `MultiSectionSettingsWriterInterface` to render a host
  section with attached sections (the page refuses to save them one by one).
- A host template that renders the form fields one by one must render the `attached:<section>` child too (a request
  without it leaves the attached section as stored).

### Opt in: env-locked fields (`SettingFallback::locked()`)

A section implements the new `SettingsSectionEnvLocksInterface` and yields `SettingFallback::locked('app_mode', $value,
'SLACK_APP_MODE')` from `getEnvLocks()` with its configured value (usually `%env(default::SLACK_APP_MODE)%`).
`getFallbacks()` is not read for locks (it is still read by the seeders only), so existing fallback providers are
unchanged. To let `nowo:instance-settings:seed-from-fallbacks` copy the value into the store (the DB-only migration
path: seed, then unset the variable), yield the same entry from `getFallbacks()` too.

- Yield every lock on every call, with a `null` value while its source is unset: the locks are checked when the section
  definitions load (an unknown, secret, image or colour field, an entry not built with `locked()` or two locks on one
  field fail at boot).
- With `runtime_setting.enabled`, a field cannot be both env-locked and a runtime setting read from the database
  (`source: db` / `db_then_env`): its runtime reads would not see the lock, so the definitions fail to load. Give the
  runtime setting `source: env` or drop the lock.
- A locked value the field refuses no longer breaks the section: an error is logged (key and source) and that key reads
  its stored value or default, still locked.
- Export leaves env-locked fields out; import skips them and reports them (`ImportResult::$skipped`) instead of
  applying the file's value. A file exported before 1.28 still imports.

## To 1.27.0

From **1.26.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

No change is needed: the new process cache is off by default and 1.26 behaviour is unchanged.

### Opt in: process cache (`process_cache.enabled`)

```yaml
# config/packages/cache.yaml — a pool every process of the store shares (Redis, Memcached, a DB adapter…)
framework:
    cache:
        pools:
            cache.instance_settings: { adapter: cache.app, default_lifetime: 86400 }

# config/packages/nowo_instance_settings.yaml
nowo_instance_settings:
    process_cache:
        enabled: true                    # literal boolean
        pool: cache.instance_settings
```

1. The pool must be **shared** by every process / server that writes or reads the store. An `apcu` or `array` pool is
   local to one process (or one server): the container logs a warning, and writes of another process are only seen
   after `max_age`.
2. A change that bypasses the bundle (raw SQL, a Doctrine migration touching `instance_setting_value`, a database
   restore by hand, `nowo:site-backup:db-import` or `nowo:site-backup:restore-chain`) must be followed by
   `bin/console nowo:instance-settings:cache:invalidate` (or a call to `InstanceSettingsCacheInvalidatorInterface`);
   otherwise it is seen after `max_age` (default 300 s). Add the command to your deploy after the migrations.
3. A restore from the SiteBackupBundle panel or `nowo:site-backup:restore` invalidates the cache on its own.
4. Optionally, with runtime settings: `runtime_setting.version_token: generation` (no SQL per version check; inside a
   transaction of the storage connection the section token is used).
5. A filesystem pool is per server: with several servers use Redis, Memcached or a database adapter. A chain pool must
   not start with APCu or the array adapter (the build warns).
6. Stored secrets that do not decrypt (wrong or rotated key, corrupted row): without the cache, DoctrineEncrypt's
   `on_decrypt_failure` applied when the rows were loaded, so `throw` failed **every** settings read of the request.
   With the cache the policy applies to the secret that is read: `keep` / `null` read it as unset and log a warning
   (exception class only), `throw` throws `DecryptionFailedException` from `getSecret()` of that field only; the
   other settings stay readable. The stored / not stored state shown in the admin never throws.
7. On a primary / read-replica connection the snapshot query runs on the primary, and the connection then stays on
   the primary for the rest of the unit (DBAL's rule after a primary read).

No schema change and no migration. To leave, set `enabled: false` (the token is not read again; delete it with the
command if you enable the cache later after raw changes).

## To 1.26.0

From **1.25.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

From **1.25.x**: `composer update nowo-tech/instance-settings-bundle`. Nothing to change for hosts on
`files.store: filesystem`.

- **`files.store: doctrine` with error illustrations (host application spec 298).** The configuration that failed the build
  (`brand.error_illustrations.base` with the database store) now boots, and the provider service
  `nowo_instance_settings.brand.error_illustration_provider` is registered with every store whenever UiKit's error
  illustration SPI is installed. To use it, point UiKit at it as with the filesystem store:

  ```yaml
  nowo_ui_kit:
      error_pages:
          illustration_provider: nowo_instance_settings.brand.error_illustration_provider
          illustration_provider_budget_ms: 50   # after one slow call, skips the provider for the rest of the request
  ```

  The budget is checked after the call: it does not interrupt a slow lookup, it only skips the later calls of the
  same request. The first lookup of an error page still waits for the database, so keep the connection short-lived
  on failure: a short `connect_timeout` in the DSN (PostgreSQL `?connect_timeout=2`, MySQL / MariaDB the PDO
  `timeout` option) and a statement timeout (PostgreSQL `statement_timeout`, MySQL `max_execution_time`, MariaDB
  `max_statement_time`). While the database is unreachable the error page shows UiKit's `error_pages.illustrations` map (keep a sensible
  default there). A host that switched to `files.store: filesystem` only for the error illustrations (for example
  with a shared volume on several pods) can go back to the database store.
- A host that constructs `BrandErrorIllustrationProvider` itself keeps working: the first argument is now nullable and
  two optional arguments (`$settings`, `$logger`) were appended.

## To 1.25.1

From **1.25.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

### `visible-when` moves from the page root into the section

`data-controller="visible-when"` is no longer on `.nowo-ui-settings-page`; the bundle's `settings/section.html.twig`
prints it on a `<div>` around the section content, inside `#nowo-ui-settings-<id>` (template variable `visible_when`,
set by the embedder). Hosts that extend the bundle template (or its `nowo_ui_settings_section` block with
`parent()`) change nothing. A host that replaces `nowo_ui_settings_section` without `parent()`, or ships its own full
section template, and uses `visible_when` fields must wrap the form with
`<div{{ nowo_ui_html_attrs(visible_when) }}>…</div>` (when `visible_when` is not empty).

## To 1.25.0

From **1.24.x**:

```bash
composer update nowo-tech/instance-settings-bundle
```

- **No action required.** `SettingsChangedEvent` gains a `changes` property (plain fields `{from, to}`, secrets
  `{changed: true}`, long texts as lengths, 16 KB cap). An audit listener can store it as is instead of keeping its
  own list of secret fields per section; see [USAGE: The change set](USAGE.md#the-change-set-changes-125).
- **Constructor**: `SettingsChangedEvent::__construct()` gains an optional trailing `array $changes = []`; existing
  calls (positional or named) keep working. Events of a seed run carry an empty set.

## To 1.24.0

From **1.23.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

From **1.23.x**:

```bash
composer update nowo-tech/ui-kit-bundle nowo-tech/instance-settings-bundle
```

- **UiKit floor**: the bundle now requires `nowo-tech/ui-kit-bundle` ^2.75 (was ^2.47) for its `DateFormatterInterface`.
- **Dates for people**: the section test summary time and the expiry day of an expiring secret go through UiKit's
  `DateFormatterInterface`. Without your own formatter nothing changes in the text (`2026-11-27 16:14 UTC`,
  `2026-11-27`). To follow your people's date order, clock and time zone, alias the interface to your formatter.
- **Zone of the summary time**: it is now shown in the application's time zone (`date_default_timezone_get()`)
  instead of the offset stored with the report. With a `UTC` application zone the text is the same.
- **Deprecated**: `SectionTestView::TIME_FORMAT` (kept; the summary no longer uses it).
- **Test answer**: new keys `time` and `summaryParts` next to `testedAt`. A host template that copies
  `settings/_section_test.html.twig` can keep printing `summary`; to wrap the time, print `summaryParts[0]`,
  `<time datetime="{{ testedAt }}" title="{{ time }}">{{ time }}</time>` and `summaryParts[1]` when `summaryParts` is
  not null.
- **Constructors**: `SectionTestRunner`, `SettingsSectionEmbedder`, `SettingsSectionType` and `SectionTestView::json()`
  gain an optional trailing `?DateFormatterInterface $dates` argument; existing calls keep working.

## To 1.23.1

From **1.23.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

## To 1.23.0

From **1.22.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

From **1.22.x**:

```bash
composer update nowo-tech/instance-settings-bundle nowo-tech/transaction-doctrine
```

`nowo-tech/transaction-doctrine` ^1.8.1 is required (was ^1.5). No migration.

A lock conflict on a route of the bundle now answers `CONFLICT_002` (no `Retry-After`) also when the host or another
bundle committed earlier in the same request, not only when the bundle's own runner did. The commit is seen through the
request's `CommitMark`, which transaction-doctrine's Symfony bundle takes at `kernel.request` when its
`commit_detection` is on (the default). With that bundle absent or `commit_detection: false`, only the bundle's own
commits are counted, as before. Clients that retry on `CONFLICT_001` and read again on `CONFLICT_002` need no change.

## To 1.22.0

From **1.21.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

### Lock conflicts answer 409 + CONFLICT codes

```bash
composer update nowo-tech/instance-settings-bundle nowo-tech/transaction-doctrine
```

`nowo-tech/transaction-doctrine` ^1.5 is required (was ^1.1). No migration.

What changes on the bundle's routes (REQ-RUNTIME-003 rule 6, see [CONCURRENCY](CONCURRENCY.md)):

| Failure | 1.19–1.21 | Now |
| --- | --- | --- |
| Deadlock, lock wait timeout, serialization failure (nothing committed) | 503 + `Retry-After` | **409** + `Retry-After`, code `CONFLICT_001` |
| Same, after an earlier write unit of the request committed | 503 + `Retry-After` | **409**, no `Retry-After`, code `CONFLICT_002` |
| Lost savepoint with no deadlock behind it | 500 | 409, no `Retry-After`, code `CONFLICT_002` |
| Unique constraint violation | 409 | **not mapped** (500: a bug, the bundle catches its expected races) |
| Section form conflict (`SettingsConflictException`) | 409 | 409, code `SETTINGS_CHANGED` |

- JSON answers (reveal, test) keep the `error` key (`conflict`, or `unavailable` with status 503) and gain `code`.
- Every answer carries the code in the `X-Conflict-Code` header.
- A client or monitor that retried on 503 should retry on 409 with `CONFLICT_001` (and reload, not retry, on
  `CONFLICT_002`). To keep 503:

  ```yaml
  nowo_instance_settings:
      conflict_response:
          status: 503
  ```

  When nowo-tech/transaction-doctrine's Symfony bundle is registered and these options are unset, the bundle follows
  `nowo_transaction_doctrine.conflict_response`.

## To 1.21.0

From **1.20.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Target 1.21.0, from **1.20.0**. Nothing changes until you opt in: without `expiring_secrets.notify.enabled` no service,
table or schema change is added (`migrations:diff` stays empty).

### Opt in: the default expiry notifier (`expiring_secrets.notify`)

1. It needs `expiring_secrets.enabled: true` (1.17). Enable it in the host configuration (not in a prepended one):
   the sent-marker table is mapped in the bundle's prepend step, and a flag prepended later fails the build.
2. Implement `Nowo\InstanceSettingsBundle\Expiry\Notify\ExpiryRecipientProviderInterface` (your active users holding
   any of the roles) and set `notify.recipient_provider` to its service id.
3. Pick the channels: with nowo-tech/mail-kit-bundle registered the mail goes out by default (`channels.mail: auto`);
   without MailKit set `channels.mail: on` and a sender (`notify.mail_from`). With nowo-tech/notify-kit-bundle
   (>= 0.1.1) registered, the bell is on by default; its category `instance_settings` is declared by the bundle
   (`notify.notify_kit.declare_category: false` if you declare it yourself). A service implementing
   `ExpiryNoticeChannelInterface` is a channel too.
4. Generate and run a migration: `instance_setting_secret_expiry_notice` (`notice_key` CHAR(64) primary key, section,
   name, expires_on, threshold, channel, recipient, sent_at), with your `doctrine.table_prefix`, on
   `doctrine.entity_manager` when set.
5. Set `framework.router.default_uri` so the links in the mails are absolute URLs of your site when the command runs
   from cron.
6. A host listener of `SecretExpiryThresholdReachedEvent` that sent the same reminders (the host application's
   `SecretExpiryReminder`) must go, or the people get them twice. See the host application example in
   [USAGE](USAGE.md#example-the-host-application-without-secretexpiryreminder).

7. `ExpiryRecipient::$canOpenSettings` defaults to **false** (fail closed): pass `true` for the people who may open the
   settings, or they get `fallback_link_route` (or no link). An address that is not RFC 5322 is refused when the
   recipient is built: filter with `ExpiryRecipient::isValidEmail()` and pass `null` instead.
8. Schedule `nowo:instance-settings:purge-expiry-notices` (weekly is enough; `notify.retention_days`, default 90).
9. A wrong `mail_from` fails the container build; a missing `link_route`, `fallback_link_route` or template fails
   `cache:clear` / `cache:warmup`.

The check schedule is unchanged: `nowo:instance-settings:check-expiring-secrets` once a day. The bundle now requires
`egulias/email-validator` ^4.0 (already installed wherever symfony/mailer is).

## To 1.20.0

From **1.19.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Target 1.20.0. Nothing changes until you opt in: without `runtime_setting.enabled` no service, table or schema change
is added (`migrations:diff` stays empty).

### Opt in: runtime settings (`runtime_setting.enabled`)

1. `composer require nowo-tech/runtime-setting-contract` and register its Symfony bundle
   (`Nowo\RuntimeSettingContract\Bridge\Symfony\NowoRuntimeSettingBundle`).
2. Enable it in the host configuration (not in a prepended one):

   ```yaml
   nowo_instance_settings:
       runtime_setting:
           enabled: true
   nowo_runtime_setting:
       cache_pool: cache.app      # recommended in production
       version_ttl: 5
   ```

3. Generate and run a migration: `instance_setting_runtime_version` (section, token) and
   `instance_setting_runtime_previous` (section, name, value, secret_value, expires_at UTC; unique (section, name),
   index on expires_at), with your `doctrine.table_prefix`. Turning the feature off again makes the next diff propose
   dropping them (that also deletes rotated-out secrets).
4. Point the adopting bundles at a section field: `runtime.<setting>.key: <section>.<field>` with `source: db_then_env`
   (or `db`). The section field and the runtime setting must agree on the secret flag.
5. Schedule `nowo:runtime-setting:purge` (cron, Scheduler, a message): a write purges only its own field's expired
   previous value; the sweep is the purge command.
6. A custom `SettingValueRepositoryInterface` (not `DoctrineSettingValueRepository`) does not change the section tokens
   on its writes: workers then see admin changes only after a runtime-setting write or `version_ttl` with no pool. It
   must also run its unit of work on the connection of the bundle's entity manager: runtime-setting writes refuse a
   repository on another connection (the token would commit apart from the value).
7. Seed files, fallbacks and `SettingRowWriterInterface::writeRows()` now validate registered runtime settings with
   their validators: a seed or a restore with a value the setting refuses fails (seed file, row writer) or skips the
   field (fallback seeder).

If RuntimeEnvBundle is installed with its own `runtime_setting.enabled`, bind both contract ports yourself
(`nowo_runtime_setting.source` / `writer`): the container build fails otherwise, with a message naming the services
to choose from. InstanceSettings never binds one port without the other.

## To 1.19.1

From **1.19.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

### To 1.19.1

From **1.19.0**: `composer update nowo-tech/instance-settings-bundle`. No configuration or schema change. A custom
`SecretExpiryStoreInterface` keeps working; implement `LockingSecretExpiryStoreInterface` as well to get the locking read
of the dates under the section lock (see [HIGH-LOAD.md](HIGH-LOAD.md#one-section-one-writer-at-a-time)). A host that
**decorates** `DoctrineSecretExpiryStore` must implement `LockingSecretExpiryStoreInterface` too (forwarding
`findBySectionForUpdate()`), or the decorated store loses the locking read. On DBAL 3,
enable savepoints if you call the store inside your own transactions ([why](HIGH-LOAD.md#database-settings)).

## To 1.19.0

From **1.18.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

### To 1.19.0

From **1.18.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

No configuration change and no required migration. What changes (see [HIGH-LOAD.md](HIGH-LOAD.md)):

- New dependencies: nowo-tech/transaction-contract ^1.0 and nowo-tech/transaction-doctrine ^1.1. doctrine/dbal is widened
  to `^3.8.2 || ^4.0` (DBAL 3 hosts can install the bundle again).
- Every save runs in one transaction under the section's write lock (a savepoint inside your own transaction). The lock
  creates one row per section under the reserved section `_section_lock` in the settings table the first time the
  section is written; the bundle never reads, exports or seeds these rows. Code of yours that reads the table directly
  (`getRepository(SettingValue::class)->findAll()`, SQL) should skip the sections starting with `_`, as for the section
  test rows of 1.18.
- A transient storage failure (deadlock, lock wait timeout) is a `Nowo\TransactionContract\TransientStorageFailure`
  (previous: the DBAL exception); on the bundle's routes it answers 503 with `Retry-After` instead of 500. A unique key
  violation answers 409. Code that caught `Doctrine\DBAL\Exception\DeadlockException` around `save()` should catch
  `TransientStorageFailure` (or walk `getPrevious()`).
- The section form has a hidden `_base` field. A form saved after another editor changed a field it left as shown keeps
  that editor's value; a field both changed is refused with 409 and an error on the field. A host template that renders
  the form field by field and wants the merge must render `_base` (`form_rest()` / `form_end()` do); without it the
  form saves as in 1.18.
- The audit line `Instance settings saved.` is written after the outermost commit (inside your transaction: when you
  commit; never when you roll back).
- Services you build by hand: `DoctrineSettingValueRepository`, `DoctrineSettingFileStore` and
  `DoctrineSectionTestStateStorage` create a runner on the private manager when none is passed; `FallbackSeeder` and
  `SeedFileSeeder` make one attempt without the `runner:` argument; `InstanceSettings` takes `snapshotKey:` (pass
  `%kernel.secret%`).

#### Optional: exact collation of the key columns

New schemas give `section` and `name` of `instance_setting_value`, `instance_setting_secret_expiry` and
`instance_setting_file` the binary NO PAD collation on MySQL / MariaDB (REQ-SEC-006 rule 3). Every read re-checks the
section name with `===` either way, so this migration is **optional**: it only lets the database itself keep `General`
and `general` (or `general ` and `general`) apart, also in the unique keys. Going from a folding collation to a binary
one never creates duplicates. PostgreSQL and SQLite compare exactly already. `doctrine:migrations:diff` generates the same
statements; use your table prefix (`doctrine.table_prefix`) if you set one.

```sql
-- MySQL 8 (MariaDB: utf8mb4_nopad_bin)
ALTER TABLE instance_setting_value
  MODIFY section VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL,
  MODIFY name VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
-- with expiring_secrets.enabled
ALTER TABLE instance_setting_secret_expiry
  MODIFY section VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL,
  MODIFY name VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
-- with files.enabled
ALTER TABLE instance_setting_file
  MODIFY section VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL,
  MODIFY name VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
```

Recommended database settings for high load: [HIGH-LOAD.md](HIGH-LOAD.md#database-settings).

## To 1.18.1

From **1.18.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Target 1.18.1, from **1.18.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

No schema change, no configuration change, no template change. What changes:

- With `web_ui.reveal_in_input`, a value typed into a **locked secret row hidden by its `visible_when` switch** without
  the Replace box now gets the same answer as on a visible row: HTTP 422 with "Tick “Replace the stored value” to
  change it." on that row and nothing saved (it was a 302 that kept the stored secret and saved the other fields).
  A new notice, `notice.hidden_secret_locked` (bundle domain, seven locales), names the hidden row and says to show it
  and tick Replace; `drop` sections show it too. Override its text like the other notices.
  `SettingsSectionType::keepHiddenFields()` takes an optional fourth argument, the locked rows.
- Two editors saving the first expiry date of the same secret at once no longer give one of them an HTTP 500: the
  second date is written over the first. On MySQL, three or more simultaneous first saves of the same field can still
  make one of them a deadlock victim (retryable `DeadlockException`); retry that save.
- `SettingRowWriterInterface::writeRows()` keeps the expiry date of a secret rewritten byte for byte.

## To 1.18.0

From **1.17.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

### To 1.18.0

From **1.16.x / 1.17.x**:

```bash
composer update nowo-tech/instance-settings-bundle
php bin/console assets:install   # new script bundles/nowoinstancesettings/js/nowo-instance-settings-test.js
```

- **Nothing to do without a tester**: no new table, no migration, no route, the pages are byte-identical.
- **To add a Test button**, write a `SettingsSectionTesterInterface` service with `#[AsSettingsTester(section: …,
  group: …)]` ([USAGE](USAGE.md#testing-the-stored-values-118)). Optionally narrow who may test with
  `security.test_roles` and replace the built-in rate limit with `security.test_rate_limiter`
  ([CONFIGURATION](CONFIGURATION.md#section-test-button-118)).
- The last reports, running markers and built-in rate windows are rows of `instance_setting_value` under the reserved
  sections `_section_test_report`, `_section_test_lock` and `_section_test_rate`. The settings reads,
  `SettingRowReaderInterface::findAllRows()` and `SettingValueRepositoryInterface::findAll()` of the Doctrine repository
  leave them out; tooling that queries the table directly should skip sections starting with `_section_test_`.
- A custom `access_checker` is asked for the new `_test` area only when `security.test_roles` is set.
- `area_roles._test` is now refused at compile time (use `security.test_roles`).
- Host section templates: the reserved template variable `section_test` (null without a tester); include
  `@NowoInstanceSettingsBundle/settings/_section_test.html.twig` like the reveal partial to show the buttons.
- New constructor arguments, all optional and last: `SettingsController` (`$tester`), `SettingsSectionEmbedder`
  (`$tester`), `InstanceSettingsRouteLoader` (`$sectionTests`).

## To 1.17.0

From **1.16.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Target 1.17.0, from **1.16.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Nothing to do: expiring secrets are opt-in (`expiring_secrets.enabled`, default `false`). Without the flag the bundle
maps no new entity (`doctrine:migrations:diff` and `doctrine:schema:validate` see the 1.16 schema), registers no new
service or command, and every field renders, saves, exports and imports as in 1.16.

To use them (host application request, owner decision D-20261114-09):

1. Set `nowo_instance_settings.expiring_secrets.enabled: true` in the host configuration (a literal boolean, not
   prepended by another bundle) and declare the fields: `SettingField::secret('api_key', 'sms.api_key', expires: true)`.
   A section declaring `expires: true` without the flag fails when the definitions load.
2. Add the table `instance_setting_secret_expiry` with `doctrine:migrations:diff`, or with the DDL below (shown without
   `doctrine.table_prefix`; with a prefix, prefix the table and the index name). With `doctrine.entity_manager` set, run
   it on that manager's connection.

   MySQL:

   ```sql
   CREATE TABLE instance_setting_secret_expiry (id INT AUTO_INCREMENT NOT NULL, notified_threshold INT DEFAULT NULL, notified_at DATETIME DEFAULT NULL, section VARCHAR(64) NOT NULL, name VARCHAR(64) NOT NULL, expires_on DATE NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX uniq_instance_setting_secret_expiry (section, name), PRIMARY KEY (id));
   ```

   MariaDB:

   ```sql
   CREATE TABLE instance_setting_secret_expiry (id INT AUTO_INCREMENT NOT NULL, notified_threshold INT DEFAULT NULL, notified_at DATETIME DEFAULT NULL, section VARCHAR(64) NOT NULL, name VARCHAR(64) NOT NULL, expires_on DATE NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX uniq_instance_setting_secret_expiry (section, name), PRIMARY KEY (id));
   ```

   PostgreSQL:

   ```sql
   CREATE TABLE instance_setting_secret_expiry (id INT GENERATED BY DEFAULT AS IDENTITY NOT NULL, notified_threshold INT DEFAULT NULL, notified_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, section VARCHAR(64) NOT NULL, name VARCHAR(64) NOT NULL, expires_on DATE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id));
   CREATE UNIQUE INDEX uniq_instance_setting_secret_expiry ON instance_setting_secret_expiry (section, name);
   ```

   SQLite:

   ```sql
   CREATE TABLE instance_setting_secret_expiry (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, notified_threshold INTEGER DEFAULT NULL, notified_at DATETIME DEFAULT NULL, section VARCHAR(64) NOT NULL, name VARCHAR(64) NOT NULL, expires_on DATE NOT NULL, updated_at DATETIME NOT NULL);
   CREATE UNIQUE INDEX uniq_instance_setting_secret_expiry ON instance_setting_secret_expiry (section, name);
   ```

   The entity is attribute-mapped by the bundle in both host kinds (standard: prepended to the default manager; DDD:
   on `doctrine.entity_manager` only, removed from the others' `auto_mapping`); an XML-mapped domain needs no mapping
   file for it.
3. Schedule `php bin/console nowo:instance-settings:check-expiring-secrets` daily and listen to
   `Nowo\InstanceSettingsBundle\Event\SecretExpiryThresholdReachedEvent` to send your reminders (see
   [USAGE](USAGE.md#expiring-secrets-117)). Optional: `thresholds`, `warning`, `warning_days`, `timezone`.
4. No new asset for expiring secrets. `settings/_section_form_tabs.html.twig` changed to put the date row in its
   secret's subtab: a host override of it should render `form[name ~ ':expires_on']` after each field (its
   loop over the unrendered children shows the row otherwise, after the subtabs).

**Locked stored secrets (`web_ui.reveal_in_input`, opt-in).** Nothing changes unless you set it (with
`reveal_on_toggle: true`; it is ignored otherwise). Then, for **every editor** (with or without the reveal role), every
secret row holding a stored secret (revealable or not) is read-only and a new value needs the new "Replace the stored
value" box: tell your admins, since typing over a
stored secret no longer replaces it, and **the server refuses a save that types a value into such a row without the box** (an error on the row, 422) (API
clients posting the admin form directly must send `settings_section[<field>:replace]=1`). Run `assets:install` so the
updated `nowo-instance-settings-reveal.js` and stylesheets are served. A host template that overrides
`settings/_secret_reveal.html.twig` must add the status element
(`<span data-nowo-instance-settings-reveal-status role="status" aria-live="polite">`) to its template for the
announcements; one that overrides `_section_form_tabs.html.twig` should render `form[name ~ ':replace']` after each
field; one that overrides `settings/section.html.twig` must include `settings/_secret_lock.html.twig` when
`secret_lock` is true and there is no `secret_reveal` (the editors who may not reveal). See [CONFIGURATION](CONFIGURATION.md#locked-stored-secrets-reveal-in-the-input-117).

What changes for everybody, flag or not:

- `PortabilityEnvelope::assertValid()` accepts envelope version 3 (`secret_expiry`). Exports are version 3 only when
  they carry a date, so 1.4 – 1.16 keep importing every export of an instance without stored expiry dates; an export
  of an instance with one (secrets included or not) is refused as a whole by 1.4 – 1.16.
- `SettingRowWriterInterface::writeRows()` removes the expiry date of every secret row it writes or deletes (1.17,
  only with `expiring_secrets.enabled`): set the date again with `SecretExpiryStoreInterface::write()` if you know it.
  Since 1.18.1 a secret row rewritten with the value already stored keeps its date.
- New optional trailing constructor arguments (`InstanceSettings`, `ConfigPortability`, `FallbackSeeder`,
  `SettingsSectionEmbedder`, `SettingsSectionRegistry`, `SettingField`, `SettingFallback`): code building them by hand
  keeps working. `SettingFallback::jsonSerialize()` adds `expiresOn` only when a date is set.
- `save()` may return `<field>:expires_on` keys, and `ImportResult::changedKeys()` `<section>.<field>:expires_on`,
  only for fields declaring `expires: true`.

## To 1.16.1

From **1.16.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

## To 1.16.0

From **1.15.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

## To 1.16.0

Nothing to do: every new option defaults to the behaviour of 1.15.

- **Tab icons of the bundle's sections.** `brand` now declares `tabler:palette` and `appearance`
  `tabler:layout-dashboard`. With the `tabler-icons` or `ux_icon` icon set (and a `data-tab-style` that shows icons)
  their tabs gain an icon; with `bootstrap-icons` or `none` they render as before. To change or drop the look, set
  `web_ui.section_icons.brand` / `.appearance` (an icon string; the tab cannot be set back to "no icon" from config).
- **`web_ui.section_icons`** (new, default `{}`): section name => icon, overriding or filling any section's
  `getIcon()`. Values must be a canonical UiKit kind or a `prefix:name` icon; names must be lower snake case.
- **`web_ui.navigation_hidden`** (new, default `[]`): sections left out of the bundle page's tab bar and of the
  "first section" redirect. Presentation only — access, exports, embeds and the section's own URL are unchanged. A
  host that hid a section by denying its area to everybody (`area_roles`) only to keep it out of the tab bar can
  now use this instead; one that denies it for real must keep `area_roles`. Example (the host application):
  `navigation_hidden: [brand, appearance]`.
- Unknown section names in both options are ignored with a `debug` log line, never an error.
- **`web_ui.reveal_on_toggle`** (new, default `false`) and **`web_ui.reveal_toggle_only`** (default `false`): the
  PasswordToggle eye of a revealable secret row reveals the stored secret through the existing reveal endpoint; see
  [CONFIGURATION](CONFIGURATION.md#revealing-from-the-password-eye-116). Run `assets:install` so the updated
  `nowo-instance-settings-reveal.js` is served. Two new translation keys (`reveal.toggle_show`, `reveal.toggle_hide`)
  exist in the seven bundled locales; override them in your translations if needed.
- **PHP API.** `SettingsPageFactory` takes an optional third argument `SectionNavigation` and has `navigation()`;
  `SecretReveal` takes optional `onToggle` / `toggleOnly`; `SettingsSectionEmbedder` takes two optional trailing
  booleans. Code constructing them by hand keeps working.

## To 1.15.1

From **1.15.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Target 1.15.1, from **1.15.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Nothing to change in the configuration. What you may observe (audit N2 / N3):

1. **`Instance settings: secret reveal refused` with `reason: ui_gate` now names the actor** (the user identifier, as
   every other reveal line since 1.15) instead of `null`. Alerts grouping refusals per actor start to group these.
2. **A section or field name the bundle does not declare is logged as `key: unknown`.** Alerts or dashboards that
   matched on a specific undeclared key (an attacker-chosen one) will not see it any more; declared names are
   unchanged.
3. **Refusal lines are throttled per caller.** With `security.reveal_rate_limiter` set, a caller writes as many
   `warning` lines per window as the limiter allows (in a bucket of its own: refusals never spend reveals), then
   `debug` lines. A "burst of refusals" alert therefore fires on the first N refusals per caller and window, not on
   every one; keep `debug` in the logs you search if you need every attempt. Without a limiter, the line of a caller
   the host cannot name is `debug`.
4. Code that builds `InstanceSettingsAccessListener` or `SecretRevealer` by hand keeps working (one new optional
   constructor argument each, last).

## To 1.15.0

From **1.14.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Nothing to do: the secret reveal is off until a host asks for it.

To use it (owner decision of 2026-11-13):

1. Declare the secret fields whose stored value an admin must be able to read back — and only those:

   ```php
   yield SettingField::secret('client_secret', 'oauth.client_secret', revealable: true);
   yield SettingField::secret('signing_key', 'oauth.signing_key');   // unchanged: write-only
   ```

2. Say who may reveal. The default is `ROLE_DEVELOPER`, asked **on top of** the section's own area; the roles never
   fall back to `access_roles`, and `security.area_roles._reveal` is now refused at compile time (use
   `security.reveal_roles`). `security.reveal_roles: []` refuses every reveal, whatever the fields declare:

   ```yaml
   nowo_instance_settings:
       security:
           reveal_roles: [ROLE_DEVELOPER]
   ```

3. **Rate-limit it — this step is required** as soon as any field declares `revealable: true` (owner decision of
   2026-11-13). Install `symfony/rate-limiter`, declare a limiter and point the bundle at it:

   ```bash
   composer require symfony/rate-limiter
   ```

   ```yaml
   nowo_instance_settings:
       security:
           reveal_rate_limiter: limiter.instance_settings_reveal
   framework:
       rate_limiter:
           instance_settings_reveal: { policy: fixed_window, limit: 10, interval: '1 hour' }
   ```

   Without it the section definitions refuse to load (router warm-up, so `cache:warmup` fails in the build, else the
   first request) with a message naming the field and the option. **This takes down every consumer of the section
   definitions, not just the reveal:** the whole admin UI, `InstanceSettingsInterface` reads anywhere in the
   application, the seed / import / export commands and every host embed fail with the same error until the limiter is
   set (audit N6). Its two ways out: drop `revealable: true`, or set
   `security.reveal_roles: []` (the kill switch — with reveals switched off a missing limiter blocks nothing).
   Hosts that declare **no** revealable field are untouched: no limiter, no new dependency, no behaviour change.

4. **Exclude the reveal answer from every response-body log.** The answer carries the plaintext in a JSON body, and
   `no-store` only instructs clients. With our own HttpLogBundle installed, JSON response bodies are captured by
   default and `value` is not among the redacted paths, so the secret would land in the `http_log` table in clear for
   its retention, readable by whoever may read HTTP logs:

   ```yaml
   # config/packages/nowo_http_log.yaml
   nowo_http_log:
       ignore_path_prefixes: ['/admin/http-log', '/admin/settings/sections']
       redaction:
           json_paths: ['*.password', '*._password', '*.token', '*._token', '*._csrf_token', '*.value']
   ```

   Do the same in any reverse proxy, WAF or APM agent that records response bodies.

5. `php bin/console assets:install` (the page loads the new `nowo-instance-settings-reveal.js`), and if your Content
   Security Policy lists script sources, the script is served from `bundles/nowoinstancesettings/js/` like the colour
   and tabs scripts and is loaded with the request `csp_nonce`.

What you accept with `revealable: true`: the plaintext reaches the admin's browser, where screenshots, shoulder
surfing and pasting into the wrong window are possible. The reveal is explicit and audited (`SecretRevealedEvent`, log
line: field, actor, time, never the value) but none of that is undone by the audit trail — see
[`CONFIGURATION.md`](CONFIGURATION.md#revealing-a-stored-secret-115).

New host-visible API: `SettingField::secret(..., revealable: true)`, `InstanceSettingsRoutes::REVEAL`,
`InstanceSettingsAccessCheckerInterface::AREA_REVEAL`, `Event\SecretRevealedEvent`, `Secret\SecretRevealer`
(public service) and the `revealable_secrets` option of `SettingsSectionType`. A custom
`SettingsSectionInterface` implementation needs no change.

## To 1.14.1

From **1.14.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

## To 1.14.0

From **1.13.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

## To 1.14.0

From **1.13.1**:

```bash
composer update nowo-tech/instance-settings-bundle
php bin/console assets:install
```

To **1.14.0** (minor): nothing changes until you opt in. The default `web_ui.section_layout: stacked` renders the same
markup as 1.13.

To show long sections as subtabs:

```yaml
# config/packages/nowo_instance_settings.yaml
nowo_instance_settings:
    web_ui:
        section_layout: tabs
```

- Run `assets:install` (new `bundles/nowoinstancesettings/js/nowo-instance-settings-tabs.js`).
- Your layout must load UiKit's `tabs` runtime: UiKit's document layout and the `scripts` partial
  (`{{ include(nowo_ui_partial('scripts')) }}`) do by default. Without it every group stays visible, stacked.
- The bundle's `brand` and `appearance` sections declare their groups. Your own sections: implement
  `SettingsSectionGroupsInterface` (see [USAGE](USAGE.md#field-groups-and-subtabs-114)), or rely on the 1.5
  `SettingField::withGroup()` groups (labels `<section>.group.<code>` in the section domain).
- The tabs layout renders `settings/_section_form_tabs.html.twig` instead of UiKit's `section_form` theme partial: a
  host override of `section_form` still applies in the stacked layout only. To change the tabs form, override
  `templates/bundles/NowoInstanceSettingsBundle/settings/_section_form_tabs.html.twig`. A host template for
  `web_ui.templates.section` that does not extend the bundle template must include that partial when the
  `section_groups` variable is set. `section_groups` is reserved: a `withContext()` value of that name is ignored.
- Without UiKit's `nowo-ui-tabs.js` on the page the tabs layout falls back to the stacked fieldsets (every group
  visible, the tab list hidden); the form still saves every group.
- Declared groups are validated when the section definitions load, in every layout (at most one `rest` group).
- Embeds follow the config; `SectionEmbedOptions::withSectionLayout('tabs')` opts one embed in (or out).
- Links may carry `?settings_group=<code>` to open a tab (e.g. `/developer/appearance/brand?settings_group=logos`).
  The name is `web_ui.section_group_parameter` (default `settings_group`), or `SectionEmbedOptions::withGroupParameter()`
  per embed; a host `?group=` is left alone.
- With the filesystem store, schedule `nowo:instance-settings:purge-files` (e.g. daily): a transaction dropped by a
  connection closed mid-transaction leaves its `.tmp-*` files until the next purge.

## To 1.13.1

From **1.13.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

To **1.13.1** (patch): `composer update nowo-tech/instance-settings-bundle`; no configuration change. The bundle now
registers `Nowo\InstanceSettingsBundle\EventListener\WorkerBoundaryResetListener`, which clears the settings memo
and drops the bundle's private entity manager at every request, Messenger message and console command boundary, so a
`messenger:consume --no-reset` consumer or a long-running command reads values saved by another process from its next
unit of work. Nothing to do unless you relied on a consumer keeping the values it read first (re-read them per
message instead).

## To 1.13.0

From **1.12.x**: `composer update nowo-tech/instance-settings-bundle`, then `bin/console assets:install` (the bundle
now also ships `public/css/nowo-instance-settings.unlayered.css`). No configuration change is required.

**Optional — error page illustrations from the brand** (needs `brand.enabled`, `files.store: filesystem` and UiKit
≥ 2.47). Declare one extra image per status you want to illustrate and, optionally, a base image, then point UiKit at
the bundle's service:

```yaml
# config/packages/nowo_instance_settings.yaml
nowo_instance_settings:
    brand:
        extra_images:
            mascot:    { default: brand/mascot.png }
            error_404: { default: illustrations/error-404.png }
            error_503: { default: illustrations/error-503.png }
        error_illustrations:
            base: mascot
            per_code: true

# config/packages/nowo_ui_kit.yaml
nowo_ui_kit:
    error_pages:
        illustration_provider: nowo_instance_settings.brand.error_illustration_provider
        illustration_provider_budget_ms: 20
```

For status N UiKit then shows the uploaded `error_<N>` image, else the uploaded base image, else its own
`error_pages.illustrations` map: until something is uploaded the pages are unchanged. Configured `default` assets never
replace the map. Keep the file route `PUBLIC_ACCESS` line (anonymous visitors load the image). With
`files.store: doctrine` the service does not exist and a `base` fails the build. See
[CONFIGURATION](CONFIGURATION.md#error-page-illustrations-113) and
[USAGE](USAGE.md#error-page-illustrations-113).

**Bundle stylesheet in UiKit's cascade layer** (audit LM29-I1). `nowo-instance-settings.css` (colour input, image cards)
now sits in `@layer nowo-ui`, like UiKit's `nowo-ui.css`: host utilities (Tailwind `components` / `utilities`) and
unlayered host CSS win over it, where 1.12 won over every layered rule. Nothing to do on a host that links UiKit's
layered `nowo-ui.css`. A host that links UiKit's `nowo-ui.unlayered.css` (Bootstrap or another unlayered framework)
sets `web_ui.unlayered_styles: true` to keep the 1.12 cascade (`nowo-instance-settings.unlayered.css`); host templates
that include `settings/_styles.html.twig` get the page variable, or pass `unlayered: true`.

**`image_input: false`** (audit LM29-I3): an image field with `withFormOptions(['image_input' => false])` now keeps its
pre-1.12 row (label and help on the row, no card) and the page no longer loads UiKit's `image-input` script or the
bundle stylesheet for it when no other field needs them. Fields with the image input box are unchanged.

**Brand appearance colours** (audit LM-L3). A colour re-submitted equal to its stored value is now kept even when it
equals the preset (the 1.12 rule of colour fields): an untouched save, or switching `preset` / `preset_dark` to a
preset whose colour matches a stored colour, no longer deletes the stored row. A colour changed to the preset is still
saved as null (it follows the preset). To follow the preset again, empty the field ("Use the preset colour").

## To 1.12.0

From **1.11.x**: `composer update nowo-tech/instance-settings-bundle`, then `bin/console assets:install` (the bundle now
ships `public/js/nowo-instance-settings-color.js` and `public/css/nowo-instance-settings.css`). No configuration change.

**Brand appearance.** The 14 `appearance` colours render as a swatch + hex input + "Use the preset colour". The form
field names, the stored values (`#rrggbb`, lower-cased, null = preset), the save rule (a colour equal to the preset is
not stored), the validation message and the export are unchanged. Hosts with their own section template (`web_ui.templates.section`
or an embed `template`) that do not extend the bundle's: add
`{% if color_picker|default(false) %}{{ include('@NowoInstanceSettingsBundle/settings/_color_assets.html.twig') }}{% endif %}`
(without it the hex inputs keep working; the swatch stays hidden). A template that sets `form_theme ... only` must add
`@NowoInstanceSettingsBundle/Form/color.html.twig`.

**Image fields** now render as one card each with UiKit's image input box (requires `nowo-tech/ui-kit-bundle` **^2.47**):
the stored image, else the default (`default_url`; Brand: the configured default asset) with a badge, a local preview
before saving, Replace / Remove / Undo in the box, the help under it. The form field names (`<field>[file]`,
`<field>[remove]`) and the upload handling are unchanged, and without JavaScript the plain file input and the remove
checkbox still submit as before. Changes to check:

- The separate preview list above the form (`image_previews`, `data-testid="instance-settings-image-previews"`) is no
  longer rendered by the bundle template; the variable is still passed to host templates. `preview: true` is accepted
  and has no effect on the bundle template.
- The row of an image field has no label of its own: the field label and help moved to its file input
  (`<field>_file_help`); the "Upload an image" / "Replace the stored image" labels are no longer shown.
- Hosts with their own section template load UiKit's `image-input` script
  (`script_names: nowo_ui_script_names()|merge(['image-input'])`) and
  `{{ include('@NowoInstanceSettingsBundle/settings/_styles.html.twig') }}` (cards); `img-src` needs `blob:` for the
  local preview.
- `withFormOptions(['image_input' => false])` keeps the pre-1.12 markup on a field.

**Migrating your own String + Regex colour fields** (optional; they keep working as they are):

```php
// Before
SettingField::string('accent', '#1d4ed8', 'brand.accent', constraints: [new Regex('/^#[0-9a-fA-F]{6}$/')]);

// After (1.12)
SettingField::color('accent', '#1d4ed8', 'brand.accent');
// A preset that depends on another field (e.g. a theme choice):
SettingField::color('accent', label: 'brand.accent')->withPresetFrom('theme', ['light' => '#1d4ed8', 'dark' => '#93c5fd']);
```

Stored rows stay valid when they are `#rrggbb`, any case (the type reads them as they are; a new save lower-cases
them). A stored value that is **not** `#rrggbb` (e.g. `red`, `#abc`) is ignored on read: `get()` returns the field
default, as for any row that does not match its type (`isOverridden()` stays true while the row exists). The form shows
that default too, so the next save of the section replaces the row: it is deleted when the default is the preset, else
the submitted colour is stored. Before switching, list such rows (e.g.
`SELECT name, value FROM instance_setting_value WHERE section = '<section>'`; `value` is JSON, mind
`doctrine.table_prefix`) and fix them, or keep the field a String + Regex field. After the switch, a save of the preset colour stores null instead of the colour; if your code needs the
colour, read `get()` (the default) or `SettingField::presetColor()`. Keep your own `Regex` constraint if you want its
message; the type check runs first with `This value is not a #rrggbb colour.` A `SettingsSectionSaveFilterInterface`
that already drops preset colours keeps working.

## To 1.11.1

From **1.11.0**: `composer update nowo-tech/instance-settings-bundle`. No configuration change.

Inside your own transaction, `SettingsChangedEvent` is no longer dispatched from inside your commit but right after
it, at the next safe point (the next settings event, a Doctrine `postFlush`, the end of the request / command /
message). A listener that writes to the database now commits its own work normally. To get the events at once after
your commit, call `Nowo\InstanceSettingsBundle\Event\SettingsPendingEventsInterface::dispatchPending()`.

## To 1.11.0

Target **1.11.0**, from **1.10.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

No configuration change for a standard application.

1. **Your pending changes are no longer flushed by a settings save.** Before 1.11, `save()` (and imports, seeds,
   `SettingValueRepositoryInterface::apply()`) flushed the whole default entity manager. If some code of yours relied
   on a settings save to persist its own entities, flush them yourself. A failed settings write no longer resets your
   entity manager either; it only closes the bundle's private one.
2. **Rows loaded through your own entity manager** (for example `$em->getRepository(SettingValue::class)`) are not
   the instances the bundle writes: refresh them, or read through `SettingRowReaderInterface` / `InstanceSettingsInterface`.
3. **`doctrine.entity_manager`** now maps the entities on that manager only and requires a literal manager name set in
   the host configuration. If you mapped them on that manager by hand, you may remove your mapping. If you set the
   option but kept the tables on the default manager's database, remove the option (or move the tables).
4. **Deprecated:** the entity-typed `SettingValueRepositoryInterface::findAll()`, `findBySection()` and `apply()` as a
   public API. Read with `SettingRowReaderInterface` and write with the new `SettingRowWriterInterface::writeRows()`.
   Custom implementations of the interface keep working in 1.x.

## To 1.10.0

From **1.9.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

## To 1.10.0

Target **1.10.0**, from **1.9.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

1. **Event timing.** `SettingsChangedEvent` is now dispatched after the write is committed. Code that saves without
   its own transaction sees no difference. When you wrap `save()` (or an import, or a seed in a migration) in your own
   transaction on the bundle's connection, the event now arrives after your **outermost commit** instead of right after
   the bundle's flush, and **not at all** after a rollback (also of a savepoint enclosing the save). A listener that
   wrote into that same transaction now runs after it, outside of it: open its own transaction if it needs one. A
   listener that throws during a deferred dispatch no longer fails your commit (which already happened); the error is
   logged. Event name and payload are unchanged. Caches that listen to this event (MailKit's transport, SmsKit's
   resolver, your own) therefore refresh after your commit: a send inside the same transaction still uses the old
   values.
   **MySQL / MariaDB and migrations with DDL:** a DDL statement commits implicitly, so a seed run inside a transactional
   migration that also changes the schema sends no `SettingsChangedEvent` (the transaction DBAL tracks never commits
   cleanly). Run the seed in its own migration, or in a non-transactional one (`isTransactional(): false`), which the
   seeder already recommends.
2. **DBAL middleware everywhere.** The bundle's `doctrine.middleware` (on the connection of `doctrine.entity_manager`
   only) is now registered with every store, not only `files.store: filesystem`. Code that built
   `FileStoreTransactionMiddleware` / `…Driver` / `…Connection` by hand keeps working (the store is now one of
   `TransactionObserverInterface ...$observers`).
3. **Optional: DTO reads.** Inject `SettingRowReaderInterface` instead of `SettingValueRepositoryInterface` when your
   code only reads stored rows; it returns `StoredSettingRow` DTOs. Nothing to change otherwise.

## To 1.9.0

From **1.8.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Target **1.9.0**, from **1.8.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

1. **Nothing changes by default.** `web_ui.hidden_secrets` is `drop` and `web_ui.hidden_secrets_notice` is `false`:
   a secret typed into a hidden provider row is still ignored and no notice is shown.
2. **Opt in** to save such secrets with `web_ui.hidden_secrets: keep_typed`, or per section by implementing
   `SettingsSectionHiddenSecretsInterface`. Review the sections first: with `keep_typed`, a credential typed for an
   inactive provider is written (and announced by `SettingsChangedEvent`) even though that provider stays unselected.
3. **Notice:** `web_ui.hidden_secrets_notice: true` tells users, while hidden secrets are dropped, that they are not
   saved. Override `notice.hidden_secrets_dropped` (domain `NowoInstanceSettingsBundle`) for your own wording.
4. **Code that builds `SettingsSectionEmbedder` by hand** keeps working (two new optional constructor arguments at
   the end, defaults `HiddenSecrets::Drop` and `false`). A `SettingsController` built with the 1.5 signature (no embedder
   service, so it builds its own fallback embedder) ignores the bundle-wide `web_ui.hidden_secrets` and
   `web_ui.hidden_secrets_notice` (it drops, without notice); a section implementing
   `SettingsSectionHiddenSecretsInterface` still gets its own mode there.
5. New translation keys `notice.hidden_secrets_dropped` and `notice.hidden_secret_invalid` in all 7 locales: hosts that check key parity of their
   overrides may need it.

## To 1.8.0

From **1.7.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Target **1.8.0**, from **1.7.x**:

```bash
composer update nowo-tech/instance-settings-bundle nowo-tech/ui-kit-bundle
```

1. **UiKit ^2.43.** The bundle now requires `nowo-tech/ui-kit-bundle` ^2.43 (its image crop). Run `assets:install`
   (or your asset build) so `nowo-ui-image-crop.js` is published.
2. **Nothing changes by default.** `files.crop` is `false`: the admin markup is byte-identical to 1.7.1 and no script
   is added.
3. **Opt in** with `files.crop: true` (every image field, brand ones included) or per field with
   `SettingField::withCrop()`; `SettingField::withoutCrop()` keeps a field out. `withCrop()` options a field would refuse
   throw when the section definitions load; under `files.crop` a field the derived crop cannot fit is shown without
   it ([USAGE](USAGE.md#crop-step-18)).
4. **CSP.** With a strict Content-Security-Policy on the admin pages, add `img-src blob:`.
5. **Host templates.** A page template set with `SectionEmbedOptions::withTemplate()` that replaces the
   `nowo_ui_settings_section` block must load the script itself when `image_crop` is true:
   `{{ include(nowo_ui_partial('scripts'), {script_names: ['image-crop']}) }}`.
6. **Building `SettingImageType` by hand** (tests, a form factory without the container): the type now takes `(array|false $cropDefault = false,
   ?TranslatorInterface $translator = null)`; the defaults keep 1.7 behaviour.

## To 1.7.1

From **1.7.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Target **1.7.1**, from **1.7.0**: `composer update nowo-tech/instance-settings-bundle`. Nothing to change in the
configuration; with `files.store: filesystem`:

1. **Env paths.** `files.directory` and `seed.base_dir` may now be `%env(...)%`. The checks that the container applies
   to a literal value (local path; not under the public web root, any spelling) run when the store / seeder is built
   for an env value, so a wrong value fails at kernel warm-up or on the first use instead of `cache:clear`. The
   variable must exist wherever the kernel boots or `cache:warmup` runs (including an image build), or have an
   `env(NAME)` default under `parameters`. Both keys must be **absolute** paths (literal or env): a relative value is
   now refused, as it would resolve against each process's current directory (use `%kernel.project_dir%/…`).
2. **Git.** Add the variants to the host `.gitignore` and commit only the originals:

   ```gitignore
   /config/instance-files/**/.variants/
   ```

   (use your `files.directory`). The store also writes a self-ignoring `.variants/.gitignore` (`*`) from 1.7.1 on.
   If you committed `.variants/` with 1.7.0, `git rm -r --cached config/instance-files/*/.variants`.
3. **Committed images are adopted losslessly.** The next seed on a fresh database strips metadata from a committed
   file once (one git diff for a file that carried EXIF / XMP / ICC / text chunks or appended bytes) and then leaves it
   untouched. A JPEG that 1.7.0 already re-encoded is clean (GD's own `CREATOR` comment is kept) and stays as it is.
   Commit sRGB images: ICC profiles are dropped, as before.

## To 1.7.0

From **1.6.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Target **1.7.0**, from **1.6.0**: nothing to do unless you opt in. Without `seed` and `files.store` the
services, schema and behaviour are unchanged (the database file store is byte for byte the same).

1. **Seed file (IS-3).** Commit a seed file and its images, e.g. `config/instance-seed.yaml` (format and example in
   [CONFIGURATION](CONFIGURATION.md#seed-file-format)), then point the bundle at it:

   ```yaml
   nowo_instance_settings:
       seed:
           file: '%kernel.project_dir%/config/instance-seed.yaml'
           # base_dir: '%kernel.project_dir%'   # every seed path must resolve inside it
   ```

   Run `php bin/console nowo:instance-settings:seed --dry-run`, then without `--dry-run`, in your bootstrap of fresh
   instances (dev, e2e, install) — it is fill-only and idempotent. YAML needs `symfony/yaml` (`.json` needs nothing).
   Secrets are refused in a seed file: keep them in the admin UI or seed them with `seed-from-fallbacks`.
2. **Filesystem image store (optional).** To keep the brand images as committed files instead of database blobs:

   ```yaml
   nowo_instance_settings:
       files:
           store: filesystem
           directory: '%kernel.project_dir%/config/instance-files'
   ```

   Images already stored in `instance_setting_file` are **not** moved. Before switching, export with files
   (`nowo:instance-settings:export --include-files` or the admin page); after switching, import that file, re-upload the
   images, or clear the fields and run the seed. An image of the same hash as the stored reference is written again
   when the new store does not hold it (audit JG-M2). The old blobs stay in `instance_setting_file` (`purge-files` of the
   filesystem store does not remove them). In production mount `files.directory` as a persistent, writable volume
   outside the public web root (the container refuses a directory under `public/` or `brand.public_dir`). Note the
   differences: no orphan retention (a replaced or cleared image is deleted at once), the file on disk is
   authoritative, and a file without a setting row is not served.
3. **Committed images are re-encoded when seeded** with the filesystem store (as uploads are): the committed file at
   the field's stable path may change once in git (EXIF / appended bytes dropped).
4. **`doctrine/dbal` ^4.0** is now a direct requirement. Hosts still on DBAL 3 stay on 1.6 until they upgrade
   DBAL. DoctrineBundle 3 needs DBAL 4, but ORM 3 also runs on DBAL 3.8+, so an ORM 3 host on DBAL 3 must upgrade DBAL
   first (audit JG-I18).
5. **`SettingFileController` built by hand** (not through the container): pass the new fourth argument
   (`InstanceSettingsInterface`); without it every file of the filesystem store answers 404. The database store is
   unaffected.
6. **`ImageUpload::fromPath()`** now refuses `scheme://` and `data:` paths (`upload_failed`). Only code that passed a
   stream wrapper path on purpose is affected.

## To 1.6.0

From **1.5.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Target 1.6.0, from **1.5.0**. Nothing to do: both additions are opt-in and the bundle pages render as in 1.5.

- **Embedding sections in your own page (IS-1).** Replace a forward to `SettingsController::section` (which showed
  every tab and redirected to the bundle route) with `SettingsSectionEmbedder::handle()` in your controller:

  ```php
  public function __invoke(Request $request, SettingsSectionEmbedder $embedder, string $section): Response
  {
      return $embedder->handle($request, $section, SectionEmbedOptions::route('app_appearance', ['brand', 'appearance'])
          ->withLayout('admin/layout.html.twig'));
  }
  ```

  Keep your own firewall / `access_control` on the host route; the embedder adds the bundle checks on top (UI gate +
  section area + CSRF). Your route must accept GET and POST. Pass route names only (a path or URL is refused), call
  the embedder from your route's controller (not a Twig `render(controller())` fragment), and keep `routeParameters`
  to values from your code. A role that should open the embed needs the UI role (`access_roles`) too, not only
  `area_roles.<section>`.
- **Theme cards (IS-2).** Set `nowo_instance_settings.brand.preset_picker: cards` to show the preset fields as cards.
  The stored values and the export do not change. A host that overrides the section template with its own
  `form_theme ... only` must add `@NowoInstanceSettingsBundle/Form/theme_cards.html.twig` itself.
- Code that builds `SettingsController` by hand keeps working: without the new last argument (`SettingsSectionEmbedder`)
  `section()` builds the same embedder from the controller's arguments and its `AbstractController` service locator
  (form factory, Twig, router, request stack). The container wiring passes the service.

## To 1.5.0

From **1.4.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Target **1.5.0**, from **1.4.0**:

```bash
composer update nowo-tech/instance-settings-bundle nowo-tech/ui-kit-bundle
```

1. **UiKit ^2.40.** The constraint moves from `^2.23` to `^2.40` (the brand bridge uses UiKit's logo slots and its
   `provider_is_default` parameter). Nothing else changes for hosts that do not enable the brand bridge: same
   services, routes, forms, schema, and the admin pages render byte for byte as in 1.4.
2. **Opt in to the brand bridge** (spec 220 S3) only if you want the brand and appearance stored as settings:

   ```bash
   composer require nowo-tech/brand-contracts:^1.0
   ```

   ```yaml
   # config/packages/nowo_instance_settings.yaml
   nowo_instance_settings:
       brand:
           enabled: true
           defaults:
               name: Acme                                           # required
               eyebrow: { key: brand.eyebrow_default, domain: messages }   # or a literal string
               logo_light: brand/logo-light.svg                     # committed files under public/ (SVG / ICO allowed)
               mark: brand/mark.svg
               favicon: brand/favicon.svg
           extra_images:
               mascot: { label: brand.mascot, default: brand/mascot.png }
   ```

   - `brand.enabled: true` implies `files.enabled: true`: if you did not have image fields yet, add the
     `instance_setting_file` migration of [To 1.4.0](#to-140), `ext-gd` with PNG, JPEG and WebP, and the
     `PUBLIC_ACCESS` `access_control` line for `files.path_prefix` (brand images are public).
   - Set `brand.enabled` in the host configuration (or a bundle that prepends before InstanceSettings). A value
     prepended after InstanceSettings now fails at compile time with a clear message (audit IO-I10).
   - Two sections appear in the admin UI, `brand` and `appearance` (area roles `security.area_roles.brand` /
     `.appearance`, default the UI roles). A host section already named `brand` or `appearance` conflicts: rename it
     before enabling the bridge.
   - **UiKit's appearance provider switches to the bridge** when `nowo_ui_kit.appearance.enabled: true`, you set no
     `nowo_ui_kit.appearance.provider` (and no services alias of `nowo_ui_kit.appearance.provider`) and you kept
     `nowo_ui_kit.appearance.brand: auto` (the default). With `brand: off` UiKit keeps its config look while Pwa, mail,
     legal and SEO still read the stored brand (audit IU-L1). A host **decorator** of
     `nowo_ui_kit.appearance.config_provider` no longer applies once the bridge takes over (audit IU-I1): set
     `nowo_ui_kit.appearance.provider` to your own provider, or `brand: off`, to keep it. With an empty store
     the output equals UiKit's config provider when `brand.defaults.name` / `eyebrow` match
     `nowo_ui_kit.appearance.defaults.brand_name` / `brand_eyebrow`. A host provider always wins.
   - `BrandProviderInterface` and `BrandAssetReaderInterface` are aliased to the bridge. A host service or alias of
     `BrandProviderInterface` next to `brand.enabled: true` fails the build (two brands, audit IU-I2): keep one source.
   - Default asset URLs are `/<path>?v=<12 hex of the SHA-256>`, so a changed committed file gets a new URL (audit
     IU-I3). They are root-relative and ignore a request base path: an app served under a sub-path needs the files
     reachable at `/<path>` or uploads instead. Pwa, MailKit, LegalKit and SeoKit read them in their brand-aware releases.
   - Migrating from a host appearance entity: implement `Brand\BrandFallbackProviderInterface` (one read of the old
     row, only values that differ from the defaults), set `brand.fallback_provider` to its service id, run
     `bin/console nowo:instance-settings:seed-from-fallbacks --section=brand --section=appearance --dry-run`, then
     without `--dry-run`. Images are not seeded: keep them as config default assets or upload them.
3. **Custom `SettingsSectionInterface` implementations** are unaffected. `SettingField` gains an optional trailing
   constructor argument `$group`; code that builds fields with named arguments or the named constructors needs no
   change.

## To 1.4.0

From **1.3.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

Image setting fields (spec 220 S2):

1. **No schema change unless you enable image fields.** Image fields are opt-in (`files.enabled`, default `false`):
   by default the bundle maps no new entity, `doctrine:migrations:diff` and `doctrine:schema:validate` see the 1.3
   schema, and no file route, file store or purge command is registered.
2. **Only hosts that set `nowo_instance_settings.files.enabled: true`** (to declare image fields) get the new table
   `instance_setting_file`. Generate a migration (`doctrine:migrations:diff`) or apply the DDL below (shown without
   `doctrine.table_prefix`; with a prefix, prefix the table and both index names):

   ```yaml
   nowo_instance_settings:
       files:
           enabled: true
   ```

   MySQL / MariaDB:

   ```sql
   CREATE TABLE instance_setting_file (id INT AUTO_INCREMENT NOT NULL, orphaned_at DATETIME DEFAULT NULL, section VARCHAR(64) NOT NULL, name VARCHAR(64) NOT NULL, sha256 CHAR(64) NOT NULL, variant INT NOT NULL, mime_type VARCHAR(32) NOT NULL, width INT NOT NULL, height INT NOT NULL, byte_size INT NOT NULL, content LONGBLOB NOT NULL, created_at DATETIME NOT NULL, INDEX idx_instance_setting_file_orphaned (orphaned_at), UNIQUE INDEX uniq_instance_setting_file_ref (section, name, sha256, variant), PRIMARY KEY (id));
   ```

   PostgreSQL:

   ```sql
   CREATE TABLE instance_setting_file (id INT GENERATED BY DEFAULT AS IDENTITY NOT NULL, orphaned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, section VARCHAR(64) NOT NULL, name VARCHAR(64) NOT NULL, sha256 CHAR(64) NOT NULL, variant INT NOT NULL, mime_type VARCHAR(32) NOT NULL, width INT NOT NULL, height INT NOT NULL, byte_size INT NOT NULL, content BYTEA NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id));
   CREATE INDEX idx_instance_setting_file_orphaned ON instance_setting_file (orphaned_at);
   CREATE UNIQUE INDEX uniq_instance_setting_file_ref ON instance_setting_file (section, name, sha256, variant);
   ```

3. **Nothing else changes for hosts without image fields**: no new table, no new route, the same forms, exports stay
   envelope version 1.
4. **Hosts that add an image field** need `files.enabled: true` (a section declaring an image field without it fails
   when the definitions load), `ext-gd` with PNG, JPEG and WebP (the container refuses to compile without it once the
   flag is on), a `PUBLIC_ACCESS` `access_control` line for `files.path_prefix` (default `/_settings-file`) when their
   firewall covers it (and a firewall over that prefix for private image fields), and a scheduled
   `nowo:instance-settings:purge-files`. Behind a CDN, ignore the query string in the cache key for that prefix and
   purge the CDN when you withdraw an image. Raise `portability.max_upload_bytes` (up to 16 MiB) if exports include
   the images. A 1.3 instance cannot import a version 2 export.
5. **Custom `InstanceSettingsInterface` implementations** (rare: decorators, test doubles) must add
   `getFile(string $key): ?StoredSettingFile`. Listeners constructing `SettingsChangedEvent` themselves are unaffected
   (`fileChanges` is optional).

## To 1.3.1

From **1.3.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

From **1.3.0**: no configuration or schema change. Saves that emptied a provider whose default shows a required field
(and left that field empty) are now refused, as they would leave the default provider without its required value.

## To 1.3.0

From **1.2.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

From **1.2.x**: no configuration or schema change, no BC break. Requires `nowo-tech/ui-kit-bundle` ^2.23
(`composer update nowo-tech/instance-settings-bundle nowo-tech/ui-kit-bundle -W`).

- Opt-in provider-dependent fields: `->withVisibleWhen('provider', ['smtp'])` on a `SettingField`
  ([USAGE](USAGE.md#provider-dependent-fields-visible_when)).
- Hosts that render a section with such fields register the UiKit `visible-when` Stimulus peer
  (`vendor/nowo-tech/ui-kit-bundle/src/Resources/assets/stimulus-peers/visible_when_controller.ts`, identifier
  `visible-when`). Without it every row stays visible and saving still follows the server rules.
- A section definition with an invalid `visible_when` (unknown / secret / dependent controlling field, value that is
  not a choice) now fails with a `LogicException` when the sections load.

## To 1.2.0

From **1.1.1**:

```bash
composer update nowo-tech/instance-settings-bundle
```

### To 1.2.0

From **1.1.x**: no configuration or schema change, no BC break.

```bash
composer update nowo-tech/instance-settings-bundle
```

New, all optional:

- `SectionFallbackProviderInterface` + `FallbackSeeder` + `nowo:instance-settings:seed-from-fallbacks`: copy the
  `%env()%` / YAML fallbacks of the kits (SmsKit / MailKit 1.2+) into the store once. See
  [Seeding from fallbacks](USAGE.md#seeding-from-fallbacks-db-only-mode).
- `SettingsSectionNoticesInterface`: warnings on the section page. A host that overrides
  `web_ui.templates.section` gets a new optional `notices` variable (list of UiKit labels); render it or ignore it.
- `SettingsChangedEvent::ORIGIN_SEED` (`seed`): listeners that switch on the origin should accept it.

Moving a host to DB-only mode, **in this order**:

1. Upgrade the bundle and the kits while the `%env()%` fallbacks are still wired in their configuration.
2. Run `php bin/console nowo:instance-settings:seed-from-fallbacks --dry-run`, then without `--dry-run` (or call
   `FallbackSeeder::seed()` from an upgrade step) **once**.
3. Check the settings pages (no warnings), then remove the env vars / YAML values right away. Removing them first would
   seed nothing; keeping them and seeding again would restore a field an admin cleared in the meantime.

From a Doctrine migration, use a **non-transactional** migration (`isTransactional(): false` or
`doctrine_migrations.transactional: false`): on MySQL, DDL commits implicitly and a transactional migration leaves DBAL
with a phantom transaction (`SAVEPOINT DOCTRINE_n does not exist`). The seeder detects it and throws a clear
`LogicException`. See [Calling the seeder from a migration](USAGE.md#calling-the-seeder-from-a-migration).

## To 1.1.1

From **1.1.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

The bundle now requires `nowo-tech/ui-kit-bundle` ^2.21. No configuration or code change:

```bash
composer update nowo-tech/instance-settings-bundle nowo-tech/ui-kit-bundle --with-dependencies
```

## To 1.1.0

From **1.0.0**:

```bash
composer update nowo-tech/instance-settings-bundle
```

## To 1.0.0

Initial release: there is nothing to upgrade from.

### Requirements

- PHP `>=8.2 <8.6`, Symfony 7.4 / 8.0 / 8.1, Doctrine ORM 3.3+.
- `nowo-tech/doctrine-encrypt-bundle` ^2.10 registered **and configured** (default profile): the container refuses to
  compile without it.

### Enable and configure

1. `composer require nowo-tech/instance-settings-bundle` (Flex registers the bundle and copies the recipe).
2. Import the routes (opt-in):

   ```yaml
   # config/routes/nowo_instance_settings.yaml
   nowo_instance_settings:
       resource: .
       type: nowo_instance_settings
   ```

3. Protect `web_ui.path_prefix` (`/admin/settings`) with `security.access_control`.
4. Generate and run a migration for `instance_setting_value` (`doctrine:migrations:diff`).
5. Contribute sections ([USAGE.md](USAGE.md#contributing-a-settings-section)).

### Migrating from an in-app settings entity

Applications with a singleton "instance settings" entity (one wide row, one trait per area) move area by area:

1. Write one section per area (`mailer`, `sms`, `mercure`, …) with the same defaults; mark encrypted columns
   `SettingField::secret()` and security-sensitive toggles `->notPortable()`.
2. Copy the stored values once, in a migration or a one-off command, through the API so secrets are re-encrypted:

   ```php
   $settings->save('mailer', ['from' => $legacy->getMailerFrom(), 'dsn' => $legacy->getMailerDsn()]);
   ```

3. Replace `$repository->getOrCreate()->getX()` reads with `$settings->getString('area.x')` / `getSecret()`.
4. Replace the area controllers / forms / templates with the bundle UI; keep domain-specific actions (test e-mail…) as
   section actions.
5. Replace the export / import controller and envelope with `ConfigPortability` (+ `PortabilityProviderInterface`
   services for data stored elsewhere); set `portability.schema` to your previous schema name only if the payload shape
   is the same (it usually is not: re-export after migrating).
6. Drop the old columns / entity in a later migration.

### Template contract

Initial contract: pages `settings/section.html.twig` and `settings/portability.html.twig`, both extending
`@NowoUiKit/page/settings.html.twig`; view models from `SettingsPageFactory` (see [TEMPLATES.md](TEMPLATES.md)).
Renaming a page, a `web_ui.templates` id or a view-model field will be a breaking change.

### Breaking changes

None (first release).
