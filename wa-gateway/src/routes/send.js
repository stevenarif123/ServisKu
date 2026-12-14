/**
 * WA Gateway - Send Routes
 * POST /api/send/text - Send text message
 * POST /api/send/media - Send media message
 * GET /api/send/status/:clientMessageId - Check message status
 *
 * Requirements: 6.1, 6.2, 6.6, 7.1, 7.3, 13.1, 13.2, 13.3
 */

const { Router } = require('express');
const { enqueue, getStatus } = require('../utils/queue');
const { getState, CONNECTION_STATES } = require('../services/whatsapp');
const { isValidPhone } = require('../services/phone-utils');
const logger = require('../utils/logger');

const router = Router();

// Maximum media size: 16MB in bytes
const MAX_MEDIA_SIZE_BYTES = 16 * 1024 * 1024;

/**
 * Check if the account is banned. Returns error response if banned.
 * @param {object} res - Express response object
 * @returns {boolean} true if banned (response already sent), false otherwise
 */
function checkBanned(res) {
  const state = getState();
  if (state === CONNECTION_STATES.BANNED) {
    res.status(423).json({
      error: 'account_banned',
      message: 'Account is banned',
    });
    return true;
  }
  return false;
}

/**
 * Check if the queue is full. Returns error response if full.
 * @param {object} res - Express response object
 * @returns {boolean} true if full (response already sent), false otherwise
 */
function checkQueueFull(res) {
  // Attempt to detect queue full by trying enqueue - but we check preemptively
  // by using the queue module's internal state. Since enqueue returns null when full,
  // we handle it after the enqueue call instead.
  return false;
}

/**
 * POST /api/send/text
 * Send a text message to a phone number.
 *
 * Body: { phone, message, clientMessageId }
 * Response 202: { status: "queued", clientMessageId, waMessageId: null, queuePosition }
 * Response 400: validation error
 * Response 423: account banned
 * Response 503: queue full
 */
router.post('/send/text', (req, res) => {
  // Check banned state
  if (checkBanned(res)) return;

  const { phone, message, clientMessageId } = req.body;

  // Validate required fields
  if (!phone || !message || !clientMessageId) {
    const missing = [];
    if (!phone) missing.push('phone');
    if (!message) missing.push('message');
    if (!clientMessageId) missing.push('clientMessageId');

    return res.status(400).json({
      error: 'validation_error',
      message: `Missing required fields: ${missing.join(', ')}`,
    });
  }

  // Validate phone format
  if (!isValidPhone(phone)) {
    return res.status(400).json({
      error: 'invalid_phone',
      message: 'Phone number is not a valid Indonesian mobile number',
    });
  }

  // Enqueue the message
  const result = enqueue({
    clientMessageId,
    phone,
    type: 'text',
    body: message,
  });

  // Queue full
  if (result?.conflict) return res.status(409).json({error:'id_conflict'});
  if (result === null) {
    return res.status(503).json({
      error: 'queue_full',
      message: 'Message queue is full',
    });
  }

  // Idempotency: return existing result if duplicate
  if (result.duplicate) {
    logger.info('Idempotent send/text request', { clientMessageId });
  }

  res.status(202).json({
    status: result.status,
    clientMessageId: result.clientMessageId,
    waMessageId: null,
    queuePosition: result.queuePosition,
  });
});

/**
 * POST /api/send/media
 * Send a media message to a phone number.
 *
 * Body: { phone, mediaBase64, mimeType, caption, clientMessageId }
 * Response 202: { status: "queued", clientMessageId, waMessageId: null, queuePosition }
 * Response 400: validation error
 * Response 413: media too large
 * Response 423: account banned
 * Response 503: queue full
 */
router.post('/send/media', (req, res) => {
  // Check banned state
  if (checkBanned(res)) return;

  const { phone, mediaBase64, mimeType, clientMessageId, caption } = req.body;

  // Validate required fields
  if (!phone || !mediaBase64 || !mimeType || !clientMessageId) {
    const missing = [];
    if (!phone) missing.push('phone');
    if (!mediaBase64) missing.push('mediaBase64');
    if (!mimeType) missing.push('mimeType');
    if (!clientMessageId) missing.push('clientMessageId');

    return res.status(400).json({
      error: 'validation_error',
      message: `Missing required fields: ${missing.join(', ')}`,
    });
  }

  // Validate phone format
  if (!isValidPhone(phone)) {
    return res.status(400).json({
      error: 'invalid_phone',
      message: 'Phone number is not a valid Indonesian mobile number',
    });
  }

  // Validate media size (base64 is ~4/3 of original size)
  const mediaSizeBytes = Buffer.byteLength(mediaBase64, 'base64');
  if (mediaSizeBytes > MAX_MEDIA_SIZE_BYTES) {
    return res.status(413).json({
      error: 'media_too_large',
      message: 'Media exceeds 16MB limit',
    });
  }

  // Enqueue the message
  const result = enqueue({
    clientMessageId,
    phone,
    type: 'media',
    mediaBase64,
    mimeType,
    caption: caption || null,
  });

  // Queue full
  if (result?.conflict) return res.status(409).json({error:'id_conflict'});
  if (result === null) {
    return res.status(503).json({
      error: 'queue_full',
      message: 'Message queue is full',
    });
  }

  // Idempotency: return existing result if duplicate
  if (result.duplicate) {
    logger.info('Idempotent send/media request', { clientMessageId });
  }

  res.status(202).json({
    status: result.status,
    clientMessageId: result.clientMessageId,
    waMessageId: null,
    queuePosition: result.queuePosition,
  });
});

/**
 * GET /api/send/status/:clientMessageId
 * Check the delivery status of a previously sent message.
 *
 * Response 200: { clientMessageId, status, waMessageId, failureReason, updatedAt }
 * Response 404: message not found
 */
router.get('/send/status/:clientMessageId', (req, res) => {
  const { clientMessageId } = req.params;

  const status = getStatus(clientMessageId);

  if (!status) {
    return res.status(404).json({
      error: 'not_found',
      message: 'Message not found',
    });
  }

  res.json({
    clientMessageId: status.clientMessageId,
    status: status.status,
    waMessageId: status.waMessageId || null,
    failureReason: status.failureReason || null,
    retryCount: status.retryCount || 0,
    updatedAt: status.updatedAt,
  });
});

module.exports = router;
