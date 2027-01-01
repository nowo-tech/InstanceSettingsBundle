<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Embed;

use DateTimeImmutable;
use DateTimeInterface;
use LogicException;
use Nowo\DoctrineEncryptBundle\Form\SecretFieldApplier;
use Nowo\InstanceSettingsBundle\Controller\SettingsController;
use Nowo\InstanceSettingsBundle\Event\SettingsChangedEvent;
use Nowo\InstanceSettingsBundle\Exception\InvalidSectionValuesException;
use Nowo\InstanceSettingsBundle\Exception\InvalidSettingValueException;
use Nowo\InstanceSettingsBundle\Exception\SettingsConflictException;
use Nowo\InstanceSettingsBundle\Expiry\ExpiringSecrets;
use Nowo\InstanceSettingsBundle\Expiry\ExpiryDate;
use Nowo\InstanceSettingsBundle\File\StoredSettingFile;
use Nowo\InstanceSettingsBundle\Form\SettingImageCrop;
use Nowo\InstanceSettingsBundle\Form\SettingImageType;
use Nowo\InstanceSettingsBundle\Form\SettingReadOnlyType;
use Nowo\InstanceSettingsBundle\Form\SettingsSectionType;
use Nowo\InstanceSettingsBundle\NowoInstanceSettingsBundle;
use Nowo\InstanceSettingsBundle\Routing\InstanceSettingsRoutes;
use Nowo\InstanceSettingsBundle\Secret\SecretRevealer;
use Nowo\InstanceSettingsBundle\Section\EnvLocks;
use Nowo\InstanceSettingsBundle\Section\HiddenSecrets;
use Nowo\InstanceSettingsBundle\Section\SectionActionContext;
use Nowo\InstanceSettingsBundle\Section\SectionGroups;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingsGroup;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionActionsInterface;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionHiddenSecretsInterface;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionInterface;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionNoticesInterface;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionRegistry;
use Nowo\InstanceSettingsBundle\Section\SettingType;
use Nowo\InstanceSettingsBundle\SectionTest\SectionTestRunner;
use Nowo\InstanceSettingsBundle\Security\AccessGuard;
use Nowo\InstanceSettingsBundle\Security\InstanceSettingsAccessCheckerInterface;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Nowo\InstanceSettingsBundle\Settings\MultiSectionSettingsWriterInterface;
use Nowo\InstanceSettingsBundle\Settings\SectionSave;
use Nowo\InstanceSettingsBundle\Settings\SectionSnapshot;
use Nowo\InstanceSettingsBundle\Settings\SnapshotSettingsWriterInterface;
use Nowo\InstanceSettingsBundle\Ui\ImagePreview;
use Nowo\InstanceSettingsBundle\Ui\SecretReveal;
use Nowo\InstanceSettingsBundle\Ui\SectionGroupTabs;
use Nowo\InstanceSettingsBundle\Ui\SectionLayout;
use Nowo\InstanceSettingsBundle\Ui\SectionTestButton;
use Nowo\InstanceSettingsBundle\Ui\SectionTestControls;
use Nowo\InstanceSettingsBundle\Ui\SettingsPageFactory;
use Nowo\InstanceSettingsBundle\Ui\SettingsPages;
use Nowo\UiKitBundle\Date\DateFormatterInterface;
use Nowo\UiKitBundle\Date\IsoDateFormatter;
use Nowo\UiKitBundle\View\Label;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

use function abs;
use function array_keys;
use function array_push;
use function array_unshift;
use function count;
use function explode;
use function http_build_query;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function sprintf;
use function str_starts_with;
use function urldecode;

/**
 * Shows and saves one settings section: the bundle's own section page and, since 1.6 (IS-1), the same page embedded
 * in a host route and layout ({@see self::handle()}).
 *
 * Both paths run the same code, so they enforce the same rules: the UI gate (`security.access_roles` or the custom
 * checker, area null) and the section area (`security.area_roles.<section>`) through {@see AccessGuard}, the
 * per-section CSRF token id, secrets that are never rendered back ("blank = keep", explicit "clear"), uploads through
 * the image pipeline of {@see InstanceSettingsInterface::save()}, and provider-dependent fields.
 *
 * Embedding only narrows: the nav shows the sections that are both allowlisted and open to the user, a section outside
 * the allowlist is a 404, and one the user may not open is denied exactly as on the bundle route. After a save the
 * user is redirected to the host route of the section, generated from its route name (never a URL from the request).
 *
 * Stateless (worker-safe): every dependency is a service; nothing is kept between calls.
 */
