'use strict';

/**
 * Unit tests for message-sender.js
 */

// Mock dependencies before requiring the module
jest.mock('whatsapp-web.js', () => ({
  MessageMedia: jest.fn(function (mimeType, data) {
    this.mimetype = mimeType;
    this.data = data;
  }),
}));

jest.mock('./whatsapp', () => ({
  getClient: jest.fn(),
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

jest.mock('./phone-utils', () => ({
  normalizePhone: jest.fn((phone) => {
    if (!phone || typeof phone !== 'string') return '';
    let normalized = phone.replace(/[^0-9]/g, '');
    if (normalized === '') return '';
    if (normalized.startsWith('0')) normalized = '62' + normalized.substring(1);
    else if (normalized.startsWith('8')) normalized = '62' + normalized;
    return normalized;
  }),
}));

jest.mock('../utils/queue', () => {
  const { EventEmitter } = require('events');
  const mockQueue = new EventEmitter();
  mockQueue._lookup = new Map();
  mockQueue.updateStatus = jest.fn();
  mockQueue.handleFailure = jest.fn();
  return { queue: mockQueue };
});

jest.mock('../utils/logger', () => ({
  info: jest.fn(),
  warn: jest.fn(),
  error: jest.fn(),
  debug: jest.fn(),
}));

const { getClient, getState, CONNECTION_STATES } = require('./whatsapp');
const { queue } = require('../utils/queue');
const messageSender = require('./message-sender');

describe('message-sender', () => {
  beforeEach(() => {
    jest.clearAllMocks();
    queue._lookup.clear();
  });

  describe('formatChatId', () => {
    it('should format a phone number with @c.us suffix', () => {
      expect(messageSender.formatChatId('081234567890')).toBe('6281234567890@c.us');
    });

    it('should handle already normalized numbers', () => {
      expect(messageSender.formatChatId('6281234567890')).toBe('6281234567890@c.us');
    });

    it('should handle numbers starting with 8', () => {
      expect(messageSender.formatChatId('81234567890')).toBe('6281234567890@c.us');
    });

    it('should return @c.us for empty input', () => {
      expect(messageSender.formatChatId('')).toBe('@c.us');
    });
  });

  describe('isMediaSizeValid', () => {
    it('should return true for null/undefined media', () => {
      expect(messageSender.isMediaSizeValid(null)).toBe(true);
      expect(messageSender.isMediaSizeValid(undefined)).toBe(true);
    });

    it('should return true for small media', () => {
      const smallBase64 = 'a'.repeat(100);
      expect(messageSender.isMediaSizeValid(smallBase64)).toBe(true);
    });

    it('should return false for media exceeding 16MB', () => {
      // 16MB in base64 is approximately 16 * 1024 * 1024 * 4/3 characters
      const largeBase64 = 'a'.repeat(22 * 1024 * 1024); // ~16.5MB decoded
      expect(messageSender.isMediaSizeValid(largeBase64)).toBe(false);
    });

    it('should return true for media exactly at the limit', () => {
      // 16MB = 16777216 bytes. In base64: ceil(16777216 * 4/3) = 22369622 chars
      // But we need to be just under: 16MB in base64 is 16777216 * 4/3 ≈ 22369621 chars
      const exactBase64 = 'a'.repeat(16 * 1024 * 1024 * 4 / 3 - 1);
      expect(messageSender.isMediaSizeValid(exactBase64)).toBe(true);
    });
  });

  describe('processMessage', () => {
    let mockClient;
    let mockChat;

    beforeEach(() => {
      mockChat = {
        sendStateTyping: jest.fn().mockResolvedValue(undefined),
        clearState: jest.fn().mockResolvedValue(undefined),
      };

      mockClient = {
        sendPresenceAvailable: jest.fn().mockResolvedValue(undefined),
        getChatById: jest.fn().mockResolvedValue(mockChat),
        isRegisteredUser: jest.fn().mockResolvedValue(true),
        sendMessage: jest.fn().mockResolvedValue({
          id: { _serialized: 'wa_msg_123' },
        }),
      };

      getClient.mockReturnValue(mockClient);
      getState.mockReturnValue(CONNECTION_STATES.CONNECTED);
    });

    it('should fail if client is not connected', async () => {
      getState.mockReturnValue(CONNECTION_STATES.DISCONNECTED);

      await messageSender.processMessage({
        clientMessageId: 'msg-1',
        phone: '081234567890',
        type: 'text',
        body: 'Hello',
      });

      expect(queue.handleFailure).toHaveBeenCalledWith('msg-1', 'client_not_connected');
    });

    it('should fail if client is null', async () => {
      getClient.mockReturnValue(null);

      await messageSender.processMessage({
        clientMessageId: 'msg-2',
        phone: '081234567890',
        type: 'text',
        body: 'Hello',
      });

      expect(queue.handleFailure).toHaveBeenCalledWith('msg-2', 'client_not_connected');
    });

    it('should fail if phone number is invalid', async () => {
      await messageSender.processMessage({
        clientMessageId: 'msg-3',
        phone: '',
        type: 'text',
        body: 'Hello',
      });

      expect(queue.handleFailure).toHaveBeenCalledWith('msg-3', 'invalid_phone_number');
    });

    it('should fail with recipient_not_on_whatsapp if not registered', async () => {
      mockClient.isRegisteredUser.mockResolvedValue(false);

      await messageSender.processMessage({
        clientMessageId: 'msg-4',
        phone: '081234567890',
        type: 'text',
        body: 'Hello',
      });

      expect(queue.updateStatus).toHaveBeenCalledWith('msg-4', 'failed', {
        failureReason: 'recipient_not_on_whatsapp',
      });
    });

    it('should send text message successfully', async () => {
      await messageSender.processMessage({
        clientMessageId: 'msg-5',
        phone: '081234567890',
        type: 'text',
        body: 'Hello World',
      });

      expect(mockClient.isRegisteredUser).toHaveBeenCalledWith('6281234567890@c.us');
      expect(mockClient.sendPresenceAvailable).toHaveBeenCalled();
      expect(mockChat.sendStateTyping).toHaveBeenCalled();
      expect(mockClient.sendMessage).toHaveBeenCalledWith('6281234567890@c.us', 'Hello World');
      expect(queue.updateStatus).toHaveBeenCalledWith('msg-5', 'sent', { waMessageId: 'wa_msg_123' });
    });

    it('should fail text message if body is missing', async () => {
      await messageSender.processMessage({
        clientMessageId: 'msg-6',
        phone: '081234567890',
        type: 'text',
        body: null,
      });

      expect(queue.handleFailure).toHaveBeenCalledWith('msg-6', 'missing_message_body');
    });

    it('should send media message successfully', async () => {
      await messageSender.processMessage({
        clientMessageId: 'msg-7',
        phone: '081234567890',
        type: 'media',
        mediaBase64: 'base64data',
        mimeType: 'image/jpeg',
        caption: 'Photo caption',
      });

      expect(mockClient.sendMessage).toHaveBeenCalled();
      expect(queue.updateStatus).toHaveBeenCalledWith('msg-7', 'sent', { waMessageId: 'wa_msg_123' });
    });

    it('should reject media larger than 16MB', async () => {
      const largeMedia = 'a'.repeat(22 * 1024 * 1024);

      await messageSender.processMessage({
        clientMessageId: 'msg-8',
        phone: '081234567890',
        type: 'media',
        mediaBase64: largeMedia,
        mimeType: 'image/jpeg',
        caption: null,
      });

      expect(queue.updateStatus).toHaveBeenCalledWith('msg-8', 'failed', {
        failureReason: 'media_too_large',
      });
      expect(mockClient.sendMessage).not.toHaveBeenCalled();
    });

    it('should fail media message if mediaBase64 is missing', async () => {
      await messageSender.processMessage({
        clientMessageId: 'msg-9',
        phone: '081234567890',
        type: 'media',
        mediaBase64: null,
        mimeType: 'image/jpeg',
        caption: null,
      });

      expect(queue.handleFailure).toHaveBeenCalledWith('msg-9', 'missing_media_data');
    });

    it('should handle send errors gracefully', async () => {
      mockClient.sendMessage.mockRejectedValue(new Error('Network timeout'));

      await messageSender.processMessage({
        clientMessageId: 'msg-10',
        phone: '081234567890',
        type: 'text',
        body: 'Hello',
      });

      expect(queue.handleFailure).toHaveBeenCalledWith('msg-10', 'Network timeout');
    });
  });

  describe('handleMessageAck', () => {
    beforeEach(() => {
      queue._lookup.set('client-msg-1', {
        clientMessageId: 'client-msg-1',
        waMessageId: 'wa_serialized_123',
        status: 'sent',
      });
    });

    it('should update status to delivered on ack=2', () => {
      const msg = {
        fromMe: true,
        id: { _serialized: 'wa_serialized_123' },
      };

      messageSender.handleMessageAck(msg, 2);

      expect(queue.updateStatus).toHaveBeenCalledWith('client-msg-1', 'delivered');
    });

    it('should update status to read on ack=3', () => {
      const msg = {
        fromMe: true,
        id: { _serialized: 'wa_serialized_123' },
      };

      messageSender.handleMessageAck(msg, 3);

      expect(queue.updateStatus).toHaveBeenCalledWith('client-msg-1', 'read');
    });

    it('should update status to read on ack=4 (played)', () => {
      const msg = {
        fromMe: true,
        id: { _serialized: 'wa_serialized_123' },
      };

      messageSender.handleMessageAck(msg, 4);

      expect(queue.updateStatus).toHaveBeenCalledWith('client-msg-1', 'read');
    });

    it('should ignore non-outgoing messages', () => {
      const msg = {
        fromMe: false,
        id: { _serialized: 'wa_serialized_123' },
      };

      messageSender.handleMessageAck(msg, 3);

      expect(queue.updateStatus).not.toHaveBeenCalled();
    });

    it('should ignore messages not in queue', () => {
      const msg = {
        fromMe: true,
        id: { _serialized: 'unknown_id' },
      };

      messageSender.handleMessageAck(msg, 3);

      expect(queue.updateStatus).not.toHaveBeenCalled();
    });

    it('should not update for ack < 2', () => {
      const msg = {
        fromMe: true,
        id: { _serialized: 'wa_serialized_123' },
      };

      messageSender.handleMessageAck(msg, 1);

      expect(queue.updateStatus).not.toHaveBeenCalled();
    });
  });

  describe('start/stop', () => {
    it('should register process listener on start', () => {
      getClient.mockReturnValue({
        on: jest.fn(),
        removeListener: jest.fn(),
      });

      messageSender.start();

      expect(queue.listenerCount('process')).toBe(1);

      // Cleanup
      messageSender.stop();
    });

    it('should remove process listener on stop', () => {
      getClient.mockReturnValue({
        on: jest.fn(),
        removeListener: jest.fn(),
      });

      messageSender.start();
      messageSender.stop();

      expect(queue.listenerCount('process')).toBe(0);
    });

    it('should not double-start', () => {
      getClient.mockReturnValue({
        on: jest.fn(),
        removeListener: jest.fn(),
      });

      messageSender.start();
      messageSender.start(); // second call should be no-op

      expect(queue.listenerCount('process')).toBe(1);

      // Cleanup
      messageSender.stop();
    });
  });
});
