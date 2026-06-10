# Static PHP CLI App

A minimal PHP CLI application that can be packaged as:

1. A portable PHAR requiring PHP on the target machine.
2. A standalone executable containing the PHP runtime and application code.

## Local development

```bash
composer install
php bin/app help
php bin/app hello Rain
```

## Build a PHAR

```bash
make phar
./build/app.phar hello Rain
```

## Build a standalone executable

This project targets macOS on Apple Silicon and PHP 8.4 by default.

Download the current `spc` builder:

```bash
curl -fsSL -o spc \
  https://dl.static-php.dev/static-php-cli/spc-bin/nightly/spc-macos-aarch64
chmod +x spc
```

Build the static PHP `micro` runtime, then combine it with the PHAR:

```bash
make runtime
make executable
./build/app hello Rain
```

The runtime configuration is in `craft.yml`. Add required PHP extensions there
when the application grows.

## Commands

```text
app hello [name]
app version
app help
```