final readonly class SettingsSectionEmbedder
{
    /** Translation key (bundle domain) of the 1.9 notice shown while hidden secrets are dropped; override its text in the host translations. */
    public const HIDDEN_SECRETS_NOTICE = 'notice.hidden_secrets_dropped';

    /** Translation key (bundle domain) of the notice naming an invalid secret typed into a hidden row (1.9, keep_typed). */
    public const HIDDEN_SECRET_INVALID_NOTICE = 'notice.hidden_secret_invalid';

    /**
     * Translation key (bundle domain) of the notice naming a hidden locked secret row that received a typed value without
     * Replace (1.18.1, audit QC-I4).
     */
    public const HIDDEN_SECRET_LOCKED_NOTICE = 'notice.hidden_secret_locked';

    /** Translation key (bundle domain) of the error of a value typed into a locked secret row without Replace (1.17). */
    public const REPLACE_REQUIRED_ERROR = 'reveal.replace_required';

    /** Translation key (bundle domain) of the notice of an expiring secret within `warning_days` of its date (1.17). */
    public const SECRET_EXPIRING_NOTICE = 'secret_expiry.notice_expiring';

    /** Translation key (bundle domain) of the notice of an expired secret (1.17). */
    public const SECRET_EXPIRED_NOTICE = 'secret_expiry.notice_expired';

    /** Translation key (bundle domain) of the error of a field another editor changed since the form was opened (1.19). */
    public const CONFLICT_ERROR = 'flash.conflict';

    /** Token id prefix of the section forms (one id per section; shared by the bundle page and the embed). */
    public const CSRF_TOKEN_PREFIX = 'nowo_instance_settings_section_';

    /**
     * @param bool $portabilityEnabled `portability.web_ui` (the "Import / export" link of the bundle page)
     * @param HiddenSecrets $hiddenSecrets `web_ui.hidden_secrets` (1.9): a secret typed into a hidden row is dropped or saved
     * @param bool $hiddenSecretsNotice `web_ui.hidden_secrets_notice` (1.9): a notice above the form of a section with
     *                                  provider-dependent secrets while they are dropped
     * @param bool $unlayeredStyles `web_ui.unlayered_styles` (1.13): the pages link the unlayered bundle stylesheet
     * @param SectionLayout $sectionLayout `web_ui.section_layout` (1.14): field groups as subtabs or stacked (default)
     * @param string $groupParameter `web_ui.section_group_parameter` (1.14, audit MP-L1): query parameter of the open subtab
     * @param SecretRevealer|null $revealer secret reveal (1.15): the Reveal control of the revealable secret rows, for a
     *                                      user who may reveal; null = no reveal control at all
     * @param bool $revealOnToggle `web_ui.reveal_on_toggle` (1.16): the PasswordToggle eye of a revealable row reveals
     *                             the stored secret (same endpoint and checks as the Reveal button)
     * @param bool $revealToggleOnly `web_ui.reveal_toggle_only` (1.16): with the eye, no separate Reveal / Copy / Hide buttons
     * @param bool $revealInInput `web_ui.reveal_in_input` (1.17, with `reveal_on_toggle`): a revealable row holding a
     *                            stored secret is locked for every editor; a value typed into it is saved only with
     *                            its Replace box
     * @param ExpiringSecrets|null $expiringSecrets 1.17: stored expiry dates and warnings of the expiring secrets (null =
     *                                              the date rows start empty and no warning is shown)
     * @param SectionTestRunner|null $tester section tests (1.18): the Test buttons of a section with a tester, for a user
     *                                       who may test it; null = no Test button at all
     */
    public function __construct(
        private SettingsSectionRegistry $registry,
        private InstanceSettingsInterface $settings,
        private AccessGuard $guard,
        private SettingsPageFactory $pages,
        private FormFactoryInterface $formFactory,
        private Environment $twig,
        private UrlGeneratorInterface $urlGenerator,
        private ?RequestStack $requestStack = null,
        private bool $portabilityEnabled = true,
        private ?TranslatorInterface $translator = null,
        private HiddenSecrets $hiddenSecrets = HiddenSecrets::Drop,
        private bool $hiddenSecretsNotice = false,
        private bool $unlayeredStyles = false,
        private SectionLayout $sectionLayout = SectionLayout::Stacked,
        private string $groupParameter = SectionGroupTabs::QUERY_PARAMETER,
        private ?SecretRevealer $revealer = null,
        private bool $revealOnToggle = false,
        private bool $revealToggleOnly = false,
        private ?ExpiringSecrets $expiringSecrets = null,
        private bool $revealInInput = false,
        private ?SectionTestRunner $tester = null,
        private ?DateFormatterInterface $dates = null,
    ) {
    }

    /**
     * Shows (GET) or saves (POST) `$section` inside a host route: tabs for the allowlisted sections the user may open,
     * linked to the host routes; after a successful save, a redirect to the host route of `$section`.
     *
     * Call it from the host route's own controller (or a `forward()`), not from a Twig `render(controller())`
     * fragment: fragments are GET sub-requests, so a save would be dropped (refused with a LogicException).
     *
     * @throws NotFoundHttpException for an unknown section or one outside the allowlist
     * @throws LogicException for a fragment sub-request of a POST, or a host route that cannot be generated as a
     *                        local path (unknown route, missing parameter, another host or scheme)
     */
    public function handle(Request $request, string $section, SectionEmbedOptions $options): Response
    {
        $main = $this->requestStack?->getMainRequest();
        if ($main instanceof Request && $main !== $request && $main->isMethod(Request::METHOD_POST) && !$request->isMethod(Request::METHOD_POST)) {
            throw new LogicException('SettingsSectionEmbedder::handle() runs in a GET sub-request of a POST (Twig render(controller()) fragment?): the save would be dropped. Call it from the host route\'s controller or forward() to it.');
        }

        return $this->process($request, $section, $options, $this->hostUrls($options));
    }

    /**
     * The bundle's own section page ({@see SettingsController::section()}).
     *
     * @internal
     */
    public function handleBundlePage(Request $request, string $section): Response
    {
        // 1.16: configured section icons / hidden sections naming no registered section are ignored (debug line).
        $this->pages->navigation()->reportUnknown($this->registry->names());

        return $this->process($request, $section, null, []);
    }

    /**
     * Sections the user may open (the UI gate and their own area), in registry order; with `$options`, only the
     * allowlisted ones. Empty when the UI gate denies the user.
     *
     * @return array<string, SettingsSectionInterface>
     */
    public function accessibleSections(?SectionEmbedOptions $options = null): array
    {
        if (!$this->guard->isGranted()) {
            return [];
        }
        $sections = [];
        foreach ($this->registry->all() as $name => $section) {
            if ((!$options instanceof SectionEmbedOptions || $options->allows($name)) && $this->guard->isGranted($name)) {
                $sections[$name] = $section;
            }
        }

        return $sections;
    }

    /**
     * @param array<string, string> $hostUrls section => host URL of an embed (checked by {@see self::hostUrls()})
     */
    private function process(Request $request, string $section, ?SectionEmbedOptions $options, array $hostUrls): Response
    {
        // The UI gate first, on every path (audit JE-L1). On the bundle route InstanceSettingsAccessListener has already
        // passed it (same check, same message), so its output and order do not change; a host route or a direct call
        // is not behind the listener. A user without UI access is denied for every section name, allowlisted or not,
        // so the embed cannot be used to probe the registry.
        if (!$this->guard->isGranted()) {
            $this->guard->deny('Access denied to the instance settings UI.');
        }
        if (!$this->registry->has($section) || ($options instanceof SectionEmbedOptions && !$options->allows($section))) {
            throw new NotFoundHttpException('Unknown settings section.');
        }
        if (!$this->guard->isGranted($section)) {
            $this->guard->deny('Access denied to this settings section.');
        }

        $definition    = $this->registry->get($section);
        $fields        = $this->registry->fields($section);
        $hiddenSecrets = $definition instanceof SettingsSectionHiddenSecretsInterface ? $definition->getHiddenSecrets() : $this->hiddenSecrets;
        $stored        = [];
        $images        = [];
        $previews      = [];
        $imageUrls     = [];
        foreach ($fields as $name => $field) {
            if ($field->secret) {
                $stored[$name] = $this->settings->hasSecret($section . '.' . $name);
            }
            if ($field->image !== null) {
                $file          = $this->settings->getFile($section . '.' . $name);
                $images[$name] = $file instanceof StoredSettingFile;
                if ($file instanceof StoredSettingFile && $file->url() !== null) {
                    // 1.12: the stored image is shown in the field's own image input box (file route URL only).
                    $imageUrls[$name] = $file->url();
                }
                // 1.5 (audit IO Q3): opt-in preview of the stored image, by its file route URL only.
                $preview = $file instanceof StoredSettingFile && ($field->formOptions['preview'] ?? false) === true ? ImagePreview::of($file, $field, $definition->getTranslationDomain()) : null;
                if ($preview instanceof ImagePreview) {
                    $previews[] = $preview;
                }
            }
        }

        $data = $this->settings->getSection($section);
        foreach ($fields as $name => $field) {
            if ($field->type === SettingType::Color && !$field->readOnly && !$this->settings->isOverridden($section . '.' . $name)) {
                // 1.12 (audit LM-M1): an unstored colour is empty in the form (= follow the preset), never its default:
                // a stored colour equal to the default stays stored on an untouched re-submit.
                $data[$name] = null;
            }
        }

        // 1.15: the Reveal control, only for a user who may reveal (the plaintext itself never reaches the page).
        $reveal = $this->secretReveal($section);

        // 1.17 (web_ui.reveal_in_input, owner decisions): every secret row holding a stored secret is locked — revealable
        // or not (D-I3) — for every editor of the section, whether or not this user may reveal it.
        $locked = [];
        if ($this->revealOnToggle && $this->revealInInput) {
            foreach ($fields as $name => $field) {
                if ($field->secret && ($stored[$name] ?? false)) {
                    $locked[] = $name;
                }
            }
        }

        // 1.17: the stored expiry dates and the warnings of the expiring secrets (no query for other sections).
        $expiryDates    = [];
        $expiryWarnings = [];
        if ($this->expiringSecrets instanceof ExpiringSecrets && $this->hasExpiringSecrets($fields)) {
            $expiryDates    = $this->expiringSecrets->datesOf($section);
            $expiryWarnings = $this->expiringSecrets->warnings($section);
        }

        // 1.28: env-locked plain fields (disabled rows naming their source) and the attached sections this user may open.
        $envLocked = EnvLocks::sources($definition, $fields);
        $attached  = $this->attachedSections($section);

        $form = $this->formFactory->create(SettingsSectionType::class, $data, [
            'section'            => $definition,
            'fields'             => $fields,
            'stored_secrets'     => $stored,
            'stored_images'      => $images,
            'stored_image_urls'  => $imageUrls,
            'csrf_token_id'      => self::CSRF_TOKEN_PREFIX . $section,
            'hidden_secrets'     => $hiddenSecrets,
            'revealable_secrets' => $reveal instanceof SecretReveal ? array_keys($reveal->urls) : [],
            // 1.17: expiry date rows of the expiring secrets.
            'secret_expiry_dates'    => $expiryDates,
            'secret_expiry_warnings' => $expiryWarnings,
            'locked_secrets'         => $locked,
            'env_locked'             => $envLocked,
            // 1.19: the section as this editor sees it (a save keeps what another editor saved meanwhile).
            'base_token' => $this->settings instanceof SnapshotSettingsWriterInterface ? $this->settings->snapshot($section)?->token() : null,
        ]);
        foreach ($attached as $name => [$attachedDefinition, $attachedFields, $attachedLocks]) {
            $form->add(SettingsSectionType::attachedKey($name), SettingsSectionType::class, $this->attachedOptions($form, $name, $attachedDefinition, $attachedFields, $attachedLocks));
        }
        $form->handleRequest($request);
        // 1.14: the field groups as subtabs (one form: hidden panels still submit their fields); [] = stacked.
        $groups         = ($options->sectionLayout ?? $this->sectionLayout) === SectionLayout::Tabs ? $this->shownGroups(SectionGroups::resolve($definition, $fields), $fields, $data) : [];
        $groupParameter = $options->groupParameter ?? $this->groupParameter;
        $requestedGroup = $this->requestedGroup($request, $groups, $groupParameter);

        // 1.17 (audit L1): a value typed into a locked row without its Replace box (no JavaScript, stale assets, a host
        // template without the lock script, a row locked after the page was rendered) refuses the save with an error on
        // that row, instead of being dropped under "Settings saved.".
        $refused = $form->isSubmitted() && $form->isValid() ? $this->typedIntoLockedRows($form, $locked) : [];
        foreach ($refused as $name) {
            $form->get($name)->addError(new FormError($this->trans(self::REPLACE_REQUIRED_ERROR)));
        }
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
        if ($refused === [] && $form->isSubmitted() && $form->isValid()) {
            try {
                $values  = $this->submittedValues($form, $fields, $hiddenSecrets, $expiryDates, $locked, array_keys($envLocked));
                $base    = $this->settings instanceof SnapshotSettingsWriterInterface && $form->has(SettingsSectionType::BASE_FIELD) ? SectionSnapshot::fromToken($section, $form->get(SettingsSectionType::BASE_FIELD)->getData()) : null;
                $changed = match (true) {
                    $attached !== []                                                                               => $this->saveWithAttached($form, $section, $values, $base, $attached),
                    $base instanceof SectionSnapshot && $this->settings instanceof SnapshotSettingsWriterInterface => $this->settings->saveSince($section, $values, $base, SettingsChangedEvent::ORIGIN_FORM),
                    default                                                                                        => $this->settings->save($section, $values, SettingsChangedEvent::ORIGIN_FORM),
                };
                $this->addFlash('success', $this->trans($changed === [] ? 'flash.unchanged' : 'flash.saved'));

                // 1.14: back to the open subtab (a known group code only, never a raw request value).
                $query = $requestedGroup === null ? [] : [$groupParameter => $requestedGroup];
                if (!$options instanceof SectionEmbedOptions) {
                    return new RedirectResponse($this->urlGenerator->generate(InstanceSettingsRoutes::SECTION, ['section' => $section] + $query));
                }

                return new RedirectResponse($requestedGroup === null ? $hostUrls[$section] : $this->withQueryParameter($hostUrls[$section], $groupParameter, $requestedGroup));
            } catch (InvalidSettingValueException $e) {
                self::addViolations($form, $e);
            } catch (InvalidSectionValuesException $e) {
                // 1.28: every refused section (the host or an attached one) shows its errors in its own rows; nothing saved.
                foreach ($e->sections as $name => $refusal) {
                    self::addViolations(self::sectionForm($form, $section, $name), $refusal);
                }
            } catch (SettingsConflictException $e) {
                // 1.19: another editor changed these fields since the page was opened; nothing was saved (409).
                $status = Response::HTTP_CONFLICT;
                $target = self::sectionForm($form, $section, $e->section);
                foreach ($e->fields as $name) {
                    ($target->has($name) ? $target->get($name) : $target)->addError(new FormError($this->trans(self::CONFLICT_ERROR)));
                }
            }
        }

        $context = new SectionActionContext($section, $request, $this->guard->user());
        $actions = $definition instanceof SettingsSectionActionsInterface ? $definition->getActions($context) : [];
        $given   = [];
        foreach ($definition instanceof SettingsSectionNoticesInterface ? $definition->getNotices($context) : [] as $notice) {
            $given[] = $notice;
        }
        $notices = $this->pages->notices($given, $definition->getTranslationDomain());
        if ($this->hiddenSecretsNotice && $hiddenSecrets === HiddenSecrets::Drop && $this->hasHiddenSecrets($fields)) {
            // 1.9 (Beacon spec 222): say that a secret typed for a provider that is not selected is not saved.
            $notices[] = new Label(self::HIDDEN_SECRETS_NOTICE, NowoInstanceSettingsBundle::TRANSLATION_DOMAIN);
        }
        foreach ($expiryWarnings as $name => $warning) {
            // 1.17: one warning per expiring secret within the window or expired; the label is a translated parameter,
            // escaped with the notice when the page renders it.
            $notices[] = new Label($warning->isExpired() ? self::SECRET_EXPIRED_NOTICE : self::SECRET_EXPIRING_NOTICE, NowoInstanceSettingsBundle::TRANSLATION_DOMAIN, [
                '%field%' => $this->trans($fields[$name]->labelKey(), [], $definition->getTranslationDomain()),
                '%date%'  => ($this->dates ?? new IsoDateFormatter())->format($warning->expiresOn, DateFormatterInterface::DATE),
                '%days%'  => abs($warning->daysLeft),
            ]);
        }
        if ($form->isSubmitted() && ($hiddenSecrets === HiddenSecrets::KeepTyped || $locked !== [])) {
            // 1.9 (audit KB-I-L1): an invalid secret typed into a hidden row refuses the save with an error the user
            // cannot see; name it above the form. 1.18.1: also a value typed into a hidden locked row without Replace.
            array_push($notices, ...$this->hiddenSecretErrors($form, $fields, $definition->getTranslationDomain(), $refused));
        }

        $formView = $form->createView();
        if ($options instanceof SectionEmbedOptions) {
            $tabs = [];
            foreach ($this->accessibleSections($options) as $name => $tab) {
                $tabs[$name] = ['section' => $tab, 'href' => $hostUrls[$name]];
            }
            $page     = $this->pages->embeddedSection($tabs, $section, $formView, $actions, $options->header, $options->layout);
            $template = $options->template ?? $this->pages->template('section');
            $extra    = $options->context;
        } else {
            $page     = $this->pages->section($this->accessibleSections(), $section, $formView, $actions, $this->canUsePortability());
            $template = $this->pages->template('section');
            $extra    = [];
        }

        $content = $this->twig->render($template, [
            'page'    => $page,
            'section' => $section,
            'notices' => $notices,
            // 1.29: the tone of each notice by position; the bundle's own notices, added after the section's, are warnings.
            'notice_tones'   => SettingsPageFactory::noticeTones($given),
            'image_previews' => $previews,
            // 1.8: an image field with the crop step: the page loads UiKit's image-crop script.
            'image_crop' => SettingImageCrop::inForm($form),
            // 1.25.1: `data-controller="visible-when"` of the section (empty without a provider-dependent row): printed
            // inside `#nowo-ui-settings-<id>`, so a host embedding only the section keeps the toggles.
            'visible_when' => SettingsPageFactory::visibleWhenContainer($formView),
            // 1.12: a colour field: the page loads the colour script and the bundle stylesheet.
            'color_picker' => SettingsPageFactory::hasColorRows($formView),
            // 1.12: image fields in UiKit's image input box: the page loads its script and the bundle stylesheet (cards);
            // 1.13 (audit LM29-I3): not when every image field sets image_input: false.
            'image_input' => SettingImageType::inputInForm($form),
            // 1.13 (audit LM29-I1): the stylesheet build the bundle partials link (layered by default).
            'unlayered_styles' => $this->unlayeredStyles,
            // 1.14: subtabs of the field groups (web_ui.section_layout: tabs); null in the stacked layout. A reserved key
            // (audit MP-I3): always set here, so a host context value never wins.
            // 1.15: the Reveal control of the revealable secret rows (null = none, or the user may not reveal).
            'secret_reveal' => $reveal,
            // 1.17: locked secret rows on the page: the reveal script is loaded for them even without a reveal control.
            'secret_lock'    => $locked !== [],
            'section_groups' => $groups === [] ? null : SectionGroupTabs::build($section, $groups, $definition->getTranslationDomain(), $formView, $requestedGroup, $groupParameter),
            // 1.29: a secret with a Replace box or an expiry date: drawn with those rows as one group.
            'secret_groups' => SettingsPageFactory::hasSecretGroups($formView),
            // 1.29: a field shown as text: the page loads the bundle stylesheet.
            'read_only_rows' => SettingsPageFactory::hasReadOnlyRows($formView),
            // 1.18: the Test buttons (null = no tester, or the user may not test: the page is unchanged).
            'section_test' => $this->sectionTest($section, $definition->getTranslationDomain()),
        ] + ($options instanceof SectionEmbedOptions ? ['embedded' => true] : []) + $extra);

        return new Response($content, $status);
    }

    /**
     * 1.28: the sections attached to `$host` that the current user may open (their own area, `security.area_roles.<section>`):
     * name => [definition, fields, env-locked sources]. A section the user may not open is left out of the page, so a
     * value posted for it is an extra field and the whole form is refused (deny by default). Saving attached sections
     * needs a store that saves several sections in one unit ({@see MultiSectionSettingsWriterInterface}).
     *
     * @throws LogicException when the host has attached sections and the store cannot save them together
     *
     * @return array<string, array{0: SettingsSectionInterface, 1: array<string, SettingField>, 2: array<string, string>}>
     */
    private function attachedSections(string $host): array
    {
        $attached = [];
        foreach ($this->registry->attachedTo($host) as $name) {
            $this->multiSectionWriter($host);
            if (!$this->guard->isGranted($name)) {
                continue;
            }
            $definition      = $this->registry->get($name);
            $fields          = $this->registry->fields($name);
            $attached[$name] = [$definition, $fields, EnvLocks::sources($definition, $fields)];
        }

        return $attached;
    }

    /**
     * The store as a multi-section writer (1.28), for a host section with attached sections.
     *
     * @throws LogicException when the aliased store cannot save several sections in one unit of work
     */
    private function multiSectionWriter(string $host): MultiSectionSettingsWriterInterface
    {
        if (!$this->settings instanceof MultiSectionSettingsWriterInterface) {
            throw new LogicException(sprintf('Instance settings section "%s" has attached sections (nowo_instance_settings.attached_sections): the aliased InstanceSettingsInterface must implement MultiSectionSettingsWriterInterface to save them in one unit of work.', $host));
        }

        return $this->settings;
    }

    /**
     * Options of the fieldset of an attached section (1.28): its own fields, values, env-locked rows and snapshot token,
     * its label and intro (in its own translation domain), no CSRF token of its own (the page form's token covers it).
     *
     * @param FormInterface<mixed> $form the host section's form
     * @param array<string, SettingField> $fields
     * @param array<string, string> $envLocked
     *
     * @return array<string, mixed>
     */
    private function attachedOptions(FormInterface $form, string $name, SettingsSectionInterface $definition, array $fields, array $envLocked): array
    {
        $key    = SettingsSectionType::attachedKey($name);
        $domain = $definition->getTranslationDomain();
        $intro  = $definition->getIntro();

        return [
            'section'            => $definition,
            'fields'             => $fields,
            'mapped'             => false,
            'data'               => $this->settings->getSection($name),
            'csrf_protection'    => false,
            'label'              => $definition->getLabel(),
            'translation_domain' => $domain,
            'help'               => match (true) {
                $intro instanceof Label               => new TranslatableMessage($intro->key, $intro->params, $intro->domain),
                $intro instanceof TranslatableMessage => new TranslatableMessage($intro->getMessage(), $intro->getParameters(), $intro->getDomain() ?? $domain),
                is_string($intro)                     => new TranslatableMessage($intro, [], $domain),
                default                               => null,
            },
            'row_attr'          => [SettingsSectionType::ATTACHED_ATTRIBUTE => $name],
            'block_prefix'      => SettingsSectionType::ATTACHED_BLOCK_PREFIX,
            'env_locked'        => $envLocked,
            'presence_marker'   => true,
            'visible_when_root' => $form->getName() === '' ? $key : $form->getName() . '[' . $key . ']',
            'base_token'        => $this->settings instanceof SnapshotSettingsWriterInterface ? $this->settings->snapshot($name)?->token() : null,
        ];
    }

    /**
     * Saves the host section and its attached sections in one unit of work (1.28): the host first, then each attached
     * section whose fieldset was submitted, all under their own section locks taken in the lock order; nothing is saved
     * when any of them is refused or conflicts.
     *
     * @param FormInterface<mixed> $form
     * @param array<string, mixed> $values the host section's values
     * @param array<string, array{0: SettingsSectionInterface, 1: array<string, SettingField>, 2: array<string, string>}> $attached
     *
     * @return list<string> the saved keys (`<field>` of the host, `<section>.<field>` of an attached section)
     */
    private function saveWithAttached(FormInterface $form, string $section, array $values, ?SectionSnapshot $base, array $attached): array
    {
        $saves = [new SectionSave($section, $values, $base)];
        foreach ($attached as $name => [, $fields, $envLocked]) {
            $child = $form->get(SettingsSectionType::attachedKey($name));
            if ($child->get(SettingsSectionType::PRESENCE_FIELD)->getData() !== '1') {
                // A request without the fieldset (an older page) leaves the attached section as stored.
                continue;
            }
            $saves[] = new SectionSave(
                $name,
                $this->submittedValues($child, $fields, HiddenSecrets::Drop, [], [], array_keys($envLocked)),
                $child->has(SettingsSectionType::BASE_FIELD) ? SectionSnapshot::fromToken($name, $child->get(SettingsSectionType::BASE_FIELD)->getData()) : null,
            );
        }
        $saved = [];
        foreach ($this->multiSectionWriter($section)->saveAll($saves, SettingsChangedEvent::ORIGIN_FORM) as $name => $fields) {
            foreach ($fields as $field) {
                $saved[] = $name === $section ? $field : $name . '.' . $field;
            }
        }

        return $saved;
    }

    /**
     * The form of `$name` on the page of `$host`: the page form itself, or the fieldset of an attached section (1.28).
     *
     * @param FormInterface<mixed> $form
     *
     * @return FormInterface<mixed>
     */
    private static function sectionForm(FormInterface $form, string $host, string $name): FormInterface
    {
        $key = SettingsSectionType::attachedKey($name);

        return $name !== $host && $form->has($key) ? $form->get($key) : $form;
    }

    /**
     * The messages of a refused save on the rows of its form (a field without a row: on the form itself).
     *
     * @param FormInterface<mixed> $form
     */
    private static function addViolations(FormInterface $form, InvalidSettingValueException $e): void
    {
        foreach ($e->violations as $name => $messages) {
            foreach ($messages as $message) {
                ($form->has($name) ? $form->get($name) : $form)->addError(new FormError($message));
            }
        }
    }

    /**
     * The Reveal control of `$section` (1.15): the endpoint URL of every revealable secret field the current user may
     * reveal, or null when the section declares none, the revealer is missing, or the user may not reveal. The
     * permission is checked here only to decide whether the control is rendered; the endpoint checks it again.
     */
    private function secretReveal(string $section): ?SecretReveal
    {
        $fields = $this->revealer?->revealableFields($section) ?? [];
        if ($fields === [] || $this->revealer?->canReveal($section) !== true) {
            return null;
        }
        $urls = [];
        foreach ($fields as $field) {
            $urls[$field] = $this->urlGenerator->generate(InstanceSettingsRoutes::REVEAL, ['section' => $section, 'field' => $field]);
        }

        return new SecretReveal($section, $urls, $this->revealOnToggle, $this->revealOnToggle && $this->revealToggleOnly, $this->revealOnToggle && $this->revealInInput);
    }

    /**
     * The Test buttons of `$section` (1.18): one per registered tester the current user may run, each with its last
     * stored report, or null when the section has none (the page then carries no test markup at all). The permission is
     * checked here only to decide whether the buttons are rendered; the endpoint checks it again.
     */
    private function sectionTest(string $section, string $domain): ?SectionTestControls
    {
        $groups = $this->tester?->testableGroups($section) ?? [];
        if ($groups === [] || !$this->tester instanceof SectionTestRunner) {
            return null;
        }
        $last    = $this->tester->lastReports($section);
        $buttons = [];
        foreach ($groups as $group) {
            $resolved = $this->tester->group($section, $group);
            $report   = $last[$group ?? ''] ?? null;
            $button   = new SectionTestButton(
                $group,
                $resolved instanceof SettingsGroup ? new Label($resolved->labelKey($section), $resolved->translationDomain ?? $domain) : null,
                $report === null ? null : $this->tester->view($report, $domain),
            );
            if ($group === null) {
                array_unshift($buttons, $button);
            } else {
                $buttons[] = $button;
            }
        }

        return new SectionTestControls($section, $this->urlGenerator->generate(InstanceSettingsRoutes::TEST, ['section' => $section]), $domain, $buttons);
    }

    /**
     * Host URL of every allowlisted section, generated once per {@see self::handle()} before any check (audit JE-L3:
     * a typo, a missing parameter or a wrong section parameter fails for every user, not only for those who see that
     * tab). Each URL must be a local absolute path, `/` not followed by `/` or `\` (audit JE-I1): a route on another
     * host or scheme (network path or absolute URL, e.g. from a host placeholder) is refused, so the redirect after a
     * save never leaves the current host.
     *
     * @return array<string, string>
     */
    private function hostUrls(SectionEmbedOptions $options): array
    {
        $urls = [];
        foreach ($options->sections as $section) {
            [$route, $parameters] = $options->routeOf($section);
            try {
                $url = $this->urlGenerator->generate($route, $parameters);
            } catch (RoutingException $e) {
                throw new LogicException(sprintf('The host route "%s" of the embedded section "%s" cannot be generated: %s', $route, $section, $e->getMessage()), 0, $e);
            }
            if (!str_starts_with($url, '/') || str_starts_with($url, '//') || str_starts_with($url, '/\\')) {
                throw new LogicException(sprintf('The host route "%s" of the embedded section "%s" must generate a local path (got "%s"): no other host or scheme.', $route, $section, $url));
            }
            $urls[$section] = $url;
        }

        return $urls;
    }

    /**
     * Values to save: every field visible for the submitted values (provider-dependent fields hidden for the submitted
     * controlling value are left out, so "empty = delete" and validation only apply to visible fields), plus a null
     * for a hidden secret whose "clear" box was checked (with {@see HiddenSecrets::KeepTyped}, 1.9: a hidden secret is
     * handled as a visible one: a typed value is written too, blank keeps).
     *
     * 1.17: the expiry date of an expiring secret (`<field>:expires_on`) is passed only when the user changed it, so a
     * new secret typed with the date left as it was clears the date (the save rule), and an untouched date is never
     * rewritten.
     *
     * @param FormInterface<mixed> $form
     * @param array<string, SettingField> $fields
     *                                            1.17 (web_ui.reveal_in_input): a locked row (`$locked`) keeps its stored secret whatever value was submitted for it
     *                                            (a read-only input edited in the browser changes nothing), unless its Replace box is ticked; its clear box still
     *                                            deletes it.
     * @param array<string, DateTimeImmutable> $expiryDates stored expiry dates (field => date)
     * @param list<string> $locked locked secret rows (field names)
     * @param list<string> $envLocked 1.28: env-locked plain rows (disabled; never sent to the store)
     *
     * @return array<string, mixed>
     */
    private function submittedValues(FormInterface $form, array $fields, HiddenSecrets $hiddenSecrets, array $expiryDates = [], array $locked = [], array $envLocked = []): array
    {
        /** @var array<string, mixed> $data */
        $data   = (array) $form->getData();
        $values = [];
        foreach ($fields as $name => $field) {
            if ($field->readOnly || in_array($name, $envLocked, true)) {
                // 1.29: a read-only field is never saved from a form, whatever was posted for it.
                continue;
            }
            if (!$field->isVisibleFor($data) && (!$field->secret || $hiddenSecrets !== HiddenSecrets::KeepTyped)) {
                // Hidden for the submitted provider (1.3): neither validated nor written; its stored row is kept,
                // except an explicit "clear" on a secret, which deletes it (never writes a value).
                if ($field->secret) {
                    SecretFieldApplier::applyData($form->get($name)->getData(), static function (?string $secret) use (&$values, $name): void {
                        if ($secret === null) {
                            $values[$name] = null;
                        }
                    });
                }

                continue;
            }
            if ($field->image !== null) {
                // Image (1.4): a new upload replaces, "remove" deletes the row, nothing keeps the stored image.
                $child  = $form->get($name);
                $upload = $child->get(SettingImageType::FILE)->getData();
                if ($upload instanceof UploadedFile) {
                    $values[$name] = $upload;
                } elseif ($child->has(SettingImageType::REMOVE) && $child->get(SettingImageType::REMOVE)->getData() === true) {
                    $values[$name] = null;
                }

                continue;
            }
            if (!$field->secret) {
                $values[$name] = $data[$name] ?? null;

                continue;
            }
            $replace = SettingsSectionType::replaceKey($name);
            $typed   = !in_array($name, $locked, true) || ($form->has($replace) && $form->get($replace)->getData() === true);
            SecretFieldApplier::applyData($form->get($name)->getData(), static function (?string $secret) use (&$values, $name, $typed): void {
                if ($secret === null || $typed) {
                    $values[$name] = $secret;
                }
            });
            $key = SettingField::expiryKey($name);
            if ($field->expires && $form->has($key)) {
                $date   = $form->get($key)->getData();
                $date   = $date instanceof DateTimeInterface ? ExpiryDate::of($date) : null;
                $stored = $expiryDates[$name] ?? null;
                if (($date instanceof DateTimeImmutable ? ExpiryDate::format($date) : null) !== ($stored === null ? null : ExpiryDate::format($stored))) {
                    $values[$key] = $date;
                }
            }
        }

        return $values;
    }

    /**
     * Locked secret rows (1.17) that received a typed value without their Replace box and without the clear box (which
     * wins and deletes, as everywhere). A row hidden by its `visible_when` switch counts the same as a visible one
     * (1.18.1, Beacon report): the form keeps its typed value ({@see SettingsSectionType::keepHiddenFields()}) so that the
     * answer is the same 422 with the same error, in both `hidden_secrets` modes, instead of a 302 that drops it.
     *
     * @param FormInterface<mixed> $form
     * @param list<string> $locked
     *
     * @return list<string>
     */
    private function typedIntoLockedRows(FormInterface $form, array $locked): array
    {
        $refused = [];
        foreach ($locked as $name) {
            $replace = SettingsSectionType::replaceKey($name);
            if ($form->has($replace) && $form->get($replace)->getData() === true) {
                continue;
            }
            $submitted = $form->get($name)->getData();
            $value     = is_array($submitted) ? $submitted[SecretFieldApplier::KEY_VALUE] ?? null : null;
            if (is_string($value) && $value !== '' && ($submitted[SecretFieldApplier::KEY_CLEAR] ?? false) !== true) {
                $refused[] = $name;
            }
        }

        return $refused;
    }

    /**
     * Whether a section declares an expiring secret (1.17).
     *
     * @param array<string, SettingField> $fields
     */
    private function hasExpiringSecrets(array $fields): bool
    {
        foreach ($fields as $field) {
            if ($field->expires) {
                return true;
            }
        }

        return false;
    }

    /**
     * One notice per provider-dependent secret hidden for the submitted values that carries an error (keep_typed: the
     * typed value was validated but its row is hidden): `%field%` is its translated label, `%message%` its first error.
     * A refused locked row (1.18.1) gets the notice that says how to replace it instead.
     *
     * @param FormInterface<mixed> $form
     * @param array<string, SettingField> $fields
     * @param list<string> $refused locked rows refused for a value typed without Replace
     *
     * @return list<Label>
     */
    private function hiddenSecretErrors(FormInterface $form, array $fields, string $domain, array $refused): array
    {
        /** @var array<string, mixed> $data */
        $data    = (array) $form->getData();
        $notices = [];
        foreach ($fields as $name => $field) {
            if (!$field->secret || $field->visibleWhen === null || $field->isVisibleFor($data)) {
                continue;
            }
            if (in_array($name, $refused, true)) {
                $notices[] = new Label(self::HIDDEN_SECRET_LOCKED_NOTICE, NowoInstanceSettingsBundle::TRANSLATION_DOMAIN, [
                    '%field%' => $this->trans($field->labelKey(), [], $domain),
                ]);

                continue;
            }
            foreach ($form->get($name)->getErrors(true) as $error) {
                // The first error only: one notice per field.
                $notices[] = new Label(self::HIDDEN_SECRET_INVALID_NOTICE, NowoInstanceSettingsBundle::TRANSLATION_DOMAIN, [
                    '%field%'   => $this->trans($field->labelKey(), [], $domain),
                    '%message%' => $error->getMessage(),
                ]);

                break;
            }
        }

        return $notices;
    }

    /**
     * The groups that have a row to show (1.29): a group holding only read-only fields that are left out while empty gets
     * no subtab; [] when fewer than two are left, as in {@see SectionGroups::resolve()}.
     *
     * @param list<SettingsGroup> $groups
     * @param array<string, SettingField> $fields
     * @param array<string, mixed> $data effective values shown by the form
     *
     * @return list<SettingsGroup>
     */
    private function shownGroups(array $groups, array $fields, array $data): array
    {
        $shown = [];
        foreach ($groups as $group) {
            foreach ($group->fields as $name) {
                if (!SettingReadOnlyType::isLeftOut($fields[$name], $data[$name] ?? null)) {
                    $shown[] = $group;

                    break;
                }
            }
        }

        return count($shown) < 2 ? [] : $shown;
    }

    /**
     * The open-subtab code of the request (`?<parameter>=`) when the section page has that group (1.14), else null.
     *
     * @param list<SettingsGroup> $groups
     */
    private function requestedGroup(Request $request, array $groups, string $parameter): ?string
    {
        $code = $request->query->all()[$parameter] ?? null;
        foreach (is_string($code) ? $groups : [] as $group) {
            if ($group->code === $code) {
                return $code;
            }
        }

        return null;
    }

    /**
     * `$url` with `$name` set to `$value` (audit MP-L1): an existing `$name` in its query is replaced, never duplicated;
     * every other parameter of the host URL is kept as generated.
     */
    private function withQueryParameter(string $url, string $name, string $value): string
    {
        [$path, $query] = explode('?', $url, 2) + [1 => ''];
        $pairs          = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair !== '' && urldecode(explode('=', $pair, 2)[0]) !== $name) {
                $pairs[] = $pair;
            }
        }
        $pairs[] = http_build_query([$name => $value]);

        return $path . '?' . implode('&', $pairs);
    }

    /**
     * Whether a section has a provider-dependent secret (a row that may be hidden while a secret is typed into it).
     *
     * @param array<string, SettingField> $fields
     */
    private function hasHiddenSecrets(array $fields): bool
    {
        foreach ($fields as $field) {
            if ($field->secret && $field->visibleWhen !== null) {
                return true;
            }
        }

        return false;
    }

    private function canUsePortability(): bool
    {
        return $this->portabilityEnabled && $this->guard->isGranted(InstanceSettingsAccessCheckerInterface::AREA_PORTABILITY);
    }

    /**
     * Like AbstractController::addFlash(): the session of the request stack (a missing session is the host's error).
     */
    private function addFlash(string $type, string $message): void
    {
        $session = $this->requestStack?->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            // @igor-ignore - The session belongs to the current request (request stack); nothing is kept on the service.
            $session->getFlashBag()->add($type, $message);
        }
    }

    /**
     * @param array<string, int|string> $params
     */
    private function trans(string $key, array $params = [], string $domain = SettingsPages::DOMAIN): string
    {
        return $this->translator instanceof TranslatorInterface ? $this->translator->trans($key, $params, $domain) : $key;
    }
}
