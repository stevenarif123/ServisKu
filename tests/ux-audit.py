"""Pemeriksaan opsional. Pakai axe-core lokal dan data uji, tanpa internet."""
import argparse
import csv
from pathlib import Path
import runpy
from urllib.parse import urlsplit

kit = runpy.run_path(str(Path(__file__).with_name("role-pages.py")))
ROUTES = {
    "kasir": [
        "index", "input-servis", "kasir", "kasir?service_id=1", "kasir-retail",
        "giliran", "pelanggan", "inventory", "supplier", "garansi", "koreksi",
        "cetak-retail?copy=1&id=1", "cetak-nota?id=1", "antrean-wa", "upload-bukti-bayar",
    ],
    "teknisi": ["index", "workshop", "workshop?id=1", "upload-foto"],
    "admin": [
        "index", "index?view=stats", "laporan", "pengaturan", "audit-log",
        "pengaturan-promo", "whatsapp-inbox", "whatsapp-admin",
    ],
    "tamu": ["login"],
}
SCAN = """async () => {
    const report = await axe.run(document, {runOnly: {type: 'tag',
        values: ['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}});
    return report.violations.map(v => [v.id, v.nodes.length, v.nodes[0].target]);
}"""


def seed(db):
    db.executescript("""
        INSERT INTO wa_risk_acknowledgments(user_id) SELECT id FROM users WHERE username='uji-admin';
        INSERT INTO sales_transactions(sale_number,grand_total,paid_total,cashier_id,payment_status)
            VALUES('UJI-01',80000,80000,1,'lunas');
        INSERT INTO inventory(id,name,sell_price,stock) VALUES(1,'Modul uji',80000,2);
        INSERT INTO sales_items(sale_id,inventory_id,item_name,quantity,sell_price,line_total,serial_number)
            VALUES(1,1,'Barang',1,80000,80000,'SN-X');
        INSERT INTO payment_journal(sale_id,tendered,received,change_amount,method,payment_status,received_by,request_id)
            VALUES(1,30000,30000,0,'qris','dp',1,'test-dp-000'),(1,60000,50000,10000,'tunai','lunas',1,'test-1-000');
    """)
    db.commit()


def scan(page, url, route, axe):
    slug, sep, query = route.partition("?")
    path = slug + ".php" + sep + query
    page.set_viewport_size({"width": 1366, "height": 768})
    response = page.goto(url + "/" + path)
    assert response.status == 200 and urlsplit(page.url).path == "/" + slug + ".php", page.url
    if route == "workshop?id=1":
        page.wait_for_selector(".service-flow")
    page.evaluate("document.fonts.ready.then(()=>true)")
    page.add_style_tag(content="*{animation:none!important;transition:none!important}")
    page.wait_for_timeout(200)
    page.add_script_tag(path=str(axe))
    for width, height in [(1366, 768), (360, 800)]:
        page.set_viewport_size({"width": width, "height": height})
        page.wait_for_timeout(100)
        findings = page.evaluate(SCAN)
        overflow = max(0, page.evaluate("document.documentElement.scrollWidth") - width)
        yield [path, width, height, overflow, sum(n for _, n, _ in findings),
               " | ".join(f"{key} ({n}) {node}" for key, n, node in findings)]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("axe", type=Path, help="Lokasi lokal axe.min.js")
    parser.add_argument("csv", type=Path, help="Berkas hasil baru")
    args = parser.parse_args()
    assert args.axe.is_file() and not args.csv.exists()
    records, errors = [], []
    with kit["site"]() as (url, password, db), kit["sync_playwright"]() as pw:
        seed(db)
        browser = pw.chromium.launch()
        for role, routes in ROUTES.items():
            context = browser.new_context()
            context.route("**/*", lambda r: r.continue_() if r.request.url.startswith(url + "/") else r.abort())
            page = context.new_page()
            page.set_default_timeout(9000)
            page.on("pageerror", lambda e: errors.append(str(e)))
            if role != "tamu":
                page.goto(url + "/login.php")
                page.fill("[name=username]", "uji-" + role)
                page.fill("[name=password]", password)
                page.click("#btn-login")
                page.wait_for_url(url + "/index.php")
            for route in routes:
                for row in scan(page, url, route, args.axe):
                    records.append([role] + row)
            context.close()
        browser.close()
    with args.csv.open("x", encoding="utf-8", newline="") as f:
        report = csv.writer(f, lineterminator="\n")
        report.writerow(["Peran", "Halaman", "Lebar CSS px", "Tinggi CSS px", "Kelebihan lebar px",
                         "Jumlah elemen bermasalah", "Aturan dan contoh elemen"])
        report.writerows(records)
    print(len(records), "tampilan diperiksa")
    assert not errors, errors
    assert not any(r[4] or r[5] for r in records), "Tinjau hasil CSV"


if __name__ == "__main__":
    main()
