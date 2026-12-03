# Contributing

Thanks for helping. Bug reports and pull requests are welcome; security issues
go through the private channels in [SECURITY.md](.github/SECURITY.md), never a
public issue.

## Environment

- PHP 8.2+ with `pdo_sqlite` (`ext-intl` is optional).
- `composer install`. `composer.lock` is not committed: every run resolves its
  own dependencies, the way CI does.
- No local PHP? Run every command in a container, e.g.
  `docker run --rm -v "$PWD":/app -w /app <php-8.4-cli-image> composer check`.

## Checks

| Command | What it does |
|---|---|
| `composer test` | PHPUnit on the in-memory SQLite |
| `composer analyse` | PHPStan at level `max` (Larastan) |
| `composer lint` | Pint — fix |
| `composer lint:test` | Pint — check only |
| `composer check` | All of the above; run it before every commit |

CI adds PHP 8.2 / 8.3 / 8.4, a `--prefer-lowest` leg, and MySQL 8 and
PostgreSQL 16 legs. Tests bound to one database are PHPUnit groups that each
leg selects, never skipped: `pgsql` needs `TOPBAR_TEST_DB=pgsql` and
`sqlite-fixture` needs the in-memory SQLite. To run the PostgreSQL leg against
a local server:

```bash
TOPBAR_TEST_DB=pgsql DB_HOST=127.0.0.1 DB_DATABASE=testing DB_USERNAME=testing DB_PASSWORD=secret \
  vendor/bin/phpunit --exclude-group sqlite-fixture
```

A green local run covers the SQLite leg only — check CI on the pull request.

## Conventions

- **Every change in behaviour comes with a test**; a bug is reproduced by a
  failing test first. Tests are not deleted, disabled or skipped.
- **Code style**: Pint with the repository's `pint.json`;
  `declare(strict_types=1);` in every PHP file; explicit parameter and return
  types; full words in names, no abbreviations.
- **Static analysis**: new code is clean at level `max`. No baseline, no
  `@phpstan-ignore` without a stated reason, no inline `@var` to silence an
  error — fix the type where it enters.
- **Schema**: the table lives in `src/Support/MenuTableSchema.php`, shared by the
  migrations and the `create-table` command. A schema change is a new migration
  plus a matching `MenuTableSchema` method, with the column list in
  `database/schema/mysql-schema.sql` (which Larastan reads) updated alongside.
- **Translations**: a new string goes into every locale under `resources/lang`
  in the same change; the key sets stay identical to `en`.
- **Documentation** changes in the same commit as the behaviour: `README.md`,
  its Russian mirror `README.ru.md`, and an entry under `## [Unreleased]` in
  `CHANGELOG.md` ([Keep a Changelog](https://keepachangelog.com/en/1.1.0/)).
- **Commits**: `type(scope): description` — types `feat`, `fix`, `docs`,
  `refactor`, `test`, `chore`, `perf`, `build`, `ci`, `style`, `revert`; the
  scope is required; English, imperative, lower case, no trailing period. One
  commit per reason for change.

## Releases

Maintainers only. Versions are git tags (`X.Y.Z`, no `v` prefix) created with
`composer release` once the whole CI matrix is green; there is no version field
and no release commit. The exact sequence is in `AGENTS.md`.
