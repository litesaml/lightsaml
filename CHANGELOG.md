<!--- BEGIN HEADER -->
# Changelog

All notable changes to this project will be documented in this file.
<!--- END HEADER -->

## 6.3.2 (2027-01-01)

### Bug Fixes

* Accept assertions without SessionIndex or NameID Format in SessionProcessor ([#152](https://github.com/litesaml/lightsaml/pull/152))

## 6.3.1 (2027-01-01)

### Bug Fixes

* Republish the changes of 6.3.0 and require xmlseclibs ^5.0.3, both missing from the 6.3.0 Packagist package ([#145](https://github.com/litesaml/lightsaml/pull/145))

## 6.3.0 (2027-01-01)

> **Do not use 6.3.0 from Packagist, use 6.3.1 or later.** The Packagist package was built from an earlier commit than the 6.3.0 tag: it has none of the changes below, and it lacks the `robrichards/xmlseclibs` ^5.0.3 requirement of 6.2.5, so versions affected by PKSA-8t27-w1tz-x58n can be installed.

### Bug Fixes

* Sign `EntitiesDescriptor` after its entities are added, so the signature of a generated federation covers them and validates
* `LogoutRequest::getNameID()` no longer throws on a received request that has no `NameID` (valid when the subject is given as an `EncryptedID` or `BaseID`)

### Behaviour change

* `LogoutRequest::getNameID()` now returns `?NameID` (null when the element is missing) instead of `NameID`

## 6.2.5 (2027-01-01)

### Security

* Require `robrichards/xmlseclibs` ^5.0.3: versions >= 4.0.0, < 5.0.3 are affected by an unauthenticated CPU-exhaustion denial of service via an oversized RSAKeyValue modulus/exponent (PKSA-8t27-w1tz-x58n), fixed in 5.0.3

## 6.2.4 (2027-01-01)

### Security

* Reject XML namespace prefix rebinding in XPath lookups: `DOMXPath::query()` resolved prefixes against the message, so redeclaring `ds` on a `ds:Signature` let a forged assertion be accepted (authentication bypass / account takeover), and redeclaring `saml` on a signed element hid children such as `AudienceRestriction`. Pass `registerNodeNS=false` at every lookup, and require that the element xmlseclibs verified is the one carrying the signature (GHSA-qc8x-xvmf-gxq5)

## 6.2.3 (2026-12-19)

### Security

* Reject assertions whose Issuer is not the Response issuer, or not the IdP the AuthnRequest was sent to: with several trusted IdPs, the session could be attributed to the wrong one (GHSA-gqhq-rqf9-wj67)

### Behaviour change

* A Response relaying an assertion issued by another IdP is rejected, even if the Response is signed: the SAML Web Browser SSO profile requires the same issuer

## 6.2.2 (2026-12-13)

### Security

* Compare the assertion Recipient and the message Destination with the own endpoints again: since 5.0.0 both checks accepted any URL (GHSA-82pp-g34w-xv25)

### Features

* Restore LocationEndpointResolver, DescriptorTypeEndpointResolver, ServiceTypeEndpointResolver, IndexEndpointResolver and CompositeEndpointResolver; CompositeEndpointResolver::createDefault() combines them with BindingEndpointResolver (GHSA-82pp-g34w-xv25)

## 6.2.1 (2026-12-13)

### Security

* Reject XML signatures that do not follow the SAML signature profile: exactly one Reference, to the signed element, with enveloped-signature and canonicalization transforms only (GHSA-r8pf-4g8g-mvmh)
* Reject assertions whose AudienceRestriction does not include the own entity ID (GHSA-2wxf-v443-pf8r)
* HTTP-Redirect binding: reject a query with both SAMLRequest and SAMLResponse, or with a repeated signature parameter, so that the signature always covers the parsed message (GHSA-9pqw-3434-5p84)
* Reject empty or non-Base64 query-string signatures instead of treating them as missing (GHSA-736g-vrj2-rrpj)
* Verify the assertion signature before storing its ID in the replay store (GHSA-gv35-633j-vcj8)

## 6.2.0 (2026-12-13)

### Features

* Support robrichards/xmlseclibs 5.0 alongside ^4.0.2 (#135) (#138)

### Bug Fixes

* Wrap signature verification exceptions thrown by xmlseclibs 5 in LightSamlSecurityException (#138)
* Verify RSA-PSS XML signatures with xmlseclibs 5 (#138)

### Compatibility

No behaviour change: lightsaml sets explicit algorithm allowlists, so the same algorithms are accepted with xmlseclibs 4 and 5. RSA-SHA1 signatures, SHA-1 digests and AES-CBC encrypted assertions are still accepted, RSA-1.5 key transport is still rejected (#138)

## 6.1.1 (2026-12-13)

### Security

* Require robrichards/xmlseclibs ^4.0.2, excluding 4.0.0 which is affected by GHSA-cw72-f8pq-h4pg (#136)

### Bug Fixes

* Decrypt assertions with password-protected private keys again (#136)
* KeyHelper::castKey() extracts the public key from a private key instead of loading private key material into a public key (#136)

## 6.1.0 (2026-10-17)

### Features

* Add X509Certificate::getPublicKeyType() (#133)

### Bug Fixes

* Stop deriving the key algorithm from the certificate issuer: support RSA certificates issued by an ECDSA CA, reject non-RSA keys with an explicit error, and sign with RSA-SHA256 instead of a weak issuer algorithm in X509FileCredentialStore (#123) (#133)

## 6.0.1 (2026-10-16)

### Security

* Reject signature verification errors in signature readers (GHSA-rm7m-7jq4-gw46) (#129)

## 6.0.0 (2026-09-09)

### Breaking Changes

* Require robrichards/xmlseclibs 4.0 and add phpseclib/phpseclib as a direct dependency (#121)
* Default EncryptedElementWriter key transport to RSA-OAEP instead of RSA-1.5, which xmlseclibs 4 rejects on decryption by default (#121)

### Security

* Adopt xmlseclibs 4.0 safe-by-default hardening: CVE-2025-23369 entity-reference signature bypass, SignatureMethod/key algorithm binding, RSA-1.5 (Bleichenbacher) and pre-auth XPath-transform DoS defenses (#121)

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
