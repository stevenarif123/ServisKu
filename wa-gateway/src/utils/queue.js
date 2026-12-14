'use strict';

const { EventEmitter }=require('node:events');
const { DatabaseSync }=process.getBuiltinModule('node:sqlite');
const fs=require('node:fs'),path=require('node:path'),os=require('node:os');
const {createHash}=require('node:crypto');
const config=require('../config');

class MessageQueue extends EventEmitter {
  constructor({file=':memory:',maxSize=config.queueMaxSize,rateLimitMs=config.rateLimitMs}={}) {
    super();
    this.maxSize=maxSize||1000;
    this.rateLimitMs=rateLimitMs||3000;
    this.db=new DatabaseSync(file);
    this.db.exec(`PRAGMA busy_timeout=5000;
      CREATE TABLE IF NOT EXISTS outbox(
        id INTEGER PRIMARY KEY AUTOINCREMENT, clientMessageId TEXT NOT NULL UNIQUE, fingerprint TEXT NOT NULL,
        payload TEXT, status TEXT NOT NULL DEFAULT 'queued', retryCount INTEGER NOT NULL DEFAULT 0,
        failureReason TEXT, waMessageId TEXT, createdAt TEXT NOT NULL, updatedAt TEXT NOT NULL, due INTEGER NOT NULL DEFAULT 0
      );
      CREATE INDEX IF NOT EXISTS next_item ON outbox(status,due,id);
      CREATE INDEX IF NOT EXISTS provider ON outbox(waMessageId);`);
    this.running=false;
    this.batch=0;
    this.recover();
  }

  recover() {
    // Never reclaim an interrupted send. Wait for a late ACK or operator review.
    this.db.prepare("UPDATE outbox SET status='uncertain',failureReason='worker_interrupted',updatedAt=? WHERE status='sending' AND due<=?")
      .run(new Date().toISOString(),Date.now());
  }

  enqueue(data) {
    const {clientMessageId}=data;
    const payload=JSON.stringify(data);
    const digest=createHash('sha256').update(payload).digest('hex');
    const time=new Date().toISOString();
    const inserted=this.db.prepare(`INSERT INTO outbox(clientMessageId,fingerprint,payload,createdAt,updatedAt)
      SELECT ?,?,?,?,? WHERE (SELECT COUNT(*) FROM outbox WHERE status IN ('queued','sending'))<?
      ON CONFLICT(clientMessageId) DO NOTHING`).run(clientMessageId,digest,payload,time,time,this.maxSize).changes;
    const row=this.db.prepare('SELECT id,status,fingerprint FROM outbox WHERE clientMessageId=?').get(clientMessageId);
    if(!row) return null;
    if(row.fingerprint!==digest) return {conflict:true};
    const queuePosition=row.status==='queued' ? this.db.prepare("SELECT COUNT(*) n FROM outbox WHERE status='queued' AND id<=?").get(row.id).n : null;
    return {clientMessageId,status:row.status,queuePosition,duplicate:!inserted};
  }

  getStatus(id) {
    this.recover();
    return this.db.prepare('SELECT clientMessageId,status,waMessageId,failureReason,retryCount,createdAt,updatedAt FROM outbox WHERE clientMessageId=?').get(id)||null;
  }
  getQueueSize(){return this.db.prepare('SELECT COUNT(*) n FROM outbox').get().n;}
  getPendingCount(){return this.db.prepare("SELECT COUNT(*) n FROM outbox WHERE status='queued'").get().n;}

  claim() {
    const now=Date.now();
    this.recover();
    const row=this.db.prepare(`UPDATE outbox SET status='sending',updatedAt=?,due=? WHERE id=(
      SELECT id FROM outbox WHERE status='queued' AND due<=? ORDER BY id LIMIT 1
    ) AND status='queued' RETURNING payload,retryCount`).get(new Date(now).toISOString(),now+120000,now);
    if(!row) return null;
    const entry={...JSON.parse(row.payload),retryCount:row.retryCount,status:'sending'};
    this.emit('statusChange',{clientMessageId:entry.clientMessageId,oldStatus:'queued',newStatus:'sending',entry});
    return entry;
  }

  updateStatus(id,status,extra={}) {
    const current=this.getStatus(id);
    const allowed={queued:['sending','sent','failed'],sending:['queued','sent','failed','uncertain'],uncertain:['sent','delivered'],sent:['delivered']};
    if(!current || !allowed[current.status]?.includes(status)) return false;
    const due=Date.now()+(status==='sending'?120000:extra.delay||0);
    const changed=this.db.prepare(`UPDATE outbox SET status=?,updatedAt=?,waMessageId=COALESCE(?,waMessageId),
      failureReason=?,retryCount=?,due=?,payload=CASE WHEN ? IN ('queued','sending') THEN payload ELSE NULL END
      WHERE clientMessageId=? AND status=? AND retryCount=?`).run(status,new Date().toISOString(),extra.waMessageId||null,
      extra.failureReason||null,extra.retryCount??current.retryCount,due,status,id,current.status,current.retryCount).changes;
    if(changed) this.emit('statusChange',{clientMessageId:id,oldStatus:current.status,newStatus:status,entry:this.getStatus(id)});
    return !!changed;
  }

  handleFailure(id,reason) {
    const row=this.getStatus(id);
    if(!row || !['queued','sending'].includes(row.status)) return false;
    const retryCount=row.retryCount+1;
    const status=retryCount>=3?'failed':'queued';
    if(row.status==='queued' && !this.updateStatus(id,'sending')) return false;
    return this.updateStatus(id,status,{failureReason:reason,retryCount,delay:5000*2**(retryCount-1)}) && status==='queued';
  }

  acknowledge(providerId,status) {
    if(!providerId || status<3) return false;
    const row=this.db.prepare("SELECT clientMessageId FROM outbox WHERE waMessageId=? AND status='sent'").get(providerId);
    return !!row && this.updateStatus(row.clientMessageId,'delivered');
  }

  start(){
    if(this.running) return;
    this.running=true;
    const tick=()=>{
      if(!this.running) return;
      const entry=this.claim();
      let wait=1000;
      if(entry) {
        this.emit('process',entry);
        wait=this.rateLimitMs;
        if(++this.batch>=20){wait=Math.max(wait,60000);this.batch=0;}
      }
      if(this.running) this.timer=setTimeout(tick,wait);
    };
    this.timer=setTimeout(tick,0);
  }
  stop(){this.running=false;clearTimeout(this.timer);}
  close(){this.stop();this.db.close();}
}

function queueFile(){
  if(process.env.NODE_ENV==='test') return ':memory:';
  const dir=path.join(os.homedir(),'.servisku');
  fs.mkdirSync(dir,{recursive:true,mode:0o700});
  return path.join(dir,'gateway.sqlite');
}
const queue=new MessageQueue({file:queueFile()});
module.exports={queue,MessageQueue};
for(const key of ['enqueue','getStatus','getQueueSize','getPendingCount','start','stop']) module.exports[key]=queue[key].bind(queue);
