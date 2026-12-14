'use strict';
jest.mock('../utils/logger',()=>({info:jest.fn(),warn:jest.fn(),error:jest.fn(),debug:jest.fn()}));
jest.mock('./whatsapp',()=>({getClient:jest.fn(),getState:jest.fn(),CONNECTION_STATES:{CONNECTED:'connected'}}));
jest.mock('../utils/queue',()=>({queue:Object.assign(new (require('node:events').EventEmitter)(),{handleFailure:jest.fn(),updateStatus:jest.fn()})}));
const wa=require('./whatsapp'), {queue}=require('../utils/queue');
const sender=require('./message-sender');
const msg={clientMessageId:'a',phone:'08100000000',type:'text',body:'Tes'};
let sock;
beforeEach(()=>{
  jest.clearAllMocks();
  sock={onWhatsApp:jest.fn().mockResolvedValue([{exists:true}]),sendMessage:jest.fn().mockResolvedValue({key:{id:'provider'}})};
  wa.getClient.mockReturnValue(sock);wa.getState.mockReturnValue('connected');
});
test('lifecycle',()=>{
  sender.start();sender.start();expect(queue.listenerCount('process')).toBe(1);
  sender.stop();expect(queue.listenerCount('process')).toBe(0);
});
test('text sent to normalized JID',async()=>{
  await sender.processMessage(msg);
  expect(sock.sendMessage).toHaveBeenCalledWith('628100000000@s.whatsapp.net',{text:'Tes'});
  expect(queue.updateStatus).toHaveBeenCalledWith('a','sent',{waMessageId:'provider'});
});
test.each([['image/png','image'],['application/pdf','document'],['audio/ogg','audio'],['video/mp4','video']])('media %s',async(mimeType,key)=>{
  await sender.processMessage({...msg,type:'media',mimeType,mediaBase64:'YQ=='});
  expect(sock.sendMessage.mock.calls[0][1][key]).toEqual(Buffer.from('a'));
});
test('offline before dispatch is retryable',async()=>{
  wa.getState.mockReturnValue('offline');await sender.processMessage(msg);
  expect(queue.handleFailure).toHaveBeenCalledWith('a','client_not_connected');expect(sock.sendMessage).not.toHaveBeenCalled();
});
test('recipient absent is terminal',async()=>{
  sock.onWhatsApp.mockResolvedValue([]);await sender.processMessage(msg);
  expect(queue.updateStatus).toHaveBeenCalledWith('a','failed',expect.any(Object));
});
test('lost acknowledgement never triggers a blind retry',async()=>{
  sock.sendMessage.mockRejectedValue(new Error('offline'));await sender.processMessage(msg);
  expect(queue.handleFailure).not.toHaveBeenCalled();expect(queue.updateStatus).toHaveBeenCalledWith('a','uncertain',expect.any(Object));
});
