"""Exercise GV Suite on a fresh disposable WordPress site. Python 3.9+.

Run in the WP root or supply a wp wrapper on PATH. Set GV_TEST_DISPOSABLE=yes,
GV_URL=http://127.0.0.1:PORT, GV_ADMIN and GV_ADMIN_PASS. Use WP_ENVIRONMENT_TYPE
local or development, a local DB, no other active plugins, default GV settings
and a PHP server running as the same user. Set sendmail_path=/bin/false.
No JavaScript or external SMTP is required.

This publishes a temporary page and submits synthetic enquiries. Normal cleanup
removes them, the mail catcher and its temporary data, restores the module option
and clears the local test IP throttle. Discard the site if interrupted.
SPDX-License-Identifier: GPL-2.0-or-later
"""
import json
import os
import subprocess
import tempfile
import uuid
from concurrent.futures import ThreadPoolExecutor
from contextlib import ExitStack
from html.parser import HTMLParser
from http.cookiejar import CookieJar
from pathlib import Path
from urllib.parse import urlencode, urlsplit
from urllib.error import HTTPError
from urllib.request import HTTPRedirectHandler, HTTPCookieProcessor, ProxyHandler, build_opener


def check(ok, reason):
    if not ok:
        raise RuntimeError(reason)


def wp(*args):
    return subprocess.check_output(["wp", *args], text=True, timeout=40).strip()


