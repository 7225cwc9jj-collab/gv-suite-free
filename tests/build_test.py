"""Test archive identity and isolation in a clean temporary copy."""
import hashlib
import secrets
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path
from zipfile import ZipFile

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'tools'))
from build import RUNTIME, DEVELOPMENT  # noqa: E402


with tempfile.TemporaryDirectory() as folder:
    clone = Path(folder)
    plugin = clone / "gv-suite"
    for rel in DEVELOPMENT | {"gv-suite/" + name for name in RUNTIME}:
        (clone / rel).parent.mkdir(exist_ok=True, parents=True)
        shutil.copyfile(ROOT / rel, clone / rel)
    # The directory build omits only the update opt-out header.
    directory = [sys.executable, str(clone / "tools/directory.py")]
    private = clone / "unreleased"
    private.mkdir()
    marker = secrets.token_hex(32).encode("ascii")
    (private / "example.php").write_bytes(marker)
    (clone / ".env").write_bytes(marker)
    command = [sys.executable, str(clone / "tools/build.py")]
    snapshots = []
    for _ in range(2):
        subprocess.run(command, check=True, stdout=subprocess.DEVNULL)
        snapshots.append({f.name: hashlib.sha256(f.read_bytes()).digest()
                          for f in (clone / "dist").glob("*.zip")})
    assert len(snapshots[0]) == 2 and snapshots[0] == snapshots[1]
    for name in snapshots[0]:
        with ZipFile(clone / "dist" / name) as result:
            assert result.testzip() is None
            expected = {"gv-suite/" + rel for rel in RUNTIME}
            if name.endswith("-source.zip"):
                expected = {"gv-suite-free/" + rel for rel in expected | DEVELOPMENT}
            assert set(result.namelist()) == expected
            assert all(marker not in result.read(rel) for rel in expected)
    subprocess.run(directory, check=True, stdout=subprocess.DEVNULL)
    installs = list((clone / "dist").glob("gv-suite-[0-9]*.zip"))
    assert len(installs) == 2
    standalone = next(f for f in installs if not f.name.endswith("-wordpress-org.zip"))
    candidate = next(f for f in installs if f.name.endswith("-wordpress-org.zip"))
    with ZipFile(standalone) as original, ZipFile(candidate) as upload:
        assert original.namelist() == upload.namelist() and upload.testzip() is None
        for item in upload.namelist():
            expected = original.read(item)
            if item == "gv-suite/gv-suite.php":
                assert expected.count(b" * Update URI: false\n") == 1
                expected = expected.replace(b" * Update URI: false\n", b"")
            assert upload.read(item) == expected
    (plugin / "unexpected.php").write_bytes(marker)
    assert subprocess.run(directory, capture_output=True).returncode != 0
    assert subprocess.run(command, capture_output=True).returncode != 0
    (plugin / "unexpected.php").unlink()
    (plugin / "readme.txt").unlink()
    (plugin / "readme.txt").symlink_to(private / "example.php")
    assert subprocess.run(command, capture_output=True).returncode != 0
print("PASS  Reproducible ZIPs, allowlisted contents, no sibling data, no unexpected files or links")
