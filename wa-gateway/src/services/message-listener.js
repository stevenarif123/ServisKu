/**
 * WA Gateway - Message Listener & Webhook Dispatcher (Baileys version)
 * Listens for incoming messages and forwards to PHP webhook.
 */

const http = require('http');
const https = require('https');
const { URL } = require('url');
const config = require('../config');
const logger = require('../utils/logger');
const { emitter, getClient } = require('./whatsapp');
const { downloadMediaMessage } = require('@whiskeysockets/baileys');

let isListening = false;
let messageHandler = null;
let MAX_RETRIES = 3;
let RETRY_DELAY_MS = 5000;

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

function postToWebhook(payload) {
  return new Promise((resolve, reject) => {
    let parsedUrl;
    try {
      parsedUrl = new URL(config.phpWebhookUrl);
    } catch (err) {
      return reject(new Error(`Invalid webhook URL: ${config.phpWebhookUrl}`));
    }

    const data = JSON.stringify(payload);
    const transport = parsedUrl.protocol === 'https:' ? https : http;

    const options = {
      hostname: parsedUrl.hostname,
      port: parsedUrl.port || (parsedUrl.protocol === 'https:' ? 443 : 80),
      path: parsedUrl.pathname + parsedUrl.search,
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Content-Length': Buffer.byteLength(data),
        'Authorization': `Bearer ${config.authToken}`,
      },
      timeout: 10000,
    };

    const req = transport.request(options, (res) => {
      let body = '';
      res.on('data', (chunk) => { body += chunk; });
      res.on('end', () => resolve({ statusCode: res.statusCode, body }));
    });

    req.on('error', reject);
    req.on('timeout', () => { req.destroy(); reject(new Error('Webhook timeout')); });
    req.write(data);
    req.end();
  });
}

async function dispatchWithRetry(payload) {
  for (let attempt = 1; attempt <= MAX_RETRIES; attempt++) {
    try {
      const result = await postToWebhook(payload);
      if (result.statusCode >= 200 && result.statusCode < 300) {
        logger.info('Webhook delivered', { messageId: payload.id, attempt });
        return true;
      }
      logger.warn('Webhook non-success', { statusCode: result.statusCode, attempt });
    } catch (err) {
      logger.warn('Webhook failed', { error: err.message, attempt });
    }
    if (attempt < MAX_RETRIES) await sleep(RETRY_DELAY_MS);
  }
  logger.error('Webhook failed after all retries', { messageId: payload.id });
  return false;
}

async function onMessage(msg) {
  // Extract message content from Baileys format
  const messageContent = msg.message;
  if (!messageContent) return;

  const from = msg.key.remoteJid;
  if (msg.key.fromMe || !msg.key.id || !/^\d+@s\.whatsapp\.net$/.test(from)) return;
  const body = messageContent.conversation
    || messageContent.extendedTextMessage?.text
    || messageContent.imageMessage?.caption
    || messageContent.videoMessage?.caption
    || '';

  const hasMedia = !!(messageContent.imageMessage || messageContent.videoMessage
    || messageContent.audioMessage || messageContent.documentMessage);

  let mediaData = null;
  if (hasMedia) {
    try {
      const buffer = await downloadMediaMessage(msg, 'buffer', {});
      const mimetype = messageContent.imageMessage?.mimetype
        || messageContent.videoMessage?.mimetype
        || messageContent.audioMessage?.mimetype
        || messageContent.documentMessage?.mimetype
        || 'application/octet-stream';

      mediaData = {
        mimetype,
        data: buffer.toString('base64'),
        filename: messageContent.documentMessage?.fileName || null,
      };
    } catch (err) {
      logger.warn('Failed to download media', { error: err.message });
    }
  }

  const payload = {
    id: msg.key.id,
    from,
    chatId: from,
    body,
    type: hasMedia ? 'media' : 'chat',
    timestamp: Number(msg.messageTimestamp),
    fromMe: false,
    hasMedia,
    mediaData,
    contact: msg.pushName || null,
  };

  return dispatchWithRetry(payload);
}

function start() {
  if (isListening) return;

  messageHandler = onMessage;
  emitter.on('message', messageHandler);
  isListening = true;
  logger.info('Message listener started (Baileys)', { webhookUrl: config.phpWebhookUrl });
}

function stop() {
  if (!isListening) return;
  emitter.removeListener('message', messageHandler);
  messageHandler = null;
  isListening = false;
  logger.info('Message listener stopped');
}

module.exports = { start, stop, onMessage, dispatchWithRetry, postToWebhook };
