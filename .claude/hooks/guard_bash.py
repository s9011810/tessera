#!/usr/bin/env python3
"""PreToolUse guard for Bash commands.

Blocks (exit 2, message on stderr) three known-bad patterns for this repo:
  1. `git add -A` / `git add .` / `git add --all` — broad staging that has
     previously swept unrelated files (e.g. a composer.lock deletion) into a commit.
  2. Direct host invocation of php/pint/phpunit/composer/artisan — this repo has
     no host PHP; everything must run via `docker compose exec account|token ...`.
  3. `git add` naming a path that looks like a private key or secret file.

Anything not matched is allowed through untouched.
"""
import json
import re
import sys

BROAD_ADD_RE = re.compile(r"git\s+add\s+(-A\b|--all\b|\.(\s|$))")
SECRET_PATH_RE = re.compile(
    r"\.(pem|key|p12|pfx)\b|id_rsa|storage/keys|private\.pem|\.env\b", re.IGNORECASE
)
DIRECT_PHP_RE = re.compile(
    r"(^|[;&|]|\(|\s)(php|composer|artisan|\.?/?vendor/bin/(pint|phpunit))(\s|$)"
)
DOCKER_EXEC_RE = re.compile(r"docker(\s+|-)compose\s+exec")


def is_git_add(command: str) -> bool:
    return bool(re.search(r"(^|[;&|]|\s)git\s+add\b", command))


def main() -> int:
    try:
        payload = json.load(sys.stdin)
    except json.JSONDecodeError:
        return 0

    if payload.get("tool_name") != "Bash":
        return 0

    command = (payload.get("tool_input") or {}).get("command", "")
    if not command:
        return 0

    if is_git_add(command):
        if BROAD_ADD_RE.search(command):
            print(
                "Blocked: `git add -A`/`git add .` stages everything indiscriminately. "
                "Stage files explicitly by path instead (see CLAUDE.md Commit Message Convention).",
                file=sys.stderr,
            )
            return 2
        if SECRET_PATH_RE.search(command):
            print(
                "Blocked: this `git add` targets a path that looks like a private key/secret "
                "(.pem/.key/id_rsa/storage/keys/.env). Double-check before staging it.",
                file=sys.stderr,
            )
            return 2
        return 0

    if not DOCKER_EXEC_RE.search(command) and DIRECT_PHP_RE.search(command):
        print(
            "Blocked: PHP/Composer/Pint/PHPUnit run only inside Docker in this repo. "
            "Use `docker compose exec account ...` or `docker compose exec token ...` "
            "(see CLAUDE.md Environment Constraints).",
            file=sys.stderr,
        )
        return 2

    return 0


if __name__ == "__main__":
    sys.exit(main())
