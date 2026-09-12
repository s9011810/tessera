---
name: commit
description: Split the working tree into small, logically scoped Conventional Commits, staging explicitly and handing off `git commit` for the user to run (GPG signing has no TTY in this environment).
---

1. Run `git status` and `git diff` (and `git diff --cached` if anything is already staged) to see the full picture.
2. Propose a grouping of the changes into small, logically scoped commits — one concern per commit, never mixing unrelated changes. Show the plan and **wait for approval** before staging anything.
3. Stage each group file-by-file with explicit paths (`git add <file> <file> ...`). Never use `git add -A` or `git add .` — a broad stage has previously swept an unintended file (e.g. a `composer.lock` deletion) into a commit. (The PreToolUse hook in `.claude/settings.json` also blocks broad-add commands and obvious private-key paths as a backstop.)
4. Before staging, flag anything that looks like a secret or private key (`.pem`, `.key`, `id_rsa`, `storage/keys/`, `.env`) so the user can confirm it's intentional.
5. Write each commit message per CLAUDE.md's Commit Message Convention: Conventional Commits `type(scope): description`, English, imperative mood, lowercase, no trailing period, ≤ 72 characters. Use a scope for the affected service (`account`/`token`) when relevant.
6. **Do not run `git commit` yourself** — GPG signing has no TTY in this environment. Instead, print the exact command(s) for the user to run locally, e.g.:
   ```
   git commit -m "feat(token): add JWKS endpoint for JWT signature verification"
   ```
7. If the user asked for a `reset`/history rewrite as part of cleanup, show `git log --oneline -5` and get explicit confirmation before running it (see CLAUDE.md Environment Constraints).
