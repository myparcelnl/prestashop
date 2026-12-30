<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\PrestaShop\Migration\Pdk;

use MyParcelNL\Pdk\App\Options\Definition\AgeCheckDefinition;
use MyParcelNL\Pdk\App\Options\Definition\DirectReturnDefinition;
use MyParcelNL\Pdk\App\Options\Definition\FreshFoodDefinition;
use MyParcelNL\Pdk\App\Options\Definition\FrozenDefinition;
use MyParcelNL\Pdk\App\Options\Definition\HideSenderDefinition;
use MyParcelNL\Pdk\App\Options\Definition\InsuranceDefinition;
use MyParcelNL\Pdk\App\Options\Definition\LargeFormatDefinition;
use MyParcelNL\Pdk\App\Options\Definition\OnlyRecipientDefinition;
use MyParcelNL\Pdk\App\Options\Definition\PriorityDeliveryDefinition;
use MyParcelNL\Pdk\App\Options\Definition\SignatureDefinition;
use MyParcelNL\Pdk\App\Options\Definition\NoTrackingDefinition;
use MyParcelNL\Pdk\App\Order\Contract\PdkProductRepositoryInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\ProductSettings;
use MyParcelNL\Pdk\Types\Service\TriStateService;
use MyParcelNL\PrestaShop\Migration\AbstractPsMigration;
use MyParcelNL\PrestaShop\Tests\Mock\MockPsDb;
use MyParcelNL\PrestaShop\Tests\Uses\UsesMockPsPdkInstance;
use MyParcelNL\Sdk\Client\Generated\CoreApi\Model\ShipmentResponsesDeliveryOptionsPackageTypeV2;
use Product;
use function MyParcelNL\Pdk\Tests\usesShared;
use function MyParcelNL\PrestaShop\psFactory;

usesShared(new UsesMockPsPdkInstance());

