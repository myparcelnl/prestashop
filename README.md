# PrestaShop MyParcel Module

[![Latest stable release](https://img.shields.io/github/v/release/myparcelnl/prestashop?labelColor=white&label=Latest%20release)](https://github.com/myparcelnl/prestashop/releases/latest)
![Supported PrestaShop Version](https://img.shields.io/badge/Prestashop-%3E%3D8.2-gray?labelColor=DF0067&logo=prestashop)
![Supported PHP Version](https://img.shields.io/badge/PHP-%3E=8.3-B0B3D6?labelColor=white&logo=php)

## Introduction

This module allows you to seamlessly integrate [the MyParcel services] into your PrestaShop webshop.

## Requirements

- PHP 8.3 or higher
- PrestaShop 9.x (highly recommended), or PrestaShop 8.2.x with best-effort support

### PrestaShop 8.2.x

PrestaShop does not officially support PHP 8.3 on PrestaShop 8.2.x. We support this combination on a best-effort basis:

- The PrestaShop core works, but it triggers PHP deprecation messages. Exclude these messages from the error level in your `php.ini`:

  ```ini
  error_reporting = E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED
  ```

- Other modules may not work on PHP 8.3. Test your shop on PHP 8.3 before you upgrade the MyParcel module.
- We fix bugs in the MyParcel module on PrestaShop 8.2. We do not fix problems in PrestaShop 8.2 or in other modules that come from running them on PHP 8.3 or newer, or bugs that occur in unsupported PHP versions.

## Important notice about third-party checkouts

> :warning: Third-Party Checkouts Compatibility.

Our plugin may not be fully compatible with “third-party” checkout solutions provided by plugins, other than those native to PrestaShop itself. Features such as Delivery Options or other functionalities might not work as expected.

We recommend testing the plugin’s functionality in your specific setup before fully implementing it.

## Manual

For the manual and more information, check out our [PrestaShop module guide] on the [MyParcel Developer Portal].

### Upgrading to v4.x

When upgrading to v4.x it may be necessary to first clear the cache of Prestashop. To do so, go to `Advanced Parameters` -> `Performance` and click on `Clear cache`, then upload the plugin as normal.

## Contributing

See [CONTRIBUTING.md](./CONTRIBUTING.md).

## Running PDK console commands

This module is built on the [MyParcel PDK](https://github.com/myparcelnl/pdk). With the PDK linked locally for development (`pdk-dev on`, see [Testing your changes in a plugin](https://github.com/myparcelnl/pdk#testing-your-changes-in-a-plugin) in the PDK README) **and its dependencies installed** (run `composer install` in the linked PDK repo), you can run any PDK console command from the module root:

```sh
composer console <command>
```

Run `composer console list` to see all available commands, or `composer console help <command>` for a command's full usage.

## Versions

The 1.7 module was initially considered a completely standalone module from the old 1.6 version, and released as version 1.0. This has caused some confusion among users as well as our developers and support team. This will also be able to cause issues in the future when we release new versions that include migrations based on the previously installed version of the module.

To avoid this, we've decided to update the versioning of the module. The new versioning is as follows:

| PrestaShop version | Module version | New module version |
| ------------------ | -------------- | ------------------ |
| 1.6                | 1.x            | 1.x (unchanged)    |
| 1.6                | 2.x            | 2.x (unchanged)    |
| 1.7                | 1.x            | 3.x                |
| 1.7.x & 8.x        | 2.x            | 4.x                |

We chose to only update [the changelog](./CHANGELOG.md), the repository tags and not touch anything else, to avoid any potential issues with the module's users and further confusion. We've also merged the history of the old 1.6 module into this repository. This way, anyone interested can see the full history of the module in one place. We've been using semantic version since version 3.2.0 (previously 1.2.0) and we will continue to do so, just with the updated versioning.

[MyParcel Developer Portal]: https://developer.myparcel.nl
[MyParcel Plugin Development Kit]: https://developer.myparcel.nl/documentation/52.pdk/
[PrestaShop module guide]: https://developer.myparcel.nl/nl/documentatie/11.prestashop.html
[pinned issue]: https://github.com/myparcelnl/prestashop/issues/226
[releases]: https://github.com/myparcelnl/prestashop/releases
[support@myparcel.nl]: mailto:support@myparcel.nl
[the MyParcel services]: https://www.myparcel.nl/en/
