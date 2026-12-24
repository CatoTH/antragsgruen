<?php

namespace app\models\settings;

use app\components\{LanguageTools, RequestContext, StaticResourceTools, yii\MessageSource, UrlHelper};
use app\controllers\Base;
use app\models\db\Consultation;
use app\models\exceptions\Internal;
use app\models\layoutHooks\{Hooks, StdHooks};
use yii\base\Action;
use yii\helpers\Html;
use yii\web\{AssetBundle, Controller, View};

class Layout
{
    public const SIDEBAR_TYPE_CONSULTATION = 0;
    public const SIDEBAR_TYPE_MOTION = 1;
    public const SIDEBAR_TYPE_AMENDMENT = 2;

    public array $menu = [];
    public array $breadcrumbs = [];
    public array $multimenu = [];
    public string $preSidebarHtml = '';
    public string $postSidebarHtml = '';
    public array $menusHtml = [];
    public array $menusHtmlSmall = [];
    public ?int $menuSidebarType = null;
    public string $menusSmallAttachment = '';
    public bool $robotsNoindex = false;
    public ?string $ogImage = null;
    public array $extraCss = [];
    public array $inlineCss = [];
    public array $extraJs = [];
    public array $bodyCssClasses = [];
    public array $onloadJs = [];
    public array $jsTranslations = [];
    public bool $fullWidth = false;
    public bool $fullScreen = false;
    public ?string $mainCssFile = null;
    public bool $provideJwt = false;
    public ?string $canonicalUrl = null;
    public array $alternateLanuages = [];
    public array $feeds = [];

    /**
     * Data channels (see \app\components\LiveDataChannels) the widgets of this page need to be kept
     * up to date with, either by polling or by live events.
     *
     * @var array<string, array{role: string, channel: string}>
     */
    public array $liveDataChannels = [];

    protected ?Consultation $consultation = null;

    /**
     * @return string[][]
     */
    public static function getCssLayouts(?View $view = null): array
    {
        $pluginLayouts = [];
        foreach (AntragsgruenApp::getActivePlugins() as $pluginId => $pluginClass) {
            foreach ($pluginClass::getProvidedLayouts($view) as $layoutId => $layout) {
                $pluginLayouts['layout-plugin-' . $pluginId . '-' . $layoutId] = [
                    'id'      => 'layout-plugin-' . $pluginId . '-' . $layoutId,
                    'title'   => $layout['title'],
                    'preview' => $layout['preview'],
                ];
            }
        }

        return array_merge([
            'layout-classic' => [
                'id'      => 'layout-classic',
                'title'   => 'Standard',
                'preview' => StaticResourceTools::getResolvedResourceBase() . 'img/layout-preview-std.png',
            ],
            'layout-dbjr'    => [
                'id'      => 'layout-dbjr',
                'title'   => 'DBJR',
                'preview' => StaticResourceTools::getResolvedResourceBase() . 'img/layout-preview-dbjr.png',
            ],
        ], $pluginLayouts);
    }

    /**
     * @return array{title: string, preview: string|null, bundle: class-string, hooks?: class-string<Hooks>, odtTemplate?: string}|null
     */
    public static function getLayoutPluginDef(string $layout): ?array
    {
        foreach (AntragsgruenApp::getActivePlugins() as $pluginId => $plugin) {
            foreach ($plugin::getProvidedLayouts(null) as $layoutId => $layoutDef) {
                if ($layout === 'layout-plugin-' . $pluginId . '-' . $layoutId) {
                    return $layoutDef;
                }
            }
        }
        return null;
    }

    public function setLayout(string $layout): void
    {
        $this->mainCssFile = $layout;
        \app\models\layoutHooks\Layout::addHook(new StdHooks($this, $this->consultation));

        $layoutDef = static::getLayoutPluginDef($layout);
        if ($layoutDef && isset($layoutDef['hooks']) && $layoutDef['hooks']) {
            $hook = new $layoutDef['hooks']($this, $this->consultation);
            \app\models\layoutHooks\Layout::addHook($hook);
        }

        foreach (AntragsgruenApp::getActivePlugins() as $plugin) {
            foreach ($plugin::getForcedLayoutHooks($this, $this->consultation) as $hook) {
                \app\models\layoutHooks\Layout::addHook($hook);
            }
        }
    }

    public static function getDefaultLayout(): string
    {
        foreach (AntragsgruenApp::getActivePlugins() as $plugin) {
            if ($plugin::overridesDefaultLayout()) {
                return $plugin::overridesDefaultLayout();
            }
        }
        return 'layout-classic';
    }

    public function setFallbackLayoutIfNotInitializedYet(): void
    {
        if ($this->mainCssFile === null) {
            $this->setLayout(Layout::getDefaultLayout());
        }
    }

