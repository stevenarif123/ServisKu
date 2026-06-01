/**
 * WA Gateway - Contacts Route (Baileys version)
 */

const { Router } = require('express');
const whatsapp = require('../services/whatsapp');
const logger = require('../utils/logger');

const router = Router();

router.get('/contacts', async (req, res) => {
  const state = whatsapp.getState();
  if (state !== whatsapp.CONNECTION_STATES.CONNECTED) {
    return res.status(503).json({ error: 'not_connected', message: 'WhatsApp not connected', state });
  }

  try {
    // Baileys doesn't have a direct getContacts() like whatsapp-web.js
    // Contacts are discovered as messages come in
    res.json({ contacts: [] });
  } catch (err) {
    logger.error('Failed to fetch contacts', { error: err.message });
    res.status(500).json({ error: 'fetch_failed', message: 'Failed to retrieve contacts' });
  }
});

module.exports = router;
