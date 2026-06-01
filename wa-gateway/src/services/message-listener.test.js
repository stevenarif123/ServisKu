/**
 * Tests for Message Listener & Webhook Dispatcher
 */

const http = require('http');

// Mock dependencies
jest.mock('../config', () => ({
  phpWebhookUrl: 'http://127.0.0.1/ServisKu/api/wa-webhook.php',
  authToken: 'test-token-123',
}));

jest.mock('../utils/logger', () => ({
  info: jest.fn(),
  warn: jest.fn(),
  error: jest.fn(),
  debug: jest.fn(),
}));

jest.mock('./whatsapp', () => ({
  getClient: jest.fn(),
}));

const { getClient } = require('./whatsapp');
const logger = require('../utils/logger');

// Import after mocks
const {
  start,
  stop,
  buildPayload,
  dispatchWithRetry,
  onMessage,
  setRetryConfig,
} = require('./message-listener');

describe('message-listener', () => {
  let mockClient;

  beforeEach(() => {
    jest.clearAllMocks();
    mockClient = {
      on: jest.fn(),
      removeListener: jest.fn(),
    };
    getClient.mockReturnValue(mockClient);
  });

  describe('start()', () => {
    it('should register message event handler on client', () => {
      start();

      expect(mockClient.on).toHaveBeenCalledWith('message', expect.any(Function));
      expect(logger.info).toHaveBeenCalledWith(
        'Message listener started',
        expect.objectContaining({ webhookUrl: 'http://127.0.0.1/ServisKu/api/wa-webhook.php' })
      );
    });

    it('should not register twice if already listening', () => {
      // First call already happened in previous test, so stop first
      stop();
      start();
      start(); // second call

      expect(logger.warn).toHaveBeenCalledWith('Message listener already active');
    });

    it('should log error if client is not available', () => {
      stop(); // reset state
      getClient.mockReturnValue(null);

      start();

      expect(logger.error).toHaveBeenCalledWith(
        'Cannot start message listener: WhatsApp client not available'
      );
    });
  });

  describe('stop()', () => {
    it('should unregister message event handler', () => {
      stop(); // reset
      start();
      stop();

      expect(mockClient.removeListener).toHaveBeenCalledWith('message', expect.any(Function));
      expect(logger.info).toHaveBeenCalledWith('Message listener stopped');
    });

    it('should warn if not currently listening', () => {
      stop(); // already stopped
      stop();

      expect(logger.warn).toHaveBeenCalledWith('Message listener is not active');
    });
  });

  describe('buildPayload()', () => {
    it('should build payload from a text message', async () => {
      const mockMessage = {
        id: { _serialized: 'msg_123', id: 'msg_123' },
        from: '6281234567890@c.us',
        body: 'Hello world',
        type: 'chat',
        timestamp: 1704067800,
        fromMe: false,
        hasMedia: false,
        getContact: jest.fn().mockResolvedValue({
          pushname: 'Budi',
          name: 'Budi Santoso',
          number: '6281234567890',
        }),
      };

      const payload = await buildPayload(mockMessage);

      expect(payload).toEqual({
        id: 'msg_123',
        from: '6281234567890@c.us',
        chatId: '6281234567890@c.us',
        body: 'Hello world',
        type: 'chat',
        timestamp: 1704067800,
        fromMe: false,
        hasMedia: false,
        mediaData: null,
        contact: 'Budi',
      });
    });

    it('should include media data for media messages', async () => {
      const mockMessage = {
        id: { _serialized: 'msg_456', id: 'msg_456' },
        from: '6281234567890@c.us',
        body: '',
        type: 'image',
        timestamp: 1704067900,
        fromMe: false,
        hasMedia: true,
        downloadMedia: jest.fn().mockResolvedValue({
          mimetype: 'image/jpeg',
          data: 'base64encodeddata',
          filename: 'photo.jpg',
        }),
        getContact: jest.fn().mockResolvedValue({
          pushname: 'Andi',
        }),
      };

      const payload = await buildPayload(mockMessage);

      expect(payload.hasMedia).toBe(true);
      expect(payload.mediaData).toEqual({
        mimetype: 'image/jpeg',
        data: 'base64encodeddata',
        filename: 'photo.jpg',
      });
    });

    it('should handle media download failure gracefully', async () => {
      const mockMessage = {
        id: { _serialized: 'msg_789', id: 'msg_789' },
        from: '6281234567890@c.us',
        body: '',
        type: 'image',
        timestamp: 1704068000,
        fromMe: false,
        hasMedia: true,
        downloadMedia: jest.fn().mockRejectedValue(new Error('Download failed')),
        getContact: jest.fn().mockResolvedValue(null),
      };

      const payload = await buildPayload(mockMessage);

      expect(payload.mediaData).toBeNull();
      expect(logger.warn).toHaveBeenCalledWith(
        'Failed to download media for incoming message',
        expect.objectContaining({ messageId: 'msg_789' })
      );
    });

    it('should handle contact retrieval failure gracefully', async () => {
      const mockMessage = {
        id: { _serialized: 'msg_101', id: 'msg_101' },
        from: '6281234567890@c.us',
        body: 'Test',
        type: 'chat',
        timestamp: 1704068100,
        fromMe: false,
        hasMedia: false,
        getContact: jest.fn().mockRejectedValue(new Error('Contact not found')),
      };

      const payload = await buildPayload(mockMessage);

      expect(payload.contact).toBeNull();
    });
  });

  describe('onMessage()', () => {
    it('should skip messages where fromMe=true', async () => {
      const mockMessage = {
        id: { _serialized: 'msg_self', id: 'msg_self' },
        from: '6281234567890@c.us',
        body: 'My own message',
        type: 'chat',
        timestamp: 1704068200,
        fromMe: true,
        hasMedia: false,
      };

      await onMessage(mockMessage);

      // Should not log incoming message
      expect(logger.info).not.toHaveBeenCalledWith(
        'Incoming message received',
        expect.anything()
      );
    });

    it('should process incoming messages (fromMe=false)', async () => {
      // Create a local HTTP server to receive the webhook
      const receivedPayloads = [];
      const server = http.createServer((req, res) => {
        let body = '';
        req.on('data', (chunk) => { body += chunk; });
        req.on('end', () => {
          receivedPayloads.push(JSON.parse(body));
          res.writeHead(200);
          res.end('OK');
        });
      });

      await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
      const port = server.address().port;

      // Override config for this test
      const config = require('../config');
      const originalUrl = config.phpWebhookUrl;
      config.phpWebhookUrl = `http://127.0.0.1:${port}/webhook`;

      const mockMessage = {
        id: { _serialized: 'msg_incoming', id: 'msg_incoming' },
        from: '6289876543210@c.us',
        body: 'Kapan servis selesai?',
        type: 'chat',
        timestamp: 1704068300,
        fromMe: false,
        hasMedia: false,
        getContact: jest.fn().mockResolvedValue({ pushname: 'Customer' }),
      };

      await onMessage(mockMessage);

      // Restore config
      config.phpWebhookUrl = originalUrl;
      await new Promise((resolve) => server.close(resolve));

      expect(receivedPayloads).toHaveLength(1);
      expect(receivedPayloads[0]).toMatchObject({
        id: 'msg_incoming',
        from: '6289876543210@c.us',
        body: 'Kapan servis selesai?',
        type: 'chat',
        fromMe: false,
        contact: 'Customer',
      });
    });
  });

  describe('dispatchWithRetry()', () => {
    it('should succeed on first attempt if webhook responds 200', async () => {
      const server = http.createServer((req, res) => {
        res.writeHead(200);
        res.end('OK');
      });

      await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
      const port = server.address().port;

      const config = require('../config');
      const originalUrl = config.phpWebhookUrl;
      config.phpWebhookUrl = `http://127.0.0.1:${port}/webhook`;

      const result = await dispatchWithRetry({ id: 'test_1', from: '628123@c.us' });

      config.phpWebhookUrl = originalUrl;
      await new Promise((resolve) => server.close(resolve));

      expect(result).toBe(true);
    });

    it('should return false when webhook is unreachable', async () => {
      const config = require('../config');
      const originalUrl = config.phpWebhookUrl;
      // Point to a port that refuses connections
      config.phpWebhookUrl = 'http://127.0.0.1:19999/webhook';

      // Use short retry delay for testing
      setRetryConfig({ retryDelayMs: 50 });

      const result = await dispatchWithRetry({ id: 'test_fail', from: '628123@c.us' });

      // Restore
      config.phpWebhookUrl = originalUrl;
      setRetryConfig({ retryDelayMs: 5000 });

      expect(result).toBe(false);
      expect(logger.error).toHaveBeenCalledWith(
        'Webhook delivery failed after all retries',
        expect.objectContaining({ messageId: 'test_fail' })
      );
    }, 60000);
  });
});
