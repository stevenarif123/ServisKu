/**
 * WA Gateway - Message Sender Service (Baileys version)
 * Processes queue items and sends messages via Baileys socket.
 */

const { getClient, getState, CONNECTION_STATES } = require('./whatsapp');
const { normalizePhone } = require('./phone-utils');
const { queue } = require('../utils/queue');
const logger = require('../utils/logger');

const MAX_MEDIA_SIZE_BYTES = 16 * 1024 * 1024;
const TYPING_MIN_MS = 1000;
const TYPING_MAX_MS = 2000;

let processListener = null;
let running = false;

function formatJid(phone) {
  const normalized = normalizePhone(phone);
  return `${normalized}@s.whatsapp.net`;
}

function isMediaSizeValid(mediaBase64) {
  if (!mediaBase64) return true;
  const sizeBytes = Math.ceil((mediaBase64.length * 3) / 4);
  return sizeBytes <= MAX_MEDIA_SIZE_BYTES;
}

async function simulateTyping(sock, jid) {
  try {
    await sock.presenceSubscribe(jid);
    await sock.sendPresenceUpdate('composing', jid);
    const delay = TYPING_MIN_MS + Math.random() * (TYPING_MAX_MS - TYPING_MIN_MS);
    await new Promise((resolve) => setTimeout(resolve, delay));
    await sock.sendPresenceUpdate('paused', jid);
  } catch (err) {
    logger.debug('Typing indicator error (non-fatal)', { jid, error: err.message });
  }
}

async function processMessage(entry) {
  const { clientMessageId, phone, type, body, mediaBase64, mimeType, caption } = entry;

  const sock = getClient();
  const currentState = getState();

  if (!sock || currentState !== CONNECTION_STATES.CONNECTED) {
    logger.warn('Cannot send: client not connected', { clientMessageId, state: currentState });
    queue.handleFailure(clientMessageId, 'client_not_connected');
    return;
  }

  let attempted = false;
  const normalized = normalizePhone(phone);
  if (!normalized) {
    logger.warn('Invalid phone number', { clientMessageId, phone });
    queue.handleFailure(clientMessageId, 'invalid_phone_number');
    return;
  }

  const jid = `${normalized}@s.whatsapp.net`;

  try {
    // Check if number is on WhatsApp
    const [result] = await sock.onWhatsApp(normalized);
    if (!result || !result.exists) {
      logger.warn('Recipient not on WhatsApp', { clientMessageId, jid });
      queue.updateStatus(clientMessageId, 'failed', { failureReason: 'recipient_not_on_whatsapp' });
      return;
    }

    // Handle media messages
    if (type === 'media' || type === 'image' || type === 'document' || type === 'audio' || type === 'video') {
      if (!isMediaSizeValid(mediaBase64)) {
        queue.updateStatus(clientMessageId, 'failed', { failureReason: 'media_too_large' });
        return;
      }
      if (!mediaBase64 || !mimeType) {
        queue.handleFailure(clientMessageId, 'missing_media_data');
        return;
      }

      await simulateTyping(sock, jid);

      const buffer = Buffer.from(mediaBase64, 'base64');
      let msgContent = {};

      if (mimeType.startsWith('image/')) {
        msgContent = { image: buffer, caption: caption || undefined, mimetype: mimeType };
      } else if (mimeType.startsWith('video/')) {
        msgContent = { video: buffer, caption: caption || undefined, mimetype: mimeType };
      } else if (mimeType.startsWith('audio/')) {
        msgContent = { audio: buffer, mimetype: mimeType, ptt: mimeType === 'audio/ogg' };
      } else {
        msgContent = { document: buffer, mimetype: mimeType, fileName: 'file', caption: caption || undefined };
      }

      attempted = true;
      const sent = await sock.sendMessage(jid, msgContent);
      const waMessageId = sent?.key?.id || null;
      logger.info('Media message sent', { clientMessageId, waMessageId, jid });
      queue.updateStatus(clientMessageId, waMessageId ? 'sent' : 'uncertain', { waMessageId });

    } else {
      // Text message
      if (!body) {
        queue.handleFailure(clientMessageId, 'missing_message_body');
        return;
      }

      await simulateTyping(sock, jid);

      attempted = true;
      const sent = await sock.sendMessage(jid, { text: body });
      const waMessageId = sent?.key?.id || null;
      logger.info('Text message sent', { clientMessageId, waMessageId, jid });
      queue.updateStatus(clientMessageId, waMessageId ? 'sent' : 'uncertain', { waMessageId });
    }
  } catch (err) {
    logger.error('Failed to send message', { clientMessageId, jid, error: err.message });
    if (attempted) queue.updateStatus(clientMessageId,'uncertain',{failureReason:'missing_ack'});
    else queue.handleFailure(clientMessageId, 'preflight_error');
  }
}

function start() {
  if (running) return;
  running = true;

  processListener = (entry) => {
    processMessage(entry).catch((err) => {
      logger.error('Unhandled error in processMessage', { error: err.message });
    });
  };
  queue.on('process', processListener);
  logger.info('Message sender service started (Baileys)');
}

function stop() {
  if (!running) return;
  running = false;
  if (processListener) {
    queue.removeListener('process', processListener);
    processListener = null;
  }
  logger.info('Message sender service stopped');
}

module.exports = { start, stop, formatJid, isMediaSizeValid, processMessage };
