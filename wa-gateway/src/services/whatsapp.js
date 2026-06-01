/**
 * WA Gateway - WhatsApp Client Wrapper (Baileys - Lightweight)
 * Uses @whiskeysockets/baileys instead of whatsapp-web.js
 * NO Chromium/Puppeteer required - pure WebSocket connection.
 */

const { default: makeWASocket, useMultiFileAuthState, DisconnectReason, fetchLatestBaileysVersion, makeCacheableSignalKeyStore } = require('@whiskeysockets/baileys');
const { EventEmitter } = require('events');
const pino = require('pino');
const config = require('../config');
const logger = require('../utils/logger');

const CONNECTION_STATES = {
  DISCONNECTED: 'disconnected',
  QR_PENDING: 'qr_pending',
  AUTHENTICATING: 'authenticating',
  CONNECTED: 'connected',
  RECONNECTING: 'reconnecting',
  BANNED: 'banned',
};

// Singleton state
let sock = null;
let state = CONNECTION_STATES.DISCONNECTED;
let stateChangedAt = new Date().toISOString();
let accountInfo = null;
let isInitialized = false;
let authState = null;
let saveCreds = null;

const emitter = new EventEmitter();

function setState(newState, meta = {}) {
  const oldState = state;
  if (oldState === newState) return;
  state = newState;
  stateChangedAt = new Date().toISOString();
  logger.info(`State transition: ${oldState} → ${newState}`, { oldState, newState, ...meta });
  emitter.emit('state_changed', { oldState, newState, changedAt: stateChangedAt, ...meta });
}

async function initialize() {
  if (isInitialized && sock) {
    logger.warn('Client already initialized, skipping');
    return;
  }

  logger.info('Initializing Baileys WhatsApp client...');

  try {
    // Load auth state from .sessions directory
    const { state: authStateLoaded, saveCreds: saveCredsFunc } = await useMultiFileAuthState(config.sessionsPath);
    authState = authStateLoaded;
    saveCreds = saveCredsFunc;

    const { version } = await fetchLatestBaileysVersion();
    logger.info('Using Baileys version', { version });

    // Create socket connection (silent pino logger to avoid noise)
    sock = makeWASocket({
      version,
      auth: {
        creds: authState.creds,
        keys: makeCacheableSignalKeyStore(authState.keys, pino({ level: 'silent' })),
      },
      printQRInTerminal: false,
      logger: pino({ level: 'silent' }),
      browser: ['ServisKu', 'Chrome', '120.0.0'],
      connectTimeoutMs: 60000,
      defaultQueryTimeoutMs: 60000,
    });

    isInitialized = true;

    // Handle connection updates
    sock.ev.on('connection.update', (update) => {
      const { connection, lastDisconnect, qr } = update;

      if (qr) {
        logger.info('QR code received from Baileys');
        setState(CONNECTION_STATES.QR_PENDING);
        emitter.emit('qr', qr);
      }

      if (connection === 'close') {
        const statusCode = lastDisconnect?.error?.output?.statusCode;
        const reason = lastDisconnect?.error?.message || 'unknown';

        logger.warn('Connection closed', { statusCode, reason });

        if (statusCode === DisconnectReason.loggedOut || statusCode === 401) {
          setState(CONNECTION_STATES.DISCONNECTED, { reason: 'logged_out' });
          emitter.emit('disconnected', 'LOGOUT');
        } else if (statusCode === 403 || statusCode === 405) {
          setState(CONNECTION_STATES.BANNED, { reason });
          emitter.emit('disconnected', 'BANNED');
        } else {
          setState(CONNECTION_STATES.RECONNECTING, { reason });
          emitter.emit('disconnected', reason);
        }

        // Reset
        sock = null;
        isInitialized = false;
      }

      if (connection === 'open') {
        logger.info('Connection opened successfully');
        setState(CONNECTION_STATES.CONNECTED);

        // Get account info
        if (sock?.user) {
          accountInfo = {
            phone: sock.user.id.split(':')[0].split('@')[0],
            name: sock.user.name || null,
            profilePicUrl: null,
          };
          logger.info('Account info', { phone: accountInfo.phone, name: accountInfo.name });
        }

        emitter.emit('ready', accountInfo);
      }
    });

    // Save credentials on update
    sock.ev.on('creds.update', saveCreds);

    // Handle incoming messages
    sock.ev.on('messages.upsert', (m) => {
      if (m.type === 'notify') {
        for (const msg of m.messages) {
          if (!msg.key.fromMe) {
            emitter.emit('message', msg);
          }
        }
      }
    });

    // Handle message status updates (ACK)
    sock.ev.on('messages.update', (updates) => {
      for (const update of updates) {
        if (update.update?.status) {
          emitter.emit('message_ack', update.key, update.update.status);
        }
      }
    });

  } catch (err) {
    isInitialized = false;
    logger.error('Failed to initialize Baileys client', { error: err.message });
    setState(CONNECTION_STATES.DISCONNECTED, { error: err.message });
    throw err;
  }
}

async function destroy() {
  if (sock) {
    logger.info('Destroying Baileys client...');
    try {
      await sock.logout();
    } catch (err) {
      logger.warn('Error during logout', { error: err.message });
    }
    try {
      sock.end();
    } catch (err) {
      // ignore
    }
    sock = null;
  }

  state = CONNECTION_STATES.DISCONNECTED;
  stateChangedAt = new Date().toISOString();
  accountInfo = null;
  isInitialized = false;
  logger.info('Baileys client destroyed');
  emitter.emit('destroyed');
}

function getClient() { return sock; }
function getState() { return state; }
function getStateChangedAt() { return stateChangedAt; }
function getAccountInfo() { return accountInfo; }

module.exports = {
  getClient,
  getState,
  getStateChangedAt,
  getAccountInfo,
  initialize,
  destroy,
  emitter,
  CONNECTION_STATES,
  setState,
};
