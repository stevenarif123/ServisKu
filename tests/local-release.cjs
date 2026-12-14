'use strict';
// Hanya paket kode. Pemeriksaan sintaks tidak menjalankan PHP aplikasi pada folder proyek.
const path=require('node:path'),fs=require('node:fs'),os=require('node:os');
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const {build,core,verify}=require('../tools/servisku/release.cjs');
const root=fs.realpathSync(path.resolve(__dirname,'..'));
const tmp=fs.realpathSync(os.tmpdir());
const dest=fs.mkdtempSync(path.join(tmp,'servisku-local-release-'));
try {
  const {output,files}=build(root,dest);
  for(const rel of core){
    if(!rel.endsWith('.php') && !rel.endsWith('.js')) continue;
    const php=rel.endsWith('.php');
    execFileSync(php?'php':'node',[php?'-l':'--check',rel],{cwd:output,windowsHide:true});
  }
  for(const file of ['login.php','templates/header.php','index.php','assets/css/style.css','includes/qrcode.php','assets/js/kasir.js']){
    assert.doesNotMatch(fs.readFileSync(path.join(output,file),'utf8'),/https:\/\/(?:cdn\.|chart\.googleapis|fonts\.googleapis|fonts\.gstatic)/);
  }
  assert.equal(verify(root,output).files,files);
  console.log('Paket kode lokal cocok, '+files+' berkas. Sintaks PHP dan JS lulus.');
}finally{
  const checked=fs.realpathSync(dest);
  assert.equal(path.dirname(checked),tmp);assert.ok(path.basename(checked).startsWith('servisku-local-release-'));
  fs.rmSync(checked,{recursive:true,force:true,maxRetries:3});
}
