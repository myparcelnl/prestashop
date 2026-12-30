<?php

/** @noinspection AutoloadingIssuesInspection */

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use MyParcelNL\Pdk\Base\Pdk as PdkInstance;
use MyParcelNL\Pdk\Base\PdkBootstrapper;
use MyParcelNL\Pdk\Facade\Installer;
use MyParcelNL\Pdk\Facade\Logger;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\PrestaShop\Facade\MyParcelModule;
use MyParcelNL\PrestaShop\Hooks\HasModuleUpgradeOverrides;
use MyParcelNL\PrestaShop\Hooks\HasPdkCheckoutDeliveryOptionsHooks;
use MyParcelNL\PrestaShop\Hooks\HasPdkCheckoutHooks;
use MyParcelNL\PrestaShop\Hooks\HasPdkOrderGridHooks;
use MyParcelNL\PrestaShop\Hooks\HasPdkOrderHooks;
use MyParcelNL\PrestaShop\Hooks\HasPdkProductHooks;
use MyParcelNL\PrestaShop\Hooks\HasPdkRenderHooks;
use MyParcelNL\PrestaShop\Hooks\HasPdkScriptHooks;
use MyParcelNL\PrestaShop\Hooks\HasPsCarrierListHooks;
use MyParcelNL\PrestaShop\Hooks\HasPsCarrierUpdateHooks;
use MyParcelNL\PrestaShop\Hooks\HasPsOrderHooks;
use MyParcelNL\PrestaShop\Hooks\HasPsShippingCostHooks;
use function MyParcelNL\PrestaShop\bootPdk;

defined('_PS_VERSION_') or exit();

// Stop before vendor/ loads on a PHP version below the one in composer.json: that version may not parse the code in it.
if (PHP_VERSION_ID < 80300) {
    require_once __DIR__ . '/src/UnsupportedPhpVersion.php';

    return;
}

require_once __DIR__ . '/vendor/autoload.php';

// During an upgrade PrestaShop loads the autoloader of the old version before it replaces the files, so the
// require above does nothing. Give that autoloader the new class map.
ClassLoader::getRegisteredLoaders()[__DIR__ . DIRECTORY_SEPARATOR . 'vendor']->addClassMap(
    require __DIR__ . '/vendor/composer/autoload_classmap.php'
);

/**
 * @final
 */
class MyParcelNL extends CarrierModule
{
    public const MODULE_NAME = 'myparcelnl'; // name MUST MATCH folder and file name

    use HasModuleUpgradeOverrides;

    /**
     * Module hooks
     */
    use HasPdkCheckoutDeliveryOptionsHooks;
    use HasPdkCheckoutHooks;
    use HasPdkOrderGridHooks;
    use HasPdkOrderHooks;
    use HasPdkProductHooks;
    use HasPdkRenderHooks;
    use HasPdkScriptHooks;
    use HasPsCarrierListHooks;
    use HasPsCarrierUpdateHooks;
    use HasPsOrderHooks;
    use HasPsShippingCostHooks;

    private static ?string $versionFromComposer = null;

    private bool           $hasPdk              = false;

    public function __construct()
    {
        // Suppress deprecation warning from Pdk HasAttributes
        // todo: find a better solution
        error_reporting(error_reporting() & ~E_DEPRECATED);

        $this->name                   = self::MODULE_NAME;
        $this->version                = self::getVersionFromComposer();
        $this->author                 = 'MyParcel';
        $this->author_uri             = 'https://myparcel.nl';
        $this->need_instance          = 1;
        $this->bootstrap              = true;
        $this->displayName            = 'MyParcel';
        $this->description            = 'MyParcel';
        $this->tab                    = 'AdminParentShipping';
        $this->ps_versions_compliancy = ['min' => '8.2.0', 'max' => '9.99.99'];

        $this->registerTabs();

        parent::__construct();

        $this->withErrorHandling(
            [$this, 'setup'],
            sprintf('Failed to instantiate %s', $this->displayName),
            function () {
                $this->hasPdk = false;

                if ($this->active) {
                    $this->disable();
                }
            }
        );
    }

