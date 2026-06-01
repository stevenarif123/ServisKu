/**
 * WA Gateway - Chats Route (Baileys version)
 */

const { Router } = require('express');
const whatsapp = require('../services/whatsapp');
const logger = require('../utils/logger');

const router = Router();

router.get('/chats', async (req, res) => {
  const state = whatsapp.getState();
  if (state !== whatsapp.CONNECTION_STATES.CONNECTED) {
    return res.status(503).json({ error: 'not_connected', message: 'WhatsApp not connected', state });
  }

  const sock = whatsapp.getClient();
  if (!sock) {
    return res.status(503).json({ error: 'not_connected', message: 'Client not available' });
  }

  try {
    const limit = Math.min(Math.max(parseInt(req.query.limit, 10) || 50, 1), 200);
    const offset = Math.max(parseInt(req.query.offset, 10) || 0, 0);
    const search = (req.query.search || '').trim().toLowerCase();

    // Baileys stores chats in memory via store (simplified approach)
    // For now return empty - chats will populate as messages come in
    const chats = [];

    res.json({ chats, total: 0 });
  } catch (err) {
    logger.error('Failed to fetch chats', { error: err.message });
    res.status(500).json({ error: 'fetch_failed', message: 'Failed to retrieve chats' });
  }
});

router.get('/chats/:chatId/messages', async (req, res) => {
  const state = whatsapp.getState();
  if (state !== whatsapp.CONNECTION_STATES.CONNECTED) {
    return res.status(503).json({ error: 'not_connected', message: 'WhatsApp not connected', state });
  }

  try {
    // Baileys doesn't store message history by default
    // Messages are received via events and stored in PHP communication_logs
    res.json({ messages: [] });
  } catch (err) {
    logger.error('Failed to fetch messages', { error: err.message });
    res.status(500).json({ error: 'fetch_failed', message: 'Failed to retrieve messages' });
  }
});

module.exports = router;
