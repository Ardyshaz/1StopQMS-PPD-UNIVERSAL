# Contributing to 1Stop QMS

Thank you for your interest in contributing to **1Stop QMS (Universal PPD Edition)**! Contributions from developers, Malaysian public-sector ICT officers, and open-source maintainers are warmly welcome.

## Ways to Contribute

- **Bug reports:** Open a [Bug Report](.github/ISSUE_TEMPLATE/bug_report.md) with clear reproduction steps, environment details (PHP/OS/printer model), and logs.
- **Feature requests & agency feedback:** Suggest improvements for counter operations, TV display layouts, TTS voices, or kiosk hardware support via a [Feature Request](.github/ISSUE_TEMPLATE/feature_request.md).
- **Pull requests:** Fix bugs, improve test coverage, enhance accessibility/UI, or add printer/kiosk support.

## Local Development Setup

```bash
git clone https://github.com/Ardyshaz/1StopQMS-PPD-UNIVERSAL.git
cd 1StopQMS-PPD-UNIVERSAL
composer install
npm ci
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan qms:initialize
npm run build
```

## Running Tests & Code Style

Before opening a pull request, make sure all automated checks pass:

```bash
# Run PHPUnit suite (uses in-memory SQLite)
php artisan test

# Check/format PHP code with Laravel Pint
./vendor/bin/pint --test

# Verify frontend production build
npm run build
```

## Pull Request Guidelines

1. Fork the repository and create a focused branch from `main` (e.g., `fix/tv-audio-fallback` or `feat/multi-counter-export`).
2. Keep commits clear and atomic.
3. Never commit `.env` files, API keys, device tokens, SQLite database files, or agency-specific staff data.
4. Add or update PHPUnit / JS tests for any behavioral change.
5. Update `README.md` or `doc/` when introducing new configuration variables or deployment steps.

## License

By contributing to this repository, you agree that your contributions will be licensed under the [MIT License](LICENSE).
