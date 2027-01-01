<!--- BEGIN HEADER -->
# Changelog

All notable changes to this project will be documented in this file.
<!--- END HEADER -->

## 5.2.6 (2027-01-01)

### Bug Fixes

* Accept assertions without SessionIndex or NameID Format in SessionProcessor ([#153](https://github.com/litesaml/lightsaml/pull/153))

## 5.2.5 (2027-01-01)

### Security

* Require `robrichards/xmlseclibs` ^5.0.3: versions >= 4.0.0, < 5.0.3 are affected by an unauthenticated CPU-exhaustion denial of service via an oversized RSAKeyValue modulus/exponent (PKSA-8t27-w1tz-x58n), fixed in 5.0.3

## 5.2.4 (2027-01-01)

### Security

* Reject XML namespace prefix rebinding in XPath lookups: `DOMXPath::query()` resolved prefixes against the message, so redeclaring `ds` on a `ds:Signature` let a forged assertion be accepted (authentication bypass / account takeover), and redeclaring `saml` on a signed element hid children such as `AudienceRestriction`. Pass `registerNodeNS=false` at every lookup, and require that the element xmlseclibs verified is the one carrying the signature (GHSA-qc8x-xvmf-gxq5)

## 5.2.3 (2026-12-19)

### Security

* Reject assertions whose Issuer is not the Response issuer, or not the IdP the AuthnRequest was sent to: with several trusted IdPs, the session could be attributed to the wrong one (GHSA-gqhq-rqf9-wj67)

### Behaviour change

* A Response relaying an assertion issued by another IdP is rejected, even if the Response is signed: the SAML Web Browser SSO profile requires the same issuer

## 5.2.2 (2026-12-13)

### Security

* Compare the assertion Recipient and the message Destination with the own endpoints again: since 5.0.0 both checks accepted any URL (GHSA-82pp-g34w-xv25)

### Features

* Restore LocationEndpointResolver, DescriptorTypeEndpointResolver, ServiceTypeEndpointResolver, IndexEndpointResolver and CompositeEndpointResolver; CompositeEndpointResolver::createDefault() combines them with BindingEndpointResolver (GHSA-82pp-g34w-xv25)

## 5.2.1 (2026-12-13)

### Security

* Reject XML signatures that do not follow the SAML signature profile: exactly one Reference, to the signed element, with enveloped-signature and canonicalization transforms only (GHSA-r8pf-4g8g-mvmh)
* Reject assertions whose AudienceRestriction does not include the own entity ID (GHSA-2wxf-v443-pf8r)
* HTTP-Redirect binding: reject a query with both SAMLRequest and SAMLResponse, or with a repeated signature parameter, so that the signature always covers the parsed message (GHSA-9pqw-3434-5p84)
* Reject empty or non-Base64 query-string signatures instead of treating them as missing (GHSA-736g-vrj2-rrpj)
* Verify the assertion signature before storing its ID in the replay store (GHSA-gv35-633j-vcj8)

## 5.2.0 (2026-12-13)

### Security

* Require robrichards/xmlseclibs ^4.0.2 || ^5.0 instead of ^3.1.5, which is affected by the August 2026 xmlseclibs advisories (#120) (#140)

### Features

* Support robrichards/xmlseclibs 4.0 and 5.0 (#140)

### Behaviour change

* Assertions encrypted with RSA-1.5 key transport can no longer be decrypted (#140)
* EncryptedElementWriter defaults to RSA-OAEP key transport instead of RSA-1.5 (#140)
* phpseclib/phpseclib ^3.0 is a new direct dependency (#140)

## 5.1.1 (2026-10-16)

### Security

* Reject signature verification errors in signature readers (#131)

### Bug Fixes

* Allow SignatureXmlReader::validate() to be called multiple times (#125) (#132)

## 5.1.0 (2026-07-09)

### Security

* Reject Responses with duplicate assertion IDs (#114)
* Reject assertions with missing or empty ID (#117) (#118)

### Bug Fixes

* Throw LightSamlBindingException instead of TypeError in getBindingByRequest() (#116)

## 5.0.1 (2026-06-29)

### Security

* Reject XML Signature Wrapping (XSW) attacks in SignatureXmlReader (#113)

## 5.0.0 (2026-06-27)

### Breaking Changes

* Remove Pimple bridge and unused implementations (#107)
* Replace symfony/http-foundation with PSR-7 interfaces (#109)
* Bump minimum PHP requirement to 8.4
* Add strong typing to method parameters and return values (#110)
* Remove deprecated Serializable interface from state classes (#111)
* Enforce strict typing and reach PHPStan level 6 zero errors (#112)

### Continuous Integrations

* Modernize CI workflows

### Documentation

* Recommend litesaml/saml wrapper for high-level usage

## 4.7.0 (2026-06-26)

### Features

* Add RSA-PSS certificate and SAML signature support (#102)
* Include AssertionConsumerServiceURL in outbound AuthnRequest (#103)
* Return SamlMessage from binding receive() method (#105)

### Bug Fixes

* Bump dependencies to address security vulnerabilities (#101)
* Use SHA256 as default signing algorithm instead of SHA1 (#104)
* Use SignatureXmlReader instead of abstract Signature in RoleDescriptor deserialization (#106)

## 4.6.1 (2026-02-26)

### Bug Fixes

* Update robrichards/xmlseclibs to 3.1.4

## 4.6.0 (2026-02-26)

## Features

* Supports Symfony 8.* 

## 4.5.1 (2025-08-06)

### Bug Fixes

* RoleDescriptor::getAllKeyDescriptorsByUse() dont fail on null keyDescriptors (#91)

## 4.5.0 (2025-02-28)

### Styles

* Use PHP CS Fixer as linter (#87)

## 4.4.0 (2025-02-24)

### Features

* Can handle compressed or uncompressed post request

### Code Refactoring

* Remove monolog/monolog dependency (#82)
* Remove Symfony dom-crawler & css-selector dependency (#84)
* Remove php-conventional-changelog dependency

### Tests

* Remove LightSaml prefix

### Bug Fixes

* Helper::validateWellFormedUriString() return false on null

## 4.3.2 (2025-02-24)

### Code Refactoring

* Mark Pimple Bridge classes as deprecated

## 4.3.1 (2025-02-24)

### Bug Fixes

* Can use Symfony v7+

## 4.3.0 (2025-02-23)

### Code Refactoring

* Minimum requirement PHP 8.1 (#76)
* Use Schema::validate in XsdValidator (#77)

### Bug Fixes

* Helper validateNotBefore return true when is on or after notBefore (#56)

## 4.2.2 (2025-02-11)

### Documentation

* Change cookbook URL

## 4.2.1 (2025-02-11)

### Bug Fixes

* Remove implicitly nullable parameter declarations (#75)

## 4.2.0 (2024-02-08)

### Features

* Supports Symfony 7.x

## 4.1.6 (2023-04-14)

### Bug Fixes

* Static analysis requirements
* Always use `random_bytes()` in `Helper::generateRandomBytes()`

### Code Refactoring

* Use `bin2hex()` in `Helper::stringToHex()`

### Continuous Integrations

* Recover tests (#55)

## 4.1.5 (2023-04-14)

### Bug Fixes

* Php 8.1 deprecation notices

## 4.1.4 (2023-01-12)

### Continuous Integrations

* Prevent running test on changelog update
* Prevent looping

### Documentation

* Clean changelog

## 4.1.3 (2023-01-12)

### Documentation

* Update document URL
* Clean changelog

## 4.1.2 (2022-12-30)

### Bug Fixes

* Authenticate Github action user on workflow
* Add deprecation to usage of Serializable interface

### Continuous Integrations

* Add authentication on push action

## 4.1.1 (2022-12-21)

### Code Refactoring

* Compliant with Symfony 6 session recommendations

## 4.1.0 (2022-12-21)

### Features

* Allow Symfony 6 and Monolog 3

## 4.0.9 (2022-12-06)

### Documentation

* Change documentation URL

## 4.0.8 (2022-11-26)

### Continuous Integrations

* Add script in composer for test, phpcs & phpstan use in CI

## 4.0.7 (2022-11-26)

### Code Refactoring

* Remove .changelog and README.md from export
* Remove Makefile.

## 4.0.6 (2022-11-26)

### Code Refactoring

* Development files won’t be added to git archive

## 4.0.5 (2022-11-26)

### Documentation

* Move assets to .github directory

## 4.0.4 (2022-11-26)

### Code Refactoring

* Introduce PSR-4 autoloading

## 4.0.3 (2022-11-26)

### Documentation

* Add LICENSE document.

## 4.0.2 (2022-11-25)

### Continuous Integrations

* Automatic update of CHANGELOG on commit on master

### Documentation

* Preparing CHANGELOG for automation

## 4.0.1 (2022-08-05)

+ Change package name in banner
+ Add PHPStan to CI
+ Clean code with PHPStan
+ Clean code by removing unnecessary backslash

## 4.0.0 (2022-06-23)

+ Replace symfony/event-dispatcher dependency by psr/event-dispatcher

## 3.0.3 (2022-05-29)

+ Change package description

## 3.0.2 (2022-05-27)

+ Fix composer documentation settings

## 3.0.1 (2022-05-27)

+ Fix Documentation

## 3.0.0 (2022-05-27)

+ Move doc in dedicated repository
+ Move resources files for tests in tests directory
+ Drop deprecated files
+ Move schemas in dedicated package
+ Update composer metadata
+ Update Readme

## 2.3.4 (2022-05-27)

+ Fix LightSaml\Model\XmlDSig\SignatureXmlReader::validate() exception catching

## 2.3.3 (2022-03-24)

+ Fix return types in LightSaml\Context\AbstractContext & LightSaml\Meta\ParameterBag

## 2.3.2 (2022-03-02)

+ Fix param types in LightSaml\Model\Assertion\Conditions class

## 2.3.1 (2022-03-01)

+ Fix input id in SamlPostResponse

## 2.3.0 (2022-02-09)

+ Update to symfony packages 6.0

## 2.2.0 (2022-02-09)

+ Run tests by GitHub's actions

## 2.1.0 (2021-04-07)

+ Update PHPUnit 8.4+

## 2.0.1 (2021-04-07)

+ Clean code with php-cs-fixer

## 2.0.0 (2021-01-20)

+ PHP 7.2+ & Symfony 5

## 1.0.2 (2014-07-09)

+ Logout Request Builder
+ Improve code metric
+ Support for formatted certificate in message XML
+ "KeyDescriptor" elment "use" attribute should be optional
+ Support for EntitiesDescriptor element
+ InResponseTo attribute optional for StatusResponse
+ InvalidArgumentException at LogoutRequest ->setNotOnOrAfter()
+ New method in Signature Validator for array of keys
+ New method EntitiesDescriptor::getByEntityId
+ Fix AuthnRequest send and Response receive bidnings and url
+ Logging of sent/received messages in Binding
+ NameIDPolicy made optional in AuthnRequest?
+ SignatureMethod element made optional
+ StatusCode missing from status
+ Optional constructor arguments
+ Support for IdpSsoDescriptor Attributes & NameIdFormat
