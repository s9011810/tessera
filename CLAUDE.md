# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Tessera is a monorepo containing two independent Laravel 13 microservices:

- `account/` — user registration, authentication, and password management.
- `token/` — JWT issuance and JWKS endpoint for signature verification.

Each service has its own `composer.json`, `.env`, and Docker setup; treat them as separate Laravel applications sharing one repo.

## Commit Message Convention

All commits MUST follow [Conventional Commits](https://www.conventionalcommits.org/):

```
<type>[optional scope]: <description>

[optional body]

[optional footer(s)]
```

- **type**: `feat`, `fix`, `docs`, `style`, `refactor`, `perf`, `test`, `build`, `ci`, `chore`, `revert`
- **scope**: optional, denotes the affected service or area, e.g. `feat(account): ...`, `fix(token): ...`
- **description**: imperative mood, lowercase, no trailing period
- **breaking changes**: append `!` after type/scope (e.g. `feat(account)!: ...`) or add a `BREAKING CHANGE:` footer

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

This repo uses [Laravel Pint](https://laravel.com/docs/pint) (PSR-12 based preset) for automatic formatting — run it before committing:

```bash
./vendor/bin/pint
```

To check without modifying files:

```bash
./vendor/bin/pint --test
```

Run Pint from within the relevant service directory (`account/` or `token/`).
