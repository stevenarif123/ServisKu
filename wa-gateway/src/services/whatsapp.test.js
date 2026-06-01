/**
 * Unit tests for WhatsApp client wrapper (singleton)
 */

// Mock whatsapp-web.js before requiring the module
const mockOn = jest.fn();
const mockInitialize = jest.fn().mockResolvedValue(undefined);
const mockDestroy = jest.fn().mockResolvedValue(undefined);
const mockRemoveAllListeners = jest.fn();
const mockGetProfilePicUrl = jest.fn().mockResolvedValue('https://pic.url/photo.jpg');

const mockClientInstance = {
  on: mockOn,
  initialize: mockInitialize,
  destroy: mockDestroy,
  removeAllListeners: mockRemoveAllListeners,
  getProfilePicUrl: mockGetProfilePicUrl,
  info: {
    wid: { user: '6281234567890', _serialized: '6281234567890@c.us' },
    pushname: 'Bengkel ServisKu',
    platform: 'smbi',
  },
};

jest.mock('whatsapp-web.js', () => ({
  Client: jest.fn(() => mockClientInstance),
  LocalAuth: jest.fn((opts) => ({ type: 'LocalAuth', ...opts })),
}));

jest.mock('../config', () => ({
  sessionsPath: '/tmp/test-sessions',
}));

jest.mock('../utils/logger', () => ({
  info: jest.fn(),
  warn: jest.fn(),
  error: jest.fn(),
  debug: jest.fn(),
}));

// Fresh module for each test
let whatsapp;

beforeEach(() => {
  jest.clearAllMocks();
  // Re-require to reset singleton state
  jest.resetModules();

  // Re-apply mocks after resetModules
  jest.mock('whatsapp-web.js', () => ({
    Client: jest.fn(() => mockClientInstance),
    LocalAuth: jest.fn((opts) => ({ type: 'LocalAuth', ...opts })),
  }));
  jest.mock('../config', () => ({
    sessionsPath: '/tmp/test-sessions',
  }));
  jest.mock('../utils/logger', () => ({
    info: jest.fn(),
    warn: jest.fn(),
    error: jest.fn(),
    debug: jest.fn(),
  }));

  whatsapp = require('./whatsapp');
});

describe('WhatsApp Client Wrapper', () => {
  describe('CONNECTION_STATES', () => {
    it('should define all valid connection states', () => {
      expect(whatsapp.CONNECTION_STATES).toEqual({
        DISCONNECTED: 'disconnected',
        QR_PENDING: 'qr_pending',
        AUTHENTICATING: 'authenticating',
        CONNECTED: 'connected',
        RECONNECTING: 'reconnecting',
        BANNED: 'banned',
      });
    });
  });

  describe('getState()', () => {
    it('should return disconnected as initial state', () => {
      expect(whatsapp.getState()).toBe('disconnected');
    });
  });

  describe('getStateChangedAt()', () => {
    it('should return a valid ISO timestamp', () => {
      const ts = whatsapp.getStateChangedAt();
      expect(new Date(ts).toISOString()).toBe(ts);
    });
  });

  describe('getClient()', () => {
    it('should return null before initialization', () => {
      expect(whatsapp.getClient()).toBeNull();
    });
  });

  describe('getAccountInfo()', () => {
    it('should return null before connection', () => {
      expect(whatsapp.getAccountInfo()).toBeNull();
    });
  });

  describe('setState()', () => {
    it('should transition state and emit event', () => {
      const listener = jest.fn();
      whatsapp.emitter.on('state_changed', listener);

      whatsapp.setState('qr_pending');

      expect(whatsapp.getState()).toBe('qr_pending');
      expect(listener).toHaveBeenCalledWith(
        expect.objectContaining({
          oldState: 'disconnected',
          newState: 'qr_pending',
        })
      );
    });

    it('should not emit if state is the same', () => {
      const listener = jest.fn();
      whatsapp.emitter.on('state_changed', listener);

      whatsapp.setState('disconnected'); // same as initial

      expect(listener).not.toHaveBeenCalled();
    });

    it('should update stateChangedAt on transition', () => {
      const before = whatsapp.getStateChangedAt();
      // Small delay to ensure timestamp differs
      whatsapp.setState('connected');
      const after = whatsapp.getStateChangedAt();

      expect(new Date(after).getTime()).toBeGreaterThanOrEqual(new Date(before).getTime());
    });
  });

  describe('createClient()', () => {
    it('should create a whatsapp-web.js Client with LocalAuth', () => {
      const { Client, LocalAuth } = require('whatsapp-web.js');

      whatsapp.createClient();

      expect(Client).toHaveBeenCalledWith(
        expect.objectContaining({
          authStrategy: expect.objectContaining({ type: 'LocalAuth', dataPath: '/tmp/test-sessions' }),
          puppeteer: expect.objectContaining({ headless: true }),
        })
      );
    });

    it('should register event handlers on the client', () => {
      whatsapp.createClient();

      const registeredEvents = mockOn.mock.calls.map((call) => call[0]);
      expect(registeredEvents).toContain('qr');
      expect(registeredEvents).toContain('authenticated');
      expect(registeredEvents).toContain('auth_failure');
      expect(registeredEvents).toContain('ready');
      expect(registeredEvents).toContain('disconnected');
      expect(registeredEvents).toContain('change_state');
    });

    it('should return the client instance', () => {
      const result = whatsapp.createClient();
      expect(result).toBe(mockClientInstance);
      expect(whatsapp.getClient()).toBe(mockClientInstance);
    });
  });

  describe('initialize()', () => {
    it('should create client and call client.initialize()', async () => {
      await whatsapp.initialize();

      expect(whatsapp.getClient()).toBe(mockClientInstance);
      expect(mockInitialize).toHaveBeenCalledTimes(1);
    });

    it('should not re-initialize if already initialized', async () => {
      await whatsapp.initialize();
      await whatsapp.initialize();

      expect(mockInitialize).toHaveBeenCalledTimes(1);
    });

    it('should reset isInitialized on failure', async () => {
      mockInitialize.mockRejectedValueOnce(new Error('Browser failed'));

      await expect(whatsapp.initialize()).rejects.toThrow('Browser failed');
      expect(whatsapp.getState()).toBe('disconnected');
    });
  });

  describe('destroy()', () => {
    it('should destroy client and reset state', async () => {
      await whatsapp.initialize();
      await whatsapp.destroy();

      expect(mockDestroy).toHaveBeenCalledTimes(1);
      expect(mockRemoveAllListeners).toHaveBeenCalled();
      expect(whatsapp.getClient()).toBeNull();
      expect(whatsapp.getState()).toBe('disconnected');
      expect(whatsapp.getAccountInfo()).toBeNull();
    });

    it('should handle destroy when no client exists', async () => {
      await whatsapp.destroy(); // should not throw
      expect(whatsapp.getState()).toBe('disconnected');
    });

    it('should emit destroyed event', async () => {
      const listener = jest.fn();
      whatsapp.emitter.on('destroyed', listener);

      await whatsapp.initialize();
      await whatsapp.destroy();

      expect(listener).toHaveBeenCalled();
    });
  });

  describe('emitter', () => {
    it('should be an EventEmitter instance', () => {
      expect(whatsapp.emitter).toBeDefined();
      expect(typeof whatsapp.emitter.on).toBe('function');
      expect(typeof whatsapp.emitter.emit).toBe('function');
    });
  });
});
