# AI Meta Generator for Shopware 6

![Image](https://github.com/user-attachments/assets/3ae59fda-1132-4153-81ec-3a89624270aa)

An AI-powered metadata auto-generation plugin for Shopware 6. Automatically generates SEO-optimized meta titles, meta descriptions, and keywords using OpenAI API based on product names and descriptions.

## Features

- **AI-Driven Metadata Generation**: One-click automatic generation of SEO-optimized metadata using the OpenAI `gpt-6-luna` model
- **Multi-language Support**: Generates metadata in the appropriate language based on product language settings
- **Admin Panel Integration**: Adds "AI Metadata Generation" button to the SEO form in product edit screens
- **Error Handling**: Proper error display and logging when API calls fail

## Requirements

- Shopware 6.7.0 or higher
- PHP 8.1 or higher
- OpenAI API key with access to the `gpt-6-luna` model

## Installation

### 1. Download Plugin

```bash
# Git clone
git clone https://github.com/yterasaka/sw-ai-meta-generator

# Or download and extract ZIP file
```

### 2. Activate Plugin

```bash
# Command line
bin/console plugin:refresh
bin/console plugin:install --activate AiMetaGenerator
bin/console cache:clear
```

Or via admin panel:

1. Extensions > My extensions > Installed
2. Activate "AI Meta Generator"

## Configuration

1. Shopware Admin > Settings > System > Plugins > AI Meta Generator
2. Enter OpenAI API key
3. Save configuration

## OpenAI API Compatibility

The plugin uses the OpenAI Chat Completions API with the `gpt-6-luna` model. Requests use the model's supported default sampling settings and allow up to 60 seconds for metadata generation.

Connection failures and API rate-limit responses are handled without causing an administration request error.

## Usage

1. Open product edit screen
2. Enter product name and description
3. Click "AI Metadaten generieren" button in SEO tab
4. Auto-generated metadata will be populated in respective fields

## Generated Metadata

- **Meta Title**: 50-60 characters, includes primary keywords
- **Meta Description**: 150-160 characters, engaging and descriptive content
- **Keywords**: 3-5 related SEO keywords (comma-separated)

## Compatibility Tests

Automated checks to verify the plugin against a Shopware version. Requires Docker and `make`.

```bash
# Check a new Shopware release in a throw-away Dockware container (~4 min)
make compat SW=6.7.17.0

# Check every tag listed in .compat-versions
make compat-all

# Run the checks in the running development container (compose.yaml)
make check            # all checks
make test             # PHPUnit only (also: make phpstan / make admin-check / make lifecycle)
```

| Step | What it detects |
|---|---|
| `lifecycle` | install / activate / uninstall / reinstall, container compilation, route registration |
| `phpunit` | missing core services, broken DI wiring, Admin API endpoints, DAL language/locale lookup, Guzzle calls (OpenAI is mocked) |
| `phpstan` | removed classes / methods / signature changes in the Shopware PHP API (`phpstan-baseline.neon` holds pre-existing findings) |
| `deprecations` | usage of PHP APIs deprecated in that version (warning only) |
| `admin` | administration blocks, components, mixins and services declared in `tests/admin-compat.json` (`@deprecated` = warning) |

When a Shopware update is released:

1. Add the Dockware tag to `.compat-versions` and run `make compat SW=<tag>`.
2. `FAIL` means the plugin breaks on that version; `WARN` means it still works but uses something that will be removed.
3. If the result is compatible, widen `shopware/core` in `composer.json` if needed.

Notes:

- `make check` runs the plugin lifecycle in the development shop's database (`--keep-user-data` keeps the API key).
- `ADMIN_BUILD=1` additionally runs `bin/build-administration.sh` (needs npm and regenerates `src/Resources/public/administration`).
- When the plugin's admin code starts using a new core component, block or service, add it to `tests/admin-compat.json`.

## License

MIT License

## Contributing

Pull requests are welcome!
If you have any issues or questions, please let us know on the GitHub Issues page.

## Changelog

### v1.2.0 (2026-10-31)

- Changed the OpenAI model from `gpt-5.6-luna` to `gpt-6-luna`

### v1.1.0 (2025-08-26)

- Changed the OpenAI model from `gpt-4.1-mini` to `gpt-5.6-luna`
- Updated request parameters for `gpt-5.6-luna` compatibility
- Increased the metadata generation timeout and improved connection error handling

### v1.0.0 (2025-07-22)

- Initial release
- Basic AI metadata generation functionality
- Multi-language support
- Admin panel integration
