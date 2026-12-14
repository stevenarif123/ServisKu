"""Uji interaksi Sprint 14–17 dengan server lokal dan database sementara."""
from pathlib import Path
import runpy

kit = runpy.run_path(str(Path(__file__).with_name("role-pages.py")))


def verify_layout(p):
    assert p.evaluate("""() => document.documentElement.scrollWidth <= innerWidth+1 &&
        document.querySelector('main').scrollWidth <= innerWidth+1"""), p.url


def test_counter(p, url, db):
    p.keyboard.press("Alt+k")
    assert p.locator("#desk-search input[type=search]").evaluate("e=>e===document.activeElement")
    p.fill("#desk-search input[type=search]", "SRV-UI-001")
    p.keyboard.press("Enter")
    p.locator("[data-row]").first.click()
    p.wait_for_selector("article[data-card]:visible")
    verify_layout(p)
    p.keyboard.press("Escape")
    p.wait_for_selector("[data-row]:visible")
    p.goto(url + "/input-servis.php")
    assert p.locator(".step-panel.active").count() == 2
    p.fill("#customer-search", "Uji menu")
    p.locator("#autocomplete-list button:not(.create-new)").first.press("Enter")
    p.locator("#previous-devices button").filter(has_text="SN-A").click()
    assert p.input_value("#device-brand") == "Unit uji"
    assert p.input_value("#serial-number") == "SN-A"
    p.fill("#device-password", "jangan-simpan")
    p.click("#btn-step-2-next")
    p.click("button[onclick*='setAllChecklist']")
    p.click('#step-3 button[onclick="goStep(4)"]')
    p.wait_for_selector("#complaint")
    p.set_input_files("#photo-file-input", {"name": "contoh.png", "mimeType": "image/png", "buffer": b"invalid"})
    failure = p.locator("#photo-failures")
    failure.get_by_text("Coba lagi").click()
    failure.get_by_text("Abaikan").click()
    assert not failure.inner_text().strip()
    p.fill("#complaint", "Baterai <uji> habis")
    p.reload()
    assert p.input_value("#complaint") == "Baterai <uji> habis"
    p.click("#btn-step-5-next")
    review = p.locator("#intake-review")
    assert "Baterai <uji>" in review.inner_text() and "SN-A" in review.inner_text()
    assert "jangan-simpan" not in review.inner_text()
    assert not p.evaluate("sessionStorage.getItem(INTAKE.key).includes('jangan-simpan')")
    p.click('button[onclick="fullscreenSign()"]')
    pad = p.locator("#signature-canvas-fs")
    pad.wait_for()
    p.wait_for_function("signaturePadFS.ctx !== null")
    rect = pad.bounding_box()
    p.mouse.move(rect["x"] + 12, rect["y"] + 40)
    p.mouse.down()
    p.mouse.move(rect["x"] + 80, rect["y"] + 66, steps=8)
    p.mouse.up()
    p.click('button[onclick="applySignatureFS()"]')
    p.check("#tc-agreed")
    assert p.is_enabled("#btn-simpan")
    review.locator("button").first.click()
    p.wait_for_selector("#step-1.active")
    assert not p.is_checked("#tc-agreed")
    assert not p.evaluate("signaturePad.hasSignature || signaturePadFS.hasSignature")
    assert p.input_value("#device-password") == ""
    verify_layout(p)
    assert db.execute("SELECT COUNT(*) FROM services").fetchone()[0] == 2
    print("OK pencarian, dua unit, empat tahap, draf, ringkasan dan persetujuan")


def test_workshop(p, url):
    p.goto(url + "/workshop.php")
    task = p.locator('[data-work-id="1"]')
    task.wait_for()
    p.fill("#kanban-search", "tidak-cocok")
    assert not task.count()
    p.click("#work-list button")
    task.press("Enter")
    p.wait_for_selector("#detail-panel:not([inert]) .service-flow")
    p.keyboard.press("Escape")
    assert task.evaluate("el=>el===document.activeElement")
    p.click('[data-layout="board"]')
    p.locator('.kanban-card[data-id="1"]').press("Enter")
    p.wait_for_selector("#detail-panel:not([inert]) .service-flow")
    p.keyboard.press("Escape")
    p.click('[data-layout="list"]')
    p.select_option("#work-tech", "0")
    assert not task.count()
    verify_layout(p)
    print("OK daftar, filter, papan, navigasi keyboard dan pengembalian fokus")


