---
name: review
description: Score and review the current diff against this repo's conventions (PSR-12/Pint, Conventional Commits, security/auth flows), reporting all findings at once before making any changes.
---

Review `git diff HEAD` (fall back to `git diff --cached` if nothing is unstaged, or a named target if the user gives one).

Read every changed file in full before writing findings — don't infer behavior from names or diff context alone (see CLAUDE.md Accuracy Rules).

Check specifically:

- PSR-12 / Pint violations (see CLAUDE.md PHP Coding Standard)
- Unused imports and dead methods/code
- Correctness bugs, especially in auth/token flows (`account/`, `token/`) — guard clause ordering, off-by-one on expiry checks, mass-assignment exposure
- Security: leaked secrets or private keys, missing `.gitignore` entries, logging of sensitive data
- Naming of queues/tables/routes for consistency with existing conventions
- Error handling: swallowed exceptions, missing validation at service boundaries

Report every finding at once, grouped by severity (blocker / major / minor / nit), each with file:line, why it's a problem, and a suggested fix — per CLAUDE.md's Code Review Process, don't dribble findings out across multiple rounds.

End with a score out of 10 and a prioritized fix list.

**Do not edit any code until the findings list is presented and the user approves which ones to fix.** Once approved, apply fixes, then run Pint via the matching Docker service (`docker compose exec account vendor/bin/pint` or `docker compose exec token vendor/bin/pint`) — never format by hand.

After fixes are applied, hand off to the `commit` skill (or ask the user) for staging and committing — this skill only reviews and fixes, it does not commit.
