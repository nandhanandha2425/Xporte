#!/usr/bin/env python3
"""OP-02 (pinning part) — lock files committed, images pinned by digest, downloads checksummed.

Run by `./dev audit`. Read-only; never prints configuration values.
"""
import hashlib
import json
import os
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
DEPENDENCIES_DOC = ROOT / "docs" / "dependencies.md"
ROOTLESS_DIR = pathlib.Path.home() / ".local" / "lib" / "docker-rootless"
results: list[bool] = []


def check(name: str, ok: bool, detail: str = "") -> None:
    results.append(ok)
    print(f"  {'PASS' if ok else 'FAIL'}  {name}" + (f" ({detail})" if detail else ""))


def docker(*args: str) -> subprocess.CompletedProcess:
    env = dict(os.environ, DOCKER_CONTEXT="rootless")
    env.pop("DOCKER_HOST", None)
    return subprocess.run(["docker", *args], capture_output=True, text=True, cwd=ROOT, env=env)


def main() -> int:
    tracked = set(subprocess.run(["git", "ls-files"], cwd=ROOT, capture_output=True, text=True).stdout.split())
    for lock in ("composer.lock", "package-lock.json"):
        check(f"{lock} exists and is tracked by git", (ROOT / lock).exists() and lock in tracked)

    proc = docker("compose", "--profile", "*", "config", "--format", "json")
    if proc.returncode == 0:
        for name, svc in sorted(json.loads(proc.stdout)["services"].items()):
            if "build" in svc:
                continue
            check(f"service {name} image pinned by digest", "@sha256:" in svc.get("image", ""), svc.get("image", ""))
    else:
        check("compose configuration resolves", False, "run ./dev setup to create .env")

    dockerfile = (ROOT / "docker" / "php" / "Dockerfile").read_text()
    for arg, value in re.findall(r"^ARG (\w+_IMAGE)=(\S+)$", dockerfile, re.M):
        check(f"Dockerfile {arg} pinned by digest", "@sha256:" in value, value.split("@")[0])
    froms = re.findall(r"^FROM (\S+)", dockerfile, re.M)
    stages = set(re.findall(r"^FROM \S+ AS (\S+)", dockerfile, re.M))
    check("Dockerfile FROM lines use pinned ARGs or earlier stages",
          all(f.startswith("${") or f in stages for f in froms))
    check("pcov download is checksum-verified", "sha256sum -c" in dockerfile and "PCOV_SHA256=" in dockerfile)

    doc = DEPENDENCIES_DOC.read_text() if DEPENDENCIES_DOC.exists() else ""
    check("docs/dependencies.md exists", bool(doc))
    pcov_sum = re.search(r"PCOV_SHA256=([0-9a-f]{64})", dockerfile)
    check("pcov checksum matches docs/dependencies.md", bool(pcov_sum) and pcov_sum.group(1) in doc)

    for arch in ("AMD64", "ARM64"):
        chromium_sum = re.search(rf"CHROMIUM_{arch}_SHA256=([0-9a-f]{{64}})", dockerfile)
        check(f"Chromium {arch.lower()} checksum matches docs/dependencies.md",
              bool(chromium_sum) and chromium_sum.group(1) in doc)

    for script in ("dockerd-rootless.sh", "dockerd-rootless-setuptool.sh"):
        path = ROOTLESS_DIR / script
        if not path.exists():
            print(f"  SKIP  {script} not installed on this machine")
            continue
        digest = hashlib.sha256(path.read_bytes()).hexdigest()
        check(f"{script} matches the checksum recorded in docs/dependencies.md", digest in doc, digest[:16])

    # Third-party files committed to the repository instead of installed by a package manager.
    for vendored in (
        "resources/fonts/InterVariable.woff2",
        "resources/fonts/OFL-Inter.txt",
        "resources/fonts/NotoSans-Regular.ttf",
        "resources/fonts/OFL-NotoSans.txt",
    ):
        path = ROOT / vendored
        digest = hashlib.sha256(path.read_bytes()).hexdigest() if path.exists() else ""
        check(f"{vendored} matches the checksum recorded in docs/dependencies.md", bool(digest) and digest in doc,
              digest[:16] or "missing")

    failed = results.count(False)
    print(f"\n{len(results) - failed} passed, {failed} failed")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
