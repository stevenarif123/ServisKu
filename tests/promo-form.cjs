'use strict';
const fs = require('node:fs');
const path = require('node:path');

// Uji perilaku formulir tanpa browser, jaringan, maupun akses database.
async function testForm(page) {
  const code=page.match(/<script>([\s\S]*?)<\/script>/)[1].replace(/<\?= json_encode\(date.*?\?>/,"'2026-12-12'").replace(/<\?= json_encode\(BASE_URL.*?\?>/,"'/api/promotions.php?action='");
  const check=(x,label)=>{if(!x)throw Error(label);console.log('OK '+label)};
  class Item {
    constructor(){this.children=[];this.dataset={};this.value='';this.elements={namedItem:get}}
    append(x){this.children.push(x)}
    replaceChildren(){this.children=[]}
    querySelector(x){return get(x)}
    removeAttribute(x){delete this[x]}
    reset(){this.onreset()}
    focus(){}
  }
  const els={};function get(i){return els[i]??=new Item()}
  get('type').value='discount_nominal';
  const document={getElementById:get,createElement:x=>new Item(),addEventListener:(x,f)=>f()};
  let calls=[];let fail=false;let row={name:'<b>Bonus</b>',id:1,type:'discount_percent',reward_value:5,min_spend:3000,is_active:1,end_date:'2026-12-12'};
  async function api(url,opt){
  calls.push(url);
  if(fail)return {success:false,message:'Gagal'};
  return {success:true,data:[row],message:'OK'}
  }
  class FormData {set(k,v){this[k]=v}}
  new Function('document','api','FormData','setTimeout',code)(document,api,FormData,f=>f());
  const wait=()=>new Promise(resolve=>setImmediate(resolve));await wait();
  const card=get('promo-list').children[0];
  check(card.children[0].children[0].textContent==='#1 · <b>Bonus</b>', 'Judul promo berupa teks');
  check(card.children[0].children[1].textContent==='Aktif','Tanggal akhir masih aktif');
  card.children[3].children[0].onclick();
  check(get('id').value===1&&get('reward_value').max==='100','Ubah dan validasi persentase');
  get('type').value='free_item';get('type').onchange();
  check(get('reward_value').disabled&&get('reward_item_id').required,'Kolom bonus');
  await get('promo-form').onsubmit({preventDefault(){}});
  check(calls.at(-2).endsWith('=update')&&get('id').value==='','Simpan perubahan dan reset ID');
  await get('promo-form').onsubmit({preventDefault(){}});
  check(calls.at(-2).endsWith('=create'),'Simpan baru');
  await get('promo-list').children[0].children[3].children[1].onclick();
  check(calls.at(-2).endsWith('=toggle'),'Nonaktifkan promo');
  fail=true;await get('promo-refresh').onclick();
  check(get('promo-feedback').dataset.error==='true','Tampilkan pesan kegagalan')
}

testForm(fs.readFileSync(path.join(__dirname, '..', 'pengaturan-promo.php'), 'utf8'))
  .catch(error => { console.error(error); process.exitCode = 1; });
