<?php

/** @noinspection AutoloadingIssuesInspection */

declare(strict_types=1);

/**
 * Replaces the module on a PHP version that is too low, to tell the merchant which version it needs.
 *
 * Nothing from vendor/ is loaded here, and this file must keep parsing on PHP 7.4.
 */
class MyParcelNL extends CarrierModule
{
    /**
     * Sets what PrestaShop shows in the module list. Shop visitors also run this, so it must not change anything.
     */
    public function __construct()
    {
        $this->name        = 'myparcelnl';
        $this->version     = self::getComposerJson()['version'];
        $this->author      = 'MyParcel';
        $this->bootstrap   = true;
        $this->displayName = 'MyParcel';
        $this->tab         = 'AdminParentShipping';

        parent::__construct();

        // PrestaShop shows the last error when install() or enable() returns false.
        $this->_errors[] = self::getPhpVersionMessage();
    }

    /**
     * Refuses to enable the module. Without this method, PrestaShop would enable it without showing the message.
     *
     * @param  bool $forceAll
     */
    public function enable($forceAll = false): bool
    {
        return false;
    }

    /**
     * Shows the PHP version message on the "configure" page, which PrestaShop also opens for a disabled module.
     */
    public function getContent(): string
    {
        return $this->displayError(self::getPhpVersionMessage());
    }

    /**
     * Returns the cost that PrestaShop calculated. PrestaShop also calls this for the carriers of a disabled module.
     *
     * @param  \Cart     $cart
     * @param  int|float $shippingCost
     *
     * @return int|float
     */
    public function getOrderShippingCost($cart, $shippingCost)
    {
        return $shippingCost;
    }

    /**
     * Implements the other shipping cost method that CarrierModule requires, with the same result as the normal module.
     *
     * @param  \Cart $cart
     */
    public function getOrderShippingCostExternal($cart): bool
    {
        return true;
    }

    /**
     * Refuses to install the module. Without this method, PrestaShop would install it without showing the message.
     */
    public function install(): bool
    {
        return false;
    }

    /**
     * Stops an upgrade before PrestaShop registers the new version, so it can still run on a supported PHP version. The
     * new files are already in place at that point, so this also disables the module.
     *
     * @param  string $moduleName
     * @param  string $moduleVersion
     * @param  string $registeredVersion
     *
     * @throws \PrestaShopException
     */
    protected static function loadUpgradeVersionList($moduleName, $moduleVersion, $registeredVersion): bool
    {
        // Without true, the module stays active when it is also enabled in a shop that is not selected.
        self::getInstanceByName($moduleName)->disable(true);

        // PrestaShop 8.2 keeps loading vendor/ of a disabled module from the module lists in these cache files.
        // Tools::clearSf2Cache() does not always delete them: Symfony skips a cache that is as new as the request.
        Tools::deleteFile(_PS_CACHE_DIR_ . 'FrontContainer.php');
        Tools::deleteFile(_PS_CACHE_DIR_ . 'WebserviceContainer.php');

        throw new PrestaShopException(self::getPhpVersionMessage());
    }

    /**
     * Builds the message that each refused action shows.
     */
    private static function getPhpVersionMessage(): string
    {
        // Not translatable: the translations come from the PDK, which does not load on this PHP version.
        return sprintf(
            'MyParcel requires PHP %s or higher. This shop runs PHP %s.',
            ltrim(self::getComposerJson()['require']['php'], '>='),
            PHP_VERSION
        );
    }

    /**
     * Reads the module version and the required PHP version from the file that defines them.
     */
    private static function getComposerJson(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/../composer.json'), true);
    }
}
