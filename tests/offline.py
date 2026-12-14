from pathlib import Path as P
import tempfile,os,subprocess as sp,sqlite3,socket,contextlib,shutil,time
from playwright.sync_api import sync_playwright
base=P(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix='servisku-u07-') as td:
    root=P(td).resolve()
    assert root.parent==P(tempfile.gettempdir()).resolve() and root.name.startswith('servisku-u07-')
    for sub in ['database','storage/sessions','uploads','logs','backups','tmp']:
        (root/sub).mkdir(parents=True,exist_ok=True)
    for glob in ['includes/*.php','templates/*.php','assets/js/*.js','assets/css/*.css','assets/css/*.woff2','*.php','api/*.php','vendor/phpqrcode/*.php']:
        for source in base.glob(glob):
            dest=root/source.relative_to(base)
            dest.parent.mkdir(parents=True,exist_ok=True)
            shutil.copyfile(source,dest)
    php=['php','-d','open_basedir='+td,'-d','upload_tmp_dir='+td,'-d','allow_url_fopen=0','-d','disable_functions=curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,socket_connect,socket_sendto,mail,exec,system,shell_exec,proc_open,popen,passthru']
    init="""require 'includes/db.php'; if(realpath(dirname(DB_PATH))!==realpath('database')) exit(82); db(); $_SESSION=['user_id'=>1,'role'=>'admin','full_name'=>'Uji']; echo session_id();"""
    session=sp.check_output(php+['-r',init],cwd=td).decode().strip()
    assert session.isalnum(),session
    with contextlib.closing(sqlite3.connect(root/'database/servisku.db')) as db:
        db.executescript("""UPDATE settings SET value='0' WHERE key IN ('wa_auto_send','wa_gateway_enabled');
            UPDATE settings SET value='Syarat awal A1' WHERE key='tc_text';
            INSERT INTO inventory(id,sku,name,category,stock,buy_price,sell_price) VALUES(1,'T07-01','Modul A','Part',2,50000,80000);""")
        db.commit()
        one=lambda sql:db.execute(sql).fetchone()[0]
        with socket.socket() as sock:
            sock.bind(('127.0.0.1',0))
            host='127.0.0.1:'+str(sock.getsockname()[1])
        url='http://'+host
        with open(root/'logs/test.log','w',encoding='utf8') as log:
            server=sp.Popen(php+['-S',host,'-t',td],cwd=td,stderr=log,stdout=log,env={**os.environ,'SERVISKU_DEBUG':'1'},creationflags=getattr(sp,'CREATE_NO_WINDOW',0))
        try:
            with sync_playwright() as pw:
                chrome=P(os.environ.get('LOCALAPPDATA',td))/'ms-playwright/chromium-1091/chrome-win/chrome.exe'
                b=pw.chromium.launch(executable_path=str(chrome) if chrome.exists() else None,headless=True,args=['--use-fake-device-for-media-stream','--use-fake-ui-for-media-stream'])
                c=b.new_context(viewport={'width':1100,'height':850})
                c.add_cookies([dict(name='PHPSESSID',value=session,url=url)])
                external=[]
                def local_only(route):
                    if route.request.url.startswith(url+'/'): route.continue_()
                    else:
                        external.append(route.request.url.split('/')[2])
                        route.abort()
                c.route('**/*',local_only)
                p=c.new_page()
                errors=[]
                p.on('pageerror',lambda err: errors.append(str(err)))
                p.on('dialog',lambda d:d.accept())
                def record_response(r):
                    if r.status>=400 and '/api/' in r.url: print('HTTP',r.status,r.url.split('/api/')[1],r.text()[:130])
                p.on('response',record_response)
                p.set_default_timeout(6000)
                js=p.evaluate
                try:
                    p.goto(url+'/input-servis.php')
                    assert js("()=>typeof window.tailwind==='undefined'")
                    fonts=js("""async()=>{await document.fonts.ready; return Array.from(document.fonts).filter(f=>f.status==='loaded').map(f=>f.family)}""")
                    assert 'Inter' in fonts and 'Material Symbols Outlined' in fonts,fonts
                    print('OK font dan ikon lokal')
                    assert js("""async()=>{const stream=await navigator.mediaDevices.getUserMedia({video:true});const ok=stream.getVideoTracks().length;stream.getTracks().forEach(t=>t.stop());return ok}""")==1
                    print('OK kamera sintetis')
                    p.fill('#customer-name','Pelanggan uji')
                    p.fill('#customer-phone','081234567890')
                    js("goStep(2)")
                    js("selectDeviceType('laptop')")
                    p.fill('#device-brand','Unit uji')
                    p.fill('#device-password','tidakdisimpan')
                    p.fill('#serial-number','SN-A')
                    js("goStep(3)")
                    p.wait_for_selector('#checklist-grid')
                    js("setAllChecklist('baik')")
                    js("goStep(4)")
                    assert js('state.currentStep')==4
                    js("""async()=>handlePhotoFiles([new File(['bukan foto'],'tes.png',{type:'image/png'})])""")
                    assert '0 dari 1' in p.inner_text('#upload-result')
                    assert not js("sessionStorage.getItem(INTAKE.key).includes('tidakdisimpan')")
                    p.reload()
                    assert js("state.currentStep===4 && state.device.serialNumber==='SN-A' && state.customer.phone==='081234567890'")
                    print('OK unggah gagal, draf pulih setelah reload, PIN tidak disimpan')
                    js("""async()=>{const cv=document.createElement('canvas');cv.width=80;cv.height=60;
                        cv.getContext('2d').fillRect(0,0,20,20);
                        const blob=await new Promise(ok=>cv.toBlob(ok,'image/png'));
                        await handlePhotoFiles([new File([blob],'foto.png',{type:'image/png'})]);}""")
                    assert js('state.photos.length')==1
                    js("goStep(5)")
                    p.fill('#complaint','Uji charger')
                    js("goStep(6)")
                    js("document.getElementById('tc-agreed').checked=true;signaturePad.hasSignature=true")
                    js('submitService()')
                    assert not one('select count(*) from services')
                    js("""()=>{signaturePad.ctx.fillStyle='#111';signaturePad.ctx.fillRect(20,20,55,4);toggleSaveBtn()}""")
                    js("""()=>{const orig=window.fetch;window.fetch=async(url,opt)=>{
                        const result=await orig(url,opt);
                        if(String(url).endsWith('/api/services.php') && opt?.method==='POST'){
                            window.recorded=await result.json(); window.fetch=orig;
                            throw Error('Putus setelah commit');
                        }return result;
                    }}""")
                    js('submitService()')
                    assert js("window.recorded?.success"),js("window.recorded")
                    assert one('select count(*) from services')==1
                    js('submitService()')
                    assert js('savedTicket')
                    assert one('select count(*) from services')==one('select count(*) from customers')==1
                    assert len(list((root/'uploads/signatures').glob('*.png')))==1
                    print('OK tanda tangan kosong ditolak, retry setelah putus tidak menggandakan tiket')
                    db.execute("UPDATE settings SET value='Syarat baru A2' WHERE key='tc_text'")
                    db.commit()
                    p.goto(url+'/cetak-nota.php?id=1')
                    assert 'Syarat awal A1' in p.inner_text('body') and 'Syarat baru A2' not in p.inner_text('body')
                    assert js("document.querySelector('.nota-qr img').naturalWidth>0")
                    print('OK QR lokal dan nota lama mempertahankan syarat')
                    p.goto(url+'/workshop.php?id=1')
                    def state(status):
                        p.wait_for_selector('.service-flow')
                        assert one('select status from services')==status,one('select status from services')
                    def submit(action,value=''):
                        sel='form[data-action='+action+'] button'+('[value='+value+']' if value else ':not([type=button])')
                        with p.expect_navigation():
                            p.locator(sel).first.click()
                        p.wait_for_selector('.service-flow')
                    state('antrian')
                    js("changeStatus(1,'dicek')")
                    p.wait_for_selector('[name=diagnosis]')
                    p.set_viewport_size({'width':390,'height':844})
                    size=js("()=>{const f=document.querySelector('.service-flow');return [f.clientWidth,f.scrollWidth]}")
                    print('Workshop width',size)
                    assert size[1]<=size[0]+2
                    p.fill('[name=diagnosis]','Uji baterai')
                    p.fill('[name=fee]','80000')
                    p.fill('[name=schedule]','2026-12-21')
                    p.fill('[name=item]','Modul')
                    p.locator('[data-results] button').first.click()
                    submit('estimate')
                    assert one('select total from service_estimates')==160000
                    print('OK estimasi jasa dan part')
                    p.fill('[name=evidence]','Konfirmasi tertulis A')
                    submit('decision','approved')
                    js("changeStatus(1,'dikerjakan')")
                    p.wait_for_selector('[name=accessories]')
                    for result in ['fail','pass']:
                        p.fill('[name=notes]','Pengujian '+result)
                        p.fill('[name=accessories]','Adaptor')
                        submit('inspection',result)
                        state('dikerjakan' if result=='fail' else 'selesai')
                    js("changeStatus(1,'siap_diambil')")
                    p.wait_for_selector('.service-flow a')
                    state('siap_diambil')
                    assert one('select count(*) from service_checks')==2
                    print('OK uji ulang dan kesiapan via browser')
                    p.goto(url+'/pelanggan.php')
                    js('showDetail(1)')
                    assert 'Riwayat per perangkat' in p.locator('#detail-body').inner_text()
                    assert not errors,errors
                    print('OK detail pelanggan')
                    p.set_viewport_size({'width':1366,'height':840})
                    def save_op(action):
                        with p.expect_navigation(timeout=8000):
                            p.locator('form[data-op*="'+action+'"] button').first.click()
                    p.goto(url+'/giliran.php')
                    p.fill('[name=opening]','200000')
                    save_op('open_shift')
                    assert one('select opening from cash_shifts')==200000
                    result=js("""async()=>api(BASE_URL+'/api/kasir.php?action=pay',{method:'POST',body:{
                        service_id:1,service_fee:80000,paid_amount:100000,payment_method:'tunai',request_id:'browser-test-pay'}})""")
                    assert result['success'],result
                    p.goto(url+'/garansi.php?tab=pengambilan&handoff=1')
                    p.fill('[name=receiver]','Wakil uji')
                    p.check('[name=proxy]')
                    p.fill('[name=authorization]','IZ-001')
                    p.fill('[name=evidence]','BA-001')
                    p.fill('[name=accessories]','Tas')
                    save_op('action=status')
                    assert one('select proxy from service_handoffs')==1
                    p.fill('[name=presented_serial]','SN-B')
                    p.fill('[name=reason]','Periksa')
                    save_op('action=claim')
                    assert 'Periksa SN' in p.inner_text('body')
                    p.select_option('[name=decision]','rejected')
                    p.fill('form[data-op*="decide_claim"] [name=note]','Uji beda SN')
                    save_op('decide_claim')
                    assert one('select decision from warranty_claims')=='rejected'
                    print('OK pembayaran, penyerahan wakil, tinjauan klaim')
                    p.goto(url+'/kasir.php')
                    js("""()=>{document.getElementById('kasir-service-id').value=1;updateProofHPActions('qris')}""")
                    p.wait_for_function("document.getElementById('transfer-proof-qr').naturalWidth>0")
                    print('OK QR lokal bukti pembayaran')
                    db.executescript("""INSERT INTO suppliers(name) VALUES('Pemasok Ma''ruf');
                    INSERT INTO wa_risk_acknowledgments(user_id) VALUES(1);""")
                    db.executemany("INSERT INTO wa_inbox(phone,provider_id,body,direction) VALUES('628100000000',?,?,'in')",[(str(i),'Pesan-'+str(i)) for i in range(1,61)])
                    db.commit()
                    p.goto(url+'/supplier.php')
                    p.locator("button[onclick*=openModal][onclick*=modal-create-po]").click()
                    p.fill('#po-supplier-search','Pema')
                    p.locator('#po-supplier-results button').first.click()
                    assert p.input_value('#po-supplier-search')=="Pemasok Ma'ruf"
                    p.fill('#po-supplier-search','Pema')
                    assert not p.input_value('#po-supplier-id')
                    p.locator('#po-supplier-results button').first.click()
                    p.fill('#po-shipping','10000')
                    def retry_po(action, button):
                        js("""action => {
                            const orig=window.fetch;
                            window.fetch=async (path, init) => {
                                const res=await orig(path,init);
                                if (String(path).endsWith('/purchase-orders.php?action='+action)) {
                                    window.savedPO=await res.json();
                                    window.fetch=orig;
                                    throw Error('Respons PO terputus');
                                }
                                return res;
                            };
                        }""",action)
                        button.click()
                        p.wait_for_function("window.savedPO !== undefined")
                        assert js("window.savedPO.success"),js("window.savedPO.message")
                        with p.expect_navigation(timeout=8000):
                            button.click()
                    retry_po('create',p.locator('button[onclick="createPO(this)"]'))
                    assert one('SELECT COUNT(*) FROM purchase_orders')==1
                    assert one('SELECT total FROM purchase_orders')==10000
                    p.select_option('[name=inventory_id]','1')
                    p.fill('[name=quantity]','10')
                    p.fill('[name=unit_price]','6000')
                    retry_po('add_item',p.locator('form[data-op*="add_item"] button'))
                    assert one('SELECT COUNT(*) FROM purchase_order_items')==1
                    assert one('SELECT total FROM purchase_orders')==70000
                    print('OK respons PO terputus dua kali, satu PO, satu baris, total 70.000')
                    save_op('update_status')
                    for n in [4,6]:
                        p.fill('[data-line] input',str(n))
                        p.fill('[name=evidence]','SURAT-'+str(n))
                        save_op('receive_items')
                    assert one('select status from purchase_orders')=='received'
                    print('OK buka kas, PO, setuju dan terima 4 + 6')
                    db.execute("UPDATE settings SET value='mock-offline' WHERE key='wa_gateway_token'")
                    db.commit()
                    event=dict(id='fixture-webhook',timestamp=1797110000,body='Pesan masuk',**{'from':'6281300000000@s.whatsapp.net'})
                    for duplicate in [False,True]:
                        result=c.request.post(url+'/api/wa-webhook.php',headers={'Authorization':'Bearer mock-offline'},data=event)
                        assert result.status==200 and result.json()['data']['duplicate']==duplicate,result.status
                    print('OK pengulangan webhook lokal')
                    p.goto(url+'/whatsapp-inbox.php')
                    p.locator('[data-chat-id="628100000000"]').click()
                    p.locator('#messages-container').get_by_text('Pesan-60',exact=True).wait_for()
                    assert p.locator('#messages-container').get_by_text('Pesan-1',exact=True).count()==0
                    p.get_by_text('Muat pesan sebelumnya').click()
                    p.locator('#messages-container').get_by_text('Pesan-1',exact=True).wait_for()
                    print('OK percakapan lokal 60 pesan')
                    db.execute("UPDATE services SET total_bill=4880000 WHERE id=1")
                    db.executescript("""INSERT INTO sales_transactions(sale_number,grand_total,paid_total,cashier_id,payment_status) VALUES('UJI-01',80000,80000,1,'lunas');
                    INSERT INTO sales_items(sale_id,inventory_id,item_name,quantity,sell_price,line_total,serial_number) VALUES(1,1,'Barang',1,80000,80000,'SN-X');
                    INSERT INTO payment_journal(sale_id,tendered,received,change_amount,method,payment_status,received_by,request_id)
                    VALUES(1,30000,30000,0,'qris','dp',1,'test-dp-000'),(1,60000,50000,10000,'tunai','lunas',1,'test-1-000');
                    INSERT INTO service_details(service_id,inventory_id,quantity,cost_price,sell_price,used_sn)
                    SELECT 1,1,1,50000,80000,'Nomor-'||id FROM wa_inbox WHERE id<=60;""")
                    db.commit()
                    def snapshot():
                        return [one(sql) for sql in ['select stock from inventory','select count(*) from payment_journal','select count(*) from finance_logs']]
                    prior=snapshot()
                    for _ in range(2):
                        p.goto(url+'/cetak-retail.php?copy=1&id=1')
                        assert all(w in p.inner_text('body') for w in ['SALINAN','SN-X','DP','Kembali','Sisa','tunai','qris','10.000'])
                    assert snapshot()==prior
                    print('OK salinan retail, jurnal dan stok tetap')
                    p.goto(url+'/giliran.php')
                    assert p.input_value('[name=expected_qris]')=='30000'
                    p.fill('[name=counted]',p.input_value('[name=expected]'))
                    p.fill('[name=counted_qris]','28000')
                    p.fill('[name=note]','Butuh verifikasi QRIS')
                    save_op('close_shift')
                    assert one('SELECT variance FROM cash_shifts')==0
                    assert 'Rp -2.000' in p.inner_text('body') and 'Menunggu tinjauan pemilik' in p.inner_text('body')
                    def pending_shift():
                        p.goto(url+'/pengaturan.php')
                        return p.locator('#kesehatan dt',has_text='Selisih kas terbuka').locator('+ dd').inner_text()
                    assert pending_shift()=='1'
                    p.goto(url+'/giliran.php')
                    p.fill('form[data-op*="review_shift"] [name=note]','Detail QRIS dikonfirmasi')
                    save_op('review_shift')
                    assert pending_shift()=='0' and snapshot()==prior
                    print('OK selisih QRIS meski uang fisik cocok, tinjauan pemilik, jurnal tetap')
                    p.goto(url+'/cetak-nota.php?id=1&type=pembayaran')
                    import fitz
                    pdf=fitz.open(stream=p.pdf(format='A4',print_background=True),filetype='pdf')
                    print('PDF A4',len(pdf),[len(page.get_text()) for page in pdf])
                    body=' '.join(' '.join(page.get_text() for page in pdf).split())
                    print('Part count',body.count('Modul A'),'bukti penyerahan dan total')
                    assert len(pdf)>1 and body.count('Modul A')>=60 and 'Nomor-60' in body and '4.880.000' in body and 'BA-001' in body.replace(' ','') and 'IZ-001' in body.replace(' ','')
                    pdf.close()
                    widths=[]
                    for width in [360,768,1366]:
                        p.set_viewport_size({'width':width,'height':844})
                        for route in ['index','input-servis','workshop','kasir','kasir-retail','supplier?po_id=1','garansi','giliran','antrean-wa','laporan','pengaturan']:
                            p.goto(url+'/'+route.replace('?','.php?')+('' if '?' in route else '.php'))
                            p.wait_for_timeout(120)
                            assert 'Fatal error' not in p.inner_text('body') and 'Warning:' not in p.inner_text('body'),route
                            if route=='index': assert js("typeof Chart !== 'undefined'")
                            size=js("()=>document.documentElement.scrollWidth")
                            if size>width+2:
                                widths.append((route,width,size))
                                print('Overflow',route,width,js("""()=>[...document.querySelectorAll('body *')].filter(e=>e.offsetWidth&&e.getBoundingClientRect().right>innerWidth+2&&!e.closest('.overflow-x-auto')).slice(0,4).map(e=>[e.tagName,e.id,e.className?.toString().substring(0,65)])"""))
                            if route=='giliran':
                                p.keyboard.press('Tab')
                                assert js("()=>document.activeElement!==document.body && getComputedStyle(document.activeElement).outlineStyle!=='none'")
                                if width==360:
                                    assert js("document.activeElement.id==='open-sidebar'")
                                    p.keyboard.press('Enter')
                                    assert js("document.activeElement.id==='close-sidebar'")
                                    p.keyboard.press('Escape')
                                    assert js("document.activeElement.id==='open-sidebar'")
                    print('widths beyond viewport',widths)
                    print('External requests',external)
                    assert not external and not errors,errors
                    assert not widths,widths
                except Exception:
                    print('JS errors',errors)
                    if p.locator('.service-flow').count():print('workflow',p.locator('.service-flow').inner_text()[:600])
                    print('last',p.url,p.locator('body').inner_text()[-600:])
                    print([l for l in (root/'logs/test.log').read_text(errors='replace').splitlines() if 'Fatal' in l or 'Warning:' in l][-4:])
                    raise
                finally:
                    b.close()
        finally:
            server.terminate()
            server.wait(timeout=6)
