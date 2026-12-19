"""Make deterministic, allowlisted WordPress and community source archives.

Usage: python3 tools/build.py
SPDX-License-Identifier: GPL-2.0-or-later
"""
import hashlib
import re
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = ROOT / "gv-suite"
DIST = ROOT / "dist"
# Explicit entries prevent any sibling add-ons or local files entering a release.
RUNTIME = {
    "gv-suite.php", "readme.txt", "LICENSE",
    "includes/Block.php", "assets/block.js", "includes/Admin.php", "includes/Core.php", "includes/Connect.php",
    "includes/Forms.php", "includes/Entries.php", "includes/Mail.php",
    "assets/admin.css", "assets/forms.css", "assets/forms.js",
    "languages/gv-suite.pot", "languages/gv-suite-ar.po", "languages/gv-suite-ar.mo",
}
DEVELOPMENT = {
    "ROADMAP.md", "CHANGELOG.md", "CONTRIBUTING.md", "LICENSE", "README.md", ".gitignore",
    ".github/workflows/checks.yml", "docs/extensions.md", "docs/data.md",
    "docs/mail.md", "docs/preview.md", "docs/verification.md", "tools/build.py", "tools/directory.py", "tests/README.md",
    "tests/web_flow.py", "tests/integration.php", "tests/mail-catcher.php",
    "tests/block.php", "tests/custom-forms.php", "tests/smtp.php", "tests/build_test.py",
}


def check_tree():
    files = set()
    for path in PLUGIN.rglob("*"):
        if path.is_symlink():
            raise ValueError("Links are not permitted in the plugin")
        if not path.is_dir():
            files.add(path.relative_to(PLUGIN).as_posix())
    if files != RUNTIME:
        raise ValueError("Review differences in the runtime manifest: " + str(sorted(files ^ RUNTIME)))
    if (PLUGIN / "LICENSE").read_bytes() != (ROOT / "LICENSE").read_bytes():
        raise ValueError("Licence mismatch")
    main = (PLUGIN / "gv-suite.php").read_text(encoding="utf-8")
    version = re.search(r"^ \* Version: (\d+\.\d+\.\d+)$", main, re.M).group(1)
    if f"define( 'GV_SUITE_VERSION', '{version}' );" not in main:
        raise ValueError("Plugin version mismatch")
    if f"Stable tag: {version}" not in (PLUGIN / "readme.txt").read_text(encoding="utf-8").splitlines():
        raise ValueError("Readme version mismatch")
    return version


def read_inputs(paths):
    result = {}
    for rel in sorted(paths):
        path = ROOT / rel
        if path.resolve() != path or not path.is_file():
            raise ValueError("Missing or linked input " + rel)
        data = path.read_bytes()
        if not data or re.search(rb"-----BEGIN [A-Z ]*PRIVATE KEY-----|sk-[A-Za-z0-9_-]{28,}|gh[pousr]_[A-Za-z0-9]{30,}", data):
            raise ValueError("Empty file or possible credential in " + rel)
        result[rel] = data
    return result


def archive(name, items, prefix=""):
    path = DIST / name
    if path.is_symlink():
        raise ValueError("Linked output")
    with ZipFile(path, "w") as target:
        for rel, data in items.items():
            info = ZipInfo(prefix + rel, (2026, 12, 20, 0, 0, 0))
            info.create_system = 3
            info.external_attr = 0o100644 << 16
            target.writestr(info, data, compress_type=ZIP_DEFLATED, compresslevel=9)
    with ZipFile(path) as saved:
        if saved.testzip() or saved.namelist() != [prefix + rel for rel in items]:
            raise ValueError("ZIP validation failed")
    print(hashlib.sha256(path.read_bytes()).hexdigest(), name)


def main():
    version = check_tree()
    runtime = {"gv-suite/" + rel for rel in RUNTIME}
    source = read_inputs(runtime | DEVELOPMENT)
    plugin = {name: data for name, data in source.items() if name in runtime}
    if DIST.is_symlink():
        raise ValueError("Linked output directory")
    DIST.mkdir(exist_ok=True)
    archive(f"gv-suite-{version}.zip", plugin)
    archive(f"gv-suite-free-{version}-source.zip", source, "gv-suite-free/")


if __name__ == "__main__":
    main()
