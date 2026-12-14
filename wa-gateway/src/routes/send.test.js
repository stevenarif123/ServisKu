/**
 * Tests for WA Gateway - Send Routes
 * Tests POST /api/send/text, POST /api/send/media, GET /api/send/status/:clientMessageId
 */

// Mock dependencies before requiring the module
jest.mock('../utils/queue', () => ({
  enqueue: jest.fn(),
  getStatus: jest.fn(),
}));

jest.mock('../services/whatsapp', () => ({
  getState: jest.fn(),
  CONNECTION_STATES: {
    DISCONNECTED: 'disconnected',
    QR_PENDING: 'qr_pending',
    AUTHENTICATING: 'authenticating',
    CONNECTED: 'connected',
    RECONNECTING: 'reconnecting',
    BANNED: 'banned',
  },
}));

jest.mock('../services/phone-utils', () => ({
  isValidPhone: jest.fn(),
}));

jest.mock('../utils/logger', () => ({
  info: jest.fn(),
  warn: jest.fn(),
  error: jest.fn(),
}));

const { enqueue, getStatus } = require('../utils/queue');
const { getState, CONNECTION_STATES } = require('../services/whatsapp');
const { isValidPhone } = require('../services/phone-utils');

// Helper to create mock req/res
function createMockReq(body = {}, params = {}) {
  return { body, params };
}

function createMockRes() {
  const res = {};
  res.status = jest.fn().mockReturnValue(res);
  res.json = jest.fn().mockReturnValue(res);
  return res;
}

// Import the router and extract route handlers
const express = require('express');
const sendRouter = require('./send');

// Create a mini app to test routes
const app = express();
app.use(express.json());
app.use('/api', sendRouter);