    public function setPluginLayout(View $view): void
    {
        $parts = explode('-', $this->mainCssFile);
        if (count($parts) !== 4) {
            throw new Internal('Invalid layout string: ' . $this->mainCssFile);
        }

        $plugins = AntragsgruenApp::getActivePlugins();
        if (!isset($plugins[$parts[2]])) {
            throw new Internal('Plugin not found');
        }
        $layouts = $plugins[$parts[2]]::getProvidedLayouts();
        if (!isset($layouts[$parts[3]])) {
            throw new Internal('Plugin layout not found');
        }

        /** @var AssetBundle $bundle */
        $bundle = $layouts[$parts[3]]['bundle'];
        $bundle::register($view);
    }

    public function setConsultation(Consultation $consultation): void
    {
        $this->consultation = $consultation;
        if (count($this->breadcrumbs) === 0) {
            if ($consultation->getForcedMotion()) {
                $this->breadcrumbs[UrlHelper::homeUrl()] = $consultation->getForcedMotion()->motionType->getTitleSingularForDisplay();
            } else {
                $this->breadcrumbs[UrlHelper::homeUrl()] = $consultation->titleShort;
            }
        }
        \Yii::$app->language = self::getLanguageForConsultation($consultation);
    }

    /**
     * The language the UI is to be rendered in. On single-language sites, this is the language of the
     * consultation's wording base, as it always was. If the user chose a different language, the plain
     * base language is used - wording variants only exist for the primary language.
     */
    private static function getLanguageForConsultation(Consultation $consultation): string
    {
        $currentLanguage = LanguageTools::getCurrentLanguage();
        if ($currentLanguage !== LanguageTools::getPrimaryLanguage($consultation)) {
            return $currentLanguage;
        }

        $language = substr($consultation->wordingBase, 0, 2);
        if ($language && isset(MessageSource::getBaseLanguages()[$language])) {
            return $language;
        }

        return \Yii::$app->language;
    }

    public function addCSS(string $file): self
    {
        $webAdd = (defined('YII_FROM_ROOTDIR') && YII_FROM_ROOTDIR === true ? 'web/' : '');
        $file   = $webAdd . $file;

        if (!in_array($file, $this->extraCss)) {
            $this->extraCss[] = $file;
        }
        return $this;
    }

    public function addInlineCss(string $css): self
    {
        $this->inlineCss[] = $css;
        return $this;
    }

    public function addOnLoadJS(string $execJs): self
    {
        $this->onloadJs[] = $execJs;
        return $this;
    }

    public function addJsTranslation(string $translation): self
    {
        if (!in_array($translation, $this->jsTranslations)) {
            $this->jsTranslations[] = $translation;
        }
        return $this;
    }

    public function getJsTranslations(): array
    {
        return $this->jsTranslations;
    }

    private bool $tooltipOnloadJsInitialized = false;

    public function addTooltopOnloadJs(): self
    {
        if (!$this->tooltipOnloadJsInitialized) {
            $this->tooltipOnloadJsInitialized = true;
            $this->addOnLoadJS('$(\'[data-toggle="tooltip"]\').tooltip();');
        }

        return $this;
    }

    public function addJS(string $file): self
    {
        $webAdd = (defined('YII_FROM_ROOTDIR') && YII_FROM_ROOTDIR === true ? 'web/' : '');
        $file   = $webAdd . $file;

        if (!in_array($file, $this->extraJs)) {
            $this->extraJs[] = $file;
        }
        return $this;
    }

    public function addLiveDataChannel(string $role, string $channel): void
    {
        $this->liveDataChannels[$role . $channel] = ['role' => $role, 'channel' => $channel];
    }

    public function getHTMLLanguageCode(): string
    {
        if (!$this->consultation) {
            $lang   = explode('-', AntragsgruenApp::getInstance()->baseLanguage);
            if (isset(MessageSource::getBaseLanguages()[$lang[0]])) {
                return $lang[0];
            } else {
                return 'en';
            }
        }

        return LanguageTools::getCurrentLanguage();
    }

    /**
     * @return string[]
     */
    public function getJSFiles(): array
    {
        $files   = [];
        $files[] = StaticResourceTools::resourceUrl('js/antragsgruen.min.js');
        foreach ($this->extraJs as $extraJs) {
            $files[] = StaticResourceTools::resourceUrl($extraJs);
        }

        return $files;
    }

    public function addBreadcrumb(string $name, ?string $path = null): self
    {
        if ($path) {
            $this->breadcrumbs[$path] = $name;
        } else {
            $this->breadcrumbs[] = $name;
        }
        return $this;
    }

    public function loadDatepicker(): void
    {
        $this->addJS('npm/moment-with-locales.min.js');
        $this->addJS('js/bootstrap-datetimepicker.min.js');
        $this->addCSS('css/bootstrap-datetimepicker.min.css');
    }

