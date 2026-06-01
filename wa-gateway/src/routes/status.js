/**
 * WA Gateway - Status Route
 * GET /api/status - Returns connection state, account info, queue stats, uptime.
 *
 * Requirements: 5.1
 */

const { Router } = require('express');
const whatsapp = require('../services/whatsapp');
const { getPendingCount } = require('../utils/queue');
const config = require('../config');

const router = Router();

/**
 * GET /api/status
 * Returns the current WhatsApp connection status, account info,
 * queue statistics, and gateway uptime.
 */
router.get('/status', (req, res) => {
  const state = whatsapp.getState();
  const stateChangedAt = whatsapp.getStateChangedAt();
  const accountInfo = whatsapp.getAccountInfo();

  const account = accountInfo
    ? {
        phone: accountInfo.phone || null,
        name: accountInfo.name || null,
        profilePicUrl: accountInfo.profilePicUrl || null,
      }
    : null;

  const queue = {
    pending: getPendingCount(),
    maxSize: config.queueMaxSize,
  };

  const uptime = Math.floor(process.uptime());

  res.json({
    state,
    stateChangedAt,
    account,
    queue,
    uptime,
  });
});

module.exports = router;
