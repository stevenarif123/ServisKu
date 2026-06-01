/**
 * WA Gateway - Session Manager (Baileys version)
 * Manages QR code, authentication, reconnection.
 * No Puppeteer/Chromium needed.
 */

const fs = require('fs');
const path = require('path');
const QRCode = require('qrcode');
const config = require('../config');
const logger = require('../utils/logger');
const whatsapp = require('./whatsapp');

const { CONNECTION_STATES } = whatsapp;

let qrRaw = null;
let qrDataUri = null;
let pairingCode = null;
let reconnectAttempts = 0;
let reconnectTimer = null;
let isActive = false;

const RECONNECT_INITIAL_MS = 5000;
const RECONNECT_MAX_MS = 300000;

async function generateQrDataUri(rawQr) {
  try {
    return await QRCode.toDataURL(rawQr, { type: 'image/png', width: 256, margin: 2 });
  } catch (err) {
    logger.error('Failed to generate QR data URI', { error: err.message });
    return null;
  }
}

async function onQrReceived(rawQr) {
  logger.info('Session Manager: QR code received');
  qrRaw = rawQr;
  qrDataUri = await generateQrDataUri(rawQr);
  pairingCode = null;
  resetReconnection();
}

function calculateBackoff(attempt) {
  return Math.min(RECONNECT_INITIAL_MS * Math.pow(2, attempt), RECONNECT_MAX_MS);
}

function resetReconnection() {
  if (reconnectTimer) { clearTimeout(reconnectTimer); reconnectTimer = null; }
  reconnectAttempts = 0;
}

function scheduleReconnect() {
  if (reconnectTimer) { clearTimeout(reconnectTimer); reconnectTimer = null; }
  const delay = calculateBackoff(reconnectAttempts);
  logger.info('Scheduling reconnection', { attempt: reconnectAttempts + 1, delayMs: delay });

  reconnectTimer = setTimeout(async () => {
    reconnectAttempts++;
    try {
      await whatsapp.initialize();
    } catch (err) {
      logger.error('Reconnection failed', { attempt: reconnectAttempts, error: err.message });
      if (whatsapp.getState() !== CONNECTION_STATES.BANNED) {
        scheduleReconnect();
      }
    }
  }, delay);
}

function onDisconnected(reason) {
  logger.info('Session Manager: Disconnected', { reason });
  qrRaw = null;
  qrDataUri = null;
  pairingCode = null;

  if (reason === 'BANNED' || reason === 'TOS_BLOCK') {
    resetReconnection();
    return;
  }
  if (reason === 'LOGOUT') {
    resetReconnection();
    deleteSessionFiles();
    return;
  }

  // Auto-reconnect for transient disconnects
  if (isActive) {
    scheduleReconnect();
  }
}

function onReady() {
  logger.info('Session Manager: Client ready');
  resetReconnection();
  qrRaw = null;
  qrDataUri = null;
  pairingCode = null;
}

async function startSession() {
  const currentState = whatsapp.getState();
  if (currentState === CONNECTION_STATES.CONNECTED) {
    return { state: currentState, message: 'Session already active' };
  }
  if (currentState === CONNECTION_STATES.BANNED) {
    return { state: currentState, message: 'Account is banned' };
  }

  logger.info('Session Manager: Starting new session');
  isActive = true;
  qrRaw = null;
  qrDataUri = null;
  pairingCode = null;
  resetReconnection();

  try {
    await whatsapp.initialize();
    return { state: whatsapp.getState(), message: 'Session initialization started' };
  } catch (err) {
    logger.error('Failed to start session', { error: err.message });
    throw err;
  }
}

async function logout() {
  logger.info('Session Manager: Logout');
  resetReconnection();
  qrRaw = null;
  qrDataUri = null;
  pairingCode = null;
  isActive = false;

  try { await whatsapp.destroy(); } catch (err) { logger.warn('Destroy error', { error: err.message }); }
  deleteSessionFiles();
  return { state: CONNECTION_STATES.DISCONNECTED, message: 'Session destroyed' };
}

function deleteSessionFiles() {
  const sessionsDir = config.sessionsPath;
  if (!fs.existsSync(sessionsDir)) return;
  try {
    const entries = fs.readdirSync(sessionsDir, { withFileTypes: true });
    for (const entry of entries) {
      const fullPath = path.join(sessionsDir, entry.name);
      if (entry.isDirectory()) fs.rmSync(fullPath, { recursive: true, force: true });
      else fs.unlinkSync(fullPath);
    }
    logger.info('Session files deleted');
  } catch (err) {
    logger.error('Failed to delete session files', { error: err.message });
  }
}

function getQrDataUri() { return qrDataUri; }
function getQrRaw() { return qrRaw; }
function getCachedPairingCode() { return pairingCode; }
function getConnectionState() { return whatsapp.getState(); }

// Register event listeners
function registerListeners() {
  whatsapp.emitter.on('qr', onQrReceived);
  whatsapp.emitter.on('ready', onReady);
  whatsapp.emitter.on('disconnected', onDisconnected);
  logger.info('Session Manager: Event listeners registered');
}

// Auto-start: if session credentials exist, initialize on boot
async function autoStart() {
  const credsFile = path.join(config.sessionsPath, 'creds.json');
  if (fs.existsSync(credsFile)) {
    logger.info('Session Manager: Found saved credentials, auto-connecting...');
    isActive = true;
    try {
      await whatsapp.initialize();
    } catch (err) {
      logger.warn('Session Manager: Auto-connect failed', { error: err.message });
    }
  }
}

registerListeners();

// Run auto-start after a short delay (let Express boot first)
setTimeout(autoStart, 2000);

module.exports = {
  startSession,
  logout,
  getQrDataUri,
  getQrRaw,
  getCachedPairingCode,
  getConnectionState,
  deleteSessionFiles,
  registerListeners,
  resetReconnection,
};