    public function loadCKEditor(): void
    {
        $this->addJS('js/ckeditor/ckeditor.js');
    }

    public function loadBootstrapToggle(): void
    {
        $this->addJS('npm/bootstrap-toggle.min.js');
        $this->addCSS('npm/bootstrap-toggle.min.css');
    }

    public function loadSortable(): void
    {
        $this->addJS('npm/Sortable.min.js');
    }

    public function loadTypeahead(): void
    {
        $this->addJs('js/typeahead.bundle.min.js');
    }

    public function loadSelectize(): void
    {
        $this->addJs('npm/selectize.min.js');
        $this->addCSS('css/selectize.bootstrap3.css');
    }

    /**
     * @param View $view
     * @param Controller<\app\components\yii\Application> $controller
     */
    public function registerPluginAssets(View $view, Controller $controller): void
    {
        foreach (AntragsgruenApp::getActivePlugins() as $pluginClass) {
            foreach ($pluginClass::getActiveAssetBundles($controller) as $assetBundle) {
                $assetBundle::register($view);
            }
        }
    }

    public function getMiniMenu(string $htmlId): string
    {
        $dropdownHtml = implode('', $this->menusHtmlSmall);

        $barBtn = '';
        $collapsed = '';
        if ($dropdownHtml !== '') {
            $barBtn .= '<button type="button" class="navbar-toggle collapsed" data-toggle="collapse"
                    data-target="#sidebarSmallContent" aria-expanded="false">
                <span class="sr-only">' . \Yii::t('base', 'menu_main') . '</span>
                <span class="icon-bar"></span>
                <span class="icon-bar"></span>
                <span class="icon-bar"></span>
            </button>';

            $collapsed = '<div class="collapse navbar-collapse" id="sidebarSmallContent">
                ' . $dropdownHtml . '
            </div>';
        }

        return '<nav class="navbar navbar-default sidebarSmall visible-sm-block visible-xs-block" id="' . $htmlId . '">
    <div class="container-fluid">
        <div class="navbar-header">
            ' . $this->menusSmallAttachment . $barBtn . '
        </div>
        ' . $collapsed . '
    </div>
</nav>';
    }

    public function formatTitle(string $title): string
    {
        if (stripos($title, 'Antragsgrün') === false) {
            if ($title === '') {
                $title = 'Antragsgrün';
            } elseif ($title[strlen($title) - 1] === ')') {
                $title = substr($title, 0, strlen($title) - 1) . ', Antragsgrün)';
            } else {
                $title .= ' (Antragsgrün)';
            }
        }
        return $title;
    }

    public function getLogoStr(): string
    {
        /** @var Base $controller */
        $controller   = RequestContext::getWebApplication()->controller;

        if ($controller->consultation && $controller->consultation->getSettings()->logoUrl) {
            $path     = parse_url($controller->consultation->getSettings()->logoUrl);
            $logoUrl  = $controller->consultation->getSettings()->logoUrl;
            if (!isset($path['host']) && $logoUrl[0] !== '/') {
                $logoUrl = StaticResourceTools::getResolvedResourceBase() . $logoUrl;
            }
            return '<img src="' . Html::encode($logoUrl) . '" alt="' . Html::encode(\Yii::t('base', 'logo_current')) . '">';
        } else {
            return '<span class="logoImg"></span>';
        }
    }

    /**
     * @param Action<Base> $action
     */
    protected function isRobotsIndexDefault(Action $action): bool
    {
        if (AntragsgruenApp::getInstance()->mode === 'sandbox') {
            return false;
        }
        if ($this->consultation && $this->consultation->getSettings()->maintenanceMode) {
            return false;
        }
        if ($this->robotsNoindex) {
            return false;
        }

        if (!$this->consultation) {
            // These are manager pages, generally aimed to advertise the installation
            return true;
        }

        switch ($this->consultation->getSettings()->robotsPolicy) {
            case \app\models\settings\Consultation::ROBOTS_ALL:
                return true;
            case \app\models\settings\Consultation::ROBOTS_NONE:
                return false;
            case \app\models\settings\Consultation::ROBOTS_ONLY_HOME:
            default:
                if ($action->controller?->id === 'consultation' && $action->id === 'home') {
                    return true;
                } else {
                    return false;
                }
        }
    }

    public function isRobotsIndex(?Action $action): bool
    {
        if (!$action) {
            return false;
        }
        $visible = $this->isRobotsIndexDefault($action);
        foreach (AntragsgruenApp::getActivePlugins() as $plugin) {
            $override = $plugin::getRobotsIndexOverride($this->consultation, $action, $visible);
            if ($override !== null) {
                $visible = $override;
            }
        }
        return $visible;
    }
}