class LocalRedirects(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        check(urlsplit(newurl)[:2] == urlsplit(base)[:2], "Unexpected off-site redirect")
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def request(path, data=None, client=None):
    client = client or build_opener(ProxyHandler({}), LocalRedirects())
    payload = None if data is None else urlencode(data).encode()
    with client.open(base + path, payload, timeout=20) as response:
        return response.read().decode(), response.headers


class Forms(HTMLParser):
    """Collect server-rendered POST controls, including changing nonces."""
    def __init__(self, html):
        super().__init__()
        self.forms, self.current = [], None
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        fields = dict(attrs)
        if tag == "form":
            self.current = {}
            self.forms.append(self.current)
        if self.current is not None and tag in ("input", "button") and fields.get("name"):
            self.current[fields["name"]] = fields.get("value", "")

    def handle_endtag(self, tag):
        if tag == "form":
            self.current = None

    def find(self, **wanted):
        matches = [f for f in self.forms if wanted.items() <= f.items()]
        check(len(matches) == 1, f"Expected one form for {wanted}, found {len(matches)}")
        return matches[0]


def snapshot():
    return json.loads(wp("eval", r"""
        echo wp_json_encode([
            'count' => GVSuite\Entries::count(),
            'latest' => GVSuite\Entries::recent(1)[0] ?? null,
        ]);
    """))


def exercise(page, folder, email, password):
    public, headers = request(page)
    check(headers.get("X-GV-Suite-Fixture") == folder.name, "Missing local mail catcher")
    admin = build_opener(ProxyHandler({}), LocalRedirects(), HTTPCookieProcessor(CookieJar()))
    request("/wp-login.php", client=admin)
    request("/wp-login.php", {"log": os.environ["GV_ADMIN"], "pwd": password,
                             "redirect_to": base + "/wp-admin/", "testcookie": "1"}, admin)
    panel = "/wp-admin/admin.php?page=gv-suite&tab="
    post = "/wp-admin/admin-post.php"

    def toggle(module, enable):
        overview = Forms(request(panel + "overview", client=admin)[0])
        fields = overview.find(action="gv_suite_toggle", module=module)
        fields["enable"] = str(int(enable))
        request(post, fields, admin)
        active = wp("eval", f"echo (int) GVSuite\\Core::enabled('{module}');")
        check(active == fields["enable"], f"Could not toggle {module}")

    def captured():
        path = folder / "mail.jsonl"
        text = path.read_text() if path.exists() else ""
        check(marker not in text and email not in text, "Visitor details leaked to mail")
        return [json.loads(line)["accepted"] for line in text.splitlines()]

    forms = Forms(public)
    marker = email.split("@")[0]
    contact = forms.find(gv_form="contact")
    quote = forms.find(gv_form="quote")
    check(all("/gv-suite/assets/forms." + suffix in public for suffix in ("css", "js")),
          "Active form assets are missing")
    home = request("/")[0]
    check("/gv-suite/assets/" not in home, "Public assets on unrelated page")
    check("/gv-suite/assets/admin.css" not in request("/wp-admin/", client=admin)[0],
          "Admin assets on unrelated screen")
    settings = Forms(request(panel + "settings", client=admin)[0]).find(action="gv_suite_preferences")
    for mode in ("dark", "light", "auto"):
        settings["appearance"] = mode
        result = request(post, settings, admin)[0]
        check('data-appearance="' + mode + '"' in result, "Appearance did not persist")
    try:
        request(post, dict(settings, _wpnonce="invalid"), admin)
    except HTTPError as exc:
        check(exc.code == 403, "Unexpected permission failure")
    else:
        raise RuntimeError("Invalid nonce accepted")
    print("PASS  Scoped assets, dashboard appearance and admin nonce protection")
    before = snapshot()["count"]
    contact.update({"gv_fields[name]": f"Tester {marker}", "gv_fields[message]": f"Hello {marker}",
                    "gv_trap": ""})
    contact.pop("gv_fields[email]", None)
    invalid = request(page, contact)[0]
    check('role="alert"' in invalid and 'aria-invalid="true"' in invalid and marker in invalid,
          "Expected accessible validation and retained answers")
    check(snapshot()["count"] == before and not captured(), "Invalid enquiry was processed")

    contact["gv_fields[email]"] = email
    with ThreadPoolExecutor(2) as pool:
        replies = list(pool.map(lambda _: request(page, contact)[0], range(2)))
    check(all('role="status"' in reply for reply in replies), "Missing submission confirmation")
    state = snapshot()
    check(state["count"] == before + 1 and state["latest"]["status"] == "handed"
          and captured() == [True], "Double POST must save and send exactly once")
    print("PASS  Validation and duplicate contact submission")

    toggle("mail", False)
    quote.update({key: value for key, value in contact.items() if key.startswith("gv_fields[")})
    quote.update({"gv_fields[vehicle]": f"Wagon {marker}", "gv_fields[service]": f"Detail {marker}",
                  "gv_trap": ""})
    reject = folder / "reject"
    reject.touch()
    check('role="status"' in request(page, quote)[0], "Email failure must not lose the quote")
    reject.unlink()
    state = snapshot()
    entry = state["latest"]
    check(state["count"] == before + 2 and entry["type"] == "quote"
          and entry["status"] == "failed" and captured() == [True, False],
          "Expected a saved quote and one failed handoff through WordPress mail")
    detail = panel + "inbox&entry=" + str(entry["id"])
    check(marker not in request(detail)[0], "Guest could read inbox")
    inbox = request(detail, client=admin)[0]
    check(all(x in inbox for x in (email, f"Wagon {marker}", f"Detail {marker}")),
          "Owner cannot read complete quote")
    followup = Forms(inbox).find(action="gv_suite_entry", op="stage")
    try:
        request(post, dict(followup, _wpnonce="invalid", stage="closed"), admin)
    except HTTPError as exc:
        check(exc.code == 403, "Wrong stage permission failure")
    else:
        raise RuntimeError("Invalid stage nonce accepted")
    request(post, dict(followup, stage="contacted"), admin)
    request(post, dict(followup, stage="closed"), admin)
    changed = snapshot()["latest"]
    check(changed["stage"] == "contacted" and changed["stage_revision"] == 1
          and changed["status"] == "failed" and captured() == [True, False],
          "Stale edit overwrote stage or changed mail")
    search = Forms(request(panel + "inbox", client=admin)[0]).find(gv_lookup="")
    search.update(gv_lookup=email.upper(), stage="contacted", status="failed")
    matches = request(panel + "inbox", search, admin)[0]
    check(f"Tester {marker}" in matches and "Quote request" in matches,
          "Exact email with stage and mail filters missed the quote")
    check(f"Tester {marker}" not in request(panel + "inbox", dict(search, stage="new"), admin)[0],
          "Stage filter leaked an unrelated entry")
    check(f"Tester {marker}" not in request(panel + "inbox", dict(search, gv_lookup="other@example.test"), admin)[0],
          "Email filter leaked an unrelated entry")
    check("stage=contacted" in request(panel + "overview", client=admin)[0],
          "Missing dashboard link")
    print("PASS  Protected follow-up, stale edit, independent mail, exact email and stage filters")
    toggle("mail", True)
    retry = Forms(inbox).find(action="gv_suite_entry", op="retry")
    request(post, retry, admin)
    request(post, retry, admin)
    state = snapshot()
    check(state["count"] == before + 2 and state["latest"]["id"] == entry["id"]
          and state["latest"]["status"] == "handed" and captured() == [True, False, True],
          "Retry should notify once for the same entry")
    print("PASS  Quote, local storage, mail privacy, failure, owner-only inbox and retry")

    toggle("forms", False)
    off = request(page)[0]
    check(not any(x in off for x in ('name="gv_form"', '[gv_form', '/gv-suite/assets/')),
          "Inactive form markup or assets still visible")
    check(email in request(detail, client=admin)[0], "Inbox lost after disabling forms")
    toggle("forms", True)
    Forms(request(page)[0]).find(gv_form="contact")
    print("PASS  Module switches, disabled assets and retained data")

    setup = Forms(request(panel + "mail", client=admin)[0])
    options = setup.find(action="gv_suite_mail_save")
    options["transport"] = "wp"
    request(post, options, admin)
    request(post, setup.find(action="gv_suite_mail_test"), admin)
    check(captured() == [True, False, True, True], "Expected one test email")
    messages = (folder / "mail.jsonl").read_text().splitlines()
    check(json.loads(messages[-1])["mail"]["to"] == wp("user", "get", os.environ["GV_ADMIN"],
                                                       "--field=user_email"), "Wrong test destination")

    editor = Forms(request(panel + "forms&type=quote", client=admin)[0])
    edit = editor.find(action="gv_suite_save_form", type="quote")
    edit["recipient"] = "owner@example.test"
    edit.pop("required[vehicle]", None)
    edit["required[service]"] = "1"
    edit["labels[service]"] = "Requested service"
    for i, key in enumerate(["service", "name", "email", "vehicle", "message"], 1):
        edit[f"order[{key}]"] = str(i)
    request(post, edit, admin)
    updated = request(page)[0]
    check("Requested service" in updated, "Edited label was not published")
    section = updated.split('id="gvs-quote-1"', 1)[1]
    check(section.index("gv_fields[service]") < section.index("gv_fields[name]"),
          "Edited order lost")
    new_quote = Forms(updated).find(gv_form="quote")
    new_quote.update({key: value for key, value in contact.items() if key.startswith("gv_fields[")})
    missing = request(page, new_quote)[0]
    check('aria-invalid="true"' in missing and snapshot()["count"] == before + 2,
          "Missing required service accepted")
    new_quote["gv_fields[service]"] = "Test service"
    request(page, new_quote)
    check(snapshot()["latest"]["recipient"] == edit["recipient"], "Edited recipient lost")
    check(captured() == [True, False, True, True, True], "Wrong handoff count")
    print("PASS  Email test, form label, field ordering, required flag and recipient")


def main():
    global base
    base = os.environ["GV_URL"].rstrip("/")
    url = urlsplit(base)
    check(os.getenv("GV_TEST_DISPOSABLE") == "yes" and url.scheme == "http"
          and url.hostname == "127.0.0.1" and url.netloc == f"127.0.0.1:{url.port}"
          and not (url.path or url.query or url.fragment), "Require disposable 127.0.0.1 site with explicit port")
    password = os.environ.pop("GV_ADMIN_PASS")
    config = json.loads(wp("eval", r"""
        echo wp_json_encode([
            'site' => site_url(), 'home' => home_url(), 'root' => ABSPATH, 'mu' => WPMU_PLUGIN_DIR,
            'local' => in_array(wp_get_environment_type(), ['local','development'], true)
                && ! is_multisite() && in_array(explode(':', DB_HOST)[0], ['localhost','127.0.0.1'], true),
            'ready' => array_values(get_option('active_plugins')) === ['gv-suite/gv-suite.php']
                && GVSuite\Core::enabled('forms') && GVSuite\Core::enabled('mail')
                && !get_option('gv_suite_mail') && !get_option('gv_suite_forms')
                && !defined('GV_SUITE_SMTP_HOST') && empty(GVSuite\Connect::providers()),
            'modules' => get_option('gv_suite_modules', null),
            'preferences' => get_option('gv_suite_grants', null),
            'appearance' => get_user_option('gv_suite_appearance', get_user_by('login', getenv('GV_ADMIN'))->ID),
        ]);
    """))
    check(config["local"] and config["site"] == config["home"] == base and config["ready"],
          "Use a clean local single site with only GV Suite enabled and default settings")
    mu = Path(config["mu"])
    check(not list(mu.glob("*.php")), "Use a site without other must-use plugins")
    email = f"gvsmoke{uuid.uuid4().hex[:12]}@example.test"
    throttle = "delete_transient('gv_suite_rate_' . wp_hash(get_current_blog_id() . '|127.0.0.1'));"
    with ExitStack() as cleanup:
        folder = Path(cleanup.enter_context(tempfile.TemporaryDirectory(prefix="gv-smoke-"))).resolve()
        check(Path(config["root"]).resolve() not in folder.parents, "TMPDIR must be outside the web root")
        template = Path(__file__).with_name("mail-catcher.php").read_text()
        mu.mkdir(exist_ok=True)
        catcher = mu / "gv-suite-smoke.php"
        with catcher.open("x") as stream:
            cleanup.callback(catcher.unlink)
            stream.write(template.replace("__GV_CAPTURE_PATH__", str(folder).replace("\\", "\\\\").replace("'", "\\'")))
        page = wp("post", "create", "--porcelain", "--post_type=page", "--post_status=publish",
                  "--post_title=GV Suite smoke", '--post_content=<!-- wp:shortcode -->[gv_form type="contact"]'
                  '<!-- /wp:shortcode -->\n<!-- wp:shortcode -->[gv_form type="quote"]<!-- /wp:shortcode -->')
        check(page.isdigit(), "Failed to publish test page")
        cleanup.callback(wp, "post", "delete", page, "--force")
        cleanup.callback(wp, "eval", "delete_option('gv_suite_forms'); delete_option('gv_suite_mail');")
        if config["preferences"] is None:
            cleanup.callback(wp, "eval", "delete_option('gv_suite_grants');")
        else:
            cleanup.callback(wp, "option", "update", "gv_suite_grants",
                             json.dumps(config["preferences"]), "--format=json")
        if not config["appearance"]:
            cleanup.callback(wp, "eval", "delete_user_option(get_user_by('login', getenv('GV_ADMIN'))->ID, 'gv_suite_appearance');")
        else:
            check(config["appearance"] in ('auto', 'light', 'dark'), "Non-default editor state")
            cleanup.callback(wp, "eval", "update_user_option(get_user_by('login', getenv('GV_ADMIN'))->ID, "
                             + "'gv_suite_appearance', '" + config["appearance"] + "');")
        if config["modules"] is None:
            cleanup.callback(wp, "eval", "delete_option('gv_suite_modules');")
        else:
            cleanup.callback(wp, "option", "update", "gv_suite_modules",
                             json.dumps(config["modules"]), "--format=json")
        cleanup.callback(wp, "eval", f"GVSuite\\Entries::erase('{email}');" + throttle)
        wp("eval", throttle)
        exercise("/?page_id=" + page, folder, email, password)


if __name__ == "__main__":
    main()
