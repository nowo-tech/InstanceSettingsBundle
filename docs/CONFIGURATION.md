# Configuration

## Table of contents

- [Full reference](#full-reference)
- [doctrine](#doctrine)
- [attached_sections (1.28)](#attached_sections-128)
- [web_ui](#web_ui)
  - [Layout and CSS stack (UiKit)](#layout-and-css-stack-uikit)
  - [Section icons and hidden sections (1.16)](#section-icons-and-hidden-sections-116)
- [security](#security)
  - [Revealing a stored secret (1.15)](#revealing-a-stored-secret-115)
  - [Revealing from the password eye (1.16)](#revealing-from-the-password-eye-116)
  - [Locked stored secrets: reveal in the input (1.17)](#locked-stored-secrets-reveal-in-the-input-117)
  - [Section Test button (1.18)](#section-test-button-118)
- [portability](#portability)
- [files](#files)
  - [Filesystem store](#filesystem-store)
  - [Containers and volumes](#containers-and-volumes)
  - [Crop step](#crop-step)
- [seed](#seed)
  - [Missing seed files](#missing-seed-files)
  - [Seed file format](#seed-file-format)
  - [Host-side importer API](#host-side-importer-api)
- [brand](#brand)
  - [Error page illustrations (1.13)](#error-page-illustrations-113)
- [Runtime settings (1.20)](#runtime-settings-120)
- [Process cache (1.27)](#process-cache-127)
- [The bundle's own settings (REQ-RUNTIME-004)](#the-bundles-own-settings-req-runtime-004)
- [Expiring secrets (1.17)](#expiring-secrets-117)
  - [Default expiry notifier (1.21, `expiring_secrets.notify`)](#default-expiry-notifier-121-expiring_secretsnotify)
- [Conflict answer (1.22)](#conflict-answer-122)
- [FormKit profile](#formkit-profile)
- [Encryption (DoctrineEncryptBundle)](#encryption-doctrineencryptbundle)
- [Profiles](#profiles)
- [Container parameters](#container-parameters)
- [Seeding from fallbacks](#seeding-from-fallbacks)
- [Provider-dependent fields](#provider-dependent-fields)
- [Fail-closed checks](#fail-closed-checks)

## Full reference

```yaml
# config/packages/nowo_instance_settings.yaml (defaults shown)
nowo_instance_settings:
    doctrine:
        table_prefix: ''               # letters, digits, underscores; 'app_' => app_instance_setting_value
        entity_manager: null           # 1.11: source manager of the bundle's private one (null = the one mapping the entity)
    attached_sections: {}              # 1.28: host section => [sections rendered and saved inside its page]
    web_ui:
        enabled: true                  # false = no admin UI (no routes, no controller); PHP / Twig / CLI stay
        path_prefix: /admin/settings   # absolute path; protect it with security.access_control
        layout_template: null          # null = nowo_ui_kit.layouts.admin
        hidden_secrets: drop           # 1.9: drop | keep_typed (save a secret typed into a hidden provider row)
        hidden_secrets_notice: false   # 1.9: notice above sections with provider-dependent secrets while dropped
        unlayered_styles: false        # 1.13: true = link the unlayered bundle stylesheet (hosts on UiKit's nowo-ui.unlayered.css)
        section_layout: stacked        # 1.14: stacked | tabs (field groups of a section as UiKit subtabs, ?settings_group=<code>)
        section_group_parameter: settings_group  # 1.14: query parameter of the open subtab
        templates: {}                  # page id => template: section, portability
        section_icons: {}              # 1.16: section name => tab icon ("config", "tabler:palette"); overrides or fills getIcon()
        navigation_hidden: []          # 1.16: section names left out of the tab bar and the first-section redirect (presentation only)
        reveal_on_toggle: false        # 1.16: the PasswordToggle eye of a revealable secret row reveals the stored secret
        reveal_toggle_only: false      # 1.16: with reveal_on_toggle, no separate Reveal / Copy / Hide buttons on rows with the eye
        reveal_in_input: false         # 1.17: with reveal_on_toggle, a stored revealable secret is locked; the eye shows it in the input
    security:
        access_roles: [ROLE_ADMIN]     # any of them opens the UI; must not be empty (unless access_checker / allow_unauthenticated)
        area_roles: {}                 # section name or _portability => non-empty role list replacing access_roles ("_reveal" and "_test" are refused)
        reveal_roles: [ROLE_DEVELOPER] # 1.15: roles that may reveal a stored secret of a revealable field ([] refuses every reveal)
        reveal_rate_limiter: null      # 1.15: service id of a RateLimiterFactory consuming one token per reveal
        test_roles: null               # 1.18: roles that may run a section's Test button (null = the section's own area; [] = nobody)
        test_rate_limiter: null        # 1.18: service id of a RateLimiterFactory per test (null = built-in 10 per actor per 10 minutes)
        access_checker: null           # service id implementing InstanceSettingsAccessCheckerInterface
        allow_unauthenticated: false   # DEV / DEMO only; refused unless kernel.debug is true
    portability:
        web_ui: true                   # import / export page (the CLI commands are always available)
        schema: nowo-instance-settings # envelope "schema"; imports with another schema are refused
        max_upload_bytes: 1048576      # import size cap (1024 … 16777216)
        sealed_secrets: true           # allow exporting / importing secrets sealed with the instance key
        max_file_bytes: 8388608        # image fields (1.4): decoded bytes of all the files of one envelope (0 … 16777216)
    files:                             # image fields (1.4)
        enabled: false                 # opt-in: maps the file table, registers the store, route and purge command; needs ext-gd
        path_prefix: /_settings-file   # file route prefix; must be outside web_ui.path_prefix
        orphan_retention: 30           # days a replaced / removed image stays servable before purge-files deletes it (0 … 3650)
        store: doctrine                # 1.7: doctrine (instance_setting_file table) | filesystem (stable files, no blob)
        directory: '%kernel.project_dir%/config/instance-files'   # 1.7: directory of the filesystem store
        crop: false                    # 1.8: crop step of every image field: false | true | { shape, quality, labels }
    seed:                              # host seed file (1.7)
        file: null                     # default file of nowo:instance-settings:seed (.yaml, .yml, .json)
        base_dir: '%kernel.project_dir%'   # every seed file / image path must resolve inside it
    brand:                             # brand bridge (1.5, spec 220 S3)
        enabled: false                 # opt-in: brand + appearance sections, BrandProviderInterface, UiKit provider; implies files.enabled
        public_dir: '%kernel.project_dir%/public'   # default asset paths are relative to it
        fallback_provider: null        # service id implementing Brand\BrandFallbackProviderInterface (seed)
        preset_picker: select          # 1.6: select | cards (preset / preset_dark as theme cards with swatches)
        defaults:
            name: null                 # required with enabled: true (≤ 80 characters)
            short_name: null           # ≤ 12 (null = the name cut at 12)
            eyebrow: null              # a string, or { key: …, domain: messages } (translated in the viewer's locale)
            wordmark: null             # ≤ 40 (null = the lower-cased name)
            logo_light: null           # default assets: paths under public_dir (PNG, JPEG, WebP, GIF, SVG, ICO)
            logo_dark: null
            mark: null
            app_icon: null
            favicon: null
        extra_images: {}               # id => { label, help, max_width, max_height, max_bytes, square, default }
        error_illustrations:           # 1.13: UiKit error page illustrations from uploaded extra images (any files.store since 1.26)
            base: null                 # extra image id used for every status without its own error_<N> upload (e.g. mascot)
            per_code: true             # use the uploaded extra images error_<N> (400 … 599) for their status
    expiring_secrets:                  # 1.17: expiry dates of the secret fields declaring expires: true
        enabled: false                 # opt-in: maps instance_setting_secret_expiry, the store, the read port and the command
        thresholds: [30, 7, 1, 0]      # days before the date at which SecretExpiryThresholdReachedEvent is dispatched, once each
        warning: true                  # warn on the section page and next to the field
        warning_days: 30               # … from this many days before the date (and once expired)
        timezone: null                 # zone of "today" (null = the PHP default zone)
        notify:                        # 1.21: the default expiry notifier (mail / NotifyKit bell / host channels)
            enabled: false             # opt-in: maps instance_setting_secret_expiry_notice and registers the notifier
            days: [30, 7, 1, 0]        # thresholds that notify (each one of thresholds)
            roles: []                  # [] = security.access_roles
            recipient_provider: null   # service id of an ExpiryRecipientProviderInterface (required when enabled)
            mail_template: '@NowoInstanceSettingsBundle/expiry/notice'   # + .html.twig / .txt.twig
            mail_from: null            # null = the mailer's (MailKit)
            link_route: null           # null = the section's settings page
            fallback_link_route: null  # for recipients who cannot open the settings
            retention_days: 90         # purge-expiry-notices deletes markers of older dates
            channels: { mail: auto, notify_kit: auto }   # auto | on | off
            notify_kit: { recipient_type: user, category: instance_settings, declare_category: true }
    conflict_response:                 # 1.22: lock conflicts on the bundle's routes (REQ-RUNTIME-003)
        status: null                   # 409 | 503; null = transaction-doctrine's conflict_response, else 409
        retry_after: null              # Retry-After of CONFLICT_001 without a hint; null = transaction-doctrine's, else 1
    process_cache:                     # 1.27: process snapshot of the rows, re-validated by a shared generation token
        enabled: false                 # opt-in (literal boolean)
        pool: cache.app                # PSR-6 pool id shared by every process of the store (not apcu / array)
        token_ttl: 86400               # seconds the generation token lives in the pool
        max_age: 300                   # seconds a process keeps its snapshot without a token change (0 = no bound)
        max_bytes: 1048576             # estimated snapshot size above which rows are read per unit (as in 1.26)
    runtime_setting:
        enabled: false                 # 1.20: see Runtime settings
        version_token: section         # 1.27: section | generation (needs process_cache.enabled)
```

Unknown keys are rejected. Security switches (`web_ui.enabled`, `security.allow_unauthenticated`, `portability.web_ui`, `portability.sealed_secrets`), `files.enabled`, `brand.enabled`, `expiring_secrets.enabled` (1.17), `expiring_secrets.notify.enabled` (1.21) and `process_cache.enabled` (1.27) must be literal booleans: `%env(bool:…)%` placeholders are refused because they would read as `true` while the container is built. Set `files.enabled` and `brand.enabled` in the host's `nowo_instance_settings` config (or from a bundle that prepends before InstanceSettings): they are read in InstanceSettings' own prepend step to map the file entity, and since 1.5 a value prepended later makes the container refuse to compile with a clear message (audit IO-I10; 1.4 failed later, with a Doctrine mapping error on the first image save).

## doctrine

| Key | Default | Description |
| --- | --- | --- |
| `table_prefix` | `''` | Prefix of the bundle table **and** its index names (REQ-ORM-002), applied by `TablePrefixListener` on `loadClassMetadata` to the bundle entity only. `app_` gives `app_instance_setting_value` and `app_uniq_instance_setting_value_section_name`. |
| `entity_manager` | `null` | Source entity manager of the bundle's private one (1.11). `null`: the manager that maps `SettingValue` (the default one; mapping prepended as before). A literal name: the entities are mapped on that manager only (removed from the others, `auto_mapping` and a default metadata driver such as DoctrineBundle 3.4 `auto_discover_entities` included; the latter fixed in Unreleased) and the build fails when it does not exist. Either way the bundle reads and writes through its own private manager on that connection: it never flushes, clears or resets yours. |

## attached_sections (1.28)

`host section => list of attached sections`. The fields of each attached section render as a fieldset of the host
section's form and save with it, in one unit of work. Each field keeps its own key, and each attached section keeps its
own area check (`security.area_roles.<section>`), lock, audit line, event and validation. See
[USAGE: Attached sections](USAGE.md#attached-sections-128).

| Check | When |
| --- | --- |
| Lower snake case names, no self-attach, one host per section, one level deep (no chain, no cycle) | container compile (`InvalidConfigurationException`) |
| Every name is a registered section; an attached section declares plain fields only (no secret, image or colour) | when the section definitions load (`LogicException`, first use of the registry) |

Attached sections are added to `web_ui.navigation_hidden`. Prepended configurations merge by host.

## web_ui

| Key | Default | Description |
| --- | --- | --- |
| `enabled` | `true` | Registers the controller, the access listener and the routes of the `nowo_instance_settings` loader. With `false` the bundle needs neither SecurityBundle nor form CSRF. |
| `path_prefix` | `/admin/settings` | URL prefix of every admin route. |
| `layout_template` | `null` | Layout the pages extend; `null` uses `nowo_ui_kit.layouts.admin` (REQ-UI-003). Must render the UiKit canonical blocks (`nowo_ui_page_header`, `nowo_ui_flashes`, `nowo_ui_content`, `nowo_ui_modals`, `nowo_ui_styles`, `nowo_ui_scripts`) — extend `@NowoUiKit/layout/admin.html.twig` or use the UiKit `_bridge.html.twig`. |
| `hidden_secrets` | `drop` | 1.9: a secret typed into a provider-dependent row hidden for the submitted provider. `drop`: ignored (only an explicit "clear" deletes the stored secret). `keep_typed`: saved whichever provider is selected (never `required`, its own constraints run; blank keeps). In both modes, a row holding a stored secret that is locked by [`reveal_in_input`](#locked-stored-secrets-reveal-in-the-input-117) refuses (422) a value typed without its Replace box, hidden or not (1.18.1); the `notice.hidden_secret_locked` notice names the hidden row. A section implementing `SettingsSectionHiddenSecretsInterface` overrides it. See [USAGE](USAGE.md#provider-dependent-fields-visible_when). |
| `hidden_secrets_notice` | `false` | 1.9: while a section drops hidden secrets and has a provider-dependent secret, show a notice above its form (key `notice.hidden_secrets_dropped`, `NowoInstanceSettingsBundle` domain; override the text in the host translations). |
| `unlayered_styles` | `false` | 1.13 (audit LM29-I1): the bundle stylesheet (colour input, image cards) is `nowo-instance-settings.css`, inside UiKit's cascade layer `nowo-ui` (it declares UiKit's layer order `theme, base, nowo-ui, components, utilities` when it is the first stylesheet naming them): host utilities and unlayered host CSS win, as over UiKit's own rules. `true` links `nowo-instance-settings.unlayered.css` (the same rules, outside any layer, as in 1.12) for hosts that link UiKit's `nowo-ui.unlayered.css`: a layered rule never wins over an unlayered one. Host templates that include `settings/_styles.html.twig` can pass `unlayered: true` instead. |
| `section_layout` | `stacked` | 1.14: how a section page lays out its field groups (`SettingsSectionGroupsInterface::getGroups()`, else the fields' `withGroup()` groups). `stacked`: one column, markup unchanged. `tabs`: one UiKit subtab per group (UiKit's `tabs` runtime from the layout's default scripts; without JavaScript every group is a visible fieldset), the open tab in `?settings_group=<code>` (kept by the redirect after a save), the first tab with an error open after a failed save, an error badge per tab. One form: Save saves every group, write-only secrets left blank keep their value. A section with fewer than two groups renders stacked. `SectionEmbedOptions::withSectionLayout()` overrides it per embed. Run `assets:install` (`nowo-instance-settings-tabs.js`). See [USAGE](USAGE.md#field-groups-and-subtabs-114). |
| `section_group_parameter` | `settings_group` | 1.14 (audit MP-L1): query parameter of the open subtab in the tabs layout, namespaced so a host page keeps its own `?group=`. Letters, digits and underscores (not starting with a digit). Read on GET, set by the redirect after a save (an existing one in a host route URL is replaced, never duplicated) and printed as `data-nowo-instance-settings-group-parameter` on the tabs root for `nowo-instance-settings-tabs.js`. `SectionEmbedOptions::withGroupParameter()` overrides it per embed. |
| `templates` | `{}` | Per-page overrides: `section`, `portability`. Point at a template that extends `@!NowoInstanceSettingsBundle/settings/<page>.html.twig` and overrides one block (see [TEMPLATES](TEMPLATES.md)). |
| `section_icons` | `{}` | 1.16: tab icon per section name, overriding the section's `getIcon()` or filling it when it has none — any section, including other bundles'. An icon is a canonical UiKit kind (`config`, `filter_off`) or a prefixed icon name (`tabler:palette`, `bi:gear`); anything else is refused when the container is built. A prefixed name only shows with an icon set that has it (`tabler:` with `tabler-icons` or `ux_icon`, `bi:` with `bootstrap-icons` or `ux_icon`); otherwise the tab shows its label only. Applies to the bundle page and to embeds. See [Section icons and hidden sections](#section-icons-and-hidden-sections-116). |
| `navigation_hidden` | `[]` | 1.16: section names left out of the bundle page's tab bar and of the "first section" redirect. Presentation only — see [Section icons and hidden sections](#section-icons-and-hidden-sections-116). |
| `reveal_on_toggle` | `false` | 1.16: on a revealable secret row, the PasswordToggle eye of the "new value" input reveals the stored secret (same endpoint and checks as the Reveal button) instead of unmasking what was typed. See [Revealing from the password eye](#revealing-from-the-password-eye-116). |
| `reveal_toggle_only` | `false` | 1.16: with `reveal_on_toggle`, rows that have the eye drop the separate Reveal / Copy / Hide buttons (rows without an eye keep them). Ignored without `reveal_on_toggle`. |
| `reveal_in_input` | `false` | 1.17: with `reveal_on_toggle`, every row holding a stored secret is **locked** for every editor: read-only input, the eye shows the stored value in that input (revealable rows, users who may reveal) and hides it again, a new value needs "Replace the stored value", and the server refuses (422) a value submitted for the row without it, visible or hidden by `visible_when`. Ignored without `reveal_on_toggle`. See [below](#locked-stored-secrets-reveal-in-the-input-117). |

### Layout and CSS stack (UiKit)

The pages are UiKit scaffolds: the CSS stack, icon set and theme are configured **once** for every Nowo bundle in `nowo_ui_kit` (REQ-UI-003), not per bundle.

```yaml
# Bootstrap 5 host (project layout + its CSS)
nowo_ui_kit:
    css_framework: bootstrap5
    icon_set: bootstrap-icons
    layouts:
        admin: 'admin/layout.html.twig'
```

```yaml
# Tailwind host
nowo_ui_kit:
    css_framework: tailwind
    theme:
        classes: { btn_primary: 'btn btn-primary', card: 'rounded-xl border p-4' }
```

```yaml
# Foundation host
nowo_ui_kit:
    css_framework: foundation
```

```yaml
# Own design system: only nowo-ui-* classes; map them (or the --nowo-ui-* tokens) in your CSS
nowo_ui_kit:
    css_framework: custom
    icon_set: svg_inline
    theme:
        tokens: { primary: 'var(--brand-500)', surface: 'var(--paper)' }
```

A one-file bridge maps a project layout whose content block has another name:

```twig
{# templates/admin/nowo_bridge.html.twig — nowo_ui_kit.layouts.admin: 'admin/nowo_bridge.html.twig' #}
{% extends 'admin/layout.html.twig' %}
{% use '@NowoUiKit/layout/_bridge.html.twig' %}
{% block stylesheets %}{{ parent() }}{{ block('nowo_ui_bridge_assets') }}{% endblock %}
{% block body %}{{ block('nowo_ui_bridge_body') }}{% endblock %}
{% block javascripts %}{{ parent() }}{{ block('nowo_ui_bridge_end') }}{% endblock %}
```

Bundle pages add no CSS / JS of their own; host assets stack with `{{ parent() }}`.

### Section icons and hidden sections (1.16)

```yaml
# config/packages/nowo_instance_settings.yaml — host application: brand and appearance live in its own pages
nowo_instance_settings:
    web_ui:
        navigation_hidden: [brand, appearance]
        section_icons:
            mailer: 'tabler:mail'        # override or fill any section's icon, other bundles' included
            sms_bridge: 'tabler:message'
```

- **Icons.** The bundle's own sections declare `brand` → `tabler:palette` and `appearance` →
  `tabler:layout-dashboard`. `section_icons` wins over any section's `getIcon()`. The icon shows in the tab bar of the
  bundle page and of embeds, styled by the host's `data-tab-style`.
- **Hidden sections** have no tab in the bundle's settings page, and `GET <path_prefix>` redirects to the first
  section the user may open that is **not** hidden. When every section the user may open is hidden, the redirect goes
  to the first of them (the behaviour before 1.16); with none at all, the empty page, as before.
- **Hiding is presentation only.** A hidden section stays registered, in exports and imports, in
  `InstanceSettingsInterface` and in `SettingsSectionEmbedder::accessibleSections()`. Its own URL
  (`<path_prefix>/sections/<name>`) keeps working behind exactly the same checks (the UI gate, then
  `security.area_roles.<name>`); its page shows it as the current tab next to the visible ones, so its form renders.
  It is not a way to restrict access: use `security.area_roles` (or an `access_checker`) for that, and do not rely on a
  hidden tab to keep anybody out.
- **Embeds** (`SettingsSectionEmbedder::handle()`) are not affected by `navigation_hidden`: their tabs are the
  allowlist of the `SectionEmbedOptions`, so a host can hide `brand` from the bundle page and embed it in its own
  route, guarded as before.
- **Unknown names are ignored**, with a `debug` log line (`Instance settings: … names unknown sections …`) when the
  index or a section page is built. Section names are only known at runtime — other bundles add sections, and
  `brand.enabled: false` removes two — so a stale name never stops the container from booting. The names themselves
  must be valid section names (lower snake case, refused otherwise).

## security

| Key | Default | Description |
| --- | --- | --- |
| `access_roles` | `[ROLE_ADMIN]` | The user must hold **any** of these roles to open the UI. An empty list is refused at compile time (it would deny everybody) unless `access_checker` is set or `allow_unauthenticated` is true. |
| `area_roles` | `{}` | Map `<area> => [roles]` that **replaces** `access_roles` for one area: a section name (`mailer: [ROLE_SUPER_ADMIN]`) or `_portability` (the import / export page, which can download sealed secrets). Lists must not be empty. Sections the user cannot open are not shown as tabs and are left out of (and refused in) the user's web export / import. When any section is listed, **`_portability` must be listed too** (compile error otherwise) unless `portability.web_ui: false` or a custom `access_checker` is used. |
| `reveal_roles` | `[ROLE_DEVELOPER]` | **1.15.** Roles that may reveal a stored secret of a field declared `revealable: true`, asked **on top of** the section's own area (both are needed). They never fall back to `access_roles`, and `area_roles._reveal` is refused (compile error) so there is one place to look. An empty list refuses every reveal, which is how you turn the feature off for the whole instance. Ignored when `access_checker` is set: the custom checker decides the `_reveal` area (`InstanceSettingsAccessCheckerInterface::AREA_REVEAL`). |
| `reveal_rate_limiter` | `null` | **1.15. Required as soon as any field declares `revealable: true`** (owner decision of 2026-11-13: a revealable secret is never served without a brake). Service id of a Symfony `RateLimiterFactory` (`framework.rate_limiter.<name>` registers `limiter.<name>`, needs `symfony/rate-limiter`) consuming one token per reveal, keyed by the SHA-256 of the actor's user identifier. Without it a revealable field fails closed when the section definitions load (router warm-up / `cache:warmup`, else the first request) with a message naming the field and this option. A host with **no** revealable field needs nothing: no limiter, no dependency, no change. |
| `test_roles` | `null` | **1.18.** Roles that may run the **Test** button of a section (any of them), asked **on top of** the section's own area. `null`: whoever may open the section may test it. An empty list refuses every test. `area_roles._test` is refused (compile error). With a custom `access_checker`, the `_test` area (`InstanceSettingsAccessCheckerInterface::AREA_TEST`) is asked only when this is not `null`. See [Section Test button](#section-test-button-118). |
| `test_rate_limiter` | `null` | **1.18.** Service id of a Symfony `RateLimiterFactory` consuming one token per section test, keyed by the salted SHA-256 of the actor (user identifier, else client IP). `null`: the built-in limit, 10 tests per actor per fixed 10-minute window (aligned on the clock), kept in the settings table (no dependency); every accepted test is its own row inserted under a unique key, so concurrent requests cannot exceed it. Set a limiter for another policy (sliding window, token bucket). |
| `access_checker` | `null` | Service id implementing `InstanceSettingsAccessCheckerInterface` (`canAccess(?object $user, ?string $area): bool`; `$area` null = the UI itself). Replaces the role checker. |
| `allow_unauthenticated` | `false` | **DEV / DEMO only.** Opens the UI without login; the container refuses it unless `kernel.debug` is true. |

Anonymous users never pass the role checker. The token is trusted only when a firewall matched the main request, so protect the prefix with a firewall **and** `access_control` (two layers):

```yaml
# config/packages/security.yaml
security:
    firewalls:
        main:
            lazy: true
            form_login: ~        # or any authenticator
    access_control:
        - { path: ^/admin/settings, roles: ROLE_ADMIN }
```

### Revealing a stored secret (1.15)

A secret field is write-only by default: the admin form never renders it back ("leave blank to keep"). A host that
declares a field `revealable: true` adds an explicit **Reveal** action to its row, for a user holding `reveal_roles`:

```php
// A credential the admin has to read somewhere else: revealable.
yield SettingField::secret('client_secret', 'oauth.client_secret', revealable: true);
// A key whose plaintext nobody needs again: left write-only (the default).
yield SettingField::secret('signing_key', 'oauth.signing_key');
```

```yaml
nowo_instance_settings:
    security:
        access_roles: [ROLE_ADMIN]
        reveal_roles: [ROLE_DEVELOPER]          # only these users may reveal; [] refuses every reveal
        reveal_rate_limiter: limiter.instance_settings_reveal   # required with any revealable field

framework:
    rate_limiter:
        instance_settings_reveal:
            policy: fixed_window
            limit: 10
            interval: '1 hour'
```

**The limiter is not optional.** As soon as a section declares `revealable: true`, the bundle refuses to run without
`security.reveal_rate_limiter`: the section definitions fail to load (router warm-up, so `cache:warmup` fails during
the build / deploy, and otherwise the first request) with

```
Instance settings section "oauth" declares the revealable secret field "client_secret", but
nowo_instance_settings.security.reveal_rate_limiter is not set: a revealable secret is never served without a rate
limit. Declare a limiter in the host (framework: rate_limiter: instance_settings_reveal: { policy: fixed_window,
limit: 10, interval: '1 hour' }, which needs symfony/rate-limiter) and set
nowo_instance_settings.security.reveal_rate_limiter: limiter.instance_settings_reveal. To do without it, drop
revealable: true from the field, or switch every reveal off with nowo_instance_settings.security.reveal_roles: [].
```

The two ways out are in the message: drop the opt-in from the field, or set `security.reveal_roles: []`, the kill
switch — with every reveal refused, a missing limiter blocks nothing, so switching the feature off is never harder
than switching it on. `symfony/rate-limiter` stays a **dev / suggested** dependency: a host that declares no
revealable field never needs it. `security.allow_unauthenticated: true` and a custom `security.access_checker` both
count as "reveals are possible" (the bundle cannot tell who the checker allows), so they need the limiter too.

How it works, and what you accept by turning it on:

- The control is a button, not a hidden value: the plaintext is **never** rendered into the page. Clicking Reveal
  POSTs to `nowo_instance_settings_secret_reveal`
  (`<web_ui.path_prefix>/sections/{section}/secrets/{field}/reveal`, POST only, with this section's CSRF token) and the
  endpoint answers `{"key": "<section>.<field>", "value": "<secret>"}` with `Cache-Control: private, no-store`,
  `nosniff`, `Referrer-Policy: no-referrer` and `X-Robots-Tag: noindex`. One call reveals the single named field, never
  a payload of several secrets, and the value is never part of a URL.
- Every check is server-side and runs again on every call: the UI gate, the section's area, `reveal_roles`, the field's
  own `revealable: true` and the rate limiter (which is required, see below). A field without the opt-in, a plain field, a look-alike field name (the
  names are compared byte for byte with the declared ones) and a user without the roles are all refused by the
  endpoint, not only hidden in the UI.
- Every reveal is audited: a `Event\SecretRevealedEvent` (PSR-14: section, field, actor, time, whether a secret was
  stored) and a log line at `info`. A refusal is logged at `warning` with its reason. Neither ever carries the value
  (REQ-OBS-001). Listen to the event to write the reveal into your own audit trail:

  ```php
  #[AsEventListener]
  public function __invoke(SecretRevealedEvent $event): void
  {
      $this->audit->record('instance_settings.secret_revealed', $event->key(), $event->actor, $event->revealedAt);
  }
  ```

- **Exclude the reveal answer from every response-body log (audit F1).** The answer carries the plaintext in a JSON
  body, and `Cache-Control: no-store` is an instruction to clients: it stops nothing on the server side. Anything that
  records response bodies — our own HttpLogBundle, a reverse proxy or WAF with body capture, an APM agent — will store
  the secret in clear, for its own retention, readable by whoever may read those logs (a broader group than
  `reveal_roles`) and no longer attributable to the actor who revealed it. Exclude the path **and** redact the `value`
  key:

  ```yaml
  # config/packages/nowo_http_log.yaml — HttpLogBundle captures JSON response bodies by default
  nowo_http_log:
      ignore_path_prefixes: ['/admin/http-log', '/admin/settings/sections']   # the reveal lives under the admin prefix
      redaction:
          json_paths: ['*.password', '*._password', '*.token', '*._token', '*._csrf_token', '*.value']
  ```

  Do the same wherever else bodies are kept: drop or redact `POST <web_ui.path_prefix>/sections/*/secrets/*/reveal` in
  the proxy, WAF and APM configuration. The audit trail this bundle writes names the field, the actor and the time and
  never the value — a body log defeats that from outside the bundle.
- **The trade-off.** A revealed secret is plaintext in a browser: it can be screenshotted, read over the shoulder,
  pasted into the wrong window, or kept by a browser extension. The script drops it again on Hide, after one minute,
  and whenever the tab is hidden, but it cannot undo any of those. That is why the opt-in is per field and defaults to
  false: turn it on for a credential the admin genuinely has to read elsewhere (an OAuth client secret), and leave it
  off for encryption keys, webhook signing keys and anything a person never needs to see again. With
  `security.allow_unauthenticated: true` (dev / demo only) everybody may reveal, as everybody may already read and
  change every setting.
- **Copy puts it on the operating system clipboard**, which the page does not own: Windows Clipboard History and macOS
  Universal Clipboard keep and sync it. Hide asks for the clipboard to be emptied, best effort only (audit F4).
- **The rate limiter key.** One token per reveal, keyed by the salted SHA-256 (`%kernel.secret%`) of the actor's user
  identifier, so the limiter storage holds neither an identifier nor a plain hash of one. A caller the host cannot name
  — `security.allow_unauthenticated`, or a custom `access_checker` whose decision is not backed by a Symfony user — is
  keyed by its client IP instead, so one such caller cannot spend the whole instance's budget; with neither a user nor
  a request (a CLI caller of `SecretRevealer`) there is a single `anonymous` bucket (audit F5).
  **The IP fallback only works if the host resolves client IPs correctly.** Behind a load balancer, a CDN or any
  reverse proxy, `framework.trusted_proxies` (and `trusted_headers`) must be set, or every request appears to come
  from the proxy: the fallback then keys every unnamed caller by that one address and is back to the single shared
  bucket it exists to avoid, where one caller can spend the whole budget and deny the reveal to everybody else. It is
  also only as trustworthy as those settings — with the forwarding headers trusted from an untrusted network, a caller
  chooses its own key and therefore its own bucket. Both are reasons to name your users: a reveal by an identified
  actor is keyed by that identity, audited with it, and not affected by any of this.
- **Watch the refusals.** Because one call reveals one field, a harvest has a shape: more than N reveals for one actor
  in a minute, or more than one distinct `key` in one session, is worth an alert; so is a burst of
  `Instance settings: secret reveal refused` warnings. The reasons are `forbidden`, `not_revealable`, `rate_limited`,
  `not_text` and `ui_gate` (the last one written by the UI gate, which refuses a caller who cannot open the UI at all
  before the endpoint runs — audit F6). Every refusal line carries the actor's user identifier (`null` for a caller the
  host cannot name) and only declared names: a section or field the bundle does not declare is `key: unknown`. The
  lines are throttled per caller by `reveal_rate_limiter`, in a bucket of their own: `warning` up to the limiter's
  budget per window, `debug` past it (1.15.1, audit N2 / N3). The cap is **per caller** (user identifier, else
  client IP): a caller rotating IPs gets a fresh budget for each one, so pair the per-actor alert, with its threshold
  below the limiter's limit, with an aggregate one such as the count of `key: unknown` refusals per minute across all
  callers. Each refused reveal, an unauthenticated `ui_gate` request included, writes one limiter storage entry
  (audit PJ-L2). `actor` is personal data (often an e-mail address): see [SECURITY.md](SECURITY.md#logging).
- The endpoint belongs to the admin UI: it exists only with `web_ui.enabled: true`. Without JavaScript the row stays
  write-only, as before 1.15.

### Revealing from the password eye (1.16)

With `nowo-tech/password-toggle-bundle`, the "new value" input of a secret row carries an eye that unmasks what the
admin typed. On a **revealable** row, `web_ui.reveal_on_toggle: true` turns that eye into the reveal control:

```yaml
nowo_instance_settings:
    web_ui:
        reveal_on_toggle: true
        reveal_toggle_only: false   # true: rows with the eye drop the Reveal / Copy / Hide buttons
```

- **The same reveal, nothing new.** The first click (or Enter / Space) runs the existing call: the same POST endpoint,
  the section's CSRF token, `reveal_rate_limiter`, the UI gate, the section area, `reveal_roles`, the audit event
  (`SecretRevealedEvent`) and log line. There is no new endpoint and no GET. The second click hides the value.
- **The value is never form data.** It is shown in the row's read-only `<output>` element — the one the Reveal button
  uses — which has no `name` and is not a submittable control, so it is never in the submitted payload, the browser's
  autofill or the form history. The input itself is left alone: same type, same typed value, same name; leaving it
  blank still keeps the stored secret. Submitting the form also drops any revealed value from the page.
- **Hidden again** on the second click, after the 60-second auto-hide, when the page is hidden (another tab, a
  minimised window — the clipboard is kept, audit N1), on submit and when the user hides it before the server answered
  (a late answer is dropped). 1.16.1: also when the page is left — `pagehide`, so the back / forward cache never keeps
  it, and `turbo:before-cache` on hosts using Turbo Drive, so Turbo's page snapshot never brings it back on Back
  (audit PK-L1). Both apply to the Reveal button's value too; the clipboard is kept, as for a hidden page. Turbo is
  not required: the script only listens for its event.
- **Errors.** A refused or rate-limited reveal shows the Reveal button's message and the eye stays in its hidden
  state. 1.16.1: with `reveal_toggle_only`, where there is no Hide button, the message goes away on the next eye click
  or by itself after 10 seconds (audit PK-I7).
- **One call at a time** (1.16.1, audit PK-I8). Holding Enter on the eye does not repeat the reveal (auto-repeated
  key presses are ignored), and a click that would reveal while the row's previous call is still waiting for the
  server is ignored (eye and Reveal button alike); a click that hides still hides at once and drops that answer.
- **Accessibility.** The eye gets `aria-pressed` and the label "Reveal stored value" / "Hide stored value"
  (`reveal.toggle_show` / `reveal.toggle_hide`, `NowoInstanceSettingsBundle` domain). The `<output>` is an
  `aria-live="polite"` region, as for the Reveal button since 1.15: **a screen reader reads the revealed secret aloud**
  as soon as it is shown (audit PK-I1). That is what a blind admin needs from an explicit reveal, but anyone in
  earshot hears it too; with the eye the reveal is one click away from the familiar "show what I typed" control, so
  tell screen reader users before enabling `reveal_on_toggle`.
- **In this mode the eye does not unmask the typed text** on revealable rows: to check what you typed, clear the field
  and type again. Rows that are not revealable, and users who may not reveal (no reveal markup at all), keep the plain
  PasswordToggle eye.
- Without JavaScript nothing reveals. Without PasswordToggle there is no eye: the Reveal / Copy / Hide buttons stay,
  whatever `reveal_toggle_only` says. The page script is the existing `nowo-instance-settings-reveal.js` (no inline
  script; strict CSP safe).

### Locked stored secrets: reveal in the input (1.17)

host application request (owner-approved design: a stored secret is **locked**). With both options on, **every secret
row that holds a stored secret** — revealable or not (owner decision D-I3) — is locked for **every editor of the
section** (owner decision), whether or not the editor may reveal it:

```yaml
nowo_instance_settings:
    web_ui:
        reveal_on_toggle: true
        reveal_in_input: true       # ignored without reveal_on_toggle
```

- **Locked.** The input is read-only and keeps the "Saved: ••••" placeholder; nothing can be typed. For an editor who
  may not reveal (no reveal role, or `reveal_roles: []`), and on a secret that is not revealable at all, there is no
  reveal: the page loads the script alone when it has no Reveal control
  (`settings/_secret_lock.html.twig`, template variable `secret_lock`) and PasswordToggle's eye is hidden while the row
  is locked; that editor ticks Replace like everybody else. For a user who may reveal, the PasswordToggle eye switches that same input between `type=password` (empty) and `type=text` holding the stored value, fetched through
  the existing reveal call (endpoint, CSRF token, `reveal_rate_limiter`, roles, audit, one call at a time). The row's
  Reveal / Copy / Hide buttons stay hidden and its `<output>` is used for error messages only.
- **Hidden again** on the second click, after the 60-second auto-hide, when the page is hidden, on `pagehide`, on
  `turbo:before-cache` and on every submit: `type=password`, value emptied. Switching the type gives the input a new
  editor, so Ctrl+Z cannot bring the value back (tested in Chromium and Firefox).
- **While shown**, the input carries `autocomplete="off"`, `spellcheck="false"`, `autocapitalize="off"`,
  `autocorrect="off"` (Chrome's enhanced spell check may send text-field contents to Google) and the password-manager
  opt-outs `data-1p-ignore`, `data-lpignore`, `data-bwignore`; each attribute gets its previous value back on hide.
- **Never posted.** A locked input never carries a value: the submit and `formdata` handlers empty it (also for a
  script's `new FormData(form)`). **On the server, a value typed into a locked row without its Replace box refuses the
  whole save** with the error "Tick “Replace the stored value” to change it." on that row (`reveal.replace_required`,
  HTTP 422; audit L1): without JavaScript, with stale assets, with a host template lacking the lock script, or for a
  row that became locked after the page was rendered, nothing is dropped silently under "Settings saved.". The same
  holds for a locked row hidden by its `visible_when` switch, with `hidden_secrets: drop` or `keep_typed` (1.18.1,
  The host application report: it answered 302 and dropped the value); the `notice.hidden_secret_locked` notice above the form
  names that hidden row and says to show it and tick Replace. A value sent together with the clear box deletes the secret, as everywhere.
- **Replacing** needs an explicit action: tick **Replace the stored value** (`<field>:replace`, rendered under the row;
  `reveal.replace`). The input becomes an empty, editable password input with PasswordToggle's own eye; unticking locks
  it again and drops what was typed. A ticked box with a blank input keeps the stored secret. The "Remove the saved
  value" box still deletes it; once nothing is stored the row is a normal input again. The clear box is not reused for
  Replace: DoctrineEncrypt's applier deletes the secret whenever it is ticked, whatever was typed.
- **Accessibility.** The eye keeps `aria-pressed` and the `reveal.toggle_show` / `reveal.toggle_hide` labels. A
  polite status region announces "Stored value shown in the field." / "Stored value hidden."
  (`reveal.announce_shown` / `reveal.announce_hidden`) and never the value; unlike the `<output>` of the 1.15 / 1.16
  modes, a screen reader does not read the secret aloud unless the user moves into the field.
- **Scope.** Every secret row with a stored secret (revealable or not), for every editor of the section; the server
  rule (a value without Replace is refused) applies to everyone. Only revealable rows of users who may reveal get the
  eye that shows the value; on the others PasswordToggle's eye is hidden while locked. Without the option, or without
  `reveal_on_toggle`, nothing changes: typing into a row overwrites its secret exactly as in 1.16. Without PasswordToggle there is no eye: the row is still locked
  and its Reveal button reads the value into the `<output>`, as in 1.15.
- **Firefox session restore.** Firefox saves form field values of open tabs to disk (sessionstore, written on a timer
  of about 15 seconds after a change). Its collector skips password inputs, inputs that were ever `type=password`
  (`HasBeenTypePassword()`) and inputs whose autocomplete is off (`nsContentUtils::IsAutocompleteEnabled()`), all
  three of which hold for the shown value, so the 60-second auto-hide was kept. The check was made against the Firefox
  source (`toolkit/components/sessionstore/SessionStoreUtils.cpp`), not against a saved profile; other browsers'
  session restore was not checked.

### Section Test button (1.18)

A section with a registered tester (`#[AsSettingsTester]`, see [USAGE](USAGE.md#testing-the-stored-values-118)) gets
a **Test** button beside **Save**, for the whole section and / or per field group. It tests the **stored** values;
Save is never blocked and never waits for it. Nothing is configured to turn it on, and a host without a tester sees no
change (no button, no script, no route).

```yaml
nowo_instance_settings:
    security:
        test_roles: [ROLE_OPS]                          # optional: narrow who may test (default: the section's area)
        test_rate_limiter: limiter.instance_settings_test   # optional: replaces the built-in 10 tests / actor / 10 minutes

framework:
    rate_limiter:
        instance_settings_test: { policy: sliding_window, limit: 20, interval: '15 minutes' }
```

- **Endpoint**: `POST <web_ui.path_prefix>/sections/<section>/test` (route `nowo_instance_settings_section_test`,
  mounted only once a tester is registered), body `_token` (the section form's CSRF token id
  `nowo_instance_settings_section_<section>`) and `group` (optional). Answers `no-store`.
- **Order of the checks**: the UI gate and the section area (plus `test_roles` when set) → a tester for exactly that
  section and group, names compared byte for byte (404) → CSRF (403) → rate limit (429 + `Retry-After`) → one test at
  a time per section and actor (409). The running marker holds a random per-request token: a marker older than 120
  seconds is taken over by exactly one request (conditional delete, then insert), and a request only ever removes
  its own marker.
- **Time budget**: 10 seconds (`SettingsSectionTesterInterface::TIME_BUDGET_SECONDS`), documented for testers
  (`SectionTestContext::httpOptions()`); a tester that runs over is logged, not interrupted, and holds its worker
  meanwhile.
- **Stored state**: the last report per section / group, the running markers and the built-in rate windows are rows of
  `instance_setting_value` under the reserved sections `_section_test_report`, `_section_test_lock` and
  `_section_test_rate` (names are SHA-256 hashes; no user identifier in a name). **No new table, no migration.** No
  registered section can use those names (section names start with a letter); exports, seeds, the settings reads
  (`InstanceSettings`) and `SettingRowReaderInterface::findAllRows()` never return them. Rate rows of ended windows
  are removed on the next test.
- **Logs** (names only, never a value): `info` "Instance settings: section tested" (section, group, status, actor,
  time) and "Instance settings: section test refused" (reason `rate_limited` / `busy`); `warning` "… report redacted"
  (leak guard hits) and "… ran over its time budget"; `debug` "… section tester threw" (exception class, redacted
  message).
- **Event**: `Nowo\InstanceSettingsBundle\Event\SettingsTestedEvent` (section, group, status, actor, time).

## portability

| Key | Default | Description |
| --- | --- | --- |
| `web_ui` | `true` | Shows the import / export page and its header action; `false` removes its routes (the controller also answers 404). |
| `schema` | `nowo-instance-settings` | Envelope `schema` written on export and required on import (`^[a-z0-9][a-z0-9._-]{0,99}$`). Use a product-specific value (`acme-instance-config`) so files from another application are refused. |
| `max_upload_bytes` | `1048576` | Size cap of the uploaded file and of the CLI import file (the reader stops after `max + 1` bytes). |
| `sealed_secrets` | `true` | Enables the "Include the secrets" export option and the `secrets` block on import. With `false`, secrets never leave the instance and a file with `secrets` is refused. |
| `max_file_bytes` | `8388608` | Image fields (1.4): cap of the decoded bytes of every file of one envelope (export and import, `files_too_large`). Each file is also capped by its field's `maxBytes`. `max_upload_bytes` stays the outer bound of the JSON file: base64 adds a third, so raise it (up to 16 MiB) for instances that export their images. |

## files

Image setting fields (1.4, [USAGE](USAGE.md#image-fields)). Opt-in: with the default `enabled: false` the bundle maps
no file table (the schema is the one of 1.3), registers no file store, file controller or purge command, and adds no
file route.

| Key | Default | Description |
| --- | --- | --- |
| `enabled` | `false` | Maps the file entity (`<prefix>instance_setting_file`, Doctrine mapping `NowoInstanceSettingsFiles`) and registers the file store, the file controller and `nowo:instance-settings:purge-files`. Required by image fields: a section declaring one without it fails when the section definitions load. With `true` the container refuses to compile without `ext-gd` (PNG, JPEG, WebP). Literal boolean only (the mapping is decided before the configuration is processed). The file route is still added only when a section declares an image field. |
| `path_prefix` | `/_settings-file` | Prefix of the file route `{prefix}/{section}/{field}/{hash12}[-{variant}].{ext}`. Must be outside `web_ui.path_prefix` (and not contain it): public images must not depend on the admin firewall. The container refuses an overlap. Add a `PUBLIC_ACCESS` `access_control` line for it when your firewall covers it. **Private (non-public) image fields need a firewall over this prefix** (the same context as the admin UI): the controller trusts the user only when a firewall matched the request, so without one every private image is a 404. For a CDN, ignore the query string in the cache key for this prefix and purge the CDN when you withdraw an image ([USAGE](USAGE.md#image-fields)). |
| `orphan_retention` | `30` | Days a replaced or removed image (and its variants) stays in the database and servable, so e-mails already sent keep showing it, before `nowo:instance-settings:purge-files` deletes it. `0` deletes on the next run. |
| `crop` | `false` | 1.8: UiKit's crop step (2.43) on every image field: `false`, `true` or `{shape, quality, labels}` (see [Crop step](#crop-step)). |

```yaml
# config/packages/security.yaml
security:
    firewalls:
        main:                                   # no pattern, or one that covers the file prefix as well:
            lazy: true                          # private image fields need the firewall over it
    access_control:
        - { path: ^/_settings-file/, roles: PUBLIC_ACCESS }   # public image fields; private ones check the section area themselves
        - { path: ^/admin/settings, roles: ROLE_ADMIN }
```

### Filesystem store

1.7 (owner decision D-20261109-03). With `files.store: filesystem` the images are **not** stored as database blobs:
each image field keeps one stable file in `files.directory`, so an upload in development leaves a file ready to commit
next to the [seed file](#seed), git diffs stay readable, and production mounts the directory as a persistent volume.
The default (`doctrine`) is unchanged.

| Key | Default | Description |
| --- | --- | --- |
| `store` | `doctrine` | `doctrine`: the `instance_setting_file` table (1.4 behaviour, byte for byte). `filesystem`: `Nowo\InstanceSettingsBundle\File\FilesystemSettingFileStore`. The file table stays mapped either way (no schema change between the two). |
| `directory` | `%kernel.project_dir%/config/instance-files` | Base directory of the filesystem store, created (0755 minus the umask) on the first write. An absolute local path only (not blank, no `scheme://`, no NUL; 1.7.1: a relative path is refused, because it would resolve against the current directory, which differs between PHP-FPM, the CLI and workers). It **must not** be under the public web root: files are served by the file route only. Accepts `%env(...)%` (1.7.1): the container cannot see that value, so the store applies the same rules when it is built (see below). |

```yaml
# config/packages/nowo_instance_settings.yaml
nowo_instance_settings:
    brand: { enabled: true, defaults: { name: Example } }
    files:
        store: filesystem
        directory: '%kernel.project_dir%/config/instance-files'
    seed:
        file: '%kernel.project_dir%/config/instance-seed.yaml'
```

Layout (names come only from the section / field allowlist, never from the request or the client file name):

```text
config/instance-files/
    brand/
        logo_light.png                    # <field>.<png|jpg|webp>: extension from the sniffed type
        app_icon.png
        extra_email_mascot.webp           # brand.extra_images.email_mascot
        .variants/
            .gitignore                    # 1.7.1: "*", written by the store, makes the directory self-ignoring
            app_icon-<hash12>-512.png     # generated PNG variants, bound to the hash of the original
            app_icon-<hash12>-192.png
```

Behaviour:

- **Uploads** (admin form, API, import, seed) are checked and re-encoded by the usual pipeline, then written
  atomically (temporary file in the same directory, `chmod` 0644 minus the umask, `rename()`): a reader or a
  concurrent save never sees a half-written file. Replacing an image overwrites the stable file and removes the file of
  another extension and the old variants; clearing a field deletes its file, whatever its hash (there is no orphan
  retention with this store, so `files.orphan_retention` does not apply and e-mails already sent lose the old image).
- **Transactional (audit JG-M1).** Inside a save, an import or a seed the new files are only staged (temporary files)
  and clears are queued; renames and deletes happen after the **outermost** commit, and a rollback removes the staged
  files. A DBAL middleware on the **bundle's connection only** (the one of `doctrine.entity_manager`) follows a
  transaction the host opens around a bundle call (`$em->wrapInTransaction(...)`), savepoints included: the file
  changes wait for its real commit, and a rollback of the transaction, or to a savepoint that encloses the call
  (a nested `wrapInTransaction()` that failed and was caught), discards them (audit JG-M3). Transactions on other
  connections neither delay nor discard them (audit JG-L7). A rename that fails after the commit keeps the previous
  file (still served). Savepoints are followed when they go through the connection's `exec()`, as DBAL's nested
  transactions and `executeStatement('SAVEPOINT …')` do; a savepoint the host sends through `executeQuery()` or a
  prepared statement is not seen, so use DBAL's nesting (audit JG-I15). Do not attach the middleware to other
  connections by hand (audit JG-I17). Since 1.10 the same middleware is registered with every store, because
  `SettingsChangedEvent` follows the same transactions (dispatched after the outermost commit, dropped on rollback).
- **The file on disk is authoritative.** The setting row says the field is set; the URL carries the first 12 hex
  characters of the current file's SHA-256 (cache busting: a logo replaced under the same name gets a new URL, the old
  URL answers 404, and the strong `ETag` is the hash). A `git pull` that changed a committed logo is served at once.
  A file of a field **without a setting row** (committed, not seeded yet) is not served (404) until the field is set.
  A file that changed between lookup and read answers 404, never an empty cached body.
- **Metadata:** `<section>/.variants/<field>.meta` keeps the hash, type and dimensions of the original, trusted while
  the file's size, mtime, ctime and inode match it; lookups and wrong-hash requests do not read and hash the file. The
  bytes are still checked against the hash before they are served.
- **Confinement:** the base is resolved with `realpath()`; section and `.variants` directories must be real
  directories (a symlink is refused), a target that is a symlink is refused, and a symlinked file is never served.
  A file that is not PNG / JPEG / WebP by its content, whose extension disagrees with its content, or larger than
  5 MiB is not served. A directory that cannot be created or written is a clear `RuntimeException`.
- **Not under the public web root:** the container refuses a `files.directory` under `%kernel.project_dir%/public` or
  `brand.public_dir` (the web server would serve the images without the file route's access check and headers),
  whatever its spelling (`..`, `//`, `.`, a symlink): the path is normalised and its nearest existing ancestor
  resolved, also when it does not exist yet. The store checks again before it creates the directory (audit JG-L6).
  With an `%env(...)%` value (1.7.1) the container skips its checks (Symfony hands the configuration tree an empty
  string for the placeholder) and the store applies them when it is built, with the resolved value: a blank value, a
  `scheme://` wrapper or a directory under the public roots (any spelling, existing or not) is a `RuntimeException`
  then, before any file is read or written. The store is built when the kernel warms up, so a wrong value fails early.
  The base is normalised lexically for reads and writes alike (`a/missing/../files` is `a/files`).
  **The variable must exist wherever the kernel boots** — PHP-FPM, workers, the CLI, and the image build or deploy
  step that runs `cache:warmup` — or be given a default (`env(FILES_DIR): '%kernel.project_dir%/config/instance-files'`
  under `parameters`): with the filesystem store, the store is built during the warm-up, so a missing or invalid value
  stops the boot (fail-closed; the database store does not use the directory). An env value must be absolute, like a
  literal one.
- **Permissions:** files 0644 and directories 0755 minus the process umask, so non-public images are readable by
  other local users of the host; use a umask of `027` (process supervisor / container entrypoint) on a shared host.
- **`purge-files`** removes stale variants and metadata (of another hash, or of a field without a file) and `.tmp-*`
  files older than one hour; it never deletes an original (a committed file of a field that is not seeded yet must
  survive). Database blobs left in `instance_setting_file` from before a store switch are not purged by it.
- **Commit the originals, not `.variants/`.** Since 1.7.1 the store writes `.variants/.gitignore` (content `*`, which
  also ignores itself) when it creates or uses a variants directory, so variants and metadata never show up in
  `git status`; it never overwrites a `.gitignore` you put there. Add `<directory>/**/.variants/` to the host
  `.gitignore` as well (covers checkouts made before the first save, and directories created by 1.7.0). Variants and
  metadata are regenerated when the image is saved or seeded.

### Containers and volumes

The store directory is meant to be a persistent volume in production, and that has a consequence for committed seed
files. If your seed file points at images **inside** `files.directory` (the layout of the example above:
`instance-files/brand/logo_light.png` next to `config/instance-seed.yaml`), the images only exist in production if they
are in the volume.

- **A new image does not refresh a volume.** A Docker named volume mounted on `files.directory` is filled from the image
  only when the volume is first created (and only while it is empty). Files added to that directory in a later commit
  and shipped in a newer image never reach the existing volume: the mount hides the image's copy.
- **The bundle does not sync anything.** It reads and writes the directory only; it never copies seed images into it.
- **The seed then fails.** `nowo:instance-settings:seed` resolves every `files` path with `realpath()`; a file that is
  not in the volume gives `path_not_found` for that field, and the **whole run is refused** (see
  [Missing seed files](#missing-seed-files)).

Options:

1. **Sync before seeding.** In the deploy, copy the image's files into the volume before the seed command, without
   overwriting what the admin uploaded since (`cp -n`, or `rsync -a --ignore-existing`):

   ```bash
   # from the new image to the volume, then seed (the volume is mounted at the same path in both)
   docker compose run --rm app sh -c 'cp -Rn /app/config/instance-files.dist/. /app/config/instance-files/'
   docker compose run --rm app php bin/console nowo:instance-settings:seed
   ```

   This needs the image to carry the files **outside** the mounted path (here `instance-files.dist`), because the
   mounted directory shows the volume, not the image.
2. **Keep the seed sources outside the store directory.** Seed paths are relative to the seed file and only have to
   resolve inside `seed.base_dir`; they do not have to be in `files.directory`. Put the committed images in a directory
   that is not a volume (for example `config/seed-assets/`, shipped in the image), point the seed file at them and keep
   `files.directory` for the stored copies:

   ```yaml
   # config/instance-seed.yaml (next to config/seed-assets/)
   files:
       brand:
           logo_light: seed-assets/brand/logo_light.png
   ```

   The seed copies the bytes into the store (re-encoded, or adopted when a valid file already sits at the field's
   stable path), so the image is the source of truth for the seed and the volume only holds the result. There is no
   separate "seed source directory" option: it is simply the seed file's own directory, confined to `seed.base_dir`.
   The default `seed.base_dir` is `%kernel.project_dir%`, which already covers both directories.
3. **Bind-mount** the host directory (for example `./config/instance-files:/app/config/instance-files`) instead of
   using a named volume. The files are then whatever is on the host at deploy time, so update the host checkout before
   the seed. Mind the file ownership and the umask, as for any shared directory.

Deploy order (with a persistent store directory): update the image or checkout, sync seed files into the volume
(option 1, if you use it), run the database migrations, run `nowo:instance-settings:seed --dry-run` (exit code 1 on any
missing or invalid file, nothing written), then `nowo:instance-settings:seed`, then start or restart the application.
Run the dry run in the same container and with the same mounts as the real run, so it sees the same files.

### Crop step

1.8 (owner decision D-20261109-09). `files.crop` puts UiKit's image crop step (UiKit 2.43) on the file input of every
image field, the brand ones included. The aspect, `min`, `max`, `format` and `max_bytes` are derived per field from
its rules ([USAGE](USAGE.md#crop-step-18)); here you set only what fits every field:

| Key | Default | Description |
| --- | --- | --- |
| `crop` | `false` | `true` turns it on with the defaults; an array turns it on with these keys. `{enabled: false, …}` keeps it off. |
| `crop.shape` | `null` (square) | `square` or `circle` (a visual mask: the stored image stays square). |
| `crop.quality` | `null` (0.92) | WebP / JPEG encoder quality, 0 to 1. |
| `crop.labels` | `{}` | Dialog texts over UiKit's translations `image_crop.*`: `title`, `instructions`, `stage`, `zoom`, `zoom_status`, `apply`, `cancel`, `close`, `too_large`, `optimizing`. |

```yaml
nowo_instance_settings:
    files:
        enabled: true
        crop:
            quality: 0.85
            labels: { apply: 'Use this crop' }
```

A field these options cannot crop (its derived crop does not fit its rules, or `shape: circle` forces an aspect 1 it does not take) is shown without them: without the crop, or with its own `withCrop()` options. Per-field `labels` merge with these per text. Other keys (`aspect`, `max`, `max_bytes`, …) are refused here: set them per field with `SettingField::withCrop()`,
and turn a field off with `SettingField::withoutCrop()`. Unknown labels or out-of-range values fail the container
build (`nowo_instance_settings.files.crop: …`). The server-side checks and re-encoding do not change. Add `img-src
blob:` to a strict CSP on the admin pages.

## seed

1.7 (IS-3). `nowo:instance-settings:seed` loads a **host seed file** — the initial values and images of an instance,
committed in the host repository — **fill-only**: a field that already has a stored value or image is never touched,
so fresh instances (dev, e2e, new installs) can run it on every boot; a second run is a no-op.

| Key | Default | Description |
| --- | --- | --- |
| `file` | `null` | Default seed file of the command (`.yaml`, `.yml` — needs `symfony/yaml` — or `.json`). Null: give the file as argument. |
| `base_dir` | `%kernel.project_dir%` | Every seed file and every image path must resolve (with `realpath()`, symlinks followed) inside this directory. An absolute local path only (1.7.1: a relative one is refused). Accepts `%env(...)%`: checked when the seeder is built; the variable must then exist wherever the seed runs. |

```bash
php bin/console nowo:instance-settings:seed --dry-run          # validate; list what would be seeded (names only)
php bin/console nowo:instance-settings:seed                    # seed.file
php bin/console nowo:instance-settings:seed config/e2e-seed.yaml --section=brand --section=appearance
```

Why a new command instead of an option of `seed-from-fallbacks`: the two sources differ (code-provided fallbacks vs a
committed file with images, path checks and all-or-nothing validation), both are fill-only, so they compose: run
`seed` then `seed-from-fallbacks` (or the other way round); the first one to fill a field wins.

Rules:

- **All-or-nothing validation before any write.** Unknown top-level key, section or field, a **secret field** (never in
  a committed file: set secrets in the admin UI or seed them from the environment with `seed-from-fallbacks`), an image
  field under `settings` or a plain field under `files`, a non-scalar or invalid value, a refused path or image: the
  command prints every problem as `<section>.<field>: <code> (<sentence>)` — never a value — writes nothing and
  exits 1.
- **Values** go through the section save filter (e.g. `appearance` lower-cases colours and drops one equal to its
  preset: reported as `default`) and the field validation, like a save. Blank values are skipped (`empty`).
- **Image paths** are relative to the seed file's directory: no absolute path, URL or stream wrapper (`http://`,
  `phar://`, `data:` …), no NUL byte; resolved with `realpath()` and refused outside `base_dir` (also through a
  symlink). The bytes go through the same checks as an upload (type from the content: PNG / JPEG / WebP only; the
  field's `maxBytes`, dimension limits, square rule, e.g. `app_icon` ≥ 512 px; animated WebP refused). **SVG is
  refused** (`svg_not_supported`: use PNG or WebP; owner decision spec 220). Images are stored by the configured
  store: rows of `instance_setting_file` with the database store. With the [filesystem store](#filesystem-store), a
  valid image that already sits at the field's stable path (and has no row yet) is **adopted** whatever path the seed
  gives, never overwritten by another file; otherwise the seed image is re-encoded into the stable file.
  **Adoption is lossless (1.7.1).** The committed file is checked like an upload (type, size, dimensions, square
  rule, a full decode), then metadata and trailing data are removed **without re-encoding the pixels**
  (`File\ImageMetadataStripper`, allow-lists): JPEG keeps only the decoding segments, a JFIF `APP0` without thumbnail,
  `APP14` Adobe and GD's own `CREATOR: gd-jpeg` comment, and drops every other `APPn` (EXIF, GPS, XMP, ICC, MPF,
  Photoshop), other comments and anything after `EOI`; PNG keeps the critical chunks and `tRNS`, `gAMA`, `cHRM`,
  `sRGB`, `sBIT`, `bKGD`, `pHYs` (each only at its spec length for the colour type; another length re-encodes), and
  drops text, `eXIf`, `tIME`, `iCCP`, APNG frame chunks, private chunks and anything
  after `IEND`; WebP keeps `VP8X` (ICC / EXIF / XMP flags cleared), `ALPH` and the image chunk, drops `ICCP`, `EXIF`,
  `XMP `, unknown chunks and trailing bytes, and rewrites the RIFF size. A file with nothing to remove is left **byte
  for byte** (no write, same mtime and inode), so seeding a fresh database again (an e2e reset) changes nothing on disk;
  a file with metadata is rewritten once without it. ICC profiles are dropped, as the re-encode drops them: commit
  sRGB images. The re-encode is still used when the structure cannot be stripped safely (a truncated or unknown
  segment, a PNG CRC mismatch, an unknown critical chunk…), and for a JPEG whose EXIF orientation is not 1 (dropping
  EXIF would turn it; the re-encode turns it upright once, then the file is stable). Uploads through the admin, the
  API and imports keep the re-encode. Lossless adoption removes metadata, not data hidden in the image streams (palette
  entries, IDAT or entropy-coded data, unused JPEG tables, a VP8 tail); uploads and imports are re-encoded, so only a
  committed file can carry such bytes, and they are still served as `image/*` with `nosniff` and a `sandbox` CSP.
- **Insert-only** in one transaction, each field re-checked there (an admin save that wins the race is kept). Audited
  like a save: one `Instance settings saved.` log line and one `SettingsChangedEvent` per section with origin `seed`
  and `fileChanges` (`old: null`, `new: <sha256>`), dispatched after the commit, then one summary line. Output, report
  and logs carry names and reason codes only.

### Missing seed files

Every path of the `files` tree is resolved (relative to the seed file's directory, `realpath()`, inside `base_dir`)
**before anything is written**, and the check happens even for a field that already holds an image (the path is
resolved first, then the field is found to be stored and skipped). A path that does not exist gives, for that field,
`<section>.<field>: path_not_found (The file does not exist.)`. All entries are still checked, so the output lists
every missing file at once, but then the command prints `Seed refused; nothing was written.` and exits **1**: one
missing image aborts the whole seed, including the plain `settings` values of the file, because validation is
all-or-nothing. A missing seed file given as the argument or `seed.file` is refused the same way (key `file`). There is
no option to skip or only warn about missing files. A deploy that runs the seed as a step therefore fails; see
[Containers and volumes](#containers-and-volumes) for the usual cause when the store directory is a volume, and use
`--section=` only to exclude whole sections, not to ignore a missing file inside one you seed.

### Seed file format

Versioned (`schema: nowo-instance-settings-seed`, `version: 1`); top-level keys `schema`, `version`, `settings`
(section => field => scalar) and `files` (section => image field => path relative to this file).

```yaml
# config/instance-seed.yaml
schema: nowo-instance-settings-seed
version: 1
settings:
    brand:
        name: Example
        short_name: Example
        eyebrow: Uptime for teams
        wordmark: beacon
    appearance:
        preset: ocean
        preset_dark: obsidian
        light_accent: '#0f766e'
        light_accent_deep: '#115e59'
        light_danger: '#b91c1c'
        light_warn: '#b45309'
        light_paper: '#f8fafc'
        light_ink: '#0f172a'
        light_surface: '#ffffff'
        dark_accent: '#2dd4bf'
        # … dark_accent_deep, dark_danger, dark_warn, dark_paper, dark_ink, dark_surface
        corner_style: rounded
        border_strength: subtle
        footer_fixed: false
files:
    brand:
        logo_light: instance-files/brand/logo_light.png
        logo_dark: instance-files/brand/logo_dark.png
        mark: instance-files/brand/mark.png
        app_icon: instance-files/brand/app_icon.png      # square, ≥ 512 px
        favicon: instance-files/brand/favicon.png        # square, ≥ 32 px
        extra_email_mascot: instance-files/brand/extra_email_mascot.webp   # brand.extra_images.email_mascot
```

The same structure as JSON (`instance-seed.json`) is accepted. The seed file itself is capped at 1 MiB.

### Host-side importer API

`Nowo\InstanceSettingsBundle\Seed\SeedFileSeeder` is a public service; every method is fill-only, validates
all-or-nothing, audits like the command and returns a `SeedReport` (`seeded`, `skipped` => reason, `dryRun`) or throws
`SeedFileException` (`errors`: one line per problem):

```php
use Nowo\InstanceSettingsBundle\Seed\SeedFileSeeder;

$seeder->seedFile('/srv/app/config/instance-seed.yaml', sections: ['brand'], dryRun: false);
$seeder->seed(['settings' => ['brand' => ['name' => 'Example']], 'files' => ['brand' => ['logo_light' => 'brand/logo.png']]], '/srv/app/config');
// One image setting from a local file (absolute, or relative to seed.base_dir; must resolve inside it):
$seeder->seedImage('brand.logo_light', '/srv/app/config/instance-files/brand/logo_light.png');
```

To **replace** an image (not fill-only) use the regular save API, which works with both stores:

```php
use Nowo\InstanceSettingsBundle\File\ImageUpload;

$settings->save('brand', ['logo_light' => ImageUpload::fromPath('/path/to/logo.png')]);   // InstanceSettingsInterface
```

`ImageUpload::fromPath()` reads a local file with the field's byte cap; since 1.7 it refuses URLs and stream wrappers.
It does not confine the path to a directory: pass only paths your code chose.

## brand

Brand bridge (1.5, spec 220 S3, [USAGE](USAGE.md#brand-bridge)). Opt-in: with the default `enabled: false` nothing is
registered (no section, no service, no alias, no Twig function) and UiKit's appearance provider is untouched.

| Key | Default | Description |
| --- | --- | --- |
| `enabled` | `false` | Registers the `brand` and `appearance` sections, `Brand\InstanceBrandProvider` (aliased as `Nowo\Brand\Contract\BrandProviderInterface`), `Brand\InstanceBrandAssetReader` (`BrandAssetReaderInterface`), `nowo_brand()`, and takes over `nowo_ui_kit.appearance.provider` when UiKit's appearance is enabled, the host set no provider and kept `nowo_ui_kit.appearance.brand: auto` (with `brand: off` UiKit keeps its config look). Needs `nowo-tech/brand-contracts` (compile error otherwise). **Implies `files.enabled: true`** (the brand images are image fields). Literal boolean only. |
| `public_dir` | `%kernel.project_dir%/public` | Directory the default asset paths are relative to. Default assets are served by your web server as plain static files at `/<path>`. |
| `fallback_provider` | `null` | Service id of a `Brand\BrandFallbackProviderInterface`: values the two sections seed from (`nowo:instance-settings:seed-from-fallbacks`). |
| `preset_picker` | `select` | 1.6 (IS-2): `select` shows `appearance.preset` / `preset_dark` as a select of preset ids; `cards` as a radio group of theme cards with a swatch of each preset (light palette for `preset`, dark for `preset_dark`) and UiKit's preset names (`appearance.preset.<id>`, domain `NowoUiKitBundle`; host presets show a readable id). Values, validation and export are the same. See [USAGE](USAGE.md#theme-cards). |
| `defaults.name` | `null` | Brand name while none is stored. **Required** with `enabled: true`. At most 80 printable characters (no control characters, bidi controls or line separators). |
| `defaults.short_name` / `wordmark` | `null` | At most 12 / 40 characters; null = the contract defaults (the name cut at 12; the lower-cased name). |
| `defaults.eyebrow` | `null` | A literal string (≤ 120), or `{key, domain}`: a translation key translated in the viewer's locale while nothing is stored. A stored eyebrow is a literal. |
| `defaults.<slot>` | `null` | `logo_light`, `logo_dark`, `mark`, `app_icon`, `favicon`: a path relative to `public_dir` (letters, digits, `.`, `_`, `-`, `/`; no `..`, no leading `/`, no symbolic link out of `public_dir`) of a PNG, JPEG, WebP, GIF, SVG or ICO file. Read when the container compiles (type from the extension, dimensions, SHA-256; a missing or unreadable file fails the build), trusted (`isInlineSafe()`), served at `/<path>?v=<12 hex of its SHA-256>` (root-relative: a request base path is not added), and replaced by an upload of the same slot. The container is rebuilt in debug when the file changes; in production, clear the cache after replacing a committed default. |
| `extra_images.<id>` | — | Extra brand image (`[a-z][a-z0-9_]{0,57}`): field `extra_<id>`, slot `extra.<id>`, public. `label` / `help` (translation keys in the bundle domain; null = `brand.field.extra`), `max_width` / `max_height` (≤ 4096), `max_bytes` (≤ 5 MiB), `square`, `default` (as `defaults.<slot>`). |

| `error_illustrations.base` | `null` | 1.13: id of a declared `extra_images` entry (e.g. `mascot`) whose **uploaded** image illustrates every error status without its own uploaded `error_<N>` image. Another id fails the build. Accepted with every `files.store` since 1.26 (1.13–1.25: `filesystem` only). |
| `error_illustrations.per_code` | `true` | 1.13: the uploaded extra image `error_<N>` (declared as `extra_images.error_<N>`, N = 400 … 599) illustrates status N. |

### Error page illustrations (1.13)

With `brand.enabled`, `files.store: filesystem` and UiKit ≥ 2.47 (its `View\ErrorIllustrationProviderInterface`), the
bundle registers `Brand\BrandErrorIllustrationProvider` under the public service id
**`nowo_instance_settings.brand.error_illustration_provider`**. UiKit never depends on this bundle: point its error pages
at the service (UiKit refuses a missing service id at build time):

```yaml
# config/packages/nowo_instance_settings.yaml
nowo_instance_settings:
    files:
        store: filesystem
    brand:
        enabled: true
        extra_images:
            mascot:    { label: brand.mascot, default: brand/mascot.png }
            error_404: { label: brand.error_404, default: illustrations/error-404.png }
            error_503: { label: brand.error_503, default: illustrations/error-503.png }
            # … one entry per status you want to illustrate (error_400 … error_599)
        error_illustrations:
            base: mascot     # the uploaded mascot for every status without its own upload
            per_code: true   # default

# config/packages/nowo_ui_kit.yaml
nowo_ui_kit:
    error_pages:
        illustration_provider: nowo_instance_settings.brand.error_illustration_provider
        illustration_provider_budget_ms: 20
        illustrations:   # still used for every status the provider leaves to UiKit (null answer)
            404: illustrations/error-404
            default: illustrations/error-500
```

For status N the provider answers the **uploaded** `error_<N>` image, else the **uploaded** base image, else null (UiKit
then uses `error_pages.illustrations`: the code, then `default`). Configured `default` assets never count: they stay
with UiKit's map. See [USAGE](USAGE.md#error-page-illustrations-113). With `files.store: doctrine` the service is not
registered (the images live in the database, and an error page must not need it).

The brand images are always public (served anonymously by the file route): keep the `PUBLIC_ACCESS` line of
[files](#files). Access to the two sections follows `security.area_roles.brand` / `.appearance` (default: the UI roles).

## Runtime settings (1.20)

```yaml
nowo_instance_settings:
    runtime_setting:
        enabled: false   # literal boolean; needs nowo-tech/runtime-setting-contract
```

With `true`, the instance settings are a source and writer of nowo-tech/runtime-setting-contract for `section.field`
ids: section version tokens, rotation with a previous value and a UTC expiry, the admin UI validating registered
settings with their own validator. Maps two tables (migrate when you enable it). See
[USAGE](USAGE.md#runtime-settings-120) and [HIGH-LOAD](HIGH-LOAD.md#runtime-settings-120).

## Process cache (1.27)

```yaml
framework:
    cache:
        pools:
            cache.instance_settings: { adapter: cache.app, default_lifetime: 86400 }

nowo_instance_settings:
    process_cache:
        enabled: true
        pool: cache.instance_settings
        max_age: 300
        max_bytes: 1048576
    runtime_setting:
        version_token: generation   # optional; only with runtime_setting.enabled
```

Off by default. With `true`, a long-lived process keeps one snapshot of the committed rows (secret columns as stored,
never decrypted) and checks one key of `pool` at the start of every unit (request, message, command) instead of reading
the table. Every write path of the bundle deletes the key after its commit; the next unit of every process reloads
once. A failing pool falls back to the per-unit read of 1.26.

- `pool`: a service id implementing `Psr\Cache\CacheItemPoolInterface`, **shared** by all processes and servers of the
  store. A missing service fails the build; `cache.adapter.apcu` / `cache.adapter.array`, also as the front tier of a
  chain, log a container warning (local to one process or server). A filesystem pool serves one server only.
- `token_ttl`: lifetime of the token in the pool; when it expires, every process reloads once.
- `max_age`: a process reloads after this many seconds even if the token did not change, so a change the bundle did not
  see (raw SQL, migration, manual restore) is visible after at most `max_age`. `0` keeps the snapshot until the token
  changes.
- `max_bytes`: above this estimated size the snapshot is not kept (one warning per token) and the rows are read per unit.
- `runtime_setting.version_token: generation`: the runtime-setting version token is `g:<token>` (one pool read, no SQL);
  any write of any section changes it; inside a transaction of the storage connection the section token is used. The
  default `section` keeps the per-section tokens of 1.20. `generation` with
  runtime settings enabled and `process_cache.enabled: false` fails the build.

After a change that bypasses the bundle, run `bin/console nowo:instance-settings:cache:invalidate` (exit 1 when the
pool refuses the delete) or call `Nowo\InstanceSettingsBundle\Cache\InstanceSettingsCacheInvalidatorInterface::invalidate()`.
With SiteBackupBundle installed, its restore events invalidate on their own. See [HIGH-LOAD](HIGH-LOAD.md#process-cache-127).

## The bundle's own settings (REQ-RUNTIME-004)

**None DB-capable; every setting of `nowo_instance_settings` is env-only, so the bundle has no settings port for its
own configuration and no `runtime_settings` option.** This is the documentation-only path of REQ-RUNTIME-004 (rule 6).

This bundle **is** the database source that other bundles read their runtime settings from (their
`runtime_settings.source: instance_settings` providers, and the runtime-setting contract of
[Runtime settings (1.20)](#runtime-settings-120)). Serving its own configuration from its own rows would be circular:
the provider would need `InstanceSettingsInterface`, the very service being configured, and a settings admin could then
change the rules that protect the store (who opens it, who reveals a secret, how large an import may be, whether sealed
secrets may leave the instance, how long deleted data is kept). So every key is classified by rule 6:

| Key | Type | Default | Secret | Env-only | Why env-only |
| --- | --- | --- | --- | --- | --- |
| `doctrine.table_prefix`, `doctrine.entity_manager` | string / string\|null | `''` / `null` | no | yes | database wiring, needed before the database is available |
| `seed.file`, `seed.base_dir` | string\|null / string | `null` / project dir | no | yes | bootstrap: the seed is what fills the database (`base_dir` is the path guard of the seed files) |
| `runtime_setting.enabled`, `files.enabled`, `files.store`, `files.directory`, `expiring_secrets.enabled`, `expiring_secrets.notify.enabled`, `brand.enabled`, `brand.public_dir` | bool / enum / string | `false` / `doctrine` / see [files](#files) | no | yes | compile-time switches: table mappings, services, routes and storage location (literal booleans only) |
| `web_ui.enabled`, `web_ui.path_prefix`, `web_ui.layout_template`, `web_ui.templates.*`, `files.path_prefix`, `portability.web_ui` | bool / string | see [web_ui](#web_ui) | no | yes | existence of routes and templates (wiring) |
| `web_ui.hidden_secrets`, `web_ui.hidden_secrets_notice`, `web_ui.reveal_on_toggle`, `web_ui.reveal_toggle_only`, `web_ui.reveal_in_input` | enum / bool | see [security](#security) | no | yes | **security control**: how stored secrets are shown and revealed |
| `security.*` (`access_roles`, `area_roles`, `reveal_roles`, `reveal_rate_limiter`, `test_roles`, `test_rate_limiter`, `access_checker`, `allow_unauthenticated`) | list / string / bool | see [security](#security) | no | yes | **security control**: who may open the store, reveal a secret or run a section test |
| `portability.schema`, `portability.max_upload_bytes`, `portability.max_file_bytes`, `portability.sealed_secrets` | string / int / int / bool | see [portability](#portability) | no | yes | **security control** of the import / export of the store itself: envelope check, size caps of untrusted uploads, whether sealed secrets may leave the instance |
| `files.orphan_retention`, `expiring_secrets.notify.retention_days` | int | `30` / `90` | no | yes | **deletes data** (`purge-files`, `purge-expiry-notices`) held by the store itself; kept in configuration so a settings admin cannot shorten it |
| `expiring_secrets.thresholds`, `expiring_secrets.warning`, `expiring_secrets.warning_days`, `expiring_secrets.timezone`, `expiring_secrets.notify.days`, `expiring_secrets.notify.roles`, `expiring_secrets.notify.recipient_provider`, `expiring_secrets.notify.channels.*`, `expiring_secrets.notify.notify_kit.*` | list / bool / int / string | see [Expiring secrets](#expiring-secrets-117) | no | yes | **security control**: the expiry alerts of the stored secrets and who receives them; validated together when the container is built |
| `expiring_secrets.notify.mail_template`, `expiring_secrets.notify.mail_from`, `expiring_secrets.notify.link_route`, `expiring_secrets.notify.fallback_link_route` | string\|null | see [Default expiry notifier](#default-expiry-notifier-121-expiring_secretsnotify) | no | yes | wiring of the reminder mail; the sender falls back to MailKit, which serves it from its own settings |
| `conflict_response.status`, `conflict_response.retry_after` | int\|null | `null` | no | yes | wiring of the lock-conflict answer |
| `process_cache.*`, `runtime_setting.version_token` | bool / string / int / enum | see [Process cache](#process-cache-127) | no | yes | compile-time wiring of the read path (which services and pool exist); the cache must be known before any setting is read |
| `brand.fallback_provider`, `brand.preset_picker`, `brand.defaults.*`, `brand.extra_images`, `brand.error_illustrations.*` | string / enum / map | see [brand](#brand) | no | yes | the defaults shown **while nothing is stored**: the stored brand values are already the database path, so these stay the configured fallback |
| `files.crop.*`, `web_ui.unlayered_styles`, `web_ui.section_layout`, `web_ui.section_group_parameter`, `web_ui.section_icons`, `web_ui.navigation_hidden` | map / bool / enum / string | see [web_ui](#web_ui) and [files](#files) | no | yes | presentation of the admin UI |
| `attached_sections` (1.28) | map | `{}` | no | yes | wiring of the admin pages (which form a section's fields render in); every attached section keeps its own area check |

**Env-locked fields of other bundles (1.28).** A bundle whose setting is DB-capable keeps the REQ-RUNTIME-004 switch in
its own configuration and tells the store through its section (`SettingsSectionEnvLocksInterface::getEnvLocks()`
yielding `SettingFallback::locked($field, $configuredValue, 'ENV_NAME')`, the value object of the fallback port). While the configured value is set, the environment wins and the field is read-only in
the form (the source named, no value of another field); while it is empty, the stored value applies and the field is
editable. Only plain fields can be locked: third-party credentials stay encrypted in the database. With
`runtime_setting.enabled`, a locked field cannot also be a runtime setting with `source: db` / `db_then_env` (the
definitions fail to load). See [USAGE: Env-locked fields](USAGE.md#env-locked-fields-128).

The bundle owns no secret of its own in configuration: stored secret fields are encrypted with the DoctrineEncrypt key,
which is env-only (rule 6, root encryption key). The bundle itself makes no outbound request (a section Test button runs
the host's own tester).

## Expiring secrets (1.17)

Opt-in expiry dates for the secret fields that declare `SettingField::secret(..., expires: true)` (host application request,
owner decision D-20261114-09). With the default `enabled: false` nothing is mapped or registered and a section
declaring `expires: true` fails closed when the definitions load. See [USAGE](USAGE.md#expiring-secrets-117).

| Key | Default | Description |
| --- | --- | --- |
| `enabled` | `false` | Maps the `instance_setting_secret_expiry` table (mapping `NowoInstanceSettingsExpiry`, on `doctrine.entity_manager` when set) and registers `Expiry\SecretExpiryStoreInterface` (`DoctrineSecretExpiryStore`), `Expiry\ExpiringSecretSourceInterface` (`ExpiringSecrets`), `Expiry\SecretExpiryChecker` and `nowo:instance-settings:check-expiring-secrets`. Literal boolean only, read in the bundle's prepend step like `files.enabled`: a value prepended later fails the build. Add the migration ([UPGRADING](UPGRADING.md#to-1170)). |
| `thresholds` | `[30, 7, 1, 0]` | Days before the date (0 … 3650, distinct, at least one). The command dispatches `Event\SecretExpiryThresholdReachedEvent` once per threshold per date; `0` = the day itself and every day after (expired). When several are crossed at once (first run, a job that did not run) one event is dispatched, for the smallest. |
| `warning` | `true` | The section page warns (a `flash_warning` notice above the form and the help text of the date row) while a date is within `warning_days` or passed. `false`: no warning; dates and events are unchanged. |
| `warning_days` | `30` | 0 … 3650. `0`: only on the day and once expired. |
| `timezone` | `null` | Zone of "today" for the thresholds and the warning (any PHP identifier, e.g. `Europe/Madrid`). Null: the PHP default zone. "Today" is read from the `clock` service (`Psr\Clock\ClockInterface`) on every call. |

Schedule the command daily (cron or Symfony Scheduler), e.g. `0 8 * * * php bin/console nowo:instance-settings:check-expiring-secrets`.
Running it more often is harmless: an announced threshold is stored next to the date. `--dry-run` lists what is due.

### Default expiry notifier (1.21, `expiring_secrets.notify`)

The bundle's own reminders (KIT-88): mail, NotifyKit bell and host channels, once per secret, threshold and recipient.
See [USAGE](USAGE.md#default-expiry-notifier-121).

| Key | Default | Description |
| --- | --- | --- |
| `enabled` | `false` | Maps `instance_setting_secret_expiry_notice` (mapping `NowoInstanceSettingsExpiryNotice`) and registers `Expiry\Notify\SecretExpiryNotifier` (listener of `SecretExpiryThresholdReachedEvent`), `ExpiryNoticeStoreInterface` (`DoctrineExpiryNoticeStore`), the channels and `ExpiryNoticeLinks`. Needs `expiring_secrets.enabled: true`. Literal boolean only, read in the prepend step. Add the migration ([UPGRADING](UPGRADING.md#to-1210)). |
| `days` | `[30, 7, 1, 0]` | Thresholds that notify; each must be one of `expiring_secrets.thresholds` (else the build fails). |
| `roles` | `[]` | Passed to the recipient provider. Empty: `security.access_roles`. |
| `recipient_provider` | `null` | Service id implementing `ExpiryRecipientProviderInterface`. Required when enabled. |
| `mail_template` | `'@NowoInstanceSettingsBundle/expiry/notice'` | Template pair without the suffix (`.html.twig`, `.txt.twig`). |
| `mail_from` | `null` | `From` of the mail; null = the mailer's (MailKit sets it from its settings). Checked as an address when the container is built. |
| `link_route` | `null` | Route of the link, with the `section` parameter. Null: the section's settings page (`nowo_instance_settings_section`), none without `web_ui`. |
| `fallback_link_route` | `null` | Route (no parameters) for recipients with `canOpenSettings: false` (the default). Null: no link (the bell links to `/`). |
| `retention_days` | `90` | 1 … 3650. `nowo:instance-settings:purge-expiry-notices` deletes the markers of expiry dates older than this. |
| `channels.mail` | `auto` | `auto`: on when nowo-tech/mail-kit-bundle is registered; `on`: needs symfony/mailer; `off`. |
| `channels.notify_kit` | `auto` | `auto`: on when nowo-tech/notify-kit-bundle is registered; `on`: the same, or the build fails; `off`. |
| `notify_kit.recipient_type` | `user` | NotifyKit recipient type of the recipient ids. |
| `notify_kit.category` | `instance_settings` | NotifyKit category of the two types. |
| `notify_kit.declare_category` | `true` | `false` when the host declares that category itself. |

Host channels: any service implementing `Expiry\Notify\ExpiryNoticeChannelInterface` (autoconfigured, tag
`nowo_instance_settings.expiry_channel`). The build fails when the notifier has no channel; two channels with one
`name()` fail the first run. The routes and the template pair are checked by a required cache warmer
(`ExpiryNoticeConfigurationCheck`).

## Conflict answer (1.22)

```yaml
nowo_instance_settings:
    conflict_response:
        status: null        # 409 (default) or 503
        retry_after: null   # seconds; null = follow transaction-doctrine, else 1
```

A deadlock, lock wait timeout or serialization failure on a route of the bundle answers **409** with a conflict code:
`CONFLICT_001` and `Retry-After` when nothing of the request was committed, `CONFLICT_002` without `Retry-After` when
part of it was. With both options null the bundle follows `nowo_transaction_doctrine.conflict_response` when
nowo-tech/transaction-doctrine's Symfony bundle is registered (one answer for the whole application), else 409 with
`Retry-After: 1`. Set `status: 503` to keep the 1.19–1.21 status. Codes, shapes and write paths:
[CONCURRENCY](CONCURRENCY.md).

## FormKit profile

The forms are FormKit types bound to the profile **`nowo_form_kit.profiles.instance_settings`** (REQ-TWIG-005 rule 11), prepended by the bundle with: translation domain `NowoInstanceSettingsBundle`, `auto_help: false`, `auto_placeholder: false`, no framework classes (the UiKit settings scaffold theme paints the fields). Define the profile yourself to change it; the bundle then prepends nothing:

```yaml
nowo_form_kit:
    profiles:
        instance_settings:
            translation_domain: NowoInstanceSettingsBundle
            auto_help: false
            auto_placeholder: false
            defaults:
                row_attr: { class: 'settings-row' }
```

## Encryption (DoctrineEncryptBundle)

Requires DoctrineEncryptBundle **^2.10**. Secret fields use DoctrineEncrypt's **default profile** (the `#[Encrypted]` attribute of `SettingValue::$secretValue`). Configure at least one profile and keep its key out of the repository:

```yaml
nowo_doctrine_encrypt:
    default_profile: default
    on_decrypt_failure: 'null'        # recommended (or 'throw'): never hand ciphertext to consumers (DoctrineEncrypt ^2.10)
    # generate_missing_key: false     # default outside kernel.debug: a missing key file is an error, not a new key
    profiles:
        default:
            encryptor_class: Halite   # or Defuse; MysqlAes (unauthenticated) is refused for sealed exports
            secret_key_env_var: '%env(APP_ENCRYPT_KEY)%'     # or secret_directory_path: '%kernel.project_dir%/var/secrets'
```

The bundle also guards itself: secrets are stored with a terminator, so a value DoctrineEncrypt could not decrypt reads
as "not set" whatever `on_decrypt_failure` says.

Sealed exports use the same key: two instances that share it can exchange secrets; any other instance refuses them.

## Profiles

REQ-CFG-001 does not apply: the bundle has one configuration tree. Variants are expressed as **sections** (one per concern), not as named profiles.

## Container parameters

`nowo_instance_settings.doctrine.table_prefix`, `.web_ui.enabled`, `.web_ui.path_prefix`, `.web_ui.layout_template`, `.web_ui.templates`, `.security.allow_unauthenticated`, `.portability.schema`, `.files.enabled` (effective: true with `brand.enabled` too), `.files.path_prefix`, `.files.orphan_retention`, `.files.mapped` (set by prepend: whether the file entity was mapped), `.brand.enabled` (1.5), `.expiring_secrets.enabled`
and `.expiring_secrets.mapped` (1.17).

## Seeding from fallbacks

For a committed seed file with images, see [seed](#seed). No configuration key: `FallbackSeeder` (public service) and `nowo:instance-settings:seed-from-fallbacks` are always
registered and use `doctrine.entity_manager`. Sections opt in with `SectionFallbackProviderInterface`. See
[USAGE](USAGE.md#seeding-from-fallbacks-db-only-mode), including the non-transactional migration rule.

## Provider-dependent fields

`visible_when` is declared per field in code (`SettingField::withVisibleWhen()`); since 1.9 `web_ui.hidden_secrets`
and `web_ui.hidden_secrets_notice` (above) decide what happens to a secret typed into a hidden row. It needs
`nowo-tech/ui-kit-bundle` ^2.23 plus the UiKit `visible-when` Stimulus peer in the host. See
[USAGE](USAGE.md#provider-dependent-fields-visible_when).

## Fail-closed checks

The container refuses to compile when:

- `NowoDoctrineEncryptBundle` is not registered (secrets would be stored in clear);
- the UI is enabled and `security.allow_unauthenticated` is false but SecurityBundle is missing;
- the UI is enabled without form CSRF (`framework.csrf_protection`, `framework.form.csrf_protection`, `symfony/security-csrf`);
- `security.allow_unauthenticated` is true without `kernel.debug`;
- `security.access_roles` (or an `area_roles` list) is empty without a custom checker;
- `security.area_roles` restricts sections without an explicit `_portability` entry while the import / export page is on;
- a security switch is an env placeholder instead of a literal boolean;
- `files.path_prefix` overlaps `web_ui.path_prefix`;
- `files.enabled` is true and `ext-gd` lacks PNG, JPEG or WebP support;
- `files.enabled` or `brand.enabled` was prepended after this bundle, so the file entity is not mapped (1.5, audit IO-I10);
- `expiring_secrets.enabled` was prepended after this bundle, so the expiry entity is not mapped (1.17);
- `expiring_secrets.thresholds` is empty or repeats a value, or `expiring_secrets.timezone` is not a zone (1.17);
- `expiring_secrets.notify.enabled` without `expiring_secrets.enabled`, without `recipient_provider`, with a day that is not a threshold, with no roles at all, with a channel `on` that is not installed, with no channel, or prepended after this bundle (1.21);
- `brand.enabled` is true and the host defines its own `BrandProviderInterface` service or alias (two brands, 1.5,
  audit IU-I2);
- `brand.enabled` is true without `nowo-tech/brand-contracts`, without `brand.defaults.name`, or with a default asset
  path that is unsafe, missing or not an image (1.5);
- `brand.error_illustrations.base` is not a declared `brand.extra_images` id (1.13; 1.13–1.25 also refused it with
  `files.store: doctrine`, accepted since 1.26).

When the section definitions load (router warm-up, first request), a section declaring an image field throws a
`LogicException` without `files.enabled: true` (the file table is not mapped) or without `ext-gd` with PNG, JPEG and
WebP support (checked again for a container compiled on another machine): images are never stored without the
re-encode step. Since 1.17, a section declaring `expires: true` throws a `LogicException` without
`expiring_secrets.enabled: true` (the expiry table is not mapped).
