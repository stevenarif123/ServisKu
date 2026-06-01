/**
 * Unit tests for GET /api/status route
 */

const express = require('express');
const request = require('supertest');

// Mock dependencies before requiring the route
jest.mock('../services/whatsapp', () => ({
  getState: jest.fn(),
  getStateChangedAt: jest.fn(),
  getAccountInfo: jest.fn(),
}));

jest.mock('../utils/queue', () => ({
  getPendingCount: jest.fn(),
}));

jest.mock('../config', () => ({
  queueMaxSize: 1000,
}));

const whatsapp = require('../services/whatsapp');
const { getPendingCount } = require('../utils/queue');
const statusRouter = require('./status');

// Create a minimal Express app for testing
function createApp() {
  const app = express();
  app.use('/api', statusRouter);
  return app;
}

describe('GET /api/status', () => {
  let app;

  beforeEach(() => {
    app = createApp();
    jest.clearAllMocks();
  });

  it('should return full status when connected with account info', async () => {
    whatsapp.getState.mockReturnValue('connected');
    whatsapp.getStateChangedAt.mockReturnValue('2025-01-01T10:00:00Z');
    whatsapp.getAccountInfo.mockReturnValue({
      phone: '6281234567890',
      name: 'Bengkel ServisKu',
      profilePicUrl: 'https://example.com/pic.jpg',
    });
    getPendingCount.mockReturnValue(3);

    const res = await request(app).get('/api/status');

    expect(res.status).toBe(200);
    expect(res.body).toMatchObject({
      state: 'connected',
      stateChangedAt: '2025-01-01T10:00:00Z',
      account: {
        phone: '6281234567890',
        name: 'Bengkel ServisKu',
        profilePicUrl: 'https://example.com/pic.jpg',
      },
      queue: {
        pending: 3,
        maxSize: 1000,
      },
    });
    expect(typeof res.body.uptime).toBe('number');
    expect(res.body.uptime).toBeGreaterThanOrEqual(0);
  });

  it('should return null account when disconnected', async () => {
    whatsapp.getState.mockReturnValue('disconnected');
    whatsapp.getStateChangedAt.mockReturnValue('2025-01-01T09:00:00Z');
    whatsapp.getAccountInfo.mockReturnValue(null);
    getPendingCount.mockReturnValue(0);

    const res = await request(app).get('/api/status');

    expect(res.status).toBe(200);
    expect(res.body.state).toBe('disconnected');
    expect(res.body.account).toBeNull();
    expect(res.body.queue.pending).toBe(0);
  });

  it('should return integer uptime in seconds', async () => {
    whatsapp.getState.mockReturnValue('qr_pending');
    whatsapp.getStateChangedAt.mockReturnValue('2025-01-01T10:00:00Z');
    whatsapp.getAccountInfo.mockReturnValue(null);
    getPendingCount.mockReturnValue(0);

    const res = await request(app).get('/api/status');

    expect(res.status).toBe(200);
    expect(Number.isInteger(res.body.uptime)).toBe(true);
  });

  it('should handle account info with missing optional fields', async () => {
    whatsapp.getState.mockReturnValue('connected');
    whatsapp.getStateChangedAt.mockReturnValue('2025-01-01T10:00:00Z');
    whatsapp.getAccountInfo.mockReturnValue({
      phone: '6281234567890',
      name: null,
      profilePicUrl: null,
    });
    getPendingCount.mockReturnValue(5);

    const res = await request(app).get('/api/status');

    expect(res.status).toBe(200);
    expect(res.body.account).toEqual({
      phone: '6281234567890',
      name: null,
      profilePicUrl: null,
    });
  });
});
