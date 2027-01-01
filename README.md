# About Lite Saml

[![Run tests](https://github.com/litesaml/lightsaml/actions/workflows/run_tests.yml/badge.svg)](https://github.com/litesaml/lightsaml/actions/workflows/run_tests.yml)
[![Latest Stable Version](https://poser.pugx.org/litesaml/lightsaml/v/stable)](https://packagist.org/packages/litesaml/lightsaml)

Lite Saml Implements basic SAML 2.0 data model classes, serialization/deserialization to/from xml with XML security and
certificates support, and message encapsulations to bindings. Covered with unit tests.

## Looking for a higher-level API?

If you want to integrate SAML without dealing with the low-level data model, use the [litesaml/saml](https://github.com/litesaml/saml) wrapper — it provides ready-to-use `ServiceProviderWrapper` and `IdentityProviderWrapper` built on top of this package.

## Documentation

You can find our Cookbook in [this dedicated website](https://litesaml.github.io/cookbook/).

## Support Lifecycle

| Version | PHP | First release | Support | End of life |
|---------|-----|---------------|---------|-------------|
| 6.x | 8.4+ | September 2026 | Features, bug fixes and security fixes | Not planned |
| 5.x (5.2 and later) | 8.4+ | June 2026 | Bug fixes and security fixes | December 31, 2027 |
| 5.1.x | 8.4+ | July 2026 | Bug fixes and security fixes | December 31, 2027 |
| 4.x | 8.3+ | June 2022 | Bug fixes and security fixes | June 30, 2027 |
| 3.x and earlier | - | - | Unsupported | Ended |

Fixes are only released on the latest version of each line. After its end of life, a line no longer receives any fix, including security fixes: upgrade to 6.x before that date.

5.1.x is only for projects that need phpseclib 4, which 5.2 and 6.x do not support yet ([#124](https://github.com/litesaml/lightsaml/issues/124)). Other 5.x projects should use the latest 5.2 or later.

## Contributing

Lite Saml is an open source project under [MIT License](https://github.com/litesaml/lightsaml/blob/master/LICENSE.md) and is [open for contributions](https://github.com/litesaml/lightsaml/blob/master/CONTRIBUTING.md).
