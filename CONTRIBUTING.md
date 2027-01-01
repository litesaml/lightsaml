# Contributing

Welcome et thanks to contribute to this project.  
First, please describe your needs in a new [issue](https://github.com/litesaml/lightsaml/issues).

## How to write code

1. Respect [PSR-1](https://www.php-fig.org/psr/psr-1/) and [PSR-12](https://www.php-fig.org/psr/psr-12/)
2. Test your code
3. Make small code for easy review

## How to run test

```shell
docker run --rm -it -w /app -v $PWD:/app webdevops/php:8.1 composer update
docker run --rm -it -w /app -v $PWD:/app webdevops/php:8.1 composer test
docker run --rm -it -w /app -v $PWD:/app webdevops/php:8.1 composer phpcs
docker run --rm -it -w /app -v $PWD:/app webdevops/php:8.1 composer phpstan
```

## Pull request titles

Pull requests are squashed, and their title becomes the commit message used to generate the changelog and the next version number.  
Titles must follow [Conventional Commits](https://www.conventionalcommits.org), e.g. `feat: support xmlseclibs 5.0` or `fix: reject empty signatures`.

For a breaking change, add `!` after the type (`feat!: ...`) and, when merging, describe it in a `BREAKING CHANGE: ...` footer of the squash commit message: this text replaces the title in the changelog.

## How to release (maintainers)

Run the [Release](https://github.com/litesaml/lightsaml/actions/workflows/release.yml) workflow on `master`, or on a maintenance branch (`5.x`, `5.1.x` or `4.x`). It computes the version, updates `CHANGELOG.md`, and publishes the tag and the GitHub release.

A maintenance branch only publishes versions of its own line: a breaking change is refused, and so is a feature on `5.1.x`.

Never move or recreate a published tag: Packagist keeps the first version it saw. Publish a new version instead.
