# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Tessera is a monorepo containing two independent Laravel 13 microservices:

- `account/` — user registration, authentication, and password management.
- `token/` — JWT issuance and JWKS endpoint for signature verification.

Each service has its own `composer.json`, `.env`, and Docker setup; treat them as separate Laravel applications sharing one repo.

## Language

- Claude Code must always reply to the user in Traditional Chinese (繁體中文), regardless of the language the user writes in.

## Command Confirmation

- Before running any command, Claude Code must first briefly explain to the user what the command does, then let the user decide whether to proceed.

## Environment Constraints

- PHP, Composer, Pint and PHPUnit run **only inside Docker**, via the `account` or `token` Compose service depending which app you're touching: e.g. `docker compose exec account vendor/bin/pint`, `docker compose exec token php artisan test`. Never invoke `php`/`pint`/`phpunit` directly on the host — there is no host PHP binary, and hand-applying formatting instead of running Pint will fight the project's Pint config.
- Commits are GPG-signed and pinentry has no TTY in this environment: do **not** run `git commit` yourself. Instead, stage the files and give the user the exact `git commit -m '...'` command to run locally. For a multi-line message, never hand over a heredoc or an inline `-m` with embedded newlines — write the message to a temp file (e.g. `/tmp/msgN.txt`) and give the user `git commit -F /tmp/msgN.txt` instead.
- Never run `git reset --soft HEAD^` or other history-rewriting commands without first showing `git log --oneline -5` and getting explicit confirmation — an unconfirmed reset previously unwound a real commit and had to be recovered via reflog.
- Before staging anything for a commit or a commit split, show `git status --short` and propose a numbered plan mapping every changed file to a specific commit and message; wait for approval before running any `git add`.
- Never stage `.pem`, `.key`, `.env`, `id_rsa`, or other credential-looking files — flag them to the user and add them to `.gitignore` instead.

## Commit Message Convention

All commits MUST follow [Conventional Commits](https://www.conventionalcommits.org/):

```
<type>[optional scope]: <description>

[optional body]

[optional footer(s)]
```

- **type**: `feat`, `fix`, `docs`, `style`, `refactor`, `perf`, `test`, `build`, `ci`, `chore`, `revert`
- **scope**: optional, denotes the affected service or area, e.g. `feat(account): ...`, `fix(token): ...`
- **description**: English, imperative mood, lowercase, no trailing period, ≤ 72 characters
- **breaking changes**: append `!` after type/scope (e.g. `feat(account)!: ...`) or add a `BREAKING CHANGE:` footer

Additional rules for this repo:
- Split work into small, logically scoped commits — never mix unrelated changes in one commit.
- Stage files explicitly by path (`git add <file>`); never use `git add -A` or `git add .` — a broad stage previously swept an unintended `composer.lock` deletion into a commit.

Examples from this repo's history:
- `feat(token): add JWKS endpoint for JWT signature verification`
- `feat(account): add registration, authentication, and password change`
- `chore: ignore private key directories`

## PHP Coding Standard

All PHP code MUST follow [PSR-12](https://www.php-fig.org/psr/psr-12/).

Key points to enforce:
- Files use `<?php` tag, `strict_types` declaration where applicable, one blank line after the namespace and after the block of `use` declarations.
- 4 spaces for indentation, no tabs.
- Opening braces for classes and methods go on the next line; braces for control structures go on the same line.
- Visibility MUST be declared on all properties and methods; `abstract`/`final` before visibility, `static` after.
- One statement per line; one property/const per declaration.
- Line length should not exceed 120 characters (soft limit).
- Use `elseif` not `else if`; control structure keywords have a single space after them, no space after the opening or before the closing parenthesis.

This repo uses [Laravel Pint](https://laravel.com/docs/pint) (PSR-12 based preset) for automatic formatting — run it via the matching Compose service before committing:

```bash
docker compose exec account vendor/bin/pint   # for changes under account/
docker compose exec token vendor/bin/pint     # for changes under token/
```

To check without modifying files, add `--test` to either command above. Do not hand-format PHP — let Pint decide. Remove unused imports and dead methods as part of any review rather than leaving them for a follow-up round.

## Code Review Process

- When reviewing a diff or working tree, report every finding at once (grouped by severity) before changing anything — don't dribble findings out across multiple review rounds and risk stranding late ones unaddressed.
- Propose a commit plan mapping each fix to a specific Conventional Commit, and wait for approval before applying medium/high-severity fixes.
- Then fix, re-run Pint/tests via Docker, and stage/commit per the rules above.

## Documentation Sync

- READMEs and the Notion project plan are kept in sync manually. Before updating either one, verify every factual claim against the actual source code first — do not trust Notion's existing text or a previous README wording as ground truth.
- Commit documentation-only changes separately from code changes, per the Commit Message Convention above.

## Accuracy Rules

- Before making any claim about what a class/method does, read the actual source and cite file:line. Do not infer behavior from names.
- Use precise verbs — say exactly which component calls which method; avoid vague words like "triggers" or "handles".
- When restating a claim from Notion, a README, or an earlier answer in this conversation, re-verify it against the current source before repeating it — don't assume it's still accurate.
