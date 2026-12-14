/**
 * Unit tests for GET /api/qr route
 */

const express = require('express');
const request = require('supertest');

// Mock session-manager before requiring the route
jest.mock('../services/session-manager', () => ({
  getConnectionState: jest.fn(),
  getQrDataUri: jest.fn(),
  getQrRaw: jest.fn(),
  getCachedPairingCode: jest.fn(),
}));

const sessionManager = require('../services/session-manager');
jest.mock('../services/whatsapp',()=>({emitter:{once:(_name,fn)=>fn(),removeListener:jest.fn()}}));
const qrRouter = require('./qr');

// Create a minimal Express app for testing
function createApp() {
  const app = express();
  app.use('/api/qr', qrRouter);
  return app;
}

describe('GET /api/qr', () => {
  let app;

  beforeEach(() => {
    app = createApp();
    jest.clearAllMocks();
  });

  describe('when state is qr_pending with QR available', () => {
    it('should return 200 with QR data', async () => {
      sessionManager.getConnectionState.mockReturnValue('qr_pending');
      sessionManager.getQrDataUri.mockReturnValue('data:image/png;base64,abc123');
      sessionManager.getQrRaw.mockReturnValue('2@abc123xyz');
      sessionManager.getCachedPairingCode.mockReturnValue('ABCD1234');

      const res = await request(app).get('/api/qr');

      expect(res.status).toBe(200);
      expect(res.body).toEqual({
        qr: 'data:image/png;base64,abc123',
        qrRaw: '2@abc123xyz',
        expiresIn: 30,
        pairingCode: 'ABCD1234',
      });
    });

    it('should return pairingCode as null when not available', async () => {
      sessionManager.getConnectionState.mockReturnValue('qr_pending');
      sessionManager.getQrDataUri.mockReturnValue('data:image/png;base64,abc123');
      sessionManager.getQrRaw.mockReturnValue('2@abc123xyz');
      sessionManager.getCachedPairingCode.mockReturnValue(null);

      const res = await request(app).get('/api/qr');

      expect(res.status).toBe(200);
      expect(res.body.pairingCode).toBeNull();
    });
  });

  describe('when state is qr_pending but QR not yet generated', () => {
    it('should return 404 when both qrDataUri and qrRaw are null', async () => {
      sessionManager.getConnectionState.mockReturnValue('qr_pending');
      sessionManager.getQrDataUri.mockReturnValue(null);
      sessionManager.getQrRaw.mockReturnValue(null);
      sessionManager.getCachedPairingCode.mockReturnValue(null);

      const res = await request(app).get('/api/qr');

      expect(res.status).toBe(404);
      expect(res.body).toEqual({
        error: 'qr_not_ready',
        message: 'QR code belum tersedia. Coba lagi dalam beberapa detik.',
      });
    });
  });

  describe('when state is connected', () => {
    it('should return 409 already_connected', async () => {
      sessionManager.getConnectionState.mockReturnValue('connected');

      const res = await request(app).get('/api/qr');

      expect(res.status).toBe(409);
      expect(res.body).toEqual({
        error: 'already_connected',
        message: 'Session already active',
      });
    });
  });

  describe('when state is disconnected', () => {
    it('should return 404 qr_not_ready', async () => {
      sessionManager.getConnectionState.mockReturnValue('disconnected');

      const res = await request(app).get('/api/qr');

      expect(res.status).toBe(404);
      expect(res.body).toEqual({
        error: 'qr_not_ready',
        message: 'QR code belum tersedia. Coba lagi dalam beberapa detik.',
      });
    });
  });

  describe('when state is authenticating', () => {
    it('should return 404 qr_not_ready', async () => {
      sessionManager.getConnectionState.mockReturnValue('authenticating');

      const res = await request(app).get('/api/qr');

      expect(res.status).toBe(404);
      expect(res.body).toEqual({
        error: 'qr_not_ready',
        message: 'QR code belum tersedia. Coba lagi dalam beberapa detik.',
      });
    });
  });

  describe('when state is reconnecting', () => {
    it('should return 404 qr_not_ready', async () => {
      sessionManager.getConnectionState.mockReturnValue('reconnecting');

      const res = await request(app).get('/api/qr');

      expect(res.status).toBe(404);
      expect(res.body).toEqual({
        error: 'qr_not_ready',
        message: 'QR code belum tersedia. Coba lagi dalam beberapa detik.',
      });
    });
  });

  describe('when state is banned', () => {
    it('should return 404 qr_not_ready', async () => {
      sessionManager.getConnectionState.mockReturnValue('banned');

      const res = await request(app).get('/api/qr');

      expect(res.status).toBe(404);
      expect(res.body).toEqual({
        error: 'qr_not_ready',
        message: 'QR code belum tersedia. Coba lagi dalam beberapa detik.',
      });
    });
  });
});
