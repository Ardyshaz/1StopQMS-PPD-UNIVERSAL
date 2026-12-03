# Repository Guidelines

## Project Structure & Module Organization

PPDKU CloudQMS uses Laravel 13, PHP 8.3, SQLite, Blade and Vite/Tailwind.

- `app/Http/`: controllers and middleware; `app/Models/`: database models.
- `app/Services/`: queue transactions, check-in, counter catalogue, initialization and TTS.
- `routes/`: web endpoints and Artisan commands.
- `resources/views/`: Blade screens; `resources/js/` and `resources/css/`: frontend source.
- `database/`: migrations, factories and operational/demo seeders.
- `tests/Feature/`, `tests/Unit/`, `tests/js/`: regression coverage.
- `public/`: served assets; `storage/`: private uploads and runtime files.
- `doc/`: project documentation, batch reports and session handoff.

## Build, Test, and Development Commands

Run from the repository root:

- `composer install`, `npm ci`: install locked dependencies.
- `php artisan serve --host=127.0.0.1`: start the local PHP server; Laragon also serves `http://ppdku_cloudqms.test/`.
- `npm run dev`: Vite development server.
- `npm run build`: production frontend assets.
- `php artisan test`: PHPUnit suite.
- `php artisan test --filter=QueueCorrectnessTest`: targeted regressions.
- `node --test --test-isolation=none tests/js/*.test.mjs`: JavaScript regressions.
- `php artisan view:cache`: compile Blade templates.
- `php -l app/Services/QueueService.php`: syntax check a changed PHP file.

Follow `doc/README.md` for safe database initialization.

## Coding Style & Naming Conventions

Follow `.editorconfig`: UTF-8, LF, four spaces; ordinary YAML uses two spaces. Use PascalCase PHP classes, camelCase methods and kebab-case JavaScript modules. Preserve Malay UI terminology. Laravel Pint is available; format only relevant files, for example `vendor/bin/pint app/Services/QueueService.php`.

## Testing Guidelines

Use PHPUnit 12 and Node's built-in test runner. Name PHP tests `*Test.php` with descriptive `test_...` methods; JavaScript tests use `*.test.mjs`. Cover permissions, stale actions, idempotency, business-day transitions and failure paths. Use isolated SQLite databases and fake provider requests. Report unavailable browser/LAN/TV checks explicitly.

## Commit & Pull Request Guidelines

Local Git history is unavailable in this workspace. Use concise imperative commits, such as `Fix stale counter actions`. PRs should identify findings/issues, describe focused changes, list exact verification results, include screenshots for UI changes and explain migration/data-preservation risks.

## Security & Repair Workflow

Preserve Laravel, Blade, SQLite and QueueService architecture. Inspect existing code before editing; follow `doc/SESSION-HANDOFF.md` and the authorized batch scope. Never reset operational data, numbering, passwords or an existing APP_KEY. Avoid `composer setup` on existing installations because it regenerates the key. Exclude credentials, service-account JSON, databases and private media from commits.
