'use strict';
jest.mock('../utils/logger',()=>({info:jest.fn(),warn:jest.fn(),error:jest.fn(),debug:jest.fn()}));
jest.mock('../config',()=>({phpWebhookUrl:'http://127.0.0.1:0/mock',authToken:'dummy'}));
jest.mock('./whatsapp',()=>({emitter:new (require('node:events').EventEmitter)()}));
jest.mock('@whiskeysockets/baileys',()=>({downloadMediaMessage:jest.fn()}));
const {emitter}=require('./whatsapp');
const listener=require('./message-listener');
const sdk=require('@whiskeysockets/baileys');
const config=require('../config');
const http=require('node:http');
const key={id:'uniq',remoteJid:'628100000000@s.whatsapp.net'};
test('attaches and detaches one listener',()=>{
  listener.start();listener.start();expect(emitter.listenerCount('message')).toBe(1);
  listener.stop();listener.stop();expect(emitter.listenerCount('message')).toBe(0);
});
test('skips groups, own and empty messages',async()=>{
  for(const msg of [{key,message:null},{key:{...key,fromMe:true},message:{}},{key:{...key,remoteJid:'1@g.us'},message:{}}])
    expect(await listener.onMessage(msg)).toBeUndefined();
});
test('local webhook receives provider id, text, failed and successful media',async()=>{
  const rows=[];
  const server=http.createServer((req,res)=>{
    let body='';req.on('data',chunk=>body+=chunk);req.on('end',()=>{
      rows.push([req.headers.authorization,JSON.parse(body)]);res.end('ok');
    });
  });
  await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
  try{
    config.phpWebhookUrl='http://127.0.0.1:'+server.address().port+'/mock';
    sdk.downloadMediaMessage.mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce(Buffer.from('image'));
    for(const message of [{extendedTextMessage:{text:'uji'}},{imageMessage:{}},{imageMessage:{caption:'foto'}}])
      expect(await listener.onMessage({key,message,messageTimestamp:123})).toBe(true);
    expect(rows[0]).toEqual(['Bearer dummy',expect.objectContaining({id:'uniq',body:'uji',timestamp:123})]);
    expect(rows[1][1]).toMatchObject({hasMedia:true,mediaData:null});
    expect(rows[2][1].mediaData.data).toBe(Buffer.from('image').toString('base64'));
  } finally {await new Promise(resolve=>server.close(resolve));}
});
test('unreachable webhook has bounded retries',async()=>{
  jest.useFakeTimers();
  try {
    config.phpWebhookUrl='invalid';
    const result=listener.dispatchWithRetry({id:'mock'});
    await jest.advanceTimersByTimeAsync(16000);expect(await result).toBe(false);
  } finally {jest.useRealTimers();}
});
