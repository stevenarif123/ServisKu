/**
 * WA Gateway - Express App Entry Point
 * Main server setup with PID file management and graceful shutdown.
 */

const fs = require('fs');
const path = require('path');
const express = require('express');
const config = require('./config');
const logger = require('./utils/logger');
const authMiddleware = require('./middleware/auth');

// --- Service imports ---
const { queue, start: startQueue } = require('./utils/queue');
const messageSender = require('./services/message-sender');
const messageListener = require('./services/message-listener');
const whatsapp = require('./services/whatsapp');
whatsapp.emitter.on('message_ack',(key,status)=>{if(key.fromMe) queue.acknowledge(key.id,status);});

// --- Route imports ---
const statusRouter = require('./routes/status');
const qrRouter = require('./routes/qr');
const sessionRouter = require('./routes/session');
const sendRouter = require('./routes/send');
const chatsRouter = require('./routes/chats');
const contactsRouter = require('./routes/contacts');

const app = express();

// --- Middleware ---

// JSON body parser
app.use(express.json({ limit: '20mb' }));

// CORS headers - allow from localhost only
app.use((req, res, next) => {
  const origin = req.headers.origin || '';
  if (
    origin === 'http://127.0.0.1' ||
    origin === 'http://localhost' ||
    origin.startsWith('http://127.0.0.1:') ||
    origin.startsWith('http://localhost:')
  ) {
    res.setHeader('Access-Control-Allow-Origin', origin);
  }
  res.setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
  res.setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');

  if (req.method === 'OPTIONS') {
    return res.sendStatus(204);
  }
  next();
});

// --- Health Check (no auth required) ---
app.get('/health', (req, res) => {
  res.json({
    status: 'ok',
    uptime: process.uptime(),
    timestamp: new Date().toISOString(),
  });
});

// --- Auth middleware for all /api/* routes ---
app.use('/api', authMiddleware);

// --- API Routes ---
app.use('/api', statusRouter);
app.use('/api/qr', qrRouter);
app.use('/api/session', sessionRouter);
app.use('/api', sendRouter);
app.use('/api', chatsRouter);
app.use('/api', contactsRouter);

// --- PID File Management ---

/**
 * Write PID file to .run/gateway.pid
 */
function writePidFile() {
  const pidDir = path.dirname(config.pidFile);
  if (!fs.existsSync(pidDir)) {
    fs.mkdirSync(pidDir, { recursive: true });
  }
  fs.writeFileSync(config.pidFile, String(process.pid), 'utf8');
  logger.info(`PID file written: ${config.pidFile} (PID: ${process.pid})`);
}

/**
 * Remove PID file on shutdown
 */
function removePidFile() {
  try {
    if (fs.existsSync(config.pidFile)) {
      fs.unlinkSync(config.pidFile);
      logger.info('PID file removed');
    }
  } catch (err) {
    logger.error('Failed to remove PID file', { error: err.message });
  }
}

// --- Graceful Shutdown ---

let server = null;
let isShuttingDown = false;

function gracefulShutdown(signal) {
  if (isShuttingDown) return;
  isShuttingDown = true;

  logger.info(`Received ${signal}, shutting down gracefully...`);

  removePidFile();

  if (server) {
    server.close(() => {
      logger.info('HTTP server closed');
      process.exit(0);
    });

    // Force exit after 10 seconds if server hasn't closed
    setTimeout(() => {
      logger.warn('Forced shutdown after timeout');
      process.exit(1);
    }, 10000);
  } else {
    process.exit(0);
  }
}

process.on('SIGINT', () => gracefulShutdown('SIGINT'));
process.on('SIGTERM', () => gracefulShutdown('SIGTERM'));

// Handle Windows-specific close event
process.on('SIGHUP', () => gracefulShutdown('SIGHUP'));

// --- Start Server ---

server = app.listen(config.port, config.host, () => {
  writePidFile();
  logger.info(`WA Gateway started on http://${config.host}:${config.port}`);
  logger.info(`Environment: ${process.env.NODE_ENV || 'development'}`);

  // Start message queue processing and sender service
  startQueue();
  messageSender.start();
  messageListener.start();
  logger.info('Message queue, sender, and listener services started');
});

// When WhatsApp connects, ensure sender is listening
whatsapp.emitter.on('ready', () => {
  messageSender.start();
  messageListener.start();
});

module.exports = app;