def test_stock_and_cash(p, url, db):
    p.goto(url + "/inventory.php?search=SERIAL-TEST")
    assert "Adaptor uji" in p.inner_text("main") and "Barang kedua" not in p.inner_text("main")
    verify_layout(p)
    p.goto(url + "/giliran.php")
    p.fill("[name=opening]", "200000")
    with p.expect_navigation():
        p.click("form[data-op*=open_shift] button")
    p.goto(url + "/kasir.php?service_id=1")
    p.wait_for_selector("#bayar-input")
    assert p.evaluate("currentBill.service?.id === 1")
    p.click('[data-method="qris"]')
    p.locator('#bill-area button[onclick="resetKasir()"]').first.click()
    assert p.is_hidden("#payment-form-area") and not p.input_value("#kasir-service-id")
    p.fill("#service-search-input", "SRV-UI-001")
    p.wait_for_selector('#service-search-results [tabindex="0"]')
    p.keyboard.press("ArrowDown")
    p.keyboard.press("Enter")
    p.wait_for_function("currentBill.service?.id === 1 && currentBill.quotedTotal !== null")
    assert not p.input_value("#pay-method-val")
    p.fill("#fee-input", "80000")
    p.wait_for_function("currentBill.quotedTotal===80000")
    p.click('[data-method="tunai"]')
    p.click('[onclick="setQuickPay(50000)"]')
    assert "30.000" in p.inner_text("#service-review")
    p.click('[onclick="setQuickPay(100000)"]')
    assert "20.000" in p.inner_text("#kembalian-display")
    assert "80.000" in p.inner_text("#service-review")
    p.click('[data-method="qris"]')
    assert p.is_hidden("#kembalian-row") and "melebihi" in p.inner_text("#service-review")
    p.click('[data-method="tunai"]')
    verify_layout(p)
    # Putus sesudah server berhasil. Pengulangan dari tombol harus memakai ID yang sama.
    p.evaluate("""() => {
        const nativeFetch = window.fetch;
        window.fetch = async (path, init) => {
            const r = await nativeFetch(path, init);
            if (String(path).endsWith('/api/kasir.php?action=pay')) {
                window.savedPayment = await r.json();
                window.fetch = nativeFetch;
                throw Error('Simulasi koneksi putus');
            }
            return r;
        };
    }""")
    p.click("#btn-bayar")
    p.wait_for_function("window.savedPayment !== undefined")
    assert p.evaluate("window.savedPayment.success"), p.evaluate("window.savedPayment.message")
    p.click("#btn-bayar")
    p.wait_for_selector("#paid-handoff")
    result = db.execute("SELECT tendered, received, change_amount FROM payment_journal").fetchall()
    assert result == [(100000, 80000, 20000)], result
    assert p.get_attribute("#paid-handoff", "href").endswith("handoff=1")
    print("OK pencarian nomor seri, DP, uang diterima, kembalian, satu jurnal dan serah terima")


def test_retail(p, url, db):
    db.execute("UPDATE inventory SET name=?,sell_price=40000 WHERE id=2", ("Kabel Uji A's",))
    db.commit()
    p.goto(url + "/kasir-retail.php")
    p.fill("#retail-item-search", "Kabel")
    p.locator("#retail-item-results button").first.click()
    p.click('[onclick="addRetailItem()"]')
    p.wait_for_function("document.querySelector('#retail-remaining').textContent.includes('40.000')")
    p.click('[data-method="tunai"]')
    p.fill("#retail-pay-amount", "50000")
    assert "10.000" in p.inner_text("#retail-change")
    assert "40.000" in p.inner_text("#retail-review")
    p.click('[onclick="submitRetailPayment(false)"]')
    p.wait_for_selector("#retail-receipt:visible")
    assert p.is_hidden("#retail-checkout")
    assert "10.000" in p.inner_text("#retail-result")
    assert db.execute("SELECT stock FROM inventory WHERE id=2").fetchone()[0] == 2
    with p.expect_popup() as opened:
        p.click("#retail-receipt")
    receipt = opened.value
    receipt.wait_for_load_state()
    assert "Kabel Uji A's" in receipt.inner_text("body") and "SALINAN" not in receipt.inner_text("body")
    receipt.reload()
    assert "SALINAN" in receipt.inner_text("body")
    receipt.close()
    p.click('[onclick="startNewRetailSale()"]')
    p.wait_for_selector("#retail-checkout:visible")
    assert not p.is_visible("#retail-receipt")
    print("OK eceran, kembalian, stok, cetak pertama dan salinan")


def main():
    with kit["site"]() as (url, password, db), kit["sync_playwright"]() as pw:
        db.executescript("""
            UPDATE customers SET total_services=2 WHERE id=1;
            UPDATE services SET device_type='laptop', device_brand='Unit uji', serial_number='SN-A',
                status='siap_diambil', service_fee=80000, total_bill=80000 WHERE id=1;
            INSERT INTO services(service_number,customer_id,device_type,device_brand,serial_number,complaint,status)
                VALUES ('SRV-UI-002',1,'hp','Unit lain','SN-B','Uji','diambil');
            INSERT INTO service_estimates(service_id,revision,diagnosis,fee,parts,total,schedule,
                created_by,decision,decided_by,evidence,decided_at)
                SELECT 1,1,'Uji',80000,'[]',80000,date('now'),technician_id,'approved',
                    (SELECT id FROM users WHERE username='uji-kasir'),'Bukti contoh',CURRENT_TIMESTAMP
                FROM services WHERE id=1;
            INSERT INTO inventory(id,name,has_serial,stock) VALUES(1,'Adaptor uji',1,1),(2,'Barang kedua',0,3);
            INSERT INTO serial_numbers(inventory_id,serial_number) VALUES(1,'SERIAL-TEST');
        """)
        browser = pw.chromium.launch()
        context = browser.new_context(viewport={"width": 360, "height": 800})
        context.route("**/*", lambda r: r.continue_() if r.request.url.startswith(url + "/") else r.abort())
        p = context.new_page()
        errors = []
        p.set_default_timeout(8000)
        p.on("pageerror", lambda e: errors.append((p.url, e.stack)))
        p.goto(url + "/login.php")
        p.fill("[name=username]", "uji-kasir")
        p.fill("[name=password]", password)
        p.click("#btn-login")
        p.wait_for_url(url + "/index.php")
        test_counter(p, url, db)
        test_workshop(p, url)
        test_stock_and_cash(p, url, db)
        test_retail(p, url, db)
        assert not errors, errors
        browser.close()


if __name__ == "__main__":
    main()
