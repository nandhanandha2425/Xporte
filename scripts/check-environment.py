#!/usr/bin/env python3
"""OP-01 — verify the local environment follows the least-privilege rules in docs/plan.md §2.

Run with `./dev doctor`. Read-only: it changes nothing, and it never prints configuration values, because the
resolved compose configuration and `docker inspect` output contain the local database passwords.

Checks:
  host      rootless daemon, system socket unchanged, no docker group membership, no linger
  config    every compose service (all profiles) is hardened and publishes only localhost ports
  runtime   every running container of the project matches the hardening, plus service reachability
  files     .env is private and git-ignored
"""
import grp
import json
import os
import pathlib
import pwd
import socket
import stat
import subprocess
import sys
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent.parent
PROJECT = "marketplace"
SYSTEM_SOCKET = pathlib.Path("/var/run/docker.sock")
ALLOWED_PORTS = {"app": {"8080"}, "mailpit": {"8025"}, "vite": {"5174"}}
NON_ROOT_SERVICES = {"pgsql", "clamav", "mailpit"}
INTERNAL_ONLY_SERVICES = {"pgsql", "scheduler"}
results: list[bool] = []


def check(name: str, ok: bool, detail: str = "") -> None:
    results.append(ok)
    suffix = f" ({detail})" if detail else ""
    print(f"  {'PASS' if ok else 'FAIL'}  {name}{suffix}")


def docker(*args: str) -> subprocess.CompletedProcess:
    env = dict(os.environ, DOCKER_CONTEXT="rootless")
    env.pop("DOCKER_HOST", None)
    return subprocess.run(["docker", *args], capture_output=True, text=True, cwd=ROOT, env=env)


def within_project(path: str) -> bool:
    try:
        pathlib.Path(path).resolve().relative_to(ROOT)
        return True
    except ValueError:
        return False


def host_checks() -> None:
    print("host")
    info = docker("info", "--format", "{{json .SecurityOptions}}")
    check("docker daemon runs rootless", info.returncode == 0 and "name=rootless" in info.stdout)

    endpoint = docker("context", "inspect", "rootless", "--format", "{{.Endpoints.docker.Host}}").stdout.strip()
    runtime_dir = os.environ.get("XDG_RUNTIME_DIR", f"/run/user/{os.getuid()}")
    check("rootless context uses the per-user socket", endpoint == f"unix://{runtime_dir}/docker.sock", endpoint)
    runtime_mode = stat.S_IMODE(os.stat(runtime_dir).st_mode)
    check("per-user runtime directory is private (0700)", runtime_mode == 0o700, oct(runtime_mode))

    if SYSTEM_SOCKET.exists():
        st = os.stat(SYSTEM_SOCKET)
        owner = pwd.getpwuid(st.st_uid).pw_name
        group = grp.getgrgid(st.st_gid).gr_name
        mode = stat.S_IMODE(st.st_mode)
        check("system socket is still root:docker 0660", (owner, group, mode) == ("root", "docker", 0o660),
              f"{owner}:{group} {oct(mode)}")
        acl = subprocess.run(["getfacl", "--absolute-names", "--skip-base", str(SYSTEM_SOCKET)],
                             capture_output=True, text=True)
        check("system socket has no extra ACL entries", acl.returncode == 0 and acl.stdout.strip() == "")
    else:
        check("system socket absent (nothing to protect)", True)

    try:
        docker_group = grp.getgrnam("docker")
        user = pwd.getpwuid(os.getuid()).pw_name
        in_group = docker_group.gr_gid in os.getgroups() or user in docker_group.gr_mem
        check("user is not in the docker group", not in_group)
    except KeyError:
        check("user is not in the docker group (no docker group)", True)

    active = subprocess.run(["systemctl", "--user", "is-active", "docker"], capture_output=True, text=True)
    check("rootless daemon runs as a systemd user service", active.stdout.strip() == "active")
    # This project never turns lingering on (plan §2.2). If the account already has it, report it: the rootless
    # daemon and its restart:unless-stopped containers then keep running after logout.
    user = pwd.getpwuid(os.getuid()).pw_name
    linger = subprocess.run(["loginctl", "show-user", user, "--property=Linger"], capture_output=True, text=True)
    if linger.stdout.strip() == "Linger=yes":
        print("  INFO  lingering is on for this account (a system setting this project does not change): "
              "containers keep running after logout; `loginctl disable-linger` turns it off")
    else:
        print("  INFO  lingering is off: the rootless daemon stops at logout")


