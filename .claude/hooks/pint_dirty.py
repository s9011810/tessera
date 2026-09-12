#!/usr/bin/env python3
"""PostToolUse hook: after Edit/Write touches a .php file, run Pint on it
inside the matching Docker Compose service (account or token).

Never blocks: any failure (container not up, path outside a known service,
docker not installed) is swallowed silently. This is a convenience formatter,
not a gate.
"""
import json
import os
import subprocess
import sys

REPO_ROOT = "/home/tomica/laravel/tessera"


def resolve_service_and_relpath(file_path: str):
    abs_path = os.path.abspath(file_path)
    for service in ("account", "token"):
        prefix = os.path.join(REPO_ROOT, service) + os.sep
        if abs_path.startswith(prefix):
            return service, abs_path[len(prefix):]
    return None, None


def main() -> int:
    try:
        payload = json.load(sys.stdin)
    except json.JSONDecodeError:
        return 0

    tool_input = payload.get("tool_input") or {}
    tool_response = payload.get("tool_response") or {}
    file_path = tool_response.get("filePath") or tool_input.get("file_path")

    if not file_path or not file_path.endswith(".php"):
        return 0

    service, relpath = resolve_service_and_relpath(file_path)
    if service is None:
        return 0

    subprocess.run(
        ["docker", "compose", "exec", "-T", service, "vendor/bin/pint", relpath],
        cwd=REPO_ROOT,
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
        timeout=30,
        check=False,
    )
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except Exception:
        sys.exit(0)
