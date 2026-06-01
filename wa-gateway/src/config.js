/**
 * WA Gateway - Configuration Loader
 * Loads environment variables from .env file with sensible defaults.
 */

const path = require('path');
const dotenv = require('dotenv');

// Load .env file from project root (wa-gateway/)
dotenv.config({ path: path.resolve(__dirname, '..', '.env') });

const config = {
  // Server
  port: parseInt(process.env.PORT, 10) || 3001,
  host: process.env.HOST || '127.0.0.1',

  // Authentication
  authToken: process.env.WA_AUTH_TOKEN || '',

  // PHP Webhook
  phpWebhookUrl: process.env.PHP_WEBHOOK_URL || 'http://127.0.0.1/ServisKu/api/wa-webhook.php',

  // Rate limiting
  rateLimitMs: parseInt(process.env.RATE_LIMIT_MS, 10) || 3000,

  // Queue
  queueMaxSize: parseInt(process.env.QUEUE_MAX_SIZE, 10) || 1000,

  // Paths
  sessionsPath: path.resolve(__dirname, '..', '.sessions'),
  logsPath: path.resolve(__dirname, '..', 'logs'),
  mediaPath: path.resolve(__dirname, '..', 'media'),
  pidFile: path.resolve(__dirname, '..', '.run', 'gateway.pid'),
};

module.exports = config;