def config_checks() -> None:
    print("compose configuration (all profiles)")
    proc = docker("compose", "--profile", "tools", "--profile", "vite", "config", "--format", "json")
    if proc.returncode != 0:
        check("compose configuration resolves", False, "run ./dev setup to create .env")
        return
    config = json.loads(proc.stdout)
    for name, svc in sorted(config["services"].items()):
        problems = []
        if svc.get("privileged"):
            problems.append("privileged")
        if "ALL" not in (svc.get("cap_drop") or []):
            problems.append("cap_drop ALL missing")
        if svc.get("cap_add"):
            problems.append(f"cap_add {svc['cap_add']}")
        if "no-new-privileges:true" not in (svc.get("security_opt") or []):
            problems.append("no-new-privileges missing")
        if not svc.get("read_only"):
            problems.append("root filesystem writable")
        for key in ("network_mode", "pid", "ipc", "userns_mode"):
            if svc.get(key) == "host":
                problems.append(f"{key}: host")
        if not svc.get("mem_limit") or not svc.get("pids_limit"):
            problems.append("memory or pids limit missing")
        for volume in svc.get("volumes") or []:
            source = str(volume.get("source", ""))
            if "docker.sock" in source or source in ("/run", "/var/run"):
                problems.append(f"mounts {source}")
            if volume.get("type") == "bind" and not within_project(source):
                problems.append(f"bind mount outside the project: {source}")
        published = set()
        for port in svc.get("ports") or []:
            if port.get("host_ip") != "127.0.0.1":
                problems.append(f"port {port.get('published')} not bound to 127.0.0.1")
            published.add(str(port.get("published")))
        if not published <= ALLOWED_PORTS.get(name, set()):
            problems.append(f"unexpected published ports {sorted(published)}")
        if "build" not in svc and "@sha256:" not in svc.get("image", ""):
            problems.append("image not pinned by digest")
        if name in NON_ROOT_SERVICES and svc.get("user", "") in ("", "0", "root", "0:0"):
            problems.append("runs as root")
        if name in INTERNAL_ONLY_SERVICES and set(svc.get("networks") or {}) != {"internal"}:
            problems.append("has internet access")
        if name == "office-renderer" and (
                svc.get("network_mode") != "none" or svc.get("user") != "10001:10001" or
                {(v.get("type"), v.get("source"), v.get("target")) for v in svc.get("volumes") or []}
                != {("volume", "office-spool", "/spool")}):
            problems.append("renderer has access outside its spool")
        check(f"service {name}", not problems, "; ".join(problems))
    internal = config.get("networks", {}).get("internal", {})
    check("network 'internal' has no route out", internal.get("internal") is True)


