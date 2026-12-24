# Waterline

<p align="center">
  <a href="https://github.com/durable-workflow/waterline/actions/workflows/php.yml?query=branch%3Amain"><img src="https://github.com/durable-workflow/waterline/actions/workflows/php.yml/badge.svg?branch=main" alt="Build status"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=durable-workflow_waterline"><img src="https://sonarcloud.io/api/project_badges/measure?project=durable-workflow_waterline&amp;metric=alert_status" alt="Quality Gate"></a>
  <a href="https://packagist.org/packages/durable-workflow/waterline"><img src="https://img.shields.io/packagist/v/durable-workflow/waterline" alt="Latest Packagist version"></a>
  <a href="https://hub.docker.com/r/durableworkflow/waterline"><img src="https://img.shields.io/docker/pulls/durableworkflow/waterline" alt="Docker pulls"></a>
  <a href="LICENSE"><img src="https://img.shields.io/github/license/durable-workflow/waterline" alt="MIT license"></a>
</p>

Waterline is the web page that shows your workflows and each of their steps.

**You don't need this repository.** Waterline is part of the
[Durable Workflow Server](https://github.com/durable-workflow/server). Set
`DW_WATERLINE_ENABLED=true` on the Server and open `/waterline/`.
[Monitoring](https://durable-workflow.com/docs/monitoring/#built-in-waterline) has the details.

## What's still here

| | For | Maintained |
| --- | --- | --- |
| The image `durableworkflow/waterline` | A page beside a Server older than 3.52.1. [Settings](SERVICE_MODE.md) | Security fixes until **2027-06-30** |
| The Composer package `durable-workflow/waterline` | Laravel applications with the library `durable-workflow/workflow`. [Settings](docs/embedded.md) | Security fixes, no new features |

A scanner may report [GHSA-q733-67jw-7pfr](https://github.com/durable-workflow/sdk-php/security/advisories/GHSA-q733-67jw-7pfr)
for the image, because it contains PHP SDK 3.35.0. It doesn't apply: only workers with payload protection are affected, and
the image runs no worker and has no payload keys.

If you use the image, [move to the built-in page](https://durable-workflow.com/docs/waterline-migration/).
The guide names the new setting for each `WATERLINE_*` variable. If you use the package,
[move your application to the Server](https://durable-workflow.com/docs/laravel-adoption/).

## Install the package

```bash
composer require \
    "durable-workflow/waterline:^2.0" \
    "durable-workflow/workflow:^2.0"

php artisan waterline:install
```

To update it later:

```bash
composer require --with-all-dependencies \
    "durable-workflow/waterline:^2.0" \
    "durable-workflow/workflow:^2.0"

php artisan waterline:publish
```

## Build it

You need PHP with Composer, and Node.js.

```bash
git clone https://github.com/durable-workflow/waterline.git
cd waterline
make install
make dev
```

The page is then at http://localhost:18280/waterline, with an SQLite database. `make test` runs the
tests, and `make help` lists the other commands. After a change to the page, run
`npm run production` and commit the files that it builds.
[How the image is published](docs/image-publication.md)

## Security

Report a vulnerability
[privately on GitHub](https://github.com/durable-workflow/waterline/security/advisories/new), not in an issue.

## License

[MIT](LICENSE)
