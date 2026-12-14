'use strict';
jest.mock('../utils/logger',()=>({info:jest.fn(),warn:jest.fn(),error:jest.fn(),debug:jest.fn()}));
jest.mock('../config',()=>({sessionsPath:'mock'}));
jest.mock('@whiskeysockets/baileys',()=>({
  default:jest.fn(), useMultiFileAuthState:jest.fn(), DisconnectReason:{loggedOut:401},
  fetchLatestBaileysVersion:jest.fn(async()=>({version:[1,2,3]})),makeCacheableSignalKeyStore:keys=>keys
}));
const {EventEmitter}=require('node:events');
const sdk=require('@whiskeysockets/baileys');
const wa=require('./whatsapp');
let sock,save;
beforeEach(async()=>{
  jest.clearAllMocks();
  sock={ev:new EventEmitter(),user:{id:'628100000000:1@s.whatsapp.net',name:'Dummy'},logout:jest.fn(),end:jest.fn()};
  save=jest.fn();
  sdk.default.mockReturnValue(sock);
  sdk.useMultiFileAuthState.mockResolvedValue({state:{creds:{},keys:{}},saveCreds:save});
  await wa.initialize();
});
afterEach(async()=>{await wa.destroy();wa.emitter.removeAllListeners();});
test('initialize once, publish QR, save credentials and open session',async()=>{
  await wa.initialize();
  expect(sdk.default).toHaveBeenCalledTimes(1);
  expect(wa.getClient()).toBe(sock);
  const qr=jest.fn();
  wa.emitter.on('qr',qr);
  sock.ev.emit('connection.update',{qr:'synthetic'});
  expect(qr).toHaveBeenCalledWith('synthetic');
  expect(wa.getState()).toBe('qr_pending');
  sock.ev.emit('creds.update',{});
  expect(save).toHaveBeenCalledTimes(1);
  sock.ev.emit('connection.update',{connection:'open'});
  expect(wa.getAccountInfo().phone).toBe('628100000000');
  expect(wa.getState()).toBe('connected');
});
test.each([[401,'disconnected'],[403,'banned'],[405,'banned'],[500,'reconnecting']])('close %s', (statusCode,expected)=>{
  sock.ev.emit('connection.update',{connection:'close',lastDisconnect:{error:{output:{statusCode}}}});
  expect(wa.getState()).toBe(expected);expect(wa.getClient()).toBeNull();
});
test('ignores history and outgoing echoes, preserves delivery receipts',()=>{
  const message=jest.fn(),ack=jest.fn();
  wa.emitter.on('message',message);wa.emitter.on('message_ack',ack);
  const key={id:'abc',fromMe:false};
  for(const type of ['append','notify']) sock.ev.emit('messages.upsert',{type,messages:[{key},{key:{fromMe:true}}]});
  expect(message).toHaveBeenCalledTimes(1);
  sock.ev.emit('messages.update',[{key,update:{status:3}}]);
  expect(ack).toHaveBeenCalledWith(key,3);
});
test('destroy tolerates logout error',async()=>{
  sock.logout.mockRejectedValue(new Error('offline'));await wa.destroy();
  expect(sock.end).toHaveBeenCalled();expect(wa.getClient()).toBeNull();
});
