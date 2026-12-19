"""Build a WordPress.org candidate from the same reviewed sources as the GitHub ZIP."""
from build import DIST, RUNTIME, archive, check_tree, read_inputs


def main():
    version = check_tree()
    parts = read_inputs({"gv-suite/" + item for item in RUNTIME})
    header = "gv-suite/gv-suite.php"
    marker = b" * Update URI: false\n"
    if parts[header].count(marker) != 1:
        raise ValueError("Review the independent edition update header")
    parts[header] = parts[header].replace(marker, b"")
    if DIST.is_symlink():
        raise ValueError("Linked output directory")
    DIST.mkdir(exist_ok=True)
    archive(f"gv-suite-{version}-wordpress-org.zip", parts)


if __name__ == "__main__":
    main()
