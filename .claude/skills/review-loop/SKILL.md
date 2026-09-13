---
name: review-loop
description: Iteratively review, fix, and re-test the current diff against this repo's conventions until the score plateaus, then hand off to the commit skill.
---

This builds on the `review` skill's checklist but repeats it until the diff stops improving, instead of a single pass.

Target: `git diff HEAD` (fall back to `git diff --cached`, or a target the user names).

Loop, up to 4 rounds:

1. **Review.** Read every changed file in full (don't infer from names or diff context — see CLAUDE.md Accuracy Rules). Check PSR-12/Pint, unused imports/dead code, auth/token correctness (`account/`, `token/`), leaked secrets or private keys, naming consistency, and swallowed exceptions/missing validation. Report every finding at once, grouped by severity (blocker/major/minor/nit), each with file:line and a concrete fix, plus a score out of 10 — same reporting bar as the `review` skill.
2. **Fix.**
   - Nit/minor findings (formatting, unused imports, naming) — apply directly.
   - Blocker/major findings — present the fix plan and **wait for approval** before applying, per CLAUDE.md's Code Review Process. Never auto-apply these without a yes.
3. **Verify.** Briefly tell the user what you're about to run, then run Pint and the test suite via the matching Docker service only (`docker compose exec account ...` / `docker compose exec token ...` — never a host `php`/`pint` binary):
   - `vendor/bin/pint` (format)
   - `php artisan test` (or a narrower path if the user scoped it)
4. **Re-review** the updated diff and record the new score.

Stop the loop when any of: the score is unchanged from the previous round, the score reaches 9/10 or higher, or 4 rounds have run.

At the end, print a short table of score per round, and list any findings left unresolved on purpose (e.g. awaiting approval, or out of scope) with why.

Do not commit. Hand off to the `commit` skill (or ask the user) once the loop ends — this skill only reviews, fixes, and tests.
