'use strict';
// Jalankan hanya sumber JS di ruang sementara tanpa kredensial, sesi dan basis data gateway.
const fs=require('node:fs'),os=require('node:os'),path=require('node:path');
const {spawnSync}=require('node:child_process');
const base=path.resolve(__dirname,'../wa-gateway');
const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'servisku-jest-'));
try {
  const modules=path.join(base,'node_modules');
  fs.cpSync(path.join(base,'src'),path.join(tmp,'src'),{recursive:true,filter:file=>{
    const stat=fs.lstatSync(file);
    return stat.isDirectory() || stat.isFile() && file.endsWith('.js');
  }});
  const config={rootDir:tmp,moduleDirectories:['node_modules',modules],testEnvironment:'node'};
  const result=spawnSync(process.execPath,[path.join(modules,'jest/bin/jest.js'),'--runInBand','--config',JSON.stringify(config)],{
    cwd:tmp,stdio:'inherit',timeout:90000,windowsHide:true,
    env:{...process.env,WA_AUTH_TOKEN:'mock',PHP_WEBHOOK_URL:'http://127.0.0.1:0/mock',NODE_ENV:'test'}
  });
  if(result.error) throw result.error;
  process.exitCode=result.status??1;
} finally {
  if(path.dirname(tmp)===os.tmpdir() && path.basename(tmp).startsWith('servisku-jest-'))
    fs.rmSync(tmp,{recursive:true,force:true,maxRetries:3});
}
