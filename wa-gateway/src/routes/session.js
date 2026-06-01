/**
 * WA Gateway - Session Management Routes
 * POST /api/session/start - Initialize client, generate QR
 * POST /api/session/logout - Destroy session, delete credentials
 *
 * Requirements: 3.1, 4.6, 10.4, 14.4
 */

const { Router } = require('express');
const sessionManager = require('../services/session-manager');
const logger = require('../utils/logger');

const router = Router();

/**
 * POST /api/session/start
 * Initialize a new WhatsApp session and trigger QR code generation.
 * Rejects if already connected (single active session requirement - Req 10.4).
 */
router.post('/start', async (req, res) => {
  try {
    const currentState = sessionManager.getConnectionState();

    // Reject if already connected (single active session)
    if (currentState === 'connected') {
      logger.warn('Session start rejected: already connected');
      return res.status(409).json({
        error: 'already_connected',
        message: 'Session already active',
      });
    }

    const result = await sessionManager.startSession();

    logger.info('Session start initiated', { state: result.state });

    return res.status(200).json({
      state: result.state || 'qr_pending',
      message: 'QR code ready for scanning',
    });
  } catch (err) {
    logger.error('Session start failed', { error: err.message });
    return res.status(500).json({
      error: 'session_start_failed',
      message: err.message || 'Failed to start session',
    });
  }
});

/**
 * POST /api/session/logout
 * Destroy the current session and delete all stored credentials.
 * Requirements: 4.6, 14.4
 */
router.post('/logout', async (req, res) => {
  try {
    const result = await sessionManager.logout();

    logger.info('Session logout completed', { state: result.state });

    return res.status(200).json({
      state: 'disconnected',
      message: 'Session destroyed',
    });
  } catch (err) {
    logger.error('Session logout failed', { error: err.message });
    return res.status(500).json({
      error: 'session_logout_failed',
      message: err.message || 'Failed to destroy session',
    });
  }
});

module.exports = router;
