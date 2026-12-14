"""Buka menu paket lokal lewat login biasa, dengan SQLite sementara dan tanpa layanan luar."""
from contextlib import closing, contextmanager
import json
import os
from pathlib import Path
import secrets
import socket
import sqlite3
import subprocess as sp
import tempfile
from urllib.parse import urlsplit

from playwright.sync_api import sync_playwright

PROJECT = Path(__file__).resolve().parents[1]
COMMON = {"index", "workshop", "upload-foto", "inventory", "garansi"}
COUNTER = COMMON | {"input-servis", "pelanggan", "supplier", "kasir", "kasir-retail", "giliran",
                    "koreksi", "upload-bukti-bayar", "laporan", "antrean-wa"}
ADMIN = COUNTER | {"pengaturan-promo", "whatsapp-admin", "pengaturan", "audit-log"}
MENUS = {"teknisi": COMMON, "kasir": COUNTER, "admin": ADMIN}


@contextmanager
def site():
    with tempfile.TemporaryDirectory(prefix="servisku-roles-") as temp:
        package = json.loads(sp.check_output(
            ["node", "tools/servisku/release.cjs", "build", temp], cwd=PROJECT))
        root = Path(package["output"]).resolve()
        if root.parent != Path(temp).resolve() or (root / "database/servisku.db").exists():
            raise RuntimeError("Paket uji harus baru dan tanpa database")
        for folder in ["database", "storage/sessions", "uploads", "logs", "backups", "tmp"]:
            (root / folder).mkdir(parents=True, exist_ok=True)
        php = ["php", "-d", f"open_basedir={root}", "-d", f"upload_tmp_dir={root / 'tmp'}",
               "-d", "allow_url_fopen=0", "-d", "disable_functions=curl_exec,curl_multi_exec,"
               "fsockopen,pfsockopen,stream_socket_client,socket_connect,socket_sendto,mail,"
               "exec,system,shell_exec,proc_open,popen,passthru"]
        password = secrets.token_hex(16)
        init = """require 'includes/db.php';
            if(realpath(dirname(DB_PATH))!==realpath('database')) exit(82);
            db(); echo password_hash(stream_get_contents(STDIN),PASSWORD_DEFAULT);"""
        check = "require 'includes/config.php'; echo (int)APP_DEBUG, (int)ini_get('display_errors');"
        for mode, expected in [("", b"00"), ("1", b"11")]:
            env = os.environ.copy()
            env.pop("SERVISKU_DEBUG", None)
            if mode:
                env["SERVISKU_DEBUG"] = mode
            assert sp.check_output(php + ["-r", check], cwd=root, env=env) == expected
        hashed = sp.check_output(php + ["-r", init], input=password.encode(), cwd=root).decode()
        with closing(sqlite3.connect(root / "database/servisku.db")) as db:
            db.execute("UPDATE settings SET value='0' WHERE key IN ('wa_auto_send','wa_gateway_enabled')")
            for role in MENUS:
                db.execute("INSERT INTO users(username,password,full_name,role) VALUES (?,?,?,?)",
                           ("uji-" + role, hashed, "Petugas Uji", role))
            db.execute("INSERT INTO customers(id,name,phone) VALUES(1,'Uji menu','000')")
            db.execute("""INSERT INTO services(id,service_number,customer_id,device_type,complaint,status,technician_id)
                        SELECT 1,'SRV-UI-001',1,'Laptop','Uji','antrian',id FROM users WHERE username='uji-teknisi'""")
            db.commit()
            with socket.socket() as sock:
                sock.bind(("127.0.0.1", 0))
                host = f"127.0.0.1:{sock.getsockname()[1]}"
            with (root / "logs/php.log").open("w") as log:
                server = sp.Popen(php + ["-S", host, "-t", ".", "router.php"], cwd=root,
                                  stdout=log, stderr=log, env={**os.environ, "SERVISKU_DEBUG": "1"},
                                  creationflags=getattr(sp, "CREATE_NO_WINDOW", 0))
                try:
                    yield "http://" + host, password, db
                finally:
                    server.terminate()
                    server.wait(timeout=6)


def check_role(browser, url, password, role, menu):
    issues = set()
    context = browser.new_context(viewport={"width": 1366, "height": 844})
    name = "login"

    def local(route):
        if route.request.url.startswith(url + "/"):
            route.continue_()
        else:
            issues.add("Permintaan eksternal diblokir pada " + name)
            route.abort()

    context.route("**/*", local)
    page = context.new_page()
    page.set_default_timeout(8000)
    page.on("pageerror", lambda err: issues.add(f"{name} JS {err}"))
    page.on("response", lambda r: issues.add(f"{name} HTTP {r.status} {urlsplit(r.url).path}")
            if r.status >= 400 else None)
    page.goto(url + "/login.php")
    page.fill("input[name=username]", "uji-" + role)
    page.fill("input[name=password]", password)
    page.click("#btn-login")
    page.wait_for_url(url + "/index.php")
    links = page.locator("#sidebar nav a").evaluate_all("els => els.map(a => a.pathname)")
    assert sorted(links) == sorted(f"/{item}.php" for item in menu), (role, links)
    for name in sorted(menu):
        path = f"/{name}.php"
        response = page.goto(url + path)
        if response.status != 200 or urlsplit(page.url).path != path:
            issues.add(f"{name} HTTP {response.status} ke {urlsplit(page.url).path}")
            continue
        page.evaluate("document.fonts.ready.then(() => true)")
        page.add_style_tag(content="* {transition: none !important; animation: none !important}")
        body = page.inner_text("body")
        for error in ("Fatal error", "Warning:", "Parse error", "Deprecated:"):
            if error in body:
                issues.add(name + " " + error)
        for width in (1366, 768, 360):
            page.set_viewport_size({"width": width, "height": 844})
            info = page.evaluate("""() => {
                const main = document.querySelector('main');
                const links = [...document.querySelectorAll('main a[href]')]
                    .filter(a => a.getClientRects().length).map(a => a.pathname);
                return {links, doc:document.documentElement.scrollWidth,
                        main:main ? main.scrollWidth - main.clientWidth : 0};
            }""")
            for link in info["links"]:
                if Path(link).stem in ADMIN - menu:
                    issues.add(f"{name} pintasan di luar menu peran {link}")
            if info["doc"] > width + 2 or info["main"] > 2:
                issues.add(f"{name} {width}px dokumen {info['doc']}px, kelebihan main {info['main']}px")
    page.goto(url + "/workshop.php?id=1")
    page.wait_for_selector(".service-flow")
    pay = page.locator('a[href*="/kasir.php?service_id=1"]:visible')
    if bool(pay.count()) != ("kasir" in menu):
        issues.add("Workshop menampilkan tombol Bayar yang tidak sesuai dengan peran")
    context.close()
    print(f"{role} | {len(menu)} menu | {len(issues)} catatan", flush=True)
    for issue in sorted(issues):
        print(" ", issue, flush=True)
    return issues


if __name__ == "__main__":
    with site() as (url, password, db), sync_playwright() as pw:
        chrome = Path(os.environ.get("LOCALAPPDATA", "")) / "ms-playwright/chromium-1091/chrome-win/chrome.exe"
        browser = pw.chromium.launch(executable_path=str(chrome) if chrome.is_file() else None)
        try:
            results = [check_role(browser, url, password, role, menu) for role, menu in MENUS.items()]
            assert not any(results), "Tinjau catatan peran di atas"
        finally:
            browser.close()