    /**
     * @return string
     */
    protected static function getVersionFromComposer(): string
    {
        if (! self::$versionFromComposer) {
            $filename = __DIR__ . '/composer.json';
            /** @noinspection JsonEncodingApiUsageInspection */
            $composerData = json_decode(file_get_contents($filename), true);

            self::$versionFromComposer = $composerData['version'];
        }

        return self::$versionFromComposer;
    }

    /**
     * @param  bool $forceAll
     *
     * @return bool
     */
    public function enable($forceAll = false): bool
    {
        return parent::enable($forceAll) && $this->withErrorHandling([MyParcelModule::class, 'registerHooks']);
    }

    /**
     * Redirects the "configure" button in the module list to the settings page.
     *
     * @return string
     * @see \MyParcelNL\PrestaShop\Controller\SettingsController
     */
    public function getContent(): string
    {
        if (! $this->hasPdk) {
            return '';
        }

        $link = $this->context->link->getAdminLink(Pdk::get('legacyControllerSettings'));

        Tools::redirectAdmin($link);

        return '';
    }

    /**
     * @return bool
     */
    public function install(): bool
    {
        if (! $this->hasPdk) {
            return false;
        }

        return parent::install()
            && $this->withErrorHandling(function () {
                Installer::install($this);
            });
    }

    /**
     * @return bool
     */
    public function uninstall(): bool
    {
        if (! $this->hasPdk) {
            return parent::uninstall();
        }

        return $this->withErrorHandling(function () {
            Installer::uninstall($this);
        })
            && parent::uninstall();
    }

    /**
     * @return string
     */
    private function getBaseUrl(): string
    {
        return $this->context->link->getAdminLink('AdminModules');
    }

    /**
     * @return void
     */
    private function registerTabs(): void
    {
        $translatedName = [];

        foreach (Language::getLanguages() as $lang) {
            $translatedName[$lang['locale']] = $this->displayName;
        }

        $this->tabs = [
            [
                'name'              => $translatedName,
                'route_name'        => self::MODULE_NAME . '_settings',
                'class_name'        => MyParcelNLAdminSettingsController::class,
                'visible'           => true,
                'parent_class_name' => $this->tab,
            ],
        ];
    }

    /**
     * Get API key from PrestaShop configuration without PDK calls to prevent endless loops
     *
     * @return string|null
     */
    private function getApiKey(): ?string
    {
        $optionKey = sprintf('_%s_account', PdkBootstrapper::PLUGIN_NAMESPACE);
        $accountData = Configuration::get($optionKey);

        if (!$accountData) {
            return null;
        }

        $decodedData = json_decode($accountData, true);

        return $decodedData['apiKey'] ?? null;
    }

    /**
     * @return void
     * @throws \Exception
     */
    private function setup(): void
    {
        bootPdk(
            $this->version,
            $this->getLocalPath(),
            $this->getBaseUrl(),
            defined('_PS_MODE_DEV_') && _PS_MODE_DEV_ ? PdkInstance::MODE_DEVELOPMENT : PdkInstance::MODE_PRODUCTION
        );

        $this->hasPdk = true;
    }

    /**
     * @param  callable      $callback
     * @param  null|string   $message
     * @param  null|callable $failureCallback
     *
     * @return bool
     */
    private function withErrorHandling(
        callable  $callback,
        ?string   $message = null,
        ?callable $failureCallback = null
    ): bool {
        try {
            $callback();

            return true;
        } catch (Throwable $e) {
            if ($this->hasPdk) {
                $previous = $e->getPrevious();

                $context = [
                    'file'  => $e->getFile(),
                    'line'  => $e->getLine(),
                    'trace' => $e->getTrace(),
                ];

                if ($previous) {
                    $context['previous'] = [
                        'message' => $previous->getMessage(),
                        'file'    => $previous->getFile(),
                        'line'    => $previous->getLine(),
                        'trace'   => $previous->getTrace(),
                    ];
                }

                Logger::error($e->getMessage(), $context);
            }

            $formattedMessage = sprintf(
                "%s: %s\n\nStack trace:\n%s",
                $message ?? 'Error',
                $e->getMessage(),
                $e->getTraceAsString()
            );

            PrestaShopLogger::addLog($formattedMessage, PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR);

            if ($failureCallback) {
                $failureCallback($e);
            }

            return false;
        }
    }
}