def runtime_checks() -> None:
    print("running containers")
    ids = docker("ps", "-q", "--filter", f"label=com.docker.compose.project={PROJECT}").stdout.split()
    if not ids:
        print("  SKIP  stack is not running (./dev up)")
        return
    containers = json.loads(docker("inspect", *ids).stdout)
    for c in containers:
        name = c["Config"]["Labels"].get("com.docker.compose.service", c["Name"])
        hc = c["HostConfig"]
        problems = []
        if hc.get("Privileged"):
            problems.append("privileged")
        if "ALL" not in (hc.get("CapDrop") or []) or hc.get("CapAdd"):
            problems.append("capabilities not fully dropped")
        if not any(o.startswith("no-new-privileges") for o in hc.get("SecurityOpt") or []):
            problems.append("no-new-privileges missing")
        if not hc.get("ReadonlyRootfs"):
            problems.append("root filesystem writable")
        if hc.get("NetworkMode") == "host" or hc.get("PidMode") == "host" or hc.get("IpcMode") == "host":
            problems.append("shares a host namespace")
        if not hc.get("Memory") or not hc.get("PidsLimit"):
            problems.append("memory or pids limit missing")
        for mount in c.get("Mounts", []):
            if "docker.sock" in mount.get("Source", "") or (
                    mount.get("Type") == "bind" and not within_project(mount.get("Source", ""))):
                problems.append(f"mount {mount.get('Source')}")
        for bindings in (hc.get("PortBindings") or {}).values():
            for binding in bindings or []:
                if binding.get("HostIp") != "127.0.0.1":
                    problems.append(f"port {binding.get('HostPort')} not bound to 127.0.0.1")
        networks = set(c["NetworkSettings"]["Networks"])
        if name in INTERNAL_ONLY_SERVICES and networks != {f"{PROJECT}_internal"}:
            problems.append(f"networks {sorted(networks)}")
        if name == "office-renderer" and (
                hc.get("NetworkMode") != "none" or c["Config"].get("User") != "10001:10001" or
                {(m.get("Type"), m.get("Name"), m.get("Destination")) for m in c.get("Mounts", [])
                 if m.get("Type") != "tmpfs"} != {("volume", f"{PROJECT}_office-spool", "/spool")}):
            problems.append("renderer has access outside its spool")
        check(f"container {name}", not problems, "; ".join(problems))
    net = docker("network", "inspect", f"{PROJECT}_internal", "--format", "{{.Internal}}").stdout.strip()
    check("internal network is internal-only at runtime", net == "true")

    print("services")
    for label, url in (("app health endpoint", "http://127.0.0.1:8080/up"),
                       ("Mailpit web UI", "http://127.0.0.1:8025/readyz")):
        try:
            with urllib.request.urlopen(url, timeout=5) as resp:
                check(f"{label} answers on {url}", resp.status == 200)
        except OSError as exc:
            check(f"{label} answers on {url}", False, str(exc))
    probe = ("$s=@fsockopen('clamav',3310,$e,$m,3); if(!$s){exit(1);} fwrite($s,\"zPING\\0\");"
             " exit(trim(fread($s,16))===\"PONG\"?0:1);")
    ping = docker("compose", "exec", "-T", "app", "php", "-r", probe)
    check("ClamAV answers PING from the app container", ping.returncode == 0,
          "" if ping.returncode == 0 else "still loading signatures? see ./dev ps")
    for service, port in (("pgsql", 5432), ("clamav", 3310)):
        container = docker("compose", "ps", "-q", service).stdout.strip()
        bindings = docker("inspect", "-f", "{{json .HostConfig.PortBindings}}", container).stdout.strip()
        published = bindings not in ("{}", "null", "")
        with socket.socket() as sock:
            sock.settimeout(1)
            host_port_in_use = sock.connect_ex(("127.0.0.1", port)) == 0
        check(f"{service} port {port} is not published to the host", bool(container) and not published,
              "note: another program on this machine listens on 127.0.0.1:%d" % port
              if host_port_in_use and not published else "")


def file_checks() -> None:
    print("files")
    env = ROOT / ".env"
    if not env.exists():
        check(".env exists", False, "run ./dev setup")
        return
    mode = stat.S_IMODE(env.stat().st_mode)
    check(".env is readable only by its owner (0600)", mode == 0o600, oct(mode))
    ignored = subprocess.run(["git", "check-ignore", "-q", ".env"], cwd=ROOT)
    check(".env is git-ignored", ignored.returncode == 0)
    tracked = subprocess.run(["git", "ls-files", "--error-unmatch", ".env"], cwd=ROOT, capture_output=True)
    check(".env is not tracked", tracked.returncode != 0)


def main() -> int:
    print("OP-01 environment check")
    host_checks()
    config_checks()
    runtime_checks()
    file_checks()
    failed = results.count(False)
    print(f"\n{len(results) - failed} passed, {failed} failed")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
