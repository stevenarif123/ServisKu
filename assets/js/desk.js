'use strict';
(() => {
  // Tabel tetap memiliki kepala kolom, dengan label per nilai di layar kecil.
  let fieldCounter = 0;
  function adaptSection(root) {
    const all=selector=>[...(root.matches?.(selector)?[root]:[]),...root.querySelectorAll(selector)];
    const tables=new Set(all('.sk-section table'));
    const parent=root.closest?.('.sk-section table');
    if (parent) tables.add(parent);
    for (const table of tables) {
      const headers=Array.from(table.tHead?.rows[0]?.cells || []);
      if (!headers.length || headers.some(h=>h.colSpan!==1)) continue;
      table.classList.add('sk-table');
      headers.forEach(h=>h.scope='col');
      for (const body of table.tBodies) for (const row of body.rows) {
        Array.from(row.cells).forEach((cell,i)=>{
          if (cell.colSpan===1 && headers[i]) cell.dataset.heading=headers[i].textContent.trim();
        });
      }
    }
    for (const label of all('label:not([for])')) {
      if (label.querySelector('input,select,textarea')) continue;
      const field=label.nextElementSibling;
      const input=field?.matches('input,select,textarea')?field:field?.querySelector('input:not([type=hidden]),select,textarea');
      if (input && !input.labels?.length && input.type!=='hidden') {
        if (!input.id) input.id='sk-field-'+(++fieldCounter);
        label.htmlFor=input.id;
      }
    }
    for (const el of all('input:not([type=hidden]),textarea,select')) {
      if (!el.labels?.length && !el.hasAttribute('aria-label') && !el.hasAttribute('aria-labelledby')) {
        const name=el.title || el.placeholder || el.closest('td')?.dataset.heading;
        if (name) el.setAttribute('aria-label',name);
      }
      if (el.hasAttribute('data-rupiah')) el.inputMode='numeric';
    }
    for (const el of all('.sk-section tr[onclick],.sk-section div[onclick],div[data-chat-id],.autocomplete-list div[onclick]')) {
      if (el.closest('[inert]') || el.querySelector('button,a,input,select,textarea')) continue;
      el.tabIndex=0;
      if (el.tagName!=='TR') el.setAttribute('role','button');
      el.dataset.keyClick='';
    }
    const names={close:'Tutup',delete:'Hapus',edit:'Ubah',visibility:'Lihat detail',add:'Tambah',remove:'Kurangi',print:'Cetak',arrow_back:'Kembali',chevron_left:'Sebelumnya',chevron_right:'Selanjutnya',add_a_photo:'Tambah foto',send:'Kirim',attach_file:'Lampirkan berkas',refresh:'Muat ulang',download:'Unduh',upload:'Unggah',mail:'Kotak masuk',more_vert:'Pilihan lain'};
    for(const icon of all('.material-symbols-outlined')){
      const control=icon.closest('a,button,[role=button]');
      if(control && !control.getAttribute('aria-label') && control.textContent.trim()===icon.textContent.trim()){
        const title=control.title || names[icon.textContent.trim()];
        if (!title) continue;
        control.setAttribute('aria-label',title);
      }
      icon.setAttribute('aria-hidden','true');
    }
  }
  adaptSection(document);
  new MutationObserver(changes=>{
    for (const change of changes) for (const node of change.addedNodes) {
      if (node.nodeType===1 && node.isConnected && !node.closest('#work-list')) adaptSection(node);
    }
  }).observe(document.body,{subtree:true,childList:true});
  document.addEventListener('keydown',event=>{
    if (event.target.matches('[data-key-click]') && ['Enter',' '].includes(event.key)) {
      event.preventDefault();
      event.target.click();
    }
    if (event.key!=='Tab') return;
    const open=document.querySelector('.modal-backdrop.open') || document.querySelector('#detail-panel:not([inert])');
    if (!open) return;
    const actions=[...open.querySelectorAll('button,a[href],input,select,textarea,[tabindex="0"]')].filter(el=>!el.disabled && el.getClientRects().length && !el.closest('[inert]'));
    if (!actions.length) return;
    if (!open.contains(event.target) || event.target===actions[event.shiftKey?0:actions.length-1]) {
      event.preventDefault();
      actions[event.shiftKey?actions.length-1:0].focus();
    }
  });

  const drawer=document.getElementById('sidebar');
  const menu=drawer?.querySelector('input');
  menu?.addEventListener('input',()=>{
    const q=menu.value.trim().toLowerCase();
    for(const section of drawer.querySelectorAll('nav section')){
      for(const link of section.querySelectorAll('a')){
        link.hidden=!link.querySelector('span:nth-child(2)').textContent.toLowerCase().includes(q);
      }
      section.hidden=!section.querySelector('a:not([hidden])');
    }
    document.getElementById('menu-none').hidden=!!drawer.querySelector('section:not([hidden])');
  });
  const desk=document.querySelector('[data-desk]');
  const search=document.querySelector('#desk-search input[type=search]');
  document.addEventListener('keydown',e=>{
    if(e.altKey && e.key.toLowerCase()==='k' && !document.querySelector('.modal-backdrop.open,#detail-panel:not([inert]),dialog[open]')){
      e.preventDefault();
      if(search && search.offsetWidth) search.focus();
      else {if(drawer?.inert) toggleSidebar();menu?.focus();}
    }
  });
  if(!desk)return;
  const narrow=matchMedia('(max-width:940px)');
  const entries=[...desk.querySelectorAll('[data-row]')];
  if(!entries.length)return;
  const cards=[...desk.querySelectorAll('[data-card]')];
  let previousY=0;
  function show(row,detail){
    entries.forEach((el,i)=>{
      if(row===i) el.setAttribute('aria-current','true'); else el.removeAttribute('aria-current');
      cards[i].hidden=row!==i;
    });
    desk.classList.toggle('viewing',detail);
    if(detail){
      if(narrow.matches)window.scrollTo(0,0);
      cards[row].querySelector('h2').focus({preventScroll:!narrow.matches});
    }else{
      entries[row].focus({preventScroll:true});
      window.scrollTo(0,previousY);
    }
  }
  desk.addEventListener('click',e=>{
    const a=e.target.closest('[data-row],.sk-back');
    if(!a || e.button!==0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey)return;
    e.preventDefault();
    const detail=a.hasAttribute('data-row');
    const row=Number(detail?a.dataset.row:a.closest('article').dataset.card);
    if(detail)previousY=window.scrollY;
    if(narrow.matches&&detail)history.pushState({row},'',a.href);
    else history.replaceState({row},'',a.href);
    show(row,detail);
  });
  window.addEventListener('popstate',()=>{
    const selected=entries.findIndex(a=>a.href===location.href);
    show(selected<0?Math.max(0,entries.findIndex(a=>a.hasAttribute('aria-current'))):selected,selected>=0);
  });
  document.addEventListener('keydown',e=>{
    if(e.key==='Escape' && narrow.matches && desk.classList.contains('viewing') && drawer?.inert){
      desk.querySelector('article:not([hidden]) .sk-back')?.click();
    }
  });
})();