describe('Send Routes', () => {
  beforeEach(() => {
    jest.clearAllMocks();
    getState.mockReturnValue(CONNECTION_STATES.CONNECTED);
    isValidPhone.mockReturnValue(true);
  });

  describe('POST /api/send/text', () => {
    it('should return 202 with queued status for valid request', () => {
      enqueue.mockReturnValue({
        clientMessageId: 'msg-123',
        status: 'queued',
        queuePosition: 3,
        duplicate: false,
      });

      const req = createMockReq({
        phone: '081234567890',
        message: 'Hello world',
        clientMessageId: 'msg-123',
      });
      const res = createMockRes();

      // Get the route handler directly
      const handler = getRouteHandler(sendRouter, 'post', '/send/text');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(202);
      expect(res.json).toHaveBeenCalledWith({
        status: 'queued',
        clientMessageId: 'msg-123',
        waMessageId: null,
        queuePosition: 3,
      });
      expect(enqueue).toHaveBeenCalledWith({
        clientMessageId: 'msg-123',
        phone: '081234567890',
        type: 'text',
        body: 'Hello world',
      });
    });

    it('should return 400 when phone is missing', () => {
      const req = createMockReq({
        message: 'Hello',
        clientMessageId: 'msg-1',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/text');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(400);
      expect(res.json).toHaveBeenCalledWith(
        expect.objectContaining({ error: 'validation_error' })
      );
    });

    it('should return 400 when message is missing', () => {
      const req = createMockReq({
        phone: '081234567890',
        clientMessageId: 'msg-1',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/text');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(400);
      expect(res.json).toHaveBeenCalledWith(
        expect.objectContaining({ error: 'validation_error' })
      );
    });

    it('should return 400 when clientMessageId is missing', () => {
      const req = createMockReq({
        phone: '081234567890',
        message: 'Hello',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/text');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(400);
      expect(res.json).toHaveBeenCalledWith(
        expect.objectContaining({ error: 'validation_error' })
      );
    });

    it('should return 400 for invalid phone number', () => {
      isValidPhone.mockReturnValue(false);

      const req = createMockReq({
        phone: '12345',
        message: 'Hello',
        clientMessageId: 'msg-1',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/text');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(400);
      expect(res.json).toHaveBeenCalledWith(
        expect.objectContaining({ error: 'invalid_phone' })
      );
    });

    it('should return 423 when account is banned', () => {
      getState.mockReturnValue(CONNECTION_STATES.BANNED);

      const req = createMockReq({
        phone: '081234567890',
        message: 'Hello',
        clientMessageId: 'msg-1',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/text');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(423);
      expect(res.json).toHaveBeenCalledWith({
        error: 'account_banned',
        message: 'Account is banned',
      });
    });

    it('should return 503 when queue is full', () => {
      enqueue.mockReturnValue(null);

      const req = createMockReq({
        phone: '081234567890',
        message: 'Hello',
        clientMessageId: 'msg-1',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/text');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(503);
      expect(res.json).toHaveBeenCalledWith({
        error: 'queue_full',
        message: 'Message queue is full',
      });
    });

    it('should handle idempotent duplicate request', () => {
      enqueue.mockReturnValue({
        clientMessageId: 'dup-1',
        status: 'sent',
        queuePosition: null,
        duplicate: true,
      });

      const req = createMockReq({
        phone: '081234567890',
        message: 'Hello',
        clientMessageId: 'dup-1',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/text');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(202);
      expect(res.json).toHaveBeenCalledWith({
        status: 'sent',
        clientMessageId: 'dup-1',
        waMessageId: null,
        queuePosition: null,
      });
    });
  });

  describe('POST /api/send/media', () => {
    const validMediaBase64 = Buffer.from('small test data').toString('base64');

    it('should return 202 with queued status for valid media request', () => {
      enqueue.mockReturnValue({
        clientMessageId: 'media-1',
        status: 'queued',
        queuePosition: 1,
        duplicate: false,
      });

      const req = createMockReq({
        phone: '081234567890',
        mediaBase64: validMediaBase64,
        mimeType: 'image/jpeg',
        caption: 'Test photo',
        clientMessageId: 'media-1',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/media');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(202);
      expect(res.json).toHaveBeenCalledWith({
        status: 'queued',
        clientMessageId: 'media-1',
        waMessageId: null,
        queuePosition: 1,
      });
      expect(enqueue).toHaveBeenCalledWith({
        clientMessageId: 'media-1',
        phone: '081234567890',
        type: 'media',
        mediaBase64: validMediaBase64,
        mimeType: 'image/jpeg',
        caption: 'Test photo',
      });
    });

    it('should return 400 when required fields are missing', () => {
      const req = createMockReq({
        phone: '081234567890',
        // missing mediaBase64, mimeType, clientMessageId
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/media');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(400);
      expect(res.json).toHaveBeenCalledWith(
        expect.objectContaining({ error: 'validation_error' })
      );
    });

    it('should return 400 for invalid phone number', () => {
      isValidPhone.mockReturnValue(false);

      const req = createMockReq({
        phone: 'invalid',
        mediaBase64: validMediaBase64,
        mimeType: 'image/jpeg',
        clientMessageId: 'media-2',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/media');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(400);
      expect(res.json).toHaveBeenCalledWith(
        expect.objectContaining({ error: 'invalid_phone' })
      );
    });

    it('should return 413 when media exceeds 16MB', () => {
      // Create a base64 string that decodes to >16MB
      const largeBuffer = Buffer.alloc(17 * 1024 * 1024); // 17MB
      const largeBase64 = largeBuffer.toString('base64');

      const req = createMockReq({
        phone: '081234567890',
        mediaBase64: largeBase64,
        mimeType: 'video/mp4',
        clientMessageId: 'media-large',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/media');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(413);
      expect(res.json).toHaveBeenCalledWith({
        error: 'media_too_large',
        message: 'Media exceeds 16MB limit',
      });
    });

    it('should return 423 when account is banned', () => {
      getState.mockReturnValue(CONNECTION_STATES.BANNED);

      const req = createMockReq({
        phone: '081234567890',
        mediaBase64: validMediaBase64,
        mimeType: 'image/jpeg',
        clientMessageId: 'media-banned',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/media');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(423);
      expect(res.json).toHaveBeenCalledWith({
        error: 'account_banned',
        message: 'Account is banned',
      });
    });

    it('should return 503 when queue is full', () => {
      enqueue.mockReturnValue(null);

      const req = createMockReq({
        phone: '081234567890',
        mediaBase64: validMediaBase64,
        mimeType: 'image/jpeg',
        clientMessageId: 'media-full',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/media');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(503);
      expect(res.json).toHaveBeenCalledWith({
        error: 'queue_full',
        message: 'Message queue is full',
      });
    });

    it('should handle caption as optional (null when not provided)', () => {
      enqueue.mockReturnValue({
        clientMessageId: 'media-nocap',
        status: 'queued',
        queuePosition: 1,
        duplicate: false,
      });

      const req = createMockReq({
        phone: '081234567890',
        mediaBase64: validMediaBase64,
        mimeType: 'image/jpeg',
        clientMessageId: 'media-nocap',
      });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'post', '/send/media');
      handler(req, res);

      expect(enqueue).toHaveBeenCalledWith(
        expect.objectContaining({ caption: null })
      );
    });
  });

  describe('GET /api/send/status/:clientMessageId', () => {
    it('should return 200 with message status when found', () => {
      getStatus.mockReturnValue({
        clientMessageId: 'status-1',
        status: 'sent',
        waMessageId: '3EB0ABC123',
        failureReason: null,
        updatedAt: '2025-01-01T10:00:05Z',
      });

      const req = createMockReq({}, { clientMessageId: 'status-1' });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'get', '/send/status/:clientMessageId');
      handler(req, res);

      expect(res.json).toHaveBeenCalledWith({
        retryCount: 0,
        clientMessageId: 'status-1',
        status: 'sent',
        waMessageId: '3EB0ABC123',
        failureReason: null,
        updatedAt: '2025-01-01T10:00:05Z',
      });
    });

    it('should return 404 when message not found', () => {
      getStatus.mockReturnValue(null);

      const req = createMockReq({}, { clientMessageId: 'nonexistent' });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'get', '/send/status/:clientMessageId');
      handler(req, res);

      expect(res.status).toHaveBeenCalledWith(404);
      expect(res.json).toHaveBeenCalledWith({
        error: 'not_found',
        message: 'Message not found',
      });
    });

    it('should return null for waMessageId and failureReason when not set', () => {
      getStatus.mockReturnValue({
        clientMessageId: 'status-2',
        status: 'queued',
        waMessageId: undefined,
        failureReason: undefined,
        updatedAt: '2025-01-01T10:00:00Z',
      });

      const req = createMockReq({}, { clientMessageId: 'status-2' });
      const res = createMockRes();

      const handler = getRouteHandler(sendRouter, 'get', '/send/status/:clientMessageId');
      handler(req, res);

      expect(res.json).toHaveBeenCalledWith({
        retryCount: 0,
        clientMessageId: 'status-2',
        status: 'queued',
        waMessageId: null,
        failureReason: null,
        updatedAt: '2025-01-01T10:00:00Z',
      });
    });
  });
});

/**
 * Helper to extract route handler from Express Router.
 * Navigates the router's layer stack to find the matching handler.
 */
function getRouteHandler(router, method, path) {
  const layer = router.stack.find((l) => {
    if (!l.route) return false;
    return l.route.path === path && l.route.methods[method];
  });
  if (!layer) {
    throw new Error(`Route handler not found: ${method.toUpperCase()} ${path}`);
  }
  return layer.route.stack[0].handle;
}
