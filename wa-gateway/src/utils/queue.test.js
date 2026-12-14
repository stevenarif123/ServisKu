/**
 * Tests for WA Gateway - Outbound Message Queue
 */

// Mock config and logger before requiring queue
jest.mock('../config', () => ({
  queueMaxSize: 1000,
  rateLimitMs: 3000,
}));

jest.mock('./logger', () => ({
  info: jest.fn(),
  warn: jest.fn(),
  error: jest.fn(),
}));

const { MessageQueue } = require('./queue');

function createMessageData(overrides = {}) {
  return {
    clientMessageId: `msg-${Date.now()}-${Math.random().toString(36).slice(2)}`,
    phone: '6281234567890',
    type: 'text',
    body: 'Hello test',
    ...overrides,
  };
}

describe('MessageQueue', () => {
  let queue;
  let originalRandom;

  beforeEach(() => {
    jest.useFakeTimers();
    // Mock Math.random to return 0.5 (no jitter) for deterministic tests
    originalRandom = Math.random;
    Math.random = () => 0.5;
    queue = new MessageQueue({ maxSize: 5, rateLimitMs: 100 });
  });

test('two workers, restart, pending recovery, lost ACK and duplicate key conflict',()=>{
  const fs=require('node:fs'),path=require('node:path'),os=require('node:os');
  const dir=fs.mkdtempSync(path.join(os.tmpdir(),'servisku-queue-'));
  const file=path.join(dir,'test.sqlite');
  const a=new MessageQueue({file}),b=new MessageQueue({file});
  let c;
  try{
    const message=createMessageData({clientMessageId:'one'});
    a.enqueue(message);expect(b.enqueue(message).duplicate).toBe(true);
    expect(b.enqueue({...message,body:'changed'}).conflict).toBe(true);
    expect(a.claim().clientMessageId).toBe('one');expect(b.claim()).toBeNull();
    a.enqueue({...message,clientMessageId:'two'});
    a.db.exec("UPDATE outbox SET due=0 WHERE status='sending'");
    a.close();c=new MessageQueue({file});
    expect(c.getStatus('one').status).toBe('uncertain');
    expect(c.claim().clientMessageId).toBe('two');expect(b.claim()).toBeNull();
    c.updateStatus('two','sent',{waMessageId:'p'});
    expect(b.acknowledge('p',3)).toBe(true);
    expect(c.getStatus('two').status).toBe('delivered');
    expect(c.handleFailure('two','late')).toBe(false);
    expect(c.claim()).toBeNull();
  }finally{
    if(a.db.isOpen)a.close();b.close();c?.close();
    fs.rmSync(dir,{recursive:true,force:true,maxRetries:3});
  }
});
  afterEach(() => {
    queue.stop();
    Math.random = originalRandom;
    jest.useRealTimers();
  });

  describe('enqueue', () => {
    it('should enqueue a message and return queued status', () => {
      const msg = createMessageData({ clientMessageId: 'test-1' });
      const result = queue.enqueue(msg);

      expect(result).not.toBeNull();
      expect(result.clientMessageId).toBe('test-1');
      expect(result.status).toBe('queued');
      expect(result.duplicate).toBe(false);
      expect(result.queuePosition).toBe(1);
    });

    it('should return existing entry for duplicate clientMessageId (idempotency)', () => {
      const msg = createMessageData({ clientMessageId: 'dup-1' });
      queue.enqueue(msg);
      const result = queue.enqueue(msg);

      expect(result.duplicate).toBe(true);
      expect(result.status).toBe('queued');
    });

    it('should return null when queue is full', () => {
      for (let i = 0; i < 5; i++) {
        queue.enqueue(createMessageData({ clientMessageId: `full-${i}` }));
      }
      const result = queue.enqueue(createMessageData({ clientMessageId: 'overflow' }));
      expect(result).toBeNull();
    });

    it('should store message data correctly', () => {
      const msg = createMessageData({
        clientMessageId: 'data-1',
        phone: '6289999999999',
        type: 'media',
        body: null,
        mediaBase64: 'base64data',
        mimeType: 'image/jpeg',
        caption: 'Test caption',
      });
      queue.enqueue(msg);
      const status = queue.getStatus('data-1');

      expect(status).not.toBeNull();
      expect(status.status).toBe('queued');
      expect(status.clientMessageId).toBe('data-1');
    });
  });

  describe('getStatus', () => {
    it('should return null for unknown clientMessageId', () => {
      expect(queue.getStatus('nonexistent')).toBeNull();
    });

    it('should return status info for known message', () => {
      queue.enqueue(createMessageData({ clientMessageId: 'status-1' }));
      const status = queue.getStatus('status-1');

      expect(status.clientMessageId).toBe('status-1');
      expect(status.status).toBe('queued');
      expect(status.waMessageId).toBeNull();
      expect(status.failureReason).toBeNull();
      expect(status.retryCount).toBe(0);
      expect(status.createdAt).toBeDefined();
      expect(status.updatedAt).toBeDefined();
    });
  });

  describe('getQueueSize and getPendingCount', () => {
    it('should return 0 for empty queue', () => {
      expect(queue.getQueueSize()).toBe(0);
      expect(queue.getPendingCount()).toBe(0);
    });

    it('should track queue size correctly', () => {
      queue.enqueue(createMessageData({ clientMessageId: 'size-1' }));
      queue.enqueue(createMessageData({ clientMessageId: 'size-2' }));

      expect(queue.getQueueSize()).toBe(2);
      expect(queue.getPendingCount()).toBe(2);
    });
  });

  describe('start and stop', () => {
    it('should start processing and emit process event', () => {
      const processHandler = jest.fn();
      queue.on('process', processHandler);

      queue.enqueue(createMessageData({ clientMessageId: 'start-1' }));
      queue.start();

      jest.advanceTimersByTime(5000);

      expect(processHandler).toHaveBeenCalledTimes(1);
      expect(processHandler).toHaveBeenCalledWith(
        expect.objectContaining({ clientMessageId: 'start-1', status: 'sending' })
      );
    });

    it('should stop processing when stop is called', () => {
      const processHandler = jest.fn();
      queue = new MessageQueue({ maxSize: 10, rateLimitMs: 3000 });
      queue.on('process', processHandler);

      queue.enqueue(createMessageData({ clientMessageId: 'stop-1' }));
      queue.enqueue(createMessageData({ clientMessageId: 'stop-2' }));
      queue.start();

      // First message processes with 0 delay (no prior send, elapsed > rateLimitMs)
      jest.advanceTimersByTime(100);
      expect(processHandler).toHaveBeenCalledTimes(1);

      // Stop immediately after first message
      queue.stop();

      // Should not process second message even after long wait
      jest.advanceTimersByTime(60000);
      expect(processHandler).toHaveBeenCalledTimes(1);
    });
  });

  describe('updateStatus', () => {
    it('should update message status and emit statusChange', () => {
      const statusHandler = jest.fn();
      queue.on('statusChange', statusHandler);

      queue.enqueue(createMessageData({ clientMessageId: 'update-1' }));
      const result = queue.updateStatus('update-1', 'sent', { waMessageId: 'wa-123' });

      expect(result).toBe(true);
      const status = queue.getStatus('update-1');
      expect(status.status).toBe('sent');
      expect(status.waMessageId).toBe('wa-123');
      expect(statusHandler).toHaveBeenCalledWith(
        expect.objectContaining({ clientMessageId: 'update-1', oldStatus: 'queued', newStatus: 'sent' })
      );
    });

    it('should reject invalid status', () => {
      queue.enqueue(createMessageData({ clientMessageId: 'invalid-1' }));
      const result = queue.updateStatus('invalid-1', 'bogus_status');
      expect(result).toBe(false);
    });

    it('should return false for unknown message', () => {
      expect(queue.updateStatus('unknown', 'sent')).toBe(false);
    });
  });

  describe('handleFailure and retry', () => {
    it('should re-queue message on first failure', () => {
      queue.enqueue(createMessageData({ clientMessageId: 'retry-1' }));
      queue.updateStatus('retry-1', 'sending');

      const willRetry = queue.handleFailure('retry-1', 'network_error');
      expect(willRetry).toBe(true);

      const status = queue.getStatus('retry-1');
      expect(status.status).toBe('queued');
      expect(status.retryCount).toBe(1);
      expect(status.failureReason).toBe('network_error');
    });

    it('should mark as failed after max retries (3)', () => {
      const statusHandler = jest.fn();
      queue.on('statusChange', statusHandler);

      queue.enqueue(createMessageData({ clientMessageId: 'maxretry-1' }));

      // Simulate 3 failures
      queue.handleFailure('maxretry-1', 'error1'); // retry 1
      queue.handleFailure('maxretry-1', 'error2'); // retry 2
      const willRetry = queue.handleFailure('maxretry-1', 'error3'); // retry 3 → failed

      expect(willRetry).toBe(false);
      const status = queue.getStatus('maxretry-1');
      expect(status.status).toBe('failed');
      expect(status.retryCount).toBe(3);
    });

    it('should return false for unknown message', () => {
      expect(queue.handleFailure('unknown', 'error')).toBe(false);
    });
  });

  describe('rate limiting', () => {
    it('should process messages with delay between them', () => {
      const processHandler = jest.fn();
      // With Math.random mocked to 0.5, jitter = (0.5*2-1)*500 = 0
      // So delay = rateLimitMs - elapsed
      queue = new MessageQueue({ maxSize: 10, rateLimitMs: 3000 });
      queue.on('process', processHandler);

      queue.enqueue(createMessageData({ clientMessageId: 'rate-1' }));
      queue.enqueue(createMessageData({ clientMessageId: 'rate-2' }));
      queue.start();

      // First message: _lastSendTime=0, elapsed is huge, delay=max(0, 3000+0-elapsed)=0
      jest.advanceTimersByTime(1);
      expect(processHandler).toHaveBeenCalledTimes(1);

      // Second message: _lastSendTime was just set, elapsed~0, delay=3000-0=3000ms
      jest.advanceTimersByTime(1500);
      expect(processHandler).toHaveBeenCalledTimes(1); // Still waiting

      // After full rate limit passes
      jest.advanceTimersByTime(1600);
      expect(processHandler).toHaveBeenCalledTimes(2);
    });
  });

  describe('batch cooldown', () => {
    it('should pause after 20 consecutive messages', () => {
      const processHandler = jest.fn();
      // With Math.random=0.5, jitter=0, so delay between messages = rateLimitMs
      // Use rateLimitMs=10 so 20 messages take 20*10=200ms
      queue = new MessageQueue({ maxSize: 100, rateLimitMs: 10 });
      queue.on('process', processHandler);

      // Enqueue 25 messages
      for (let i = 0; i < 25; i++) {
        queue.enqueue(createMessageData({ clientMessageId: `batch-${i}` }));
      }

      queue.start();

      // First message: delay=0 (no prior send)
      jest.advanceTimersByTime(1);
      expect(processHandler.mock.calls.length).toBe(1);

      // Messages 2-20: each needs 10ms delay
      // Total for 19 more messages = 19 * 10 = 190ms
      jest.advanceTimersByTime(200);
      expect(processHandler.mock.calls.length).toBe(20);

      // 21st message should be delayed by batch cooldown (60s)
      jest.advanceTimersByTime(30000); // 30s - not enough
      expect(processHandler.mock.calls.length).toBe(20);

      // After full cooldown (60s from the 20th message)
      jest.advanceTimersByTime(31000);
      expect(processHandler.mock.calls.length).toBeGreaterThan(20);
    });
  });

  describe('EventEmitter', () => {
    it('should emit statusChange on enqueue processing', () => {
      const handler = jest.fn();
      queue.on('statusChange', handler);

      queue.enqueue(createMessageData({ clientMessageId: 'emit-1' }));
      queue.start();
      jest.advanceTimersByTime(5000);

      // Should have emitted statusChange for queued→sending
      expect(handler).toHaveBeenCalledWith(
        expect.objectContaining({ clientMessageId: 'emit-1', oldStatus: 'queued', newStatus: 'sending' })
      );
    });
  });
});
