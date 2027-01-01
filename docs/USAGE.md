# Usage

## Table of contents

- [Contributing a settings section](#contributing-a-settings-section)
  - [Fields](#fields)
  - [Section metadata and order](#section-metadata-and-order)
  - [Extra actions next to the submit button](#extra-actions-next-to-the-submit-button)
  - [Read-only fields (1.29)](#read-only-fields-129)
  - [Section notices](#section-notices)
  - [Provider-dependent fields (visible_when)](#provider-dependent-fields-visible_when)
  - [Colour fields (1.12)](#colour-fields-112)
  - [Field groups and subtabs (1.14)](#field-groups-and-subtabs-114)
  - [Testing the stored values (1.18)](#testing-the-stored-values-118)
  - [Reading the values in the contributing bundle](#reading-the-values-in-the-contributing-bundle)
  - [Reacting to changes](#reacting-to-changes)
    - [The change set (`changes`, 1.25)](#the-change-set-changes-125)
  - [Rules for bundle authors](#rules-for-bundle-authors)
  - [Example: mailer section (MailKit)](#example-mailer-section-mailkit)
  - [Example: SMS provider section (SmsKit)](#example-sms-provider-section-smskit)
  - [Example: settings-backed Mercure hub](#example-settings-backed-mercure-hub)
- [Reading settings](#reading-settings)
- [Writing settings from code](#writing-settings-from-code)
- [Secrets](#secrets)
  - [Expiring secrets (1.17)](#expiring-secrets-117)
  - [Default expiry notifier (1.21)](#default-expiry-notifier-121)
    - [Example: the host application without SecretExpiryReminder](#example-the-host-application-without-secretexpiryreminder)
- [Image fields](#image-fields)
  - [Crop step (1.8)](#crop-step-18)
  - [Image input box and cards (1.12)](#image-input-box-and-cards-112)
- [Brand bridge](#brand-bridge)
  - [Reading the brand](#reading-the-brand)
  - [UiKit appearance](#uikit-appearance)
  - [Error page illustrations (1.13)](#error-page-illustrations-113)
  - [Migrating a host appearance entity](#migrating-a-host-appearance-entity)
  - [Theme cards](#theme-cards)
- [Seeding from fallbacks (DB-only mode)](#seeding-from-fallbacks-db-only-mode)
  - [Calling the seeder from a migration](#calling-the-seeder-from-a-migration)
- [Export and import (config portability)](#export-and-import-config-portability)
  - [Envelope](#envelope)
  - [CLI](#cli)
  - [Portability providers](#portability-providers)
- [Admin UI](#admin-ui)
  - [Access](#access)
  - [Forms (FormKit)](#forms-formkit)
  - [Embedding sections in a host page](#embedding-sections-in-a-host-page)
  - [Attached sections (1.28)](#attached-sections-128)
  - [Env-locked fields (1.28)](#env-locked-fields-128)
  - [Overriding templates (REQ-TWIG-001)](#overriding-templates-req-twig-001)
- [Translations](#translations)
- [Doctrine schema and migrations](#doctrine-schema-and-migrations)
- [Runtime settings (1.20)](#runtime-settings-120)
  - [Example: the host application chat retention and per-IP rate limits](#example-the-host-application-chat-retention-and-per-ip-rate-limits)
- [Using it from a DDD / hexagonal application](#using-it-from-a-ddd--hexagonal-application)

## Contributing a settings section

A **section** is a group of settings with its own admin page (tab), its own key prefix (`<section>.<field>`) and its own entry in exports. The host application and any bundle can contribute sections; sections never depend on each other.

Implement `Nowo\InstanceSettingsBundle\Section\SettingsSectionInterface` — or extend `AbstractSettingsSection`, which provides the label `<name>.label`, the domain `messages`, no intro and no icon — and register the class as a service. Every service implementing the interface is **autoconfigured** with the tag `nowo_instance_settings.section`; bundles that do not autoconfigure their services add the tag themselves.

```php
namespace App\Settings;

use Nowo\InstanceSettingsBundle\Attribute\AsSettingsSection;
use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Symfony\Component\Validator\Constraints\Range;

#[AsSettingsSection(priority: 30)]           // optional: tab / export order (higher first)
final class SiteSettingsSection extends AbstractSettingsSection
{
    public function getName(): string
    {
        return 'site';                         // stable id: never rename once values are stored
    }

    public function getFields(): iterable
    {
        yield SettingField::string('name', 'Acme', 'site.name', required: true);
        yield SettingField::int('page_size', 25, 'site.page_size', 'site.page_size_help', constraints: [new Range(min: 5, max: 200)]);
        yield SettingField::choice('theme', ['site.theme_light' => 'light', 'site.theme_dark' => 'dark'], 'light', 'site.theme');
        yield SettingField::bool('maintenance_banner', false, 'site.maintenance_banner')->notPortable();
        yield SettingField::secret('api_key', 'site.api_key', 'site.api_key_help');
    }
}
```

### Fields

`SettingField` is an immutable value object. Named constructors:

| Constructor | Type | Value | Admin widget |
| --- | --- | --- | --- |
| `string($name, $default, $label, $help, $required, $constraints)` | `string` | `?string` (trimmed, `''` → null) | `TextType` |
| `text(...)` | `text` | `?string` (whitespace kept) | `TextareaType` |
| `email($name, $default, $label, $help, $required)` | `email` | `?string`, `Email` constraint | `EmailType` |
| `url($name, $default, $label, $help, $required, $constraints)` | `url` | `?string`, absolute `http(s)://` only | `UrlType` |
| `bool($name, $default = false, $label, $help)` | `bool` | `bool` (`"1"`, `"on"`, `"true"` accepted) | `CheckboxType` |
| `int(...)` / `float(...)` | `int` / `float` | `?int` / `?float` (numeric strings accepted) | `IntegerType` / `NumberType` |
| `choice($name, $choices, $default, $label, $help, $required)` | `choice` | one of the values of `$choices` (label key => value) | `ChoiceType` |
| `secret($name, $label, $help, $required, $constraints, $type = String)` | string-like, `secret: true` | encrypted at rest, read with `getSecret()` | DoctrineEncrypt `SecretType` |
| `color($name, $default, $label, $help, $required, $constraints)` (1.12) | `color` | `?string` `#rrggbb`, lower-cased; null = the preset | `SettingColorType` (swatch + hex), see [Colour fields](#colour-fields-112) |

Every typed factory accepts `$constraints` (for example an `https://` or host allow-list check on a provider URL). Modifiers: `->notPortable()` (left out of exports, refused on imports — for flags that must never travel between instances), `->withFormOptions([...])` (extra options merged into the admin form field; `['default_url' => '/img/default-logo.png']` on an image field shows that image, with a "Default" badge, in its box while nothing is stored, 1.12; `['preview' => true]` (1.5) is kept for BC, the box replaced the preview list) and `->withGroup('colors.light')` (1.5: the row carries `data-nowo-instance-settings-group="colors.light"` for host themes or stylesheets that lay groups out as fieldsets or tabs; keep the fields of a group together, groups never change storage or validation). The full constructor also takes `$portable`, `$constraints` (Symfony Validator constraints, applied on save and import) and `$choices`.

Definition errors fail fast: a field name must be lower snake case (`^[a-z][a-z0-9_]{0,63}$`), a secret must be string-typed and has no default, a choice needs choices, a default must match the type; section names follow the same pattern and must be unique, field names must be unique in their section.

Field **labels and help** are translation keys in the section domain (`getTranslationDomain()`); the label defaults to the field name.

### Section metadata and order

| Method | Default (`AbstractSettingsSection`) | Used for |
| --- | --- | --- |
| `getName()` | — (abstract) | key prefix, URL `/admin/settings/sections/<name>`, export key, `security.area_roles` key |
| `getLabel()` | `<name>.label` | tab and card title |
| `getTranslationDomain()` | `messages` | label, intro, field labels / help / choice labels |
| `getIntro()` | `null` | text under the card title: a key of the section domain, a UiKit `Label`, or a `TranslatableMessage` with parameters (`new TranslatableMessage('mailer.intro', ['%host%' => $host])`, domain defaults to the section's) |
| `getIcon()` | `null` | UiKit icon of the tab (canonical kind such as `config`, or an icon name) |
| `getFields()` | — (abstract) | form order and validation |

Order: tagged-iterator priority. Use `#[AsSettingsSection(priority: 20)]` on the class or set `priority` on the service tag; several tags on one service are collapsed to the highest priority.

### Extra actions next to the submit button

Implement `SettingsSectionActionsInterface::getActions(SectionActionContext $context)` and return UiKit `Action`s; they render on the section page right after **Save**. The context carries the section name, the current `Request` and the authenticated user (or null).

A mutating action (send a test e-mail, send a test SMS) must be a POST `Action` carrying a CSRF `FormView` and be handled by a controller of the contributing bundle that checks the same access and the token:

- authorise with `InstanceSettingsAccessCheckerInterface::canAccess($user, '<section>')` or `AccessGuard::isGranted('<section>')` — both are registered (public) even when `web_ui.enabled` is false, so kits can protect their own actions and commands;
- **gotcha:** build the CSRF form **named** (`$formFactory->createNamed('nowo_mail_kit_test', CsrfOnlyType::class, …)`): `handleRequest()` never submits a form whose name is empty, so an unnamed CSRF-only form silently never validates;
- link back with the public route names of `Routing\InstanceSettingsRoutes` (`SECTION`, `INDEX`, `PORTABILITY`, …), e.g. `redirectToRoute(InstanceSettingsRoutes::SECTION, ['section' => 'mailer'])`.

```php
use Nowo\InstanceSettingsBundle\Section\SectionActionContext;
use Nowo\UiKitBundle\View\Action;
use Nowo\UiKitBundle\View\Label;

public function getActions(SectionActionContext $context): iterable
{
    if ($context->user === null) {
        return;
    }
    $form = $this->formFactory->createNamed('nowo_mail_kit_test', CsrfOnlyType::class, null, ['csrf_token_id' => 'nowo_mail_kit_test']);

    yield new Action('custom', new Label('mailer.send_test', 'NowoMailKitBundle'), $this->urls->generate('nowo_mail_kit_test'), method: 'POST', form: $form->createView());
}
```

### Read-only fields (1.29)

A value the application fills itself (the workspace name a connection test found) is not something to type:

```php
yield SettingField::string('workspace', null, 'chat.workspace', 'chat.workspace_help')->withReadOnly('chat.workspace_empty');
yield SettingField::string('bot_user', null, 'chat.bot_user')->withReadOnly(); // left out while it is empty
```

- **Page.** Label, value and help are text; there is no input. A boolean reads "Yes" / "No", a choice its translated
  label. While the field has no value, the row shows the given text (a translation key of the section domain) or, without
  one, is left out (a subtab holding nothing else too). A stored or default value counts as a value.
- **Forms never save it**: the section page, an [attached section](#attached-sections-128) and an
  [embedded section](#embedding-sections-in-a-host-page) ignore a value posted for it, without an error. It never
  causes a "changed by somebody else" refusal, and `required` does not block the save of the form.
- **Import and export.** An export leaves it out. An import skips one that a file carries, whatever its value, imports the
  rest and reports the key (`ImportResult::$readOnly`, a warning in the page and in the command). One that is also
  `notPortable()` makes the import refuse the file, like any field that is not portable. A restore from a file
  therefore does not bring the value back: the application fills it again.
- **Application code still writes it** with `InstanceSettingsInterface::save()`, and so do seeds and the operator's
  console commands for runtime settings.
- **Refused** when the field is declared: a secret or an image (the value would be printed in the page). Refused when the
  section loads: a read-only field that controls another one (`withVisibleWhen()`, `withPresetFrom()`), because the page
  has no input to follow.
- Only `label`, `help`, their translation parameters and `row_attr` of `withFormOptions()` apply to the row. It carries
  `data-nowo-instance-settings-read-only="<field>"`.

### Section notices

Since 1.2.0 a section may implement `SettingsSectionNoticesInterface::getNotices(SectionActionContext $context)` and
return translation keys of its domain, UiKit `Label`s or `TranslatableMessage`s. The section page renders each one as a
UiKit `flash_warning` alert (`role="alert"`, `data-testid="instance-settings-notice"`) above the form. Typical use: "the
selected provider is missing its API key". Notices are rendered in the page: name the fields, **never** echo a stored
value.

Since 1.29 an item may be a `SettingsNotice`, which gives any of those a tone:

```php
yield SettingsNotice::success(new Label('chat.notice.connected', 'app', ['%workspace%' => $name]));
yield SettingsNotice::info('chat.notice.scopes');
yield 'chat.notice.no_channel'; // a warning, as always
```

`success` and `info` use the UiKit `flash_success` and `flash_info` slots with `role="status"`; `warning` is the same alert
as an item without a tone. The tone is a colour, so the text has to say it too.

A section may also implement `SettingsSectionSaveFilterInterface::filterValues(array $values, array $current)` (1.5):
it rewrites the values of every `save()` (form, API, import) before they are validated, for example to lower-case
colours or to drop a value equal to a runtime default (return null for it: the row is removed and the default applies).
The fallback seeder writes rows directly, so apply the same rule in `getFallbacks()`.

### Provider-dependent fields (visible_when)

Since 1.3.0 a field can depend on another field of the same section (typically a provider choice):

```php
yield SettingField::choice('provider', ['provider.smtp' => 'smtp', 'provider.api' => 'api']);
yield SettingField::string('smtp_host', null, 'smtp_host', required: true)->withVisibleWhen('provider', ['smtp']);
yield SettingField::secret('api_key', 'api_key')->withVisibleWhen('provider', ['api']);
yield SettingField::bool('tracking');
yield SettingField::string('tracking_domain')->withVisibleWhen('tracking', [true]);
// same option as an array: new SettingField('smtp_host', visibleWhen: ['field' => 'provider', 'in' => ['smtp']])
```

- Shape: `{field: '<controlling field name>', in: [values]}`. Values compare as strings (`true` → `'1'`, `false` →
  `''`). The controlling field must exist in the section, not be secret and not be provider-dependent itself; with a
  choice (bool) controller every value must be one of its values. Violations throw a `LogicException` when the
  sections load (first use of the registry).
- Rendering: the row gets the UiKit 2.23 `visible-when` attributes through `row_attr` (merged with a `row_attr` from
  `withFormOptions()`), the page root gets `data-controller="visible-when"`. Register the UiKit `visible-when`
  Stimulus peer in the host app; the peer hides rows (`hidden`, `inert`, `aria-hidden`) and never disables or clears
  inputs. Without JavaScript every row stays visible.
- Saving (admin form): only the fields visible for the **submitted** controlling value are validated and written. A
  hidden field keeps its stored row (also when submitted empty); its submitted value is replaced by its current value
  before validation, so a hidden row never shows an error. "Empty = delete" applies to visible fields only; secrets
  keep "blank = keep". One exception: checking "clear" on a hidden secret deletes its stored row (a value typed in it
  is never written), to remove an inactive provider's credential without activating it. The controlling value is
  normalized like the form type does (trim, then its transformers: checkbox → bool, integer → int) on both sides.
  Without JavaScript, edit a provider's fields after selecting it.
- Secrets typed into a hidden row (1.9): `web_ui.hidden_secrets: keep_typed` saves a secret typed for a provider that
  is not selected (typed without JavaScript, or before switching the provider in the form), so all the credentials can
  be entered in one pass. The hidden secret is still never `required`; its own constraints run; blank keeps and
  "clear" deletes as on a visible row. Hidden plain fields are unchanged (kept, never written). Default `drop` keeps
  the 1.3 behaviour. One section can override the bundle-wide value by implementing
  `SettingsSectionHiddenSecretsInterface`:

  ```php
  final class StorageSection extends AbstractSettingsSection implements SettingsSectionHiddenSecretsInterface
  {
      public function getHiddenSecrets(): HiddenSecrets
      {
          return HiddenSecrets::KeepTyped;
      }
  }
  ```

  Only the admin form (bundle page and embeds) is concerned; `InstanceSettingsInterface::save()` (API, import) writes
  what it is given, as before. If such a hidden secret fails its constraints, the whole section is refused (as for any
  invalid field) and, since its row is hidden, a notice above the form names it (`notice.hidden_secret_invalid`, with
  `%field%` = its label and `%message%` = the error). Host code should read a provider's secret only while that
  provider is selected: with `keep_typed`, secrets of non-selected providers are stored too (sealed on export, named
  but never valued in `SettingsChangedEvent`).
- Locked rows (1.17 `web_ui.reveal_in_input`) that are hidden: a value typed into a hidden row holding a stored secret
  without its "Replace the stored value" box is refused exactly as on a visible row (1.18.1): HTTP 422, the error
  "Tick “Replace the stored value” to change it." on that row, nothing saved, in both modes, and the
  `notice.hidden_secret_locked` notice above the form names the hidden row and says to show it and tick Replace. With Replace ticked the mode above
  decides (`drop` ignores the value, `keep_typed` saves it); "clear" still deletes.
- Notice while dropped (1.9): `web_ui.hidden_secrets_notice: true` adds a notice above the form of every section that
  has a provider-dependent secret and drops hidden secrets ("Secrets typed for a provider that is not selected are not
  saved…", key `notice.hidden_secrets_dropped` of the `NowoInstanceSettingsBundle` domain; override the text in your
  translations, e.g. `translations/NowoInstanceSettingsBundle.en.yaml`). It renders like the section notices
  (`data-testid="instance-settings-notice"`), after them; no template override. A section-specific text can still
  come from `SettingsSectionNoticesInterface::getNotices()`.
- Notices: compute required-field notices for the active provider only (`SettingField::isVisibleFor()` with the
  stored values).
- `InstanceSettings::save()` (API), imports, exports and the seed store every given field; `required` is not enforced
  on a field hidden for the normalized saved values merged over the stored ones.

### Colour fields (1.12)

```php
yield SettingField::color('accent', '#1d4ed8', 'brand.accent', 'brand.accent_help');

// The preset follows another field of the section (a choice, a bool as '1' / ''):
yield SettingField::color('link', label: 'brand.link')
    ->withPresetFrom('theme', ['light' => '#1d4ed8', 'dark' => '#93c5fd']);
```

- **Value**: `#rrggbb`, stored lower-cased; anything else is refused (`This value is not a #rrggbb colour.`). Read it
  with `get()` / `getString()`. A colour field cannot be secret.
- **Preset**: null (nothing stored) follows the preset colour: the colour `withPresetFrom()` maps to the current value
  of the source field, else the default. A save (form, `save()`, import, seed) of a colour equal to the preset stores
  null, so changing the default or the source later still reaches untouched instances. `$field->presetColor($values)`
  gives the preset for section values; `get()` returns the default when nothing is stored (with `withPresetFrom()`,
  resolve the colour yourself from the source value, e.g. with `presetColor($settings->getSection(...))`).
  The admin form shows a colour that is not stored as empty (never its default) and a stored colour as stored, so an
  untouched re-submit never deletes a stored colour, even one equal to the default. `seed-from-fallbacks` skips a
  fallback colour equal to its preset, resolved against the stored source value, else the source fallback, else the
  default.
- **Form**: the hex text input is the submitted value (`name="settings_section[accent]"`, placeholder = the preset);
  next to it a native swatch (`<input type="color">`, no `name`: never posted, labelled by the row label, described
  by the help) and a **Use the preset colour** button (`color.reset`, UiKit `btn_secondary` + `btn_sm`, described
  by the row label so each button names its field) that empties the hex input. A bare `ColorType` cannot be empty (a browser always posts `#000000`), which is why the swatch only
  mirrors the hex input: picking a colour writes it into the hex input; typing a valid hex updates the swatch; an
  empty hex shows the preset in the swatch (and follows a change of the source field).
- **Without JavaScript** the swatch and the button stay `hidden`; the hex input works alone (type a colour, or empty it
  to follow the preset).
- **Assets**: `bundles/nowoinstancesettings/js/nowo-instance-settings-color.js` (plain, deferred, idempotent, binds by
  delegation; `window.NowoInstanceSettingsColor.init(root)` for forms inserted later) and
  `bundles/nowoinstancesettings/css/nowo-instance-settings.css` (class selectors only, in UiKit's layer `nowo-ui`
  since 1.13, or `nowo-instance-settings.unlayered.css` with `web_ui.unlayered_styles: true`; UiKit tokens
  `--nowo-ui-border`, `--nowo-ui-radius`, `--nowo-ui-surface`, `--nowo-ui-focus-ring-color`, `--nowo-ui-muted`). Run
  `assets:install`. The section page loads them only when the form has a colour row, with the request `csp_nonce`
  attribute; no inline script, handler or style, so a strict CSP (`script-src 'self'` or nonces) needs nothing else.
  Host templates: `{{ include('@NowoInstanceSettingsBundle/settings/_color_assets.html.twig') }}` and the form theme
  `@NowoInstanceSettingsBundle/Form/color.html.twig` (added automatically to the bundle's section page).
- **Style hooks**: `.nowo-instance-settings-color` (with `data-state="preset|custom|invalid"` once the script runs),
  `.nowo-instance-settings-color__swatch`, `.nowo-instance-settings-color__reset`.

Existing `SettingField::string()` + `Regex` colour fields keep working unchanged; see
[UPGRADING](UPGRADING.md#to-1120) to switch them.

### Field groups and subtabs (1.14)

A long section can split its form into groups, shown as UiKit subtabs with `web_ui.section_layout: tabs` (default
`stacked`: one column, as before). Declare the groups with the optional `SettingsSectionGroupsInterface` (a separate
interface: sections without it keep compiling):

```php
use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingsGroup;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionGroupsInterface;

final class SmsSection extends AbstractSettingsSection implements SettingsSectionGroupsInterface
{
    public function getName(): string { return 'sms'; }

    public function getFields(): iterable
    {
        yield SettingField::choice('provider', ['sms.twilio' => 'twilio', 'sms.vonage' => 'vonage'], 'twilio', 'sms.provider');
        yield SettingField::string('sender', null, 'sms.sender')->withGroup('general');
        yield SettingField::secret('api_key', 'sms.api_key');
        yield SettingField::url('endpoint', null, 'sms.endpoint')->withGroup('credentials.remote');
        yield SettingField::int('retries', 3, 'sms.retries');
    }

    public function getGroups(): iterable
    {
        yield new SettingsGroup('general', fields: ['provider'], fieldGroups: ['general']); // label sms.group.general
        yield new SettingsGroup('credentials', 'sms.credentials_tab', fields: ['api_key'], fieldGroups: ['credentials']);
        yield new SettingsGroup('advanced', rest: true);                                  // every other field
    }
}
```

- **`SettingsGroup`**: `code` (`?settings_group=<code>`, lower snake case segments, unique in the section; never rename a
  published one), `label` (translation key in the section domain; null = `<section>.group.<code>`), `fields` (field
  names), `fieldGroups` (1.5 form groups: the exact group or any group below it, `credentials` claims
  `credentials.remote`), `rest` (takes the fields no other group claims), `translationDomain` (null = the section
  domain).
- **Assignment**: each field goes to the first group listing its name, else the first group claiming its form group,
  else the `rest` group, else an automatic "Other" group (`group.other`, bundle domain). Fields keep the section's order
  inside a group. Empty groups are not shown; with fewer than two groups the page stays stacked. A duplicate code or a
  group listing an unknown field, or more than one `rest` group, throws a `LogicException` when the section definitions
  load (every layout).
- **Without the interface** the 1.5 form groups are the tabs: one per distinct `withGroup()` value, in the order of its
  first field, labelled `<section>.group.<group>` (e.g. `sms.group.credentials.remote`).
- **One form**: Save saves every group. Inactive panels are only hidden, so every field is submitted (file inputs too);
  secrets keep "blank = keep" and the explicit "clear", provider-dependent rows (`visible_when`) work inside panels.
- **URL**: the open tab is `?settings_group=<code>` (link to a tab, e.g.
  `/admin/settings/sections/sms?settings_group=credentials`; rename the parameter with `web_ui.section_group_parameter`
  or `SectionEmbedOptions::withGroupParameter()`, a host `?group=` is never touched); the
  redirect after a save keeps it. After a failed save the first tab with an error opens; each tab with errors shows a
  badge with the count.
- **Markup and assets**: `settings/_section_form_tabs.html.twig` with UiKit's in-page tabs runtime (`nowo-ui-tabs.js`,
  part of UiKit's default scripts: WAI-ARIA keyboard, `aria-controls` / `aria-selected`; without JavaScript every
  group is a visible fieldset) and `bundles/nowoinstancesettings/js/nowo-instance-settings-tabs.js` (keeps
  `?settings_group=` in the URL, reading the name from `data-nowo-instance-settings-group-parameter`; run
  `assets:install`). Without `nowo-ui-tabs.js` the page falls back to the stacked fieldsets. To change the tabs form,
  override `settings/_section_form_tabs.html.twig` (UiKit's `section_form` partial is only used by the stacked
  layout). `section_groups` is a reserved template variable. Hooks: `[data-nowo-instance-settings-tabs]` (root,
  `id="nowo-instance-settings-<section>-groups"`), `[data-nowo-instance-settings-group-tab="<code>"]`,
  `[data-nowo-instance-settings-group-panel="<code>"]`, `data-invalid` on tabs / panels with errors. Theme slots:
  UiKit's `locale_tabs_nav`, `tab`, `tab_active`, `tab_panel`.
- The bundle's own sections: `brand` (Identity, Logos, Extra images, Advanced) and `appearance` (Theme, Light colours,
  Dark colours, Shape).

### Testing the stored values (1.18)

A section — or one field group of it, such as the Google and Microsoft subtabs of a calendar OAuth section — can have a
**Test** button beside **Save**. Test checks that the **stored** values really connect (what Save wrote, never what is
typed in the form). Save stays fully independent: it is never blocked and never waits for a test. While the form has
unsaved changes the page says so ("Test uses the stored values: save first to test your changes") without disabling
anything.

Write a tester: implement `SectionTest\SettingsSectionTesterInterface` and register it with the
`#[AsSettingsTester]` attribute (autoconfiguration). At most one tester per section and group.

```php
use Nowo\InstanceSettingsBundle\Attribute\AsSettingsTester;
use Nowo\InstanceSettingsBundle\SectionTest\SectionTestContext;
use Nowo\InstanceSettingsBundle\SectionTest\SettingsSectionTesterInterface;
use Nowo\InstanceSettingsBundle\SectionTest\TestCheck;
use Nowo\InstanceSettingsBundle\SectionTest\TestReport;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Checks the stored Google OAuth client against Google's token endpoint. An authorization code that cannot exist is
 * sent on purpose: Google answers 401 "invalid_client" when the client id / secret are wrong, and 400 "invalid_grant"
 * once it accepted them — no user, no token and no consent screen involved.
 */
#[AsSettingsTester(section: 'calendar_oauth', group: 'google')]
final readonly class GoogleOAuthTester implements SettingsSectionTesterInterface
{
    public function __construct(private HttpClientInterface $http) {}

    public function test(SectionTestContext $context): TestReport
    {
        $clientId = $context->string('google_client_id');
        $secret   = $context->secret('google_client_secret');     // decrypted for this call only: a local variable
        if ($clientId === null || $secret === null) {
            return TestReport::of(TestCheck::skipped('calendar_oauth.test.google.token', 'calendar_oauth.test.hint.not_configured'));
        }

        try {
            // A fixed provider host, never one read from an editable field; timeout / max_duration = the budget, no redirects.
            $response = $this->http->request('POST', 'https://oauth2.googleapis.com/token', $context->httpOptions() + [
                'body' => ['grant_type' => 'authorization_code', 'code' => 'nowo-connection-test', 'redirect_uri' => 'https://example.invalid/', 'client_id' => $clientId, 'client_secret' => $secret],
            ]);
            $status = $response->getStatusCode();
            $error  = $response->toArray(false)['error'] ?? null;  // Google's error code ("invalid_client"), never the body
        } catch (TransportExceptionInterface) {
            // Never put $e->getMessage() in a check: it is not a translation key and may echo the request.
            return TestReport::of(TestCheck::fail('calendar_oauth.test.google.token', 'calendar_oauth.test.hint.unreachable', ['%host%' => 'oauth2.googleapis.com']));
        }

        return TestReport::of(match (true) {
            $status === 400 && $error === 'invalid_grant' => TestCheck::ok('calendar_oauth.test.google.token', 'calendar_oauth.test.hint.client_accepted'),
            $status === 401                               => TestCheck::fail('calendar_oauth.test.google.token', 'calendar_oauth.test.hint.client_rejected'),
            default                                       => TestCheck::fail('calendar_oauth.test.google.token', 'calendar_oauth.test.hint.http_status', ['%status%' => $status]),
        });
    }
}
```

```yaml
# translations/app.en.yaml (the section's translation domain)
calendar_oauth:
  test:
    google:
      token: Google token endpoint
    hint:
      not_configured: Save a client ID and a client secret first.
      unreachable: '%host% could not be reached.'
      client_accepted: Google accepted the client ID and secret.
      client_rejected: Google rejected the client ID or secret.
      http_status: 'Unexpected answer (HTTP %status%).'
```

- **`#[AsSettingsTester(section: 'calendar_oauth')]`** tests the whole section (button beside Save on every subtab);
  **`group: 'google'`** tests one field group (its button is shown only while that subtab is open, or with the group's
  name in the stacked layout). The section must be registered and the group must be one of its resolved field groups
  (declared groups, or one per 1.5 form group, two or more): anything else fails closed with a `LogicException` naming
  the tester on first use. A tag without a valid section, an invalid group code, a service that does not implement
  the interface or two testers for the same section and group fail the container build.
- **`SectionTestContext`** (framework-free): `section`, `group` (null = section test), `fields()`, `groupFields()` (the
  resolved fields of the group, every field for a section test), `value()` / `string()` (effective stored plain value:
  stored, else the default), `secret()` / `hasSecret()` (decrypted on demand, one field per call) and
  `timeBudgetSeconds()`. It reads through the bundle's store and closes when your `test()` returns: every read after
  that throws, so keeping the context gives you nothing.
- **`TestReport`** holds up to 20 `TestCheck`s; its `status` is `fail` when a check failed, `ok` when one passed and none
  failed, else `skipped`. **`TestCheck::ok|fail|skipped(labelKey, hintKey, hintParams, domain)`**: label and hint are
  **translation keys** (letters, digits, `_ . -`, no spaces) in the section's domain (or `domain`), parameters are up
  to 10 scalars (strings cut at 200 characters). A sentence instead of a key throws, and the bundle shows a failed
  check instead.
- **Never a value — a best-effort guard, not a guarantee.** Before the report is shown, stored or logged, the bundle
  compares every key and parameter, the translated label and hint, the summary line and the debug line of a throwing
  tester with every stored secret **of the tested section**: the raw value, its common encodings (base64 and base64url
  at any alignment, so a Basic `client:secret` header too; hex; URL and form encoding; JSON escaping; reversed), case
  ignored, the whole value or any slice of 6 characters or more (a secret shorter than 6 characters only as the whole
  text). A hit parameter becomes `[redacted]`, a hit key or text turns the check into a generic "details hidden"
  check, and a warning names the section and the number of hits. It catches accidental echoes, not a determined tester,
  and it does not know other sections' secrets, `.env` values or tokens fetched during the test. **Never put a
  secret, a part of one or anything derived from one in a parameter**: use fixed codes, HTTP statuses and fixed host
  names only. A tester that throws (anything, `Error` included) gives one failed check with a generic hint; the
  exception class and its message — redacted the same way — are logged at `debug` only, never shown.
- **Time budget**: `SettingsSectionTesterInterface::TIME_BUDGET_SECONDS` (10). The bundle cannot interrupt PHP code: a
  tester waiting on the network holds its PHP / FrankenPHP worker until its own client gives up (`max_execution_time`
  does not count that wait on Linux), and the bundle only logs a tester that ran over (`warning`, section, group and
  seconds). Pass `$context->httpOptions()` (`timeout` and `max_duration` = the budget, `max_redirects` = 0) to every
  request, or the budget to any other client.
- **Fixed provider hosts.** Call the provider's own fixed endpoints only. Never send stored credentials to a host or
  URL read from an editable field (or follow a redirect to one) without an allow-list: an editor of the section could
  otherwise point it at their own server, save, and press Test.
- **Stateless** (FrankenPHP worker mode with `kernel.reset` off): never keep a value, token or response in a
  property; the tester is a shared service.
- **Endpoint** (owned by the bundle): `POST <path_prefix>/sections/<section>/test` with the section form's CSRF token
  (`_token`) and `group` for a group tester, mounted only once a tester is registered (route
  `InstanceSettingsRoutes::TEST`). Checks: the UI gate and the section's area (and `security.test_roles` when set),
  a tester for exactly that section and group (else 404), the CSRF token (else 403), the rate limit (429,
  `security.test_rate_limiter`, else 10 tests per actor per 10 minutes) and one test at a time per section and actor
  (409). The answer is the translated report (`no-store`); a refusal is `{"error": "rate_limited"|"busy", "message"}`.
- **Last report**: status, time, actor (user identifier, shown to everyone who may test the section) and the
  redacted checks are stored per section / group in the settings table under the reserved section
  `_section_test_report` (no new table, no migration) and shown under the button. Exports, seeds, the settings reads
  and `SettingRowReaderInterface::findAllRows()` never include the `_section_test_*` rows.
- **Dates for people (1.24)**: the time of the summary goes through UiKit's `DateFormatterInterface` (kind `datetime`
  with the zone, in the application's time zone); without a host formatter UiKit's default prints the same
  `2026-11-27 16:14 UTC` as before. The answer carries that text as `time` and the instant as `testedAt` (ISO-8601):
  `summaryParts` gives the summary before and after the time, so the page and the script print that same text as
  `<time datetime="…" title="…">…</time>` at exactly its place (the script with `textContent`), never formatting it
  again. The expiry row and the expiry notice of an expiring secret format their day the
  same way (kind `date`). To show your people's own date order, clock and zone, alias the interface to your formatter:

  ```yaml
  services:
      Nowo\UiKitBundle\Date\DateFormatterInterface: '@App\Format\ReaderDateFormatter'
  ```

- **`Event\SettingsTestedEvent`** (`section`, `group`, `status`, `actor`, `testedAt`) is dispatched after every test,
  and an `info` line `Instance settings: section tested` is logged — names and status only.
- **Page**: `settings/_section_test.html.twig` (reserved variable `section_test`, `Ui\SectionTestControls`) and
  `bundles/nowoinstancesettings/js/nowo-instance-settings-test.js` (run `assets:install`): the script moves the
  buttons beside Save, shows the results in a polite `aria-live` region per button (`textContent` only), and clears
  results, the hint and any call in flight on `turbo:before-cache` and `pagehide`. Without JavaScript nothing is shown.
  Hooks: `[data-nowo-instance-settings-test-root]`, `[data-nowo-instance-settings-test-button][data-group]`,
  `[data-nowo-instance-settings-test-result]`, `[data-nowo-instance-settings-test-dirty]`; status classes use UiKit
  tokens (`--nowo-ui-success-*`, `--nowo-ui-danger-*`, `--nowo-ui-warning-*`). A host section template includes the
  partial the same way as the reveal partial.
- **Without a tester nothing changes**: no button, no script, no route, byte-identical pages.

### Reading the values in the contributing bundle

Inject `Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface` (public alias) and read `<section>.<field>` keys. Keep the read **inside the call that needs it** (not in a constructor): values are memoized per request, so reading on every use is cheap and always current.

```php
final class ConfiguredMailerDsn
{
    public function __construct(private InstanceSettingsInterface $settings, private string $fallbackDsn) {}

    public function dsn(): string
    {
        return $this->settings->getSecret('mailer.dsn') ?? $this->fallbackDsn;   // env fallback when nothing is stored
    }
}
```

### Reacting to changes

`Nowo\InstanceSettingsBundle\Event\SettingsChangedEvent` is dispatched after a save that changed something (admin form, import, or code). It carries `section`, `changedFields`, `secretFields` and `origin` (`form`, `import`, `api`), and since 1.25 the change set `changes` (plain values from / to; secrets only as changed).

Since 1.10 it is dispatched only once the write is **committed**: right after the save when no transaction is open (as before), or after the outermost commit of a transaction you opened around `save()` (or of an import / a seed run inside one) on the bundle's connection. A rollback, of the transaction or of a savepoint that encloses the call, drops it. Since 1.11.1 a committed event is never dispatched from inside the commit (DBAL still reports the transaction there): it goes out at the next point where no transaction is open — the next settings event, a Doctrine `postFlush`, the end of the request / console command / Messenger message, or `SettingsPendingEventsInterface::dispatchPending()` right after your commit — so a listener that writes (an audit row flushed on your manager) commits its own work normally. A listener that throws during such a deferred dispatch is logged (`error`, event and exception class) instead of failing the commit that already happened; an immediate dispatch still propagates the exception.

```php
#[AsEventListener]
public function onSettingsChanged(SettingsChangedEvent $event): void
{
    if ($event->section === 'mailer') {
        $this->transportCache->reset();     // e.g. drop a transport built from the old DSN
    }
}
```

#### The change set (`changes`, 1.25)

Since 1.25 a save also fills `SettingsChangedEvent::$changes`: what changed, as a plain array an audit log can store as
is (`{field: entry}`, the common change-set shape: no dependency on any audit package). The bundle builds it from the
field definitions, so a listener never keeps its own list of the secret fields of each section:

| Field | Entry |
| --- | --- |
| Plain field | `{"from": …, "to": …}`: the value as the form shows it (the stored value, else the default; a colour lower-cased; an image field as the SHA-256 of its file, `null` for none) |
| Secret field (`SettingField::secret()`) | `{"changed": true}` only: never the value, a hash or a length |
| Long text (`SettingField::text()`) or any string over 500 characters | `{"changed": true, "from_len": …, "to_len": …}` (characters; `null` when there was no text) |
| Field cut by the 16 KB cap | `{"changed": true, "truncated": true}`; fields that do not fit even so are left out and `_truncated` is `true` |

A field whose shown value did not change (a default stored explicitly) is absent. A field is also masked when its
stored row still holds a secret (a field switched from secret to plain in code, or an encrypted value), and when it is
registered as a secret runtime setting (its value may come from the environment). As a guard (the same rule as the common
change set), a plain field whose name contains `password`, `passwd`, `secret`, `token`, `key`, `dsn` or `credential`
(`SettingsChanges::SECRET_NAME_PATTERN`) is masked too, and so is a URL field whose old or new value carries
credentials (`https://user:pass@host`): define real secrets with `SettingField::secret()`. Plain values (an address, a
contact e-mail) are stored in the audit log as they are; erase them through the audit log's own redaction. Secret values never enter the
snapshots the set is built from; the before values are the rows the save already reads under its lock (no extra
query). Events built without a save (seeds) carry an empty `changes`.

```php
#[AsEventListener]
public function onSettingsChanged(SettingsChangedEvent $event): void
{
    // ['from' => ['from' => 'noreply@example.test', 'to' => 'ops@example.test'], 'dsn' => ['changed' => true]]
    $this->actionLog->record('settings.changed', $event->section, $event->changes);
}
```

`Nowo\InstanceSettingsBundle\Event\SettingsChanges::build()` (static, stateless) builds the same shape for a host that
writes settings by other means.

### Rules for bundle authors

1. **Own your section name** and namespace your translation domain (`NowoMailKitBundle`); never write into another bundle's section.
2. **Do not depend on another kit**: a mailer bundle and an SMS bundle each depend on `nowo-tech/instance-settings-bundle` only.
3. **Secrets only through `SettingField::secret()`** and `getSecret()`; never log or render them, never put them in non-secret fields.
4. **Defaults are your public contract**; changing a default changes the value of every instance that never saved one.
5. **Optional dependency**: a bundle that wants to work without this bundle registers its section only when `interface_exists(SettingsSectionInterface::class)` and falls back to its own configuration (env / YAML) otherwise.
6. **Renaming a field or a section** orphans stored rows (they are ignored); ship a migration that renames the rows (`UPDATE instance_setting_value SET name = 'new' WHERE section = 'x' AND name = 'old'`).

### Example: mailer section (MailKit)

```php
final class MailerSettingsSection extends AbstractSettingsSection implements SettingsSectionActionsInterface
{
    public function getName(): string { return 'mailer'; }
    public function getTranslationDomain(): string { return 'NowoMailKitBundle'; }
    public function getIntro(): ?string { return 'settings.mailer.intro'; }

    public function getFields(): iterable
    {
        yield SettingField::secret('dsn', 'settings.mailer.dsn', 'settings.mailer.dsn_help');           // smtp://… / resend+api://…
        yield SettingField::email('from', 'noreply@example.test', 'settings.mailer.from', required: true);
        yield SettingField::string('from_name', null, 'settings.mailer.from_name');
        yield SettingField::email('test_recipient', null, 'settings.mailer.test_recipient');
    }

    public function getActions(SectionActionContext $context): iterable { /* POST "Send a test e-mail" with a named CSRF FormView */ }
}
```

The kit reads `getSecret('mailer.dsn')` (falling back to `MAILER_DSN`) in a `MailerInterface` decorator, validates DSNs with a field constraint, and resets its transport on `SettingsChangedEvent` for `mailer`.

### Example: SMS provider section (SmsKit)

```php
final class SmsSettingsSection extends AbstractSettingsSection
{
    public function getName(): string { return 'sms'; }
    public function getTranslationDomain(): string { return 'NowoSmsKitBundle'; }

    public function getFields(): iterable
    {
        yield SettingField::choice('provider', ['settings.sms.null' => 'null', 'settings.sms.twilio' => 'twilio', 'settings.sms.bridge' => 'sms_bridge'], 'null', 'settings.sms.provider', required: true);
        yield SettingField::string('sender', null, 'settings.sms.sender');
        yield SettingField::string('account_sid', null, 'settings.sms.account_sid');
        yield SettingField::secret('auth_token', 'settings.sms.auth_token');
        yield SettingField::url('bridge_url', null, 'settings.sms.bridge_url');
        yield SettingField::secret('bridge_api_key', 'settings.sms.bridge_api_key');
    }
}
```

The provider registry of the kit picks the provider from `getString('sms.provider')` and the credentials from `getSecret()`. Provider credentials travel between instances only sealed (see [Secrets](#secrets)).

### Example: settings-backed Mercure hub

A Mercure hub configured from the admin UI is one more section; the publisher reads it per request with an env fallback:

```php
yield SettingField::bool('enabled', false, 'settings.mercure.enabled');
yield SettingField::secret('url', 'settings.mercure.url', type: SettingType::Url);          // internal publish URL
yield SettingField::secret('public_url', 'settings.mercure.public_url', type: SettingType::Url);
yield SettingField::secret('jwt_secret', 'settings.mercure.jwt_secret');
```

The hub factory builds a `Hub` from `getSecret('mercure.url') ?? $_ENV['MERCURE_URL']`, guards the URL against SSRF (private ranges refused unless allowed) before publishing, and is reset on `SettingsChangedEvent` for `mercure`. The bundle does not ship this factory: it belongs to a Mercure kit (or the host).

## Reading settings

```php
$settings->get('site.page_size');        // bool|float|int|string|null — stored value, else default
$settings->getString('mailer.from');     // ?string (LogicException for another type)
$settings->getInt('site.page_size');     // ?int
$settings->getFloat('shop.vat_rate');    // ?float (ints widen)
$settings->getBool('site.maintenance');  // bool (null = false)
$settings->getSection('site');           // ['name' => …, 'page_size' => …] — secrets left out
$settings->isOverridden('site.name');    // a value is stored (not the default)
$settings->getSecret('mailer.dsn');      // ?string, decrypted
$settings->hasSecret('mailer.dsn');      // bool
```

Unknown keys throw `UnknownSettingException`; `get()` on a secret field and `getSecret()` on a plain field throw `LogicException`. A stored value whose type no longer matches the field (the field type changed in code) is ignored and the default applies.

Twig: `{{ instance_setting('site.name') }}` (plain fields only; secrets are refused).

**Caching.** The first read of a request loads every row with **one** query; the map is memoized for the current main request (a new main request always reloads, even without `kernel.reset`), cleared by `kernel.reset` (Messenger workers reset between messages) and after every save. There is no cross-request cache: a change made in one worker is seen by every worker on its next request.

## Writing settings from code

```php
$changed = $settings->save('site', ['name' => 'Acme Ops', 'page_size' => '40', 'footer' => null]);
// ['name', 'page_size', 'footer'] — '40' normalized to 40; null removed the stored footer (default applies again)
```

`save()` validates every value first (types, `required`, built-in e-mail / URL / choice checks, field constraints) and throws `InvalidSettingValueException` (`violations`: field => messages) without writing anything when one fails. Then it upserts the changed rows with one flush, clears the memo, logs the section and field names and dispatches `SettingsChangedEvent`. Unchanged values are not written.

For **secret** fields: a non-empty string replaces the secret, `null` or `''` removes it, a missing key keeps it.

## Secrets

- Stored in `instance_setting_value.secret_value`, an `#[Encrypted]` column: DoctrineEncryptBundle encrypts it on flush and decrypts it on load with its **default profile** (Halite by default). The bundle refuses to compile when `NowoDoctrineEncryptBundle` is not registered.
- Key rotation and bulk encryption use the DoctrineEncrypt commands (`doctrine:encrypt:rotate-keys`, `doctrine:encrypt:status`); the settings table is covered like any `#[Encrypted]` entity.
- The admin form never receives the secret: it only knows whether one is stored ("Saved: ••••. Leave blank to keep it."), a blank field keeps it, the "Remove the saved value" checkbox clears it.
- A secret can be made **revealable** (1.15, owner decision of 2026-11-13): `SettingField::secret('client_secret', 'oauth.client_secret', revealable: true)` adds an explicit **Reveal** button to that row for a user holding `security.reveal_roles` (`ROLE_DEVELOPER` by default), which fetches the stored value from the reveal endpoint, one field per call, and audits it (`Event\SecretRevealedEvent`: field, actor, time — never the value). It is **off by default, per field**: turn it on for a credential an admin must read elsewhere, never for an encryption or signing key, and read the trade-off in [CONFIGURATION](CONFIGURATION.md#revealing-a-stored-secret-115) before you do. Every other secret stays write-only. With `web_ui.reveal_on_toggle` (1.16) the PasswordToggle eye runs the same reveal, and with `web_ui.reveal_in_input` (1.17) every stored secret is **locked** for every editor: read-only, the eye shows it in the input itself, "Replace the stored value" is needed to type a new one, and the server refuses a value posted without it ([CONFIGURATION](CONFIGURATION.md#locked-stored-secrets-reveal-in-the-input-117)).
- Exports contain secrets only on request and only **sealed** (`enc:v2:<base64>` of the DoctrineEncrypt ciphertext of the value bound to `<schema>|<section>.<field>`): an instance holding the same key imports them into the same field, any other instance refuses the file (`failed_unseal_secret`) and a value moved to another field is refused (`secret_context_mismatch`). Set `portability.sealed_secrets: false` to keep secrets on the instance.

Since 1.29 the boxes of a secret stay with it: the input, "Remove the stored value", "Replace the stored value" (a locked
secret, `web_ui.reveal_in_input`) and the expiry date (`expires: true`) are one group, which takes one cell of a form
laid out in columns. The submitted names do not change. A secret with neither Replace nor an expiry date is drawn as before.

### Expiring secrets (1.17)

An API key, a certificate password or an OAuth client secret that expires on a known day can carry its **expiry date**
(host application request, owner decision D-20261114-09). Opt-in, per field, and off by default:

```yaml
# config/packages/nowo_instance_settings.yaml
nowo_instance_settings:
    expiring_secrets:
        enabled: true            # maps instance_setting_secret_expiry: add the migration (UPGRADING)
        # thresholds: [30, 7, 1, 0]
        # warning_days: 30
        # timezone: Europe/Madrid
```

```php
yield SettingField::secret('api_key', 'sms.api_key', expires: true);
yield SettingField::secret('client_secret', 'oauth.client_secret', revealable: true, expires: true);
```

**What the admin sees.** A date row ("Expiry date", date only) right after the secret row, prefilled with the stored
date. From `warning_days` before the date, and once it has passed, a warning above the section form ("“API key” expires
on 2027-01-31 (in 12 day(s)).") and as the help text of the date row; the row carries
`data-nowo-instance-settings-expiry="expiring|expired"` for host styling. Labels are translated and escaped like every
other text of the page. The date is not a secret: it is shown, exported and logged as a date; the secret itself keeps
every 1.15 – 1.16 rule (never rendered back, reveal only through the audited endpoint, `reveal_on_toggle`, Turbo cache
clearing), and never goes into the date row, the warning, the read port, the events or the logs.

**The save rule** (explicit, also for `save()` from code and imports):

| Save | Stored date afterwards |
| --- | --- |
| a **new secret**, no date given | **cleared** (the old date belonged to the old secret) |
| a **new secret** with a date | the given date |
| the secret **removed** | removed |
| the secret kept, a date given | the given date (`null` / `''` removes it); refused with a violation when no secret is stored |
| the same secret again | unchanged |

In the admin form a date counts as "given" only when the user changed it: rotate a key and leave the date as it was,
and the date is cleared; type the new date together with the new key to keep a date. From code, pass the date under
the companion key `<field>:expires_on` (`SettingField::expiryKey('api_key')`), as a `YYYY-MM-DD` string or a
`DateTimeInterface` (its own calendar date):

```php
$settings->save('sms', ['api_key' => $newKey, 'api_key:expires_on' => '2027-01-31']);
$settings->save('sms', ['api_key:expires_on' => '2027-06-30']);   // renew the date of the stored key
```

`save()` returns `api_key:expires_on` among the changed keys; a date-only change dispatches no `SettingsChangedEvent`
(the secret did not change).

**Reading the dates** — the read port `Expiry\ExpiringSecretSourceInterface` (framework-free):

```php
/** @return list<ExpiringSecret> section, field, label, translationDomain, expiresOn, daysLeft; never the secret */
$due = $source->expiringWithin(30, new DateTimeImmutable('today', new DateTimeZone('Europe/Madrid')));
```

It lists the declared expiring fields that hold a secret and a date due within the window (expired ones included),
soonest first. `$today` counts by its calendar date in its own zone.

**Reminders.** Schedule `nowo:instance-settings:check-expiring-secrets` daily. For every expiring secret it dispatches
`Event\SecretExpiryThresholdReachedEvent` once per threshold (`expiring_secrets.thresholds`, default 30, 7, 1 and 0
days before the date) per expiry date: the last announced threshold is stored next to the date, so a restart, another
worker or a second run the same day sends nothing twice, and a new date (a renewed key) starts over. When several
thresholds are crossed at once (the first run, a job that did not run for a while) only the smallest is announced. A
listener that throws makes the command exit with code 1 and that reminder is retried on the next run. The event holds
scalars only: `section`, `field`, `label` (translation key), `translationDomain`, `expiresOn` (`YYYY-MM-DD`),
`threshold`, `daysLeft` (negative once expired), plus `key()` and `isExpired()`. Delivery is at most once per
threshold: the threshold is recorded before the event is dispatched, so a process killed in between (OOM, timeout)
skips it (the next smaller threshold still fires); a listener that throws releases it for the next run, which then
re-runs every listener of that event.

Without the 1.21 notifier ([below](#default-expiry-notifier-121)) the bundle sends nothing itself: the host turns the event into its own reminders. The host application sends a bell
notification and an e-mail:

```php
use Nowo\InstanceSettingsBundle\Event\SecretExpiryThresholdReachedEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class SecretExpiryReminder
{
    public function __construct(
        private TranslatorInterface $translator,
        private BellNotifier $bell,         // the host's own services
        private ReminderMailer $mailer,
        private AdminRecipients $admins,
    ) {
    }

    public function __invoke(SecretExpiryThresholdReachedEvent $event): void
    {
        $field   = $this->translator->trans($event->label, [], $event->translationDomain);
        $subject = $event->isExpired()
            ? sprintf('%s expired on %s', $field, $event->expiresOn)
            : sprintf('%s expires on %s (in %d day(s))', $field, $event->expiresOn, $event->daysLeft);

        foreach ($this->admins->forSettings($event->section) as $admin) {
            $this->bell->notify($admin, $subject, ['route' => 'nowo_instance_settings_section', 'section' => $event->section]);
            $this->mailer->send($admin, $subject);   // escape $field in an HTML body: a label is host text
        }
    }
}
```

**Seeding, export and import.** A secret fallback can carry its date: `SettingFallback::secret('api_key', $value,
'2027-01-31')` stores it with the seeded secret (insert-only, like the secret). Exports carry the dates in clear under
`secret_expiry` (envelope version 3, only when a date is exported — which 1.4 – 1.16 then refuse as a whole, plain
settings included); an imported date is applied **only with its own secret**, sealed in the same file, and skipped
otherwise: it is never attached to the unrelated secret the target already stores (a production date on a staging
key). A secret written or deleted through `SettingRowWriterInterface`, or seeded from a fallback without a date, loses
the date row of the previous secret; set the new date with `save()` or `SecretExpiryStoreInterface::write()`. The seed file
(`nowo:instance-settings:seed`) never holds secrets, so it carries no dates.

### Default expiry notifier (1.21)

The 1.17 event leaves the reminders to the host. Since 1.21 the bundle can send them itself (KIT-88, from the Symfony
The host application re-audit): an e-mail and / or a bell notification to the people holding `notify.roles`, at `notify.days` before
the date, **once per secret, threshold and recipient**. Off by default; with it off nothing changes (no table, no
service).

```yaml
# config/packages/nowo_instance_settings.yaml
nowo_instance_settings:
    expiring_secrets:
        enabled: true
        notify:
            enabled: true                       # maps instance_setting_secret_expiry_notice: add the migration (UPGRADING)
            days: [30, 7, 1, 0]                 # each one of expiring_secrets.thresholds
            roles: [ROLE_MANAGER, ROLE_DEVELOPER]   # [] = security.access_roles
            recipient_provider: App\Settings\ExpiryRecipients
            # mail_template: '@NowoInstanceSettingsBundle/expiry/notice'   # + .html.twig / .txt.twig
            # mail_from: null                   # MailKit fills the sender from its settings
            # link_route: null                  # the section's settings page; gets the "section" parameter
            # fallback_link_route: null         # for recipients who cannot open the settings
            # channels: { mail: auto, notify_kit: auto }
```

**Recipients.** The bundle has no user model: the host lists its active users holding any of the roles, as
framework-free value objects. Read them on every call (worker mode):

```php
use Nowo\InstanceSettingsBundle\Expiry\Notify\ExpiryRecipient;
use Nowo\InstanceSettingsBundle\Expiry\Notify\ExpiryRecipientProviderInterface;

final readonly class ExpiryRecipients implements ExpiryRecipientProviderInterface
{
    public function __construct(private UserRepository $users)
    {
    }

    public function expiryRecipients(array $roles): iterable
    {
        foreach ($this->users->findActiveWithAnyRole($roles) as $user) {
            yield new ExpiryRecipient(
                id: (string) $user->getId(),           // stable: the reminder is sent once per id
                // null = no mail (the bell only); an address that is not RFC 5322 throws, so check it first
                email: ExpiryRecipient::isValidEmail($user->getEmail()) ? $user->getEmail() : null,
                locale: $user->getLocale(),             // the mail and the bell texts; null = default locale
                canOpenSettings: $user->hasRole('ROLE_DEVELOPER'),   // default false (fail closed) = fallback_link_route
            );
        }
    }
}
```

**Channels** (all optional bridges, like the brand and runtime-setting bridges: nothing is required by
`composer.json`):

| Channel | `auto` (default) | `on` | What is sent |
| --- | --- | --- | --- |
| `mail` | nowo-tech/mail-kit-bundle registered | symfony/mailer installed (set `mail_from` or a mailer-wide sender) | `MailExpiryNoticeChannel`: the HTML + text templates, through the application `MailerInterface` — MailKit's when it is installed (runtime DSN, sender, brand, sent-mail log) |
| `notify_kit` | nowo-tech/notify-kit-bundle (>= 0.1.1) registered | the same, or the build fails | `NotifyKitExpiryNoticeChannel`: one in-app notification per person, types `instance_settings.secret_expiring` / `instance_settings.secret_expired` (declared by `NotifyKitExpiryTypeProvider`, category `notify.notify_kit.category`), recipient type `notify.notify_kit.recipient_type` |
| host | any service implementing `Expiry\Notify\ExpiryNoticeChannelInterface` (autoconfigured) | — | whatever the host delivers: its own bell, an SMS, a chat message |

`off` turns a built-in channel off. The build fails when the notifier has no channel at all.

**Once, also under load.** Each reminder (secret, date, threshold, channel, recipient) is claimed in
`instance_setting_secret_expiry_notice` **before** it is sent: the primary key is a SHA-256 of those values, so a
second run, a parallel cron run on another server, a restarted worker or a retried run finds it taken and sends
nothing. A delivery that throws releases its claim, the other recipients still get theirs, and the notifier throws
`ExpiryNoticeFailedException`: the command exits with code 1, the threshold stays open, and the next run sends only the
missing reminders. Because the threshold stays open, that next run dispatches the event again to **every** listener
of `SecretExpiryThresholdReachedEvent`, not only to the notifier: a host listener next to it must be idempotent too.
A delivery that no retry can fix — an address the mailer refuses (`RfcComplianceException`), or any
`PermanentExpiryNoticeFailureException` a host channel throws — keeps its marker and is logged as a warning, never
retried. A release that fails after a failed delivery (the database went away) leaves that reminder marked and logs
it as lost (`critical`); the other recipients are still sent. A process killed between the claim and the send (OOM)
skips that one reminder (at most once, as for the 1.17 threshold). A new date (a renewed secret) starts over. Two
channels with the same `name()` are refused (a name identifies the markers of one channel).

**Build-time checks.** `mail_from` must be an address when the container is built; `link_route`,
`fallback_link_route` (and, for the default link, the bundle routes) and the template pair must exist when the cache is
warmed (`ExpiryNoticeConfigurationCheck`, a required cache warmer: `cache:clear` / `cache:warmup` fail on a typo).

**Retention.** The markers hold an opaque recipient id. Schedule
`nowo:instance-settings:purge-expiry-notices` (it deletes the markers of expiry dates more than
`notify.retention_days`, default 90, in the past; `--days=N` overrides it):

```cron
30 3 * * 0 cd /srv/app && php bin/console nowo:instance-settings:purge-expiry-notices --no-interaction
```

**What a mail contains.** The translated field label, the expiry date, the days left (or since), and the link built
with `link_route` (absolute; in a console run the host comes from `framework.router.default_uri`). Never the secret,
nor any part of it: the event carries none, and the templates receive only `credential` (the label), `expires_on`,
`days_left`, `days_ago`, `expired`, `threshold`, `link`, `locale` and `translation_domain`. The label is escaped in the
HTML part and line breaks are removed from the subject. Texts in the seven shipped locales (`secret_expiry_notice.*`
in the `NowoInstanceSettingsBundle` domain), in the recipient's locale.

**Templates.** Override `@NowoInstanceSettingsBundle/expiry/notice.html.twig` and `notice.txt.twig` in
`templates/bundles/NowoInstanceSettingsBundle/expiry/`, or point `notify.mail_template` at your own pair (without the
suffix). Do not add a secret to them.

**Running it.** The same daily command as 1.17 runs the notifier (it listens to `SecretExpiryThresholdReachedEvent`):

```cron
# crontab: every day at 08:00
0 8 * * * cd /srv/app && php bin/console nowo:instance-settings:check-expiring-secrets --no-interaction
```

or a Symfony Scheduler entry:

```php
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\RecurringMessage;

RecurringMessage::cron('0 8 * * *', new RunCommandMessage('nowo:instance-settings:check-expiring-secrets --no-interaction'));
```

Other listeners of the event keep working next to the notifier.

#### Example: the host application without `SecretExpiryReminder`

The host application's `App\Shared\Settings\Expiry\SecretExpiryReminder` (a bell notice and an e-mail to every active manager,
developer and administrator, developers linked to the section, managers to the start page) becomes configuration, a
recipient provider and — until the host application's inbox runs on NotifyKit — a small channel for its own inbox:

```yaml
# config/packages/nowo_instance_settings.yaml
nowo_instance_settings:
    expiring_secrets:
        enabled: true
        thresholds: [30, 7, 1, 0]
        warning_days: 30
        notify:
            enabled: true
            days: [30, 7, 1, 0]
            roles: [ROLE_MANAGER, ROLE_DEVELOPER]          # administrators hold ROLE_DEVELOPER
            recipient_provider: App\Shared\Settings\Expiry\ExpiryRecipients
            fallback_link_route: app_home_redirect         # managers cannot open Development
            channels: { mail: auto, notify_kit: auto }     # MailKit is installed: mail; NotifyKit once adopted
```

```php
namespace App\Shared\Settings\Expiry;

use App\Identity\Repository\UserRepository;
use App\Identity\Security\SystemRole;
use Nowo\InstanceSettingsBundle\Expiry\Notify\ExpiryRecipient;
use Nowo\InstanceSettingsBundle\Expiry\Notify\ExpiryRecipientProviderInterface;

final readonly class ExpiryRecipients implements ExpiryRecipientProviderInterface
{
    public function __construct(private UserRepository $users)
    {
    }

    public function expiryRecipients(array $roles): iterable
    {
        $byId = [];
        foreach ($roles as $role) {
            foreach ($this->users->findByPlatformRole(SystemRole::from($role)) as $user) {
                $byId[(int) $user->getId()] = $user;
            }
        }
        ksort($byId);
        foreach ($byId as $user) {
            $email = ExpiryRecipient::isValidEmail($user->getEmail()) ? $user->getEmail() : null;
            yield new ExpiryRecipient((string) $user->getId(), $email, $user->getPreferredLocale(), SystemRole::Developer->heldBy($user->getRoles()));
        }
    }
}
```

```php
namespace App\Shared\Settings\Expiry;

use App\Identity\Repository\UserRepository;
use App\Notifications\Inbox\NotificationInbox;
use App\Notifications\Inbox\NotificationType;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\InstanceSettingsBundle\Event\SecretExpiryThresholdReachedEvent;
use Nowo\InstanceSettingsBundle\Expiry\Notify\ExpiryNoticeChannelInterface;
use Nowo\InstanceSettingsBundle\Expiry\Notify\ExpiryNoticeLinks;
use Nowo\InstanceSettingsBundle\Expiry\Notify\ExpiryRecipient;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The host's own bell until the inbox runs on NotifyKit (then: delete this class, notify_kit: auto does it). */
final readonly class InboxExpiryChannel implements ExpiryNoticeChannelInterface
{
    public function __construct(
        private UserRepository $users,
        private NotificationInbox $inbox,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
        private ExpiryNoticeLinks $links,
    ) {
    }

    public function name(): string
    {
        return 'beacon_inbox';
    }

    public function supports(ExpiryRecipient $recipient): bool
    {
        return true;
    }

    public function send(SecretExpiryThresholdReachedEvent $event, ExpiryRecipient $recipient): void
    {
        $user = $this->users->find((int) $recipient->id) ?? throw new \RuntimeException('Unknown recipient.');
        $credential = $this->translator->trans($event->label, [], $event->translationDomain, $recipient->locale);
        $this->inbox->record(
            $user,
            $event->isExpired() ? NotificationType::SECRET_EXPIRED : NotificationType::SECRET_EXPIRING,
            null,
            null,
            'secret:' . $event->key() . ':' . $event->expiresOn . ':' . $event->threshold,
            $this->links->link($event, $recipient, false) ?? '/',
            ['target' => $credential . ' (' . $event->expiresOn . ')'],
        );
        $this->entityManager->flush();
    }
}
```

Then delete `SecretExpiryReminder`, and the `secret_expiring` / `secret_expired` rows of `EmailTemplateCatalog` once the
bundle mail (or an override of its templates with the host application's branded layout) replaces them. `MaintenanceSchedule` keeps
its `'0 8 * * *' => 'nowo:instance-settings:check-expiring-secrets --no-interaction'` entry unchanged; add
`'30 3 * * 0' => 'nowo:instance-settings:purge-expiry-notices --no-interaction'` for the marker retention.

## Image fields

Since 1.4 a field can hold a raster image (logo, icon, mascot): `SettingField::image()`. Image fields are **opt-in**:
set `nowo_instance_settings.files.enabled: true` (it maps the file table, see [UPGRADING](UPGRADING.md#to-160) for
the migration). Without it a section that declares an image field fails when the section definitions load (router
warm-up, first request), with a message naming the field.

```yaml
nowo_instance_settings:
    files:
        enabled: true
```

```php
yield SettingField::image('logo', 'brand.logo', maxWidth: 2400, maxHeight: 800, public: true);
yield SettingField::image('app_icon', 'brand.app_icon', minWidth: 512, minHeight: 512, square: true, variants: [512, 192, 180], public: true);
yield SettingField::image('id_scan', 'kyc.scan', types: ['image/jpeg'], maxBytes: 500_000); // private: section area only
```

| Argument | Default | Meaning |
| --- | --- | --- |
| `types` | PNG, WebP, JPEG | Accepted types, a subset of those three. SVG, GIF, ICO, BMP, TIFF, AVIF / HEIC and PDF are never accepted. |
| `maxBytes` | 1 MiB | Largest upload (ceiling 5 MiB). |
| `maxWidth` / `maxHeight` | 4096 | Largest dimensions (after the JPEG EXIF orientation). Every image is also capped at 4096 × 4096 pixels (16 777 216 px; a wider image must be shorter), within the memory budget. |
| `minWidth` / `minHeight` | 1 | Smallest dimensions. |
| `square` | `false` | Width and height within 2 % (nothing is cropped or padded). |
| `variants` | `[]` | Longest side of each PNG variant generated on upload (icons), never upscaled; at most 8. |
| `public` | `false` | Served to anonymous visitors (brand assets). Otherwise only users of the section's area may load it. |
| `required` | `false` | A stored image is required. |

Image fields cannot be secret, cannot declare a default (config default assets come with the `brand` section) and
cannot use or control `visible_when`. They need `ext-gd` with PNG, JPEG and WebP support: with `files.enabled: true`
the container refuses to compile without it.

**What happens to an upload.** The type is decided only from the content (magic bytes and `getimagesizefromstring()`
must agree; the client name and type are ignored), the dimensions are read from the header before anything is decoded
(pixel cap, field limits, memory budget), then the image is decoded and **re-encoded** with GD: PNG → PNG (alpha
kept), JPEG → JPEG q90 turned upright from its EXIF orientation, still WebP → WebP q90. EXIF / GPS / XMP / ICC and
anything appended to the file are dropped. Animated WebP is refused; an APNG keeps one frame.

**Storage.** The re-encoded file and its variants go to the table `<prefix>instance_setting_file`, bound to their
`(section, field)` and content-addressed by the SHA-256 of the re-encoded file; the setting stores the reference
`isf:<sha256>`. The same image uploaded twice is one row. `SettingFileStoreInterface` is the seam for another store.

**Reading.**

```php
$file = $settings->getFile('brand.logo');   // ?StoredSettingFile; get() / getString() return null for image fields
$file?->url();                               // /_settings-file/brand/logo/3f1c9a0b7e21.png
$file?->url(192);                            // PNG variant, or null when the field does not declare it
$file?->mimeType; $file?->width; $file?->height; $file?->byteSize; $file?->sha256;
```

```twig
{% set logo = instance_setting_file('brand.logo') %}
{% if logo %}<img src="{{ logo.url }}" width="{{ logo.width }}" height="{{ logo.height }}" alt="">{% endif %}
```

URLs are immutable (they carry the hash), so a new upload gets a new URL. Never inline the bytes of an upload into
HTML, SVG or PDF markup; use the URL, a `data:` URI of the raster or a CID attachment.

**Writing.**

- Admin form: a file input per image field (and "Remove the stored image" when one is stored), inside the section's
  CSRF form; the section's area role is required. An empty file input keeps the stored image.
- Code: `$settings->save('brand', ['logo' => ImageUpload::fromBytes($bytes)])` (or `ImageUpload::fromPath()`, or an
  `UploadedFile`); `null` removes the image; the current `isf:` reference keeps it. Any other value is refused: a field
  can only point to an image uploaded or imported into it.

**Serving.** Route `nowo_instance_settings_file`, `{files.path_prefix}/{section}/{field}/{hash12}[-{variant}].{ext}`,
`GET` / `HEAD`, outside the admin prefix, added only when a section declares an image field. Headers: stored type,
`X-Content-Type-Options: nosniff`, `Content-Disposition: inline`, `Content-Security-Policy: default-src 'none';
sandbox`, `ETag` (`If-None-Match` → 304 without reading the bytes), `Referrer-Policy: no-referrer`,
`X-Robots-Tag: noindex`; public fields `public, max-age=31536000, immutable` + `Cross-Origin-Resource-Policy:
cross-origin`, private fields `private, max-age=3600` + `same-origin`. An unknown section, field, hash, variant or
extension, and a private image the viewer may not open, all answer the same empty 404. A replaced image keeps
answering until it is purged. The body is read from the database whole (bounded by the field's `maxBytes`, at most
5 MiB) and sent; it is not streamed.

**Caching and CDNs.** Public URLs are immutable, so a CDN in front of `files.path_prefix` absorbs the traffic. The
controller ignores the query string (`?v=…` still answers 200 with the same body), so configure the CDN to **ignore the
query string in its cache key** for that prefix; otherwise random query strings bypass the cache. Withdrawing an image
(remove, then `purge-files`, with retention 0 for an immediate withdrawal) does not reach browsers or CDNs that cached
it as `immutable` for a year: **purge the URL from your CDN** too. On a stateful firewall, a request that carries a
session cookie may be turned `private` by Symfony's session listener; it is then not CDN-cached (harmless).

**Private images and the firewall.** Images of non-public fields check the section's area in the file controller,
which trusts the user only when a firewall matched the request. A firewall whose pattern does not cover
`files.path_prefix` (for example `^/admin` only) makes every private image a 404, even for admins: cover the file
prefix with the same firewall (context) as the admin UI and keep the `PUBLIC_ACCESS` `access_control` line for it.

**Replacing, removing, purging.** A replaced or removed image is marked orphaned (not deleted) in the same
transaction. Schedule the purge (daily is plenty):

```bash
php bin/console nowo:instance-settings:purge-files --dry-run
php bin/console nowo:instance-settings:purge-files
```

It first reconciles the orphan marks with the setting rows: an image that is referenced again (a restore, an import,
an earlier run that missed it) loses its mark, and an image that no live setting references (a field removed from
code, a row deleted by hand) is marked. Then it deletes the images orphaned for `files.orphan_retention` days or more,
re-reading the setting rows inside the delete transaction: an image that is referenced at that moment is never
deleted. Rows of a section that is not registered (a section behind a feature flag, a broken deploy) keep their images;
pass `--include-unknown-sections` to purge those once the section is gone for good. The command is registered only
with `files.enabled: true`.

**Import.** Each imported file runs the whole upload pipeline twice: once while the envelope is validated (so a bad
file refuses the whole import before anything is written) and once when it is saved. That doubles the CPU cost of an
import (admin or CLI only, bounded by `portability.max_file_bytes`). Re-encoding an imported JPEG (or lossy WebP) yields new bytes,
so the stored `isf:` reference can differ from the one in the envelope; this is expected.

**Audit.** The "Instance settings saved." log line gets `files`: `logo=3f1c9a0b7e21 image/png 512x512 20480B` (or
`logo=removed`); `SettingsChangedEvent::$fileChanges` gives `field => {old, new}` full hashes. Never content.

### Image input box and cards (1.12)

Each image field renders as **one card** (row class `nowo-instance-settings-image-card`) holding UiKit's **image input**
box (UiKit 2.47, `nowo_ui_image_input` on the file input):

- The box shows the **stored** image (its file route URL), else the field's `default_url` with a **Default** badge
  (Brand: the configured default asset of the slot, `extra_images` included), else "No image". The 1.5 preview list
  above the form is gone.
- Picking or dropping a file shows a **local preview** at once (an object URL; nothing is uploaded before Save), with
  "Selected: <name>" announced in a polite live region. **Replace**, **Remove** (only when an image is stored) and
  **Undo** are buttons in the box, keyboard reachable, described by the field name, help and errors.
- The field **label** is carried by the file input (and is the preview's `alt`): the name is printed once. The **help**
  sits under the box.
- **Without JavaScript**: the current image, the plain file input and the "Remove the stored image" checkbox; the form
  submits as before.
- With the crop step (1.8) the crop's preview targets the box.
- Layout: from 40rem the cards sit two per line (CSS grid on the rows container, other rows span both columns); the
  stylesheet `bundles/nowoinstancesettings/css/nowo-instance-settings.css` uses UiKit tokens. The section page loads
  UiKit's `image-input` script and that stylesheet when the form has an image field in the box (`image_input` template
  variable; 1.13: not when every image field sets `image_input: false`).
- Cascade (1.13): the stylesheet sits in UiKit's layer `nowo-ui`, so host utilities (Tailwind `components` /
  `utilities`) and unlayered host CSS win over it. Hosts that link UiKit's `nowo-ui.unlayered.css` set
  `web_ui.unlayered_styles: true` ([CONFIGURATION](CONFIGURATION.md#web_ui)) to get the unlayered build.
- CSP: no inline script or style; add `blob:` to `img-src` for the local preview (the crop step needs it already).
- `withFormOptions(['image_input' => false])` keeps the pre-1.12 row on a field (1.13: its label and help on the row,
  no card, plain file input and remove checkbox); `backdrop` (`checkerboard`, `light`, `dark`) sets what shows
  through transparent art.

### Crop step (1.8)

Opt-in (owner decision D-20261109-09): a picked image opens UiKit's crop dialog (UiKit 2.43,
[UiKit USAGE "Image crop"](https://github.com/nowo-tech/UiKitBundle/blob/main/docs/USAGE.md#image-crop)); the user moves
and zooms it, and "Apply" puts the crop in the file input **in place of the picked file**. The form then uploads the
crop as an ordinary file: the server is unchanged and stays the source of truth (type from the content, the field's
limits, re-encoding). Without JavaScript, or in a browser that cannot crop, the picked file is uploaded as it is.

Turn it on for every image field (brand `logo_light`, `logo_dark`, `mark`, `app_icon`, `favicon`, the extra images and
your own `SettingField::image()` fields) with `files.crop`, or per field:

```yaml
nowo_instance_settings:
    files:
        enabled: true
        crop: true                     # or { shape: circle, quality: 0.85, labels: { apply: 'Use this crop' } }
```

```php
yield SettingField::image('logo', 'brand.logo', maxWidth: 2400, maxHeight: 800, public: true)
    ->withCrop(['aspect' => '3/1', 'max' => 2400]);   // over the derived defaults
yield SettingField::image('scan', 'kyc.scan', types: ['image/jpeg'])
    ->withoutCrop();                                  // never cropped, even with files.crop: true
```

**Derived defaults.** Every crop starts from the field's own rules (`SettingImageCrop::derive()`), so that a crop
made at `max` from a large enough picture fits the field. A smaller picture gives a smaller crop (it is never
enlarged), which the server refuses as before when it is under the field's minimum:

| Option | Derived from the field | Brand fields |
| --- | --- | --- |
| `aspect` | `1` for `square: true`; else `free` (the frame takes the image's proportions, within 1:3 and 3:1) when `max` is at least 3 × `min`, else `1` | logos `free`; `mark`, `app_icon`, `favicon` `1` |
| `min` | the larger of `minWidth` / `minHeight`, at most the smaller of `maxWidth` / `maxHeight`: zooming stops there | `mark` 64, `app_icon` 512, `favicon` 32 |
| `max` | the smaller of `maxWidth` / `maxHeight` (a free crop then fits both), at most 2048 and at least `min` | logos 800, `mark` 1024, `app_icon` / `favicon` 2048 |
| `format` | `auto` (WebP, else PNG with transparency or JPEG) when the field takes PNG, WebP and JPEG; else one it takes (`webp` for PNG + WebP, `png`, `jpeg`) | `auto` |
| `max_bytes` | 95 % of `maxBytes` (quality, then size, step down to fit) | 996 147 (1 MiB field) |

`withCrop()` takes UiKit's options (`shape`, `aspect`, `max`, `min`, `format`, `max_bytes`, `quality`, `bake_circle`,
`preview`, `labels`) over these, and checks them when the section definitions load: an unknown option, a bad value,
or one the field would refuse throws `InvalidArgumentException` naming the field:

- a format giving a type the field does not take (`auto` needs all three); `max_bytes` over `maxBytes`;
- a square field with an aspect other than 1 (`1`, `'1/1'`, `'1:1'` and the circle shape are all 1);
- a fixed aspect whose crop at `max` (e.g. `3/1` at 2400 = 2400 × 800) is outside the field's minimum or maximum
  width or height, or whose short side is under `min`;
- `aspect: free` with `max` over the smaller maximum dimension (a free crop may be portrait or landscape) or under 3 ×
  `min` (or 3 × the field's minimum dimensions: a 1:3 crop scaled to `max` must keep them).

A field whose derived crop cannot fit (both maximum dimensions under 16 px, or a minimum width over the maximum height
such as `minWidth: 600, maxHeight: 400`) is refused by `withCrop()` with the reason, and **shown without the crop**
under `files.crop` (the page never fails because of the bundle default). A logo whose proportions you know can keep
its full width: `->withCrop(['aspect' => '3/1', 'max' => 2400])` on a 2400 × 800 field.

`files.crop` sets only `shape`, `quality` and `labels`; a field's own options win over it key by key (`labels` merge
per text), and `withoutCrop()` wins over `files.crop`. A bundle `shape: circle` makes the aspect 1 (UiKit: a circle is
always 1): on a field it does not fit, the field keeps its own crop (or no crop when it has none).

**Formats.** A crop is WebP, PNG or JPEG depending on the browser (`auto`: Chromium encodes WebP; an engine without a
WebP encoder sends PNG or JPEG). Keep the default `types` (all three) on cropped fields, or set a `format` the field
takes. A WebP-only field gets `format: webp`, which an engine without a WebP encoder sends as PNG: the server then
refuses it as before.

**Page.** The section page (and the [embed](#embedding-sections-in-a-host-page)) loads UiKit's `image-crop` script
itself when the current section has a cropped field (`image_crop: true` in the template context; the runtime binds
once, so a host layout that loads it as well is fine). A host page template set with `withTemplate()` that replaces the
`nowo_ui_settings_section` block must include it:
`{{ include(nowo_ui_partial('scripts'), {script_names: ['image-crop']}) }}`. Theme cards and the other fields are not
affected.

**CSP.** The runtime needs no inline script or style. Its `<img>` decoding fallback (and a `preview` image) use `blob:`
URLs: add `img-src blob:` to a strict Content-Security-Policy on the admin pages. The script tag carries the request's
`csp_nonce` attribute when set.

**Server unchanged.** The crop is a convenience, not a control: the upload still runs the whole pipeline (content
sniffing, pixel cap before decoding, the field's dimensions and square rule, `maxBytes`, GD re-encoding). With the crop
off (the default) the admin markup is byte-identical to 1.7.

## Brand bridge

Since 1.5 (spec 220 S3), `brand.enabled: true` ([CONFIGURATION](CONFIGURATION.md#brand)) stores the instance brand as
settings, in two sections:

| Section | Fields |
| --- | --- |
| `brand` | `name` (required; default `brand.defaults.name`), `short_name`, `eyebrow`, `wordmark`; images `logo_light`, `logo_dark`, `mark`, `app_icon` (variants 512, 192, 180), `favicon` (variants 32, 16), `extra_<id>` per `brand.extra_images` |
| `appearance` | `preset`, `preset_dark` (UiKit preset ids or `custom`), `light_accent`, `light_accent_deep`, `light_danger`, `light_warn`, `light_paper`, `light_ink`, `light_surface` and the same seven `dark_*`, `corner_style`, `border_strength`, `footer_fixed` |

- Every brand image is an image field (1.4 pipeline): PNG, JPEG or still WebP, re-encoded, **public**, never SVG (owner
  decision Q-O4; a vector logo is a committed default asset). The section page previews the stored images by their
  file route URL.
- Colours are `#rrggbb` (lower-cased on save). An empty colour follows the preset selected for its mode, read from
  UiKit's preset registry at runtime; a colour changed to that preset's is not stored, so a later preset change
  still reaches it. Since 1.13 (audit LM-L3, the 1.12 rule of colour fields) a colour re-submitted unchanged is kept,
  even when it equals the preset: an untouched save, or switching the preset to one whose colour matches a stored
  colour, never deletes it. Empty the field ("Use the preset colour") to follow the preset again. The appearance page warns (never refuses, Q-O8) when a mode fails WCAG AA: text on paper or surface
  below 4.5:1, text on the accent below 4.5:1, accent on surface below 3:1.
- Without a stored value: the texts of `brand.defaults` (a `{key, domain}` eyebrow follows the viewer's locale), the
  config default assets, UiKit's `nowo_ui_kit.appearance.defaults` (or the kit defaults `slate` / `midnight` when
  UiKit's appearance is disabled). Asset fallbacks follow the contract: `logo_dark` → `logo_light`, `mark` →
  `app_icon`, `app_icon` → a square `mark` of 512 px or more, `favicon` → `mark` → `app_icon`.

### Reading the brand

```php
use Nowo\Brand\Contract\BrandProviderInterface;
use Nowo\Brand\Contract\BrandAssetReaderInterface;

$brand = $brands->getBrand();          // Nowo\Brand\Contract\Brand
$brand->name;                          // stored, else brand.defaults.name
$brand->light->primary;                // '#1f6f54'
$brand->asset('favicon')?->url;        // '/_settings-file/brand/favicon/3f1c9a0b7e21.png' or '/brand/favicon.svg'
$brand->isDefault;                     // true while nothing is stored in either section
$brand->version;                       // changes with any value: ETags, cache keys

// E-mails / PDFs (CID, image objects): bytes of an asset, or of a generated PNG variant of an upload.
$png = $reader->read($brand->asset('mark'), 512);
```

Twig: `{{ nowo_brand().name }}`, `{{ nowo_brand().asset('logo_light').url ?? '' }}`. Print brand values with Twig's
auto-escaping (never `|raw`), and inline asset bytes into HTML, SVG or PDF markup only when `asset.isInlineSafe()`
(config defaults); uploads go in as `<img src>`, a CID attachment or a raster data URI (spec 220 §7.5).

A store failure (database down) is logged as a warning and the configured defaults are returned, so a manifest or an
error page never fails because of the brand. The bridge reads through `InstanceSettingsInterface` (one query per request
for every row) and keeps nothing between requests.

### UiKit appearance

With `nowo_ui_kit.appearance.enabled: true` and no `nowo_ui_kit.appearance.provider` (UiKit's parameter
`provider_is_default`), the bridge becomes UiKit's appearance provider: brand name, eyebrow, colours, logos, plus the
stored preset ids, corner style, border strength and fixed footer. With an empty store and `brand.defaults.name` /
`eyebrow` equal to UiKit's `defaults.brand_name` / `brand_eyebrow`, the emitted tokens are byte for byte those of UiKit's
config provider. A host provider (config `provider:` or a services alias of `nowo_ui_kit.appearance.provider`) is never
replaced. UiKit memoises the appearance per main request: the section form redirects after a save.

### Error page illustrations (1.13)

UiKit's error pages (2.47 SPI `Nowo\UiKitBundle\View\ErrorIllustrationProviderInterface`) can show the instance's own
art per situation: declare an extra image per status and, optionally, a base image (a mascot), then point UiKit at
**`nowo_instance_settings.brand.error_illustration_provider`** (`Brand\BrandErrorIllustrationProvider`). Configuration
in [CONFIGURATION](CONFIGURATION.md#error-page-illustrations-113).

For status N the provider answers the first that exists:

1. the **uploaded** extra image `error_<N>` (field `extra_error_<N>`; with `error_illustrations.per_code: true`);
2. the **uploaded** base extra image (`error_illustrations.base`, e.g. `mascot`), for every status, `0` (unknown)
   included;
3. null: UiKit uses its `error_pages.illustrations` map (the code, then `default`), then no illustration.

Only uploaded images count (stored files, including images adopted by the seeder): the `default` assets of
`extra_images` are never returned, so an instance without uploads looks exactly like UiKit's map. An uploaded base
image therefore replaces the map for every status without its own `error_<N>` upload; upload `error_<N>` images (or
leave the base unset) to keep per-status art.

How it resolves, given an error page often renders because the database is down:

- **`files.store: filesystem`: no database, no HTTP.** It reads the field's file on disk
  (`<files.directory>/brand/extra_<id>.<png|jpg|webp>`) and the store's own metadata file next to it
  (`brand/.variants/extra_<id>.meta`: SHA-256, type, width and height, trusted while the file's size, mtime, ctime and
  inode match: one `stat()`). Without valid metadata (a fresh checkout, where `.variants/` is git-ignored, or a file
  copied by a deployment) the first lookup reads, sniffs and hashes the file (≤ 5 MiB) and writes the metadata (best
  effort, atomic); later lookups are warm again. On a read-only `files.directory` the metadata cannot be written: every
  lookup reads the file (a debug line is logged), so make the directory writable or run the seed / a save after a
  deployment. The metadata format stays private to the bundle.
- **URL**: the file route of the original, `{files.path_prefix}/brand/extra_<id>/<hash12>.<png|jpg|webp>` (e.g.
  `/_settings-file/brand/extra_mascot/3f1c9a0b7e21.png`), built by the router; `width` / `height` are the stored
  image's; no WebP `<source>` (`webp: false`). The file route serves a filesystem-store file only while its setting
  row exists, so a file placed in the directory by hand without seeding it is advertised but answers 404: seed it
  (`nowo:instance-settings:seed`) or upload it.
- **Any other store (1.26, host application spec 298): through the settings.** With `files.store: doctrine` (the default; one
  image table every pod shares, e.g. on Kubernetes without a shared volume) the provider reads the field like every
  other brand image, `InstanceSettingsInterface::getFile('brand.extra_<id>')`: the setting row's `isf:` reference, then
  the store's metadata row (no bytes). Same URL, same `width` / `height`. While the database (or the store) is
  unreachable, or the connection sits in an aborted transaction, the lookup throws inside the bundle: the provider
  answers null, so the page renders with UiKit's `error_pages.illustrations` map (the bundled default art), and logs
  one warning with the field and the exception class only (never the message, which may carry a DSN; a
  `LogicException` or `Error` outside Doctrine, i.e. a programming or configuration error, is logged at error level
  instead). The first failure ends the lookup: the base image is not tried against a store that just failed. Set
  UiKit's `illustration_provider_budget_ms` (e.g. `50`): it is checked after the call, so a slow database still costs
  the first lookup of the request in full and only the later lookups of that request are skipped. Keep a short
  `connect_timeout` and a statement timeout on the DSN so that first lookup fails fast. A browser that loads the page
  while the database is down usually gets the map; an image requested after the database went down (between the HTML
  and the image request, or from an HTML page cached upstream) can fail, since its bytes come from the same database.
  A browser that already has the image cached keeps it (immutable URL).
- **HTTP caching** (both stores): the URL is served by the bundle's file route with `ETag` (the SHA-256; a matching
  `If-None-Match` answers 304 before the bytes are read) and a public immutable `Cache-Control`; a new upload gets a
  new URL.
- **Worker-safe** (FrankenPHP, kernel kept alive, no reset): a readonly service with configuration only; every call
  resolves again. With the filesystem store it reads the disk again; with another store the only memo involved is the
  settings memo, bound to the main request (a new request reads again, so an upload or a removal on another pod is
  seen on the next request).
- **Fast**: filesystem: a few `stat()` calls and one small JSON read per lookup; database: the settings rows (usually
  already loaded for the request by the brand) plus one indexed metadata query per image. Set
  `illustration_provider_budget_ms` in UiKit as a guard. Any exception falls back to the map (the provider's own guard,
  then UiKit's).

Before 1.26 the service was not registered with `files.store: doctrine`, and a `base` was refused at build time.

### Migrating a host appearance entity

Implement `Brand\BrandFallbackProviderInterface::getFallbacks(string $section)` (`brand` or `appearance`; field =>
value, only the values that differ from the code defaults), set `brand.fallback_provider` to its service id, and run
`bin/console nowo:instance-settings:seed-from-fallbacks --section=brand --section=appearance` (first with
`--dry-run`). It is insert-only and idempotent; colours equal to the selected preset are not seeded, image keys are
skipped (keep the images as config default assets or upload them). Remove the old entity in a later release.

Since 1.12 the 14 colours are colour fields ([Colour fields](#colour-fields-112)): the swatch of an empty colour shows the
colour of the preset selected for its mode, and follows the preset select (or theme cards) live.

### Theme cards

`nowo_instance_settings.brand.preset_picker: cards` (1.6) renders `appearance.preset` and `appearance.preset_dark` as a
radio group of theme cards instead of a select: one card per preset with UiKit's preset name (`appearance.preset.<id>`
in the `NowoUiKitBundle` domain; host presets show a readable id) and a swatch of the preset's `paper`, `surface`,
`ink`, `accent` and `accent_deep` for the field's mode (`custom` has no swatch). Stored values, validation and the
export are those of the select.

Any choice field of your own section can use the same widget:

```php
yield SettingField::choice('palette', ['palette.warm' => 'warm', 'palette.cold' => 'cold'], 'warm', 'palette.label')
    ->withThemeCards(['warm' => ['#fff4e6', '#d9480f'], 'cold' => ['#e7f5ff', '#1971c2']]);
```

Markup: native radio inputs inside `<label>` cards (arrow keys move between them, the checked one is announced, no
JavaScript), a `role="radiogroup"` container named by the row label and described by the help. Swatches are inline SVG
`<rect fill="#rrggbb">`: colours that are not `#rrggbb` are dropped (at most 8 per option), there is no `style`
attribute, so a strict CSP needs nothing. The form theme `@NowoInstanceSettingsBundle/Form/theme_cards.html.twig` is
added to a section form only when it has such a row; a host template that sets its own `form_theme ... only` must add
it. A radio group has no "none" option (the select's empty placeholder): use cards for required choices, or add an
explicit "none" choice value of your own. Style hooks: UiKit slots `cards` / `card` / `check` and the classes `nowo-instance-settings-theme-cards`,
`nowo-instance-settings-theme-card` and `nowo-instance-settings-theme-card__swatch`.

## Seeding from fallbacks (DB-only mode)

To seed values **and images** from a file committed in the host repository, use `nowo:instance-settings:seed`
instead (1.7, [CONFIGURATION](CONFIGURATION.md#seed)); both are fill-only and can run one after the other.

Kits used to read bundle configuration (`%env(...)%` / YAML) while a field had nothing stored. Since 1.2.0 a section can
expose those values with `SectionFallbackProviderInterface::getFallbacks()` (`SettingFallback::plain('sender', $x)`,
`SettingFallback::secret('api_key', $y)`), and the host copies them **once** into the store:

```bash
php bin/console nowo:instance-settings:seed-from-fallbacks --dry-run   # what would be seeded (names only)
php bin/console nowo:instance-settings:seed-from-fallbacks             # seed every section exposing fallbacks
php bin/console nowo:instance-settings:seed-from-fallbacks --section=sms --strict
```

- Only fields **without a stored value** are written, insert-only: a stored value (set in the admin UI or by an
  earlier seed) is never overwritten, even when an admin saves the field while the seed runs (the seed re-checks
  inside its transaction and retries once on a unique-key race). A second run is a no-op.
- **Seed once, then remove the fallbacks.** Clearing a field in the admin UI deletes its row, so running the seed
  again while the fallbacks are still wired would write the fallback back (e.g. a key an admin blanked on purpose).
  Do not run it on every deploy; run it for the migration and drop the `%env()%` / YAML fallbacks right after.
- Empty fallbacks (null, blank) are skipped. A fallback for an unknown field, a fallback whose secret flag differs from
  the field, an invalid value or a second fallback for the same field is skipped with a reason code; `--strict` exits 1
  when that happens.
- Same field validation as a save, secrets encrypted at rest, the `Instance settings saved.` log line and a
  `SettingsChangedEvent` with origin `seed` (`SettingsChangedEvent::ORIGIN_SEED`) per seeded section. Everything is
  written in one transaction and the events are dispatched **after the commit** (a rolled-back seed dispatches none).
- The output, the `SeedReport` and the log carry `<section>.<field>` names and reason codes only, never a value.
- From PHP (host upgrade step): `$container->get(FallbackSeeder::class)->seed(['sms'], dryRun: false)` (public service)
  returns a `SeedReport`.

**Order:** seed while the `%env()%` fallbacks are still wired, check the report, and drop the env vars / YAML values
only afterwards. Once dropped, the instance runs in **DB-only mode**: the admin UI is the only source of those settings.

### Calling the seeder from a migration

On MySQL / MariaDB every DDL statement commits implicitly. In a **transactional** Doctrine migration that already ran DDL
(or after earlier DDL migrations in the same `migrate` run), Doctrine Migrations skips its own commit but DBAL keeps a
transaction nesting level although the server has none. The seeder's transaction then fails with
`SAVEPOINT DOCTRINE_n does not exist`, or worse writes outside any transaction.

Call the seeder only from a **non-transactional** migration:

```php
final class Version20261102000000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('SELECT 1'); // data-only migration
    }

    public function postUp(Schema $schema): void
    {
        $this->container->get(FallbackSeeder::class)->seed(); // or inject it through a migration factory
    }
}
```

or set `doctrine_migrations.transactional: false` globally. As a safety net the seeder checks the connection before
writing (`TransactionStateGuard`): when DBAL reports an open transaction but the PDO connection is not in one, it
throws a `LogicException` explaining the above instead of corrupting the state. The check is best effort (PDO drivers
only); a dry run never writes and is not checked.

## Export and import (config portability)

### Envelope

```json
{
    "schema": "nowo-instance-settings",
    "version": 2,
    "exported_at": "2026-10-31T10:00:00+00:00",
    "settings": {"site": {"name": "Acme Ops", "page_size": 25}, "mailer": {"from": "ops@example.test"}, "brand": {"logo": "isf:3f1c…"}},
    "secrets": {"sealed": true, "algorithm": "doctrine_encrypt:default", "values": {"mailer": {"dsn": "enc:v2:…"}}},
    "providers": {"appearance": {"accent": "#0d6efd"}},
    "files": {"brand.logo": {"type": "image/png", "sha256": "3f1c…", "data": "<base64>"}}
}
```

- **Version 3 (1.17).** An export that carries the expiry date of an expiring secret is version 3 and adds
  `"secret_expiry": {"<section>": {"<field>": "2027-01-31"}}` (dates in clear, never the secret); 1.4 – 1.16 refuse it
  (`unsupported_version`). Other exports keep the version below.
- **Version.** An export that contains no image field is still version 1 (any 1.x imports it). With image fields it is
  version 2: `settings` carries each image field's `isf:<sha256>` reference (or `null`) and, when asked (UI checkbox,
  checked by default; CLI `--include-files`), `files` carries the stored bytes in base64. 1.4 imports both versions; a
  1.3 instance refuses version 2 (`unsupported_version`).
- **Images on import.** A reference with its `files` entry is decoded strictly (base64), size-capped (the field's
  `maxBytes`, and `portability.max_file_bytes` for all files together), checked against its declared hash (the bytes
  as transferred) and type, then run through the whole upload pipeline (sniffing, limits, re-encode); the stored hash
  is the one of the re-encoded bytes (a JPEG gets a new one). A reference equal to the current one needs no file;
  `null` removes the image. Refusals: `invalid_files`, `invalid_file:files.<section>.<field>`, `file_too_large:…`,
  `files_too_large`, `file_hash_mismatch:…`, `missing_image_file:…` (reference without its file),
  `unexpected_file:…` (file without its reference). All-or-nothing, as for every other key.

- **Export**: the effective value (stored or default) of every portable plain field, the providers' data, and — only when asked — the stored secrets, sealed. Non-portable fields are left out. From the admin page, only the sections the user may open are exported (CLI: everything); a provider whose data contains a credential-shaped key makes the export fail (`forbidden_key`).
- **Import**: the file is read with a size cap (`portability.max_upload_bytes`), then validated **as a whole** — schema (`portability.schema`), version, known top-level keys, known sections and fields, from the admin page only sections the user may open (`forbidden_section`), portable fields only, secrets only under `secrets` and only sealed with this instance key, value types and constraints, forbidden sections / providers refused from the raw keys first (admin page), credential-shaped keys refused in provider data (keys normalised from camelCase / `-` / `.`; words such as password, passphrase, secret, token, bearer, credential, apikey, privatekey, signature anywhere, or parts such as pwd, pass, key, dsn, auth, jwt, mfa, seed, webhook, holding strings or structures — a heuristic safety net, not a guarantee), provider validation. Then everything is applied in **one transaction**. A refused file changes nothing; the error names the key (`invalid_value:site.page_size`), never the value.
- **Dry run** (checkbox / `--dry-run`): validation only, lists the keys that would be applied.

### CLI

```bash
php bin/console nowo:instance-settings:export                                  # stdout
php bin/console nowo:instance-settings:export -s site -s mailer -o var/site.json
php bin/console nowo:instance-settings:export --include-secrets -o var/full.json   # sealed; new file, mode 0600
php bin/console nowo:instance-settings:export --include-files -o var/brand.json   # with the images of image fields (base64)
php bin/console nowo:instance-settings:export -o var/full.json --force           # replace an existing regular file (never a symlink)
php bin/console nowo:instance-settings:import var/full.json --dry-run
php bin/console nowo:instance-settings:import var/full.json
```

Both commands exit non-zero with the reason code on a refusal. The CLI is an operator tool: it is not restricted by `area_roles`.

### Portability providers

Data that lives elsewhere (appearance, domain presets…) joins the envelope through a service implementing `PortabilityProviderInterface` (autoconfigured, tag `nowo_instance_settings.portability_provider`):

```php
final class AppearancePortability implements PortabilityProviderInterface
{
    public function getName(): string { return 'appearance'; }        // unique, not a section name
    public function export(): array { return ['accent' => $this->repo->get()->getAccent()]; }   // no secrets
    public function validate(array $data): void { /* throw new PortabilityException('invalid_value:appearance.accent') */ }
    public function import(array $data): array { /* apply; runs inside the import transaction */ return array_keys($data); }
}
```

## Admin UI

Routes (prefix `web_ui.path_prefix`, default `/admin/settings`):

| Route | Path | Methods | Page |
| --- | --- | --- | --- |
| `nowo_instance_settings_index` | `` | GET | redirects to the first section the user may open (empty state without sections) |
| `nowo_instance_settings_section` | `/sections/{section}` | GET, POST | section form |
| `nowo_instance_settings_portability` | `/portability` | GET | export + import forms |
| `nowo_instance_settings_export` | `/portability/export` | POST | JSON download (`no-store`) |
| `nowo_instance_settings_import` | `/portability/import` | POST | upload |

The routes exist only through the `nowo_instance_settings` route loader import (REQ-SF-004 rule 7): a host `routing.controllers` import never mounts them. Pages extend the UiKit settings scaffold (one host theme for every Nowo bundle — [docs/TEMPLATES.md](TEMPLATES.md)); set `nowo_ui_kit.layouts.admin` (or `web_ui.layout_template`) to your layout.

### Access

Two layers (REQ-UI-002): the host firewall on the prefix, and the bundle checker on every request under the prefix and on every bundle controller wherever it is mounted. The default checker grants a user holding any role of `security.access_roles` (`ROLE_ADMIN`); `security.area_roles.<section>` replaces the list for one section and `security.area_roles._portability` for the import / export page (tabs the user may not open are hidden). An empty list denies. Anonymous users inside a firewall get the firewall entry point (401 / login), others 403. Replace the checker with `security.access_checker: App\Security\SettingsAccessChecker` (implements `InstanceSettingsAccessCheckerInterface::canAccess(?object $user, ?string $area)`).

### Forms (FormKit)

Every form is a FormKit type (`SettingsSectionType`, `PortabilityExportType`, `PortabilityImportType` — `#[FormKitConfig('instance_settings')]`) rendered by the UiKit scaffold with `form_start` / the REQ-TWIG-003 child loop / `form_end`; CSRF on every POST (`nowo_instance_settings_section_<name>`, `nowo_instance_settings_export`, `nowo_instance_settings_import`). Hosts and demos must not reintroduce raw `<form>` / `<input>` markup when overriding templates. The FormKit profile `nowo_form_kit.profiles.instance_settings` is prepended by the bundle; define it yourself to change it ([CONFIGURATION](CONFIGURATION.md#formkit-profile)).

### Embedding sections in a host page

`Embed\SettingsSectionEmbedder` (1.6, public service) shows and saves settings sections inside your own route and
layout, e.g. only `brand` and `appearance` on a "Developer → Appearance" page:

```php
use Nowo\InstanceSettingsBundle\Embed\SectionEmbedOptions;
use Nowo\InstanceSettingsBundle\Embed\SettingsSectionEmbedder;

#[Route('/developer/appearance/{section}', name: 'app_appearance', methods: ['GET', 'POST'])]
public function __invoke(Request $request, SettingsSectionEmbedder $embedder, string $section = 'brand'): Response
{
    return $embedder->handle($request, $section, SectionEmbedOptions::route('app_appearance', ['brand', 'appearance'])
        ->withLayout('developer/layout.html.twig')
        ->withHeader(new PageHeader(new Label('developer.appearance.title', 'messages')))
        ->withContext(['active_menu' => 'appearance']));
}
```

- `SectionEmbedOptions::route($route, $sections, $sectionParameter = 'section', $routeParameters = [])`: one host route
  with the section in a parameter; `SectionEmbedOptions::routes(['brand' => 'app_brand', ...], $routeParameters)`: one
  host route per section. The routes are the tab links and the redirect target after a save.
- `withTemplate()` (page template; same variables as `settings/section.html.twig`, plus `embedded: true`),
  `withLayout()` (the layout the scaffold extends), `withHeader()` (a UiKit `PageHeader`; default: the bundle title
  and intro without the import / export link), `withContext()` (extra variables; the bundle's win on a clash).
- `withSectionLayout('tabs' | 'stacked' | null)` (1.14): the field groups of the embedded sections as subtabs (null =
  `web_ui.section_layout`); the redirect after a save keeps `?settings_group=<code>`, replacing that parameter (never
  duplicating it) in a host URL that already carries it. `withGroupParameter('tab')` (1.14) renames the parameter for
  a host page that uses `settings_group` itself. See [Field groups and subtabs](#field-groups-and-subtabs-114).
- `accessibleSections($options)`: the allowlisted sections the current user may open (for a host menu; empty when the
  UI gate denies the user).
- `routeParameters` come from host code, never from the request (a request value in a host placeholder could point the
  redirect at another host; such URLs are refused anyway, see below).

Security is the bundle route's, by the same code: the UI gate (`security.access_roles` or your access checker) runs
first, then the section must be registered and allowlisted (else 404), then `security.area_roles.<section>` (else
the firewall entry point / 403). The allowlist only narrows what a user may open, never widens it. The form keeps the
per-section CSRF token id, secrets are never rendered back, uploads go through the image pipeline and
provider-dependent fields behave as on the bundle page. Route names are validated (`SectionEmbedOptions::ROUTE_PATTERN`):
a path or a URL is refused, and the redirect is generated by the router from the host route name, never from the
request, so an embed cannot be an open redirect. Every host route of the options is generated once at the start of
`handle()`: an unknown route or a missing parameter is a `LogicException` naming the section and the route (for every
user, not only those who see that tab), and so is a URL that is not a local path (`/`, not `//`): a route bound to
another host or scheme cannot be embedded. Keep your own firewall / `access_control` on the host route; it must accept
GET and POST.

- **UI role required.** The embed asks for the UI gate (`security.access_roles` or your checker with area null) on top
  of `security.area_roles.<section>`, as the bundle route does. A "brand editor" role that should only see the embed
  must also be in `access_roles` (and the other sections then restricted with `area_roles`), or your custom checker
  must grant it.
- **Call it from the host route's controller**, or `forward()` to that controller. Do not embed it with Twig
  `{{ render(controller(...)) }}`: fragments are GET sub-requests, so the form's POST would be dropped silently (and a
  denial would render an empty fragment). `handle()` refuses a GET sub-request of a POST with a `LogicException`.
  In production (`kernel.debug` false) that refusal is not shown: the fragment renders empty and the `LogicException`
  is logged, so check the logs when an embedded form "does nothing" on submit.

### Attached sections (1.28)

A section can show and save the fields of other sections inside its page. Reference case: SlackKit owns the `slack`
section, and the host application needs its own key `slack_import.app_mode` (internal or distributed app) on that same Slack page,
without overriding SlackKit's section.

```php
// Host application: src/Settings/SlackImportSettingsSection.php
final class SlackImportSettingsSection extends AbstractSettingsSection implements SettingsSectionEnvLocksInterface
{
    public function __construct(
        #[Autowire('%env(default::SLACK_APP_MODE)%')] private readonly ?string $envAppMode = null,
    ) {
    }

    public function getName(): string
    {
        return 'slack_import';
    }

    public function getFields(): iterable
    {
        yield SettingField::choice('app_mode', [
            'settings.slack_import.internal'    => 'internal',
            'settings.slack_import.distributed' => 'distributed',
        ], 'internal', 'settings.slack_import.app_mode', required: true);
    }

    // Optional (env-lock, below): SLACK_APP_MODE set = read-only in the form, its value wins.
    public function getEnvLocks(): iterable
    {
        yield SettingFallback::locked('app_mode', $this->envAppMode, 'SLACK_APP_MODE');
    }
}
```

```yaml
# config/packages/nowo_instance_settings.yaml
nowo_instance_settings:
    attached_sections:
        slack: [slack_import]
    security:
        area_roles:
            slack: [ROLE_ADMIN]
            slack_import: [ROLE_SUPER_ADMIN]   # optional: its own area
            _portability: [ROLE_SUPER_ADMIN]   # required as soon as area_roles names a section
```

```php
$mode = $settings->getString('slack_import.app_mode'); // its own key, no prefix
```

If `area_roles` restricts any section, it also needs a `_portability` entry (the import / export page), or the container
build stops; `portability.web_ui: false` is the other way out. Keep your existing entry if you have one.

What the Slack page does:

- Renders the `slack_import` fields as a fieldset of the same form (its label, intro and own translation domain), after
  SlackKit's fields. The form has **one** CSRF token; the fieldset carries its own snapshot token (1.19).
- Saves `slack` and `slack_import` **together** (`MultiSectionSettingsWriterInterface::saveAll()`): both are validated
  first, then written in one unit of work under both section locks, taken in the lock order. A refused value or a
  conflict in either section saves nothing and shows the error in that section's rows (422 / 409).
- Each section gets its own `Instance settings saved.` line and its own `SettingsChangedEvent`.
- A user who may open `slack` but not `slack_import` sees the page without the fieldset; a POST that carries it anyway
  is refused (extra field, 422, nothing saved).
- `slack_import` has no tab. `/sections/slack_import`, exports and the API keep using its own name and area.
- A request without the fieldset (a page rendered before the attachment existed) leaves `slack_import` as stored.

Rules: one host per attached section and one level deep (checked when the container compiles); the attached section
declares plain fields only (no secret, image or colour field: they need endpoints and scripts of their own section). A
host bundle can prepend `attached_sections` from its extension; prepended maps merge by host.

### Env-locked fields (1.28)

REQ-RUNTIME-004 lets a DB-capable setting come from `.env` instead. To show this in the form, the section implements
`SettingsSectionEnvLocksInterface` and yields a **locked** fallback for the field, with its configured value:

```php
public function getEnvLocks(): iterable
{
    yield SettingFallback::locked('app_mode', $this->envAppMode, 'SLACK_APP_MODE');
}
```

- **Value set** (not null, not `''`): `get('slack_import.app_mode')` and `getSection()` return it; the form shows the row
  disabled, with "Set by SLACK_APP_MODE in the server environment: change it there." (translated; the source name only).
  The browser does not submit a disabled row, and the form ignores a value posted for it. `save()` drops a value equal to
  the locked one and refuses any other value (`InstanceSettings::LOCKED_MESSAGE`). The stored row is never touched.
- **Value empty**: no lock. The stored value (else the default) applies and the row is editable.
- Only plain fields that are not images or colours can be locked. Secrets are never locked: third-party credentials
  stay encrypted in the database. Yield every lock on every call (a `null` value while the source is unset): the locks
  are checked when the section definitions load, so a lock on a wrong field fails at boot.
- A locked value that the field refuses (for example an unknown choice) affects that key only: an error is logged with
  the key and the source (never the value), the key reads its stored value or its default, and it stays locked
  (read-only, refused on save). The rest of the section keeps working.
- A locked controller decides the `visible_when` rows that depend on it (and so whether they are `required`); the lock
  check runs after the section's save filter, so a filter cannot write a locked field.
- With `runtime_setting.enabled`, a locked field must not also be a runtime setting read from the database (`source: db`
  / `db_then_env`): the definitions fail to load (the runtime source reads the stored row and would not see the lock).
- Import/export (`/portability`, `nowo:instance-settings:import|export`): an export leaves locked fields out; an import
  skips the locked fields of the file and reports them (key and source) while the other fields are applied.
- `getEnvLocks()` is called on every read of the section and nothing is cached, so the lock follows the configuration
  in FrankenPHP worker mode too: return configured values only (no I/O, never the settings store).
- To move a setting from `.env` to the database, also yield the entry from `getFallbacks()`
  (`SectionFallbackProviderInterface`): `nowo:instance-settings:seed-from-fallbacks` then copies it into the store; unset
  the variable afterwards.

### Overriding templates (REQ-TWIG-001)

Preferred, upgrade-safe customisation: `nowo_ui_kit.layouts.admin` / `web_ui.layout_template` (your layout), the UiKit theme (`nowo_ui_kit.theme` classes / tokens), or `web_ui.templates.<page>` pointing at a thin template that `{% extends '@!NowoInstanceSettingsBundle/settings/section.html.twig' %}` and overrides one block.

Full-file overrides remain possible: create `templates/bundles/NowoInstanceSettingsBundle/<subpath>` — it always wins over the bundle file.

**Freeze rule:** an application file at the override path always wins and will not pick up vendor changes for that path until removed or merged. To recover upstream after a freeze, delete (or rename aside) the app override, clear the cache (`php bin/console cache:clear`), and re-apply only surgical customisations; diff against `vendor/nowo-tech/instance-settings-bundle/src/Resources/views/` first.

Procedure: 1) pick the `<subpath>` below; 2) create `templates/bundles/NowoInstanceSettingsBundle/<subpath>`; 3) clear the cache; 4) treat the file as a fork.

| `<subpath>` | Purpose |
| --- | --- |
| `settings/section.html.twig` | Section page (and the empty state): extends `@NowoUiKit/page/settings.html.twig` |
| `settings/portability.html.twig` | Import / export page: extends `@NowoUiKit/page/settings.html.twig` |
| `settings/_section_form_tabs.html.twig` | 1.14: section form of the tabs layout (`web_ui.section_layout: tabs`), used instead of UiKit's `section_form` partial |

The override directory is registered (when present) before the bundle views by `TwigPathsPass`; the namespace is always `@NowoInstanceSettingsBundle`.

## Translations

UI copy uses the domain **`NowoInstanceSettingsBundle`** (catalogues `en`, `es`, `fr`, `de`, `it`, `pt`, `nl` under `src/Resources/translations/`). Override any key in your app: `translations/NowoInstanceSettingsBundle.<locale>.yaml`

```yaml
settings:
    title: 'Instance configuration'
portability:
    export:
        submit: 'Download'
```

Section and field labels use each section's own domain. The secret widget copy ("New value", "Remove the saved value") comes from `NowoDoctrineEncryptBundle`. The accessible name of the input is the field label followed by "New value".

## Doctrine schema and migrations

The bundle maps one entity, plus one with `files.enabled: true` and one with `expiring_secrets.enabled: true` (1.17) (the mappings are prepended to `doctrine.orm.mappings`
automatically; with `doctrine.entity_manager` set they are mapped on that manager only, since 1.11):

- `Nowo\InstanceSettingsBundle\Entity\SettingValue` → table `<prefix>instance_setting_value` (`id`, `section`, `name`, `value` JSON, `secret_value` TEXT, `updated_at`, unique `(section, name)`).
- `Nowo\InstanceSettingsBundle\FileEntity\SettingFile` (1.4, image fields, only with `files.enabled: true`; mapping `NowoInstanceSettingsFiles`) → table `<prefix>instance_setting_file` (`id`, `section`, `name`, `sha256` CHAR(64), `variant`, `mime_type`, `width`, `height`, `byte_size`, `content` BLOB / BYTEA, `created_at`, `orphaned_at`, unique `(section, name, sha256, variant)`, index `orphaned_at`). Not mapped (no table, no migration diff) unless `files.enabled: true`; see [UPGRADING](UPGRADING.md#to-160) for the DDL.
- `Nowo\InstanceSettingsBundle\ExpiryEntity\SecretExpiry` (1.17, only with `expiring_secrets.enabled: true`; mapping `NowoInstanceSettingsExpiry`) → table `<prefix>instance_setting_secret_expiry` (`id`, `section`, `name`, `expires_on` DATE, `notified_threshold`, `notified_at`, `updated_at`, unique `(section, name)`). See [UPGRADING](UPGRADING.md#to-1170) for the DDL.

Create and apply the schema with Doctrine Migrations in the application:

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

`doctrine:schema:update --force` is fine for local demos only. After changing `doctrine.table_prefix`, generate a migration that renames the table and its unique index. The bundle never changes the schema at runtime.

## Runtime settings (1.20)

With `runtime_setting.enabled` and [nowo-tech/runtime-setting-contract](https://github.com/nowo-tech/runtime-setting-contract),
a section field can back a bundle setting that lives in `.env` today: the bundle reads it through
`RuntimeSettingResolver`, operators change it with `nowo:runtime-setting:set|unset|rotate` or the admin UI, and running
workers see the change within `version_ttl`, without a restart.

- **Ids** are `section.field`. The section field keeps its own type, constraints and default; the runtime setting adds
  its source (`db` / `db_then_env`), its `on_error` and its validator. No stored row = unset (then the configured env
  value, then the bundle default; not the field default).
- **Admin UI**: a registered writable setting is validated with its runtime-setting validator too (same rules as the
  command). Secrets stay write-only.
- **Rotation**: `rotate` keeps the old value (encrypted, as stored) until `--keep-previous`; `candidates()` accepts both
  inside the window. Schedule `nowo:runtime-setting:purge`.
- **Transactions**: the writer refuses to run inside a transaction you opened (a Messenger handler under
  `doctrine_transaction`, a `wrapInTransaction()`): change runtime settings outside those units. Resolve them outside
  transactions that write settings too: a value read inside a transaction that later rolls back can be served from the
  shared pool until `version_ttl` ([HIGH-LOAD](HIGH-LOAD.md#runtime-settings-120)).
- **Every save path validates**: admin UI, API, import, the seed file (refused with `invalid_value` and the setting's
  reason), the fallback seeder (field skipped as `runtime_setting`) and `SettingRowWriterInterface` (refused with
  `InvalidArgumentException`, nothing written).
- **Expiring secrets** (1.17 `expires: true`): `set` and `rotate` keep the stored expiry date (the audit line names it),
  so the expiry warnings go on. When the new credential expires on another day, change the date in the admin UI or with
  `save('<section>', ['<field>:expires_on' => 'YYYY-MM-DD'])`. `unset` removes the secret and its date.
- **Decryption failure**: a current secret that does not decrypt (wrong or lost key) is not "unset": the read throws an
  exception without the value and the resolver applies the setting's `on_error`.
- **With RuntimeEnvBundle**: when both bundles enable `runtime_setting`, bind `nowo_runtime_setting.source` and
  `writer` yourself (to one backend, or to a routing source and writer of your own); the build fails otherwise.

### Example: the host application chat retention and per-IP rate limits

A host section owns the values; ChatKit and the host's rate limiter read them through the contract.

```php
final class ChatPolicySection extends AbstractSettingsSection
{
    public function getName(): string
    {
        return 'chat';
    }

    public function getFields(): iterable
    {
        yield SettingField::int('retention_days', 90, 'chat.retention_days', constraints: [new Range(min: 1, max: 36500)]);
    }
}

final class RateLimitSection extends AbstractSettingsSection
{
    public function getName(): string
    {
        return 'rate_limit';
    }

    public function getFields(): iterable
    {
        yield SettingField::int('login_per_ip', 20, 'rate_limit.login_per_ip', constraints: [new Range(min: 1, max: 10000)]);
        yield SettingField::int('api_per_ip', 600, 'rate_limit.api_per_ip', constraints: [new Range(min: 10, max: 100000)]);
    }
}
```

```yaml
nowo_instance_settings:
    runtime_setting: { enabled: true }
nowo_runtime_setting:
    cache_pool: cache.app
    version_ttl: 5
nowo_chat_kit:
    retention_days: '%env(int:CHAT_RETENTION_DAYS)%'
    runtime:
        retention_days: { source: db_then_env, key: chat.retention_days, on_error: fail_closed }

services:
    app.runtime_setting.login_per_ip:
        class: Nowo\RuntimeSettingContract\Contract\RuntimeSettingDefinition
        arguments:
            $id: rate_limit.login_per_ip
            $type: !php/enum Nowo\RuntimeSettingContract\Contract\RuntimeSettingType::Int
            $source: !php/enum Nowo\RuntimeSettingContract\Contract\RuntimeSettingSource::DbThenEnv
            $onError: !php/enum Nowo\RuntimeSettingContract\Contract\RuntimeSettingErrorPolicy::Fallback
            $validator: !service { class: Nowo\RuntimeSettingContract\Contract\Validator\IntRange, arguments: [1, 10000] }
            $configured: '%env(int:LOGIN_RATE_PER_IP)%'
        tags: [nowo_runtime_setting.definition]
```

```php
// The host's limiter factory: one value per request, the new limit within version_ttl of a change.
$limit = $resolver->get($registry->get('rate_limit.login_per_ip'));
```

```bash
bin/console nowo:runtime-setting:set chat.retention_days 30
bin/console nowo:runtime-setting:set rate_limit.login_per_ip 10      # under attack: tighten, no deploy
```

## Using it from a DDD / hexagonal application

InstanceSettingsBundle is a self-contained bounded context for runtime configuration: it owns its entities
(`instance_setting_value`, and `instance_setting_file` with image fields), its repository and its admin UI. It has no
relation to your entities and needs no `resolve_target_entities`. In a hexagonal application it is infrastructure:
your domain declares the configuration it needs as its own port, and an adapter reads it from the bundle.

**Keep the domain free of the bundle**

- Define a port in your domain (`MailerSettings`, `BillingPolicy`, …) with typed methods; never pass
  `section.field` strings or bundle classes into the domain.
- Implement it in your infrastructure layer on top of `Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface`
  (`getString()`, `getInt()`, `getFloat()`, `getBool()`, `getSecret()`, `getFile()`, `getSection()`, `save()`).
- Put your `SettingsSectionInterface` classes next to that adapter (infrastructure / UI): they carry labels, icons and
  translation domains as well as the schema.

```php
// Domain
interface MailerSettings
{
    public function senderAddress(): string;
    public function dsn(): ?string;
}

// Infrastructure
final readonly class InstanceMailerSettings implements MailerSettings
{
    public function __construct(private InstanceSettingsInterface $settings) {}

    public function senderAddress(): string
    {
        return $this->settings->getString('mailer.from') ?? 'noreply@example.com';
    }

    public function dsn(): ?string
    {
        return $this->settings->getSecret('mailer.dsn');
    }
}
```

**Reacting to changes.** Listen to `Nowo\InstanceSettingsBundle\Event\SettingsChangedEvent` (PSR-14) in an
infrastructure listener and translate it into your own event or cache reset. It carries `section`, `changedFields`,
`secretFields`, `origin` (`form`, `import`, `api`, `seed`), `fileChanges` (hashes) and, since 1.25, `changes` (plain
values from / to, secrets masked; see [The change set](#the-change-set-changes-125)): read current values through
`InstanceSettingsInterface`. Since 1.10 it is dispatched after the commit: inside a transaction you
opened yourself it waits for your outermost commit and is dropped on rollback, so a listener never acts on a change
that did not persist.

**Reading the raw store without the entity.** `Nowo\InstanceSettingsBundle\Repository\SettingRowReaderInterface`
(1.10, `findAllRows()`, `findRowsBySection()`) returns `StoredSettingRow` read-only DTOs (`section`, `name`, `value`,
`isSecret`, `updatedAt`, `key()`, and `secret()` for the decrypted secret) mapped from whichever
`SettingValueRepositoryInterface` is aliased; use it for reports, audits or migrations instead of the Doctrine entity
`SettingValue`. The decrypted secret is not a property: dumps (`var_dump`, `var_export`, Symfony `dump()`), casts,
`json_encode()`, `serialize()` and the Symfony Serializer never show it (`***` in JSON / serialized form, and an
unserialized row has no secret). Call `secret()` only where you really need the value. Single values still go through
`InstanceSettingsInterface` (defaults, overrides, type checks).

**Transactions and entity managers (1.11).** The bundle never flushes, clears or resets an entity manager of yours.
It reads and writes through a private entity manager on the connection of the manager that maps its entity, so:

- *Standard application* (attributes, one default manager, no option): nothing to configure. `save()` writes the
  settings rows only; your pending entities stay pending until you flush them.
- *DDD application* (XML-mapped domain, several managers, the domain's unit of work must stay untouched): optionally
  give the bundle its own manager. With `auto_mapping: true` on the default manager the bundle removes its entities
  from it; the build fails if the manager is missing. Keep `default_entity_manager` pointing at yours.

  ```yaml
  doctrine:
      orm:
          default_entity_manager: default
          entity_managers:
              default: { connection: default, mappings: { Domain: { type: xml, dir: '%kernel.project_dir%/config/doctrine', prefix: 'App\Domain' } } }
              instance_settings: { connection: default }   # same connection: your transactions include the settings rows
  nowo_instance_settings:
      doctrine:
          entity_manager: instance_settings
  ```

- *Host controls the transaction.* There is no switch to turn: call `save()` (or an import) inside your own
  transaction on the same connection (`$connection->transactional(...)`, `$em->wrapInTransaction(...)`). The rows
  commit or roll back with it and `SettingsChangedEvent` is dispatched after your outermost commit (dropped on
  rollback). A manager on another connection gets its own transaction and the event right after it.

**Writing the raw store without the entity.** `Repository\SettingRowWriterInterface::writeRows($save, $remove)`
(1.11) takes `StoredSettingRow` DTOs (insert or replace by section and name; a secret row stores `secret()`, encrypted
at rest) and `section.field` keys to delete, in one transaction. It writes the store as given (no section schema, no
event): use it for migrations and restores; application code keeps using `InstanceSettingsInterface::save()`. With
`expiring_secrets.enabled` (1.17) it removes the expiry date of each secret row it writes with another value or
deletes; a secret rewritten byte for byte (a restore of identical rows) keeps its date (1.18.1). Set a known date again
with `SecretExpiryStoreInterface::write()`.

**Other ports you can implement**

| Port | Purpose | How it is wired |
| --- | --- | --- |
| `Security\InstanceSettingsAccessCheckerInterface` | who may open the admin UI / a section | `security.access_checker: <service id>` |
| `Portability\PortabilityProviderInterface` | add your own data to export / import | autoconfigured tag |
| `Section\SectionFallbackProviderInterface` | bootstrap values for DB-only seeding | implement on the section |
| `Brand\BrandFallbackProviderInterface` | seed `brand` / `appearance` from a legacy source | `brand.fallback_provider: <service id>` |
| `File\SettingFileStoreInterface` | another backend for image files | alias it in your services |
| `Expiry\SecretExpiryStoreInterface` (1.17) | another store for the expiry dates | alias it in your services |
| `Expiry\ExpiringSecretSourceInterface` (1.17) | read port: expiring secrets due within a window | inject it (implemented by `ExpiringSecrets`) |

With the brand bridge enabled, consume brand data through `Nowo\Brand\Contract\BrandProviderInterface` rather than the
`brand.*` keys.

For image fields written from application code, pass `ImageUpload::fromBytes()` / `fromPath()` instead of an HTTP
`UploadedFile`.

**Known limitations**

- The storage SPI `SettingValueRepositoryInterface` (`apply()`, `findAll()`, `findBySection()`, which the bundle uses
  itself) still works with the Doctrine entity `SettingValue` (deprecated as a public API since 1.11, DTO-typed in
  2.0), and the ORM mapping is always registered: replacing the storage with a non-Doctrine backend means building
  those entities and handling secret encryption yourself. Your own code reads and writes through the DTO ports above.
- `SettingsChangedEvent` carries field names only, not values. With a non-Doctrine store the after-commit dispatch
  only follows transactions on the bundle's Doctrine connection.
- Keys are `section.field` strings; map them to typed values in your adapter.
- Seeding (`FallbackSeeder`) checks the Doctrine connection directly, even with a custom repository.