it('migrates product settings to pdk', function (array $productConfigurations, array $result) {
    /** @var PdkProductRepositoryInterface $pdkProductRepository */
    $pdkProductRepository = Pdk::get(PdkProductRepositoryInterface::class);

    psFactory(Product::class)
        ->withId(1)
        ->store();

    MockPsDb::insertRows(
        AbstractPsMigration::LEGACY_TABLE_PRODUCT_CONFIGURATION,
        $productConfigurations,
        'id_configuration'
    );

    /** @var \MyParcelNL\PrestaShop\Migration\Pdk\PdkOrderShipmentsMigration $migration */
    $migration = Pdk::get(PdkProductSettingsMigration::class);
    $migration->up();
    $migration->up(); // done twice to test that it doesn't migrate product settings twice

    $pdkProduct = $pdkProductRepository->getProduct(1);

    expect($pdkProduct->settings->toStorableArray())->toEqual(
        array_replace([
            ProductSettings::COUNTRY_OF_ORIGIN                            => TriStateService::INHERIT,
            ProductSettings::CUSTOMS_CODE                                 => TriStateService::INHERIT,
            ProductSettings::DISABLE_DELIVERY_OPTIONS                     => TriStateService::INHERIT,
            ProductSettings::DROP_OFF_DELAY                               => TriStateService::INHERIT,
            ProductSettings::EXTERNAL_PRODUCT_REFERENCE                   => TriStateService::INHERIT,
            (new AgeCheckDefinition())->getProductSettingsKey()           => TriStateService::INHERIT,
            (new HideSenderDefinition())->getProductSettingsKey()         => TriStateService::INHERIT,
            (new InsuranceDefinition())->getProductSettingsKey()          => TriStateService::INHERIT,
            (new LargeFormatDefinition())->getProductSettingsKey()        => TriStateService::INHERIT,
            (new OnlyRecipientDefinition())->getProductSettingsKey()      => TriStateService::INHERIT,
            (new DirectReturnDefinition())->getProductSettingsKey()       => TriStateService::INHERIT,
            (new SignatureDefinition())->getProductSettingsKey()          => TriStateService::INHERIT,
            (new NoTrackingDefinition())->getProductSettingsKey()            => TriStateService::INHERIT,
            ProductSettings::FIT_IN_DIGITAL_STAMP                         => TriStateService::INHERIT,
            ProductSettings::FIT_IN_MAILBOX                               => TriStateService::INHERIT,
            ProductSettings::PACKAGE_TYPE                                 => TriStateService::INHERIT,
            ProductSettings::EXCLUDE_PARCEL_LOCKERS                       => TriStateService::INHERIT,
            (new FreshFoodDefinition())->getProductSettingsKey()          => TriStateService::INHERIT,
            (new FrozenDefinition())->getProductSettingsKey()             => TriStateService::INHERIT,
            (new PriorityDeliveryDefinition())->getProductSettingsKey()   => TriStateService::INHERIT,
        ], $result)
    );
})->with([
    'all options' => [
        'productConfigurations' => [
            ['id_product' => 1, 'name' => 'MYPARCELNL_AGE_CHECK', 'value' => '1'],
            ['id_product' => 1, 'name' => 'MYPARCELNL_CUSTOMS_CODE', 'value' => '123'],
            ['id_product' => 1, 'name' => 'MYPARCELNL_CUSTOMS_FORM', 'value' => 'Add'],
            ['id_product' => 1, 'name' => 'MYPARCELNL_CUSTOMS_ORIGIN', 'value' => 'DE'],
            ['id_product' => 1, 'name' => 'MYPARCELNL_INSURANCE', 'value' => '1'],
            ['id_product' => 1, 'name' => 'MYPARCELNL_PACKAGE_FORMAT', 'value' => '2'],
            ['id_product' => 1, 'name' => 'MYPARCELNL_PACKAGE_TYPE', 'value' => '2'],
            ['id_product' => 1, 'name' => 'MYPARCELNL_RECIPIENT_ONLY', 'value' => '1'],
            ['id_product' => 1, 'name' => 'MYPARCELNL_RETURN_PACKAGE', 'value' => '1'],
            ['id_product' => 1, 'name' => 'MYPARCELNL_SIGNATURE_REQUIRED', 'value' => '1'],
        ],

        'result' => [
            ProductSettings::PACKAGE_TYPE                                 => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
            ProductSettings::COUNTRY_OF_ORIGIN                            => 'DE',
            ProductSettings::CUSTOMS_CODE                                 => '123',
            (new AgeCheckDefinition())->getProductSettingsKey()           => TriStateService::ENABLED,
            (new InsuranceDefinition())->getProductSettingsKey()          => TriStateService::ENABLED,
            (new LargeFormatDefinition())->getProductSettingsKey()        => TriStateService::ENABLED,
            (new OnlyRecipientDefinition())->getProductSettingsKey()      => TriStateService::ENABLED,
            (new DirectReturnDefinition())->getProductSettingsKey()       => TriStateService::ENABLED,
            (new SignatureDefinition())->getProductSettingsKey()          => TriStateService::ENABLED,
        ],
    ],

    'changes country of origin "AF" to inherit' => [
        'productConfigurations'   => [['id_product' => 1, 'name' => 'MYPARCELNL_CUSTOMS_ORIGIN', 'value' => 'AF']],
        'result' => [],
    ],

    'large format: 1' => [
        'productConfigurations'   => [['id_product' => 1, 'name' => 'MYPARCELNL_PACKAGE_FORMAT', 'value' => '1']],
        'result' => [(new LargeFormatDefinition())->getProductSettingsKey() => TriStateService::DISABLED],
    ],

    'large format: 2' => [
        'productConfigurations'   => [['id_product' => 1, 'name' => 'MYPARCELNL_PACKAGE_FORMAT', 'value' => '2']],
        'result' => [(new LargeFormatDefinition())->getProductSettingsKey() => TriStateService::ENABLED],
    ],

    'large format: 3' => [
        'productConfigurations'   => [['id_product' => 1, 'name' => 'MYPARCELNL_PACKAGE_FORMAT', 'value' => '3']],
        'result' => [],
    ],
]);
