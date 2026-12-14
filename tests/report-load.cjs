'use strict';

const assert = require('node:assert/strict');
const { randomUUID } = require('node:crypto');
const { sandbox } = require('./transactions.cjs');

sandbox(false,async ({db,one,timed}) => {
  db.exec("WITH RECURSIVE n(i) AS (VALUES(2) UNION ALL SELECT i+1 FROM n WHERE i<10000) " +
    "INSERT INTO services(id,service_number,customer_id,device_type,complaint,status,service_fee,total_bill) " +
    "SELECT i,'SRV-LOAD-'||i,1,'Ponsel','Uji','selesai',80000,80000 FROM n;" +
    "WITH RECURSIVE n(i) AS (VALUES(3) UNION ALL SELECT i+1 FROM n WHERE i<5000) " +
    "INSERT INTO inventory(id,sku,name,category,stock,buy_price,sell_price) " +
    "SELECT i,'U07-'||i,'Kabel uji '||i,'Uji',1,50000,80000 FROM n;");
  db.exec("INSERT INTO service_estimates(service_id,revision,diagnosis,fee,parts,total,schedule,created_by,decision,decided_by,decided_at,channel,evidence) " +
    "SELECT id,1,'Simulasi',80000,'[]',80000,'2026-12-14',1,'approved',1,CURRENT_TIMESTAMP,'loket','Uji' FROM services WHERE id>1");
  const users=[91,92,93,94,95];
  for(const id of users) db.prepare("INSERT INTO users(id,username,password,full_name,role) VALUES(?,?,'-','Uji','kasir')").run(id,'uji'+id);
  assert.equal(one('SELECT COUNT(*) n FROM services').n,10000);
  assert.equal(one('SELECT COUNT(*) n FROM inventory').n,5000);
  for (const action of ['tiket','barang','pembayaran']) {
    const times=[];
    for(let round=0;round<4;round++) {
      const results = await Promise.allSettled(users.map((user,i)=>{
        const id = 9900+round*5+i;
        if(action==='tiket') return timed('kasir',{action:'list-unpaid',search:'SRV-LOAD-'+id},{},user,'GET');
        if(action==='barang') return timed('inventory',{action:'search',q:'U07-'+(id-5000)},{},user,'GET');
        return timed('kasir',{action:'pay'},{service_id:id,service_fee:80000,payment_method:'tunai',
          paid_amount:100000,expected_paid:0,expected_total:80000,request_id:randomUUID()},user,'POST');
      }));
      for(const result of results){
        if(result.status==='rejected') throw result.reason;
        const {data,ms} = result.value;
        if(action==='tiket') assert.equal(data.services.length,1);
        if(action==='barang') assert.equal(data.length,1);
        if(action==='pembayaran') assert.equal(data.kembalian,20000);
        times.push(ms);
      }
    }
    const p95=times.sort((a,b)=>a-b)[Math.ceil(.95*times.length)-1];
    const limit=action==='pembayaran'?3000:2000;
    console.log('U07 '+action+' | n='+times.length+' | p95 '+Math.round(p95)+' ms | batas '+limit+' ms');
    if(p95>limit) process.exitCode=1;
  }
  assert.equal(one('SELECT SUM(received) n FROM payment_journal').n,1600000);
  assert.equal(one('SELECT COUNT(DISTINCT received_by) n FROM payment_journal').n,5);
  assert.equal(one('SELECT COUNT(*) n FROM payment_journal').n,20);
}).catch(error=>{console.error(error);process.exitCode=1;});
