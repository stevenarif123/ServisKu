/**
 * WA Gateway - Outbound Message Queue
 * In-memory queue with rate limiting, retry logic, and idempotency support.
 * Uses EventEmitter pattern to signal when messages are ready to process.
 */

const { EventEmitter } = require('events');
const config = require('../config');
const logger = require('./logger');

// Valid status transitions
const VALID_STATUSES = ['queued', 'sending', 'sent', 'delivered', 'read', 'failed'];

// Constants
const BATCH_SIZE = 20;
const BATCH_COOLDOWN_MS = 60000; // 60 seconds
const JITTER_MS = 500;
const BASE_RETRY_DELAY_MS = 3000;
const MAX_RETRIES = 3;

class MessageQueue extends EventEmitter {
  constructor(options = {}) {
    super();

    this.maxSize = options.maxSize || config.queueMaxSize || 1000;
    this.rateLimitMs = options.rateLimitMs || config.rateLimitMs || 3000;

    // Queue storage
    this._queue = [];           // Array of message entries (ordered)
    this._lookup = new Map();   // clientMessageId → message entry (O(1) lookup)

    // Processing state
    this._running = false;
    this._processing = false;
    this._timer = null;
    this._consecutiveCount = 0;
    this._lastSendTime = 0;
  }

  /**
   * Enqueue a message for sending.
   * @param {object} messageData - { clientMessageId, phone, type, body, mediaBase64, mimeType, caption }
   * @returns {object} - { clientMessageId, status, queuePosition } or null if duplicate/full
   */
  enqueue(messageData) {
    const { clientMessageId } = messageData;

    // Idempotency check: if clientMessageId already exists, return existing entry
    if (this._lookup.has(clientMessageId)) {
      const existing = this._lookup.get(clientMessageId);
      logger.info('Duplicate message ignored (idempotency)', { clientMessageId });
      return {
        clientMessageId,
        status: existing.status,
        queuePosition: existing.status === 'queued' ? this._getQueuePosition(clientMessageId) : null,
        duplicate: true,
      };
    }

    // Check queue capacity
    if (this._queue.length >= this.maxSize) {
      logger.warn('Queue full, rejecting message', { clientMessageId, maxSize: this.maxSize });
      return null;
    }

    // Create message entry
    const entry = {
      clientMessageId,
      phone: messageData.phone,
      type: messageData.type || 'text',
      body: messageData.body || null,
      mediaBase64: messageData.mediaBase64 || null,
      mimeType: messageData.mimeType || null,
      caption: messageData.caption || null,
      status: 'queued',
      retryCount: 0,
      failureReason: null,
      waMessageId: null,
      createdAt: new Date().toISOString(),
      updatedAt: new Date().toISOString(),
    };

    this._queue.push(entry);
    this._lookup.set(clientMessageId, entry);

    logger.info('Message enqueued', { clientMessageId, phone: messageData.phone, queueSize: this._queue.length });

    // Trigger processing if running
    if (this._running && !this._processing) {
      this._scheduleNext();
    }

    return {
      clientMessageId,
      status: 'queued',
      queuePosition: this._queue.filter(e => e.status === 'queued').length,
      duplicate: false,
    };
  }

  /**
   * Get the status of a message by clientMessageId.
   * @param {string} clientMessageId
   * @returns {object|null} - message status info or null if not found
   */
  getStatus(clientMessageId) {
    const entry = this._lookup.get(clientMessageId);
    if (!entry) return null;

    return {
      clientMessageId: entry.clientMessageId,
      status: entry.status,
      waMessageId: entry.waMessageId,
      failureReason: entry.failureReason,
      retryCount: entry.retryCount,
      createdAt: entry.createdAt,
      updatedAt: entry.updatedAt,
    };
  }

  /**
   * Get total queue size (all messages regardless of status).
   * @returns {number}
   */
  getQueueSize() {
    return this._queue.length;
  }

  /**
   * Get count of messages pending to be sent (status = queued).
   * @returns {number}
   */
  getPendingCount() {
    return this._queue.filter(e => e.status === 'queued').length;
  }

  /**
   * Start processing the queue.
   */
  start() {
    if (this._running) return;
    this._running = true;
    this._consecutiveCount = 0;
    logger.info('Message queue started');
    this._scheduleNext();
  }

  /**
   * Stop processing the queue.
   */
  stop() {
    this._running = false;
    if (this._timer) {
      clearTimeout(this._timer);
      this._timer = null;
    }
    this._processing = false;
    logger.info('Message queue stopped');
  }

  /**
   * Update message status externally (e.g., from ACK events).
   * @param {string} clientMessageId
   * @param {string} newStatus - one of VALID_STATUSES
   * @param {object} [extra] - { waMessageId, failureReason }
   */
  updateStatus(clientMessageId, newStatus, extra = {}) {
    const entry = this._lookup.get(clientMessageId);
    if (!entry) return false;

    if (!VALID_STATUSES.includes(newStatus)) {
      logger.warn('Invalid status update attempted', { clientMessageId, newStatus });
      return false;
    }

    const oldStatus = entry.status;
    entry.status = newStatus;
    entry.updatedAt = new Date().toISOString();

    if (extra.waMessageId) entry.waMessageId = extra.waMessageId;
    if (extra.failureReason) entry.failureReason = extra.failureReason;

    logger.info('Message status changed', { clientMessageId, oldStatus, newStatus });
    this.emit('statusChange', { clientMessageId, oldStatus, newStatus, entry });

    return true;
  }

  // --- Private methods ---

  /**
   * Get queue position for a given clientMessageId (1-based).
   */
  _getQueuePosition(clientMessageId) {
    const pending = this._queue.filter(e => e.status === 'queued');
    const idx = pending.findIndex(e => e.clientMessageId === clientMessageId);
    return idx >= 0 ? idx + 1 : null;
  }

  /**
   * Schedule the next message processing with rate limiting and jitter.
   */
  _scheduleNext() {
    if (!this._running || this._processing) return;

    const nextEntry = this._queue.find(e => e.status === 'queued');
    if (!nextEntry) return;

    // Calculate delay with jitter
    const now = Date.now();
    const elapsed = now - this._lastSendTime;
    const jitter = (Math.random() * 2 - 1) * JITTER_MS; // ±500ms
    let delay = Math.max(0, this.rateLimitMs + jitter - elapsed);

    // Batch cooldown: after 20 consecutive messages, pause 60 seconds
    if (this._consecutiveCount >= BATCH_SIZE) {
      delay = Math.max(delay, BATCH_COOLDOWN_MS);
      this._consecutiveCount = 0;
      logger.info('Batch cooldown triggered, pausing 60s');
    }

    this._timer = setTimeout(() => {
      this._timer = null;
      this._processNext();
    }, delay);
  }

  /**
   * Process the next queued message.
   */
  async _processNext() {
    if (!this._running) return;

    const entry = this._queue.find(e => e.status === 'queued');
    if (!entry) {
      this._processing = false;
      return;
    }

    this._processing = true;

    // Update status to sending
    const oldStatus = entry.status;
    entry.status = 'sending';
    entry.updatedAt = new Date().toISOString();
    this.emit('statusChange', { clientMessageId: entry.clientMessageId, oldStatus, newStatus: 'sending', entry });

    logger.info('Processing message', { clientMessageId: entry.clientMessageId, phone: entry.phone });

    // Emit 'process' event - the message sender service will handle actual sending
    this.emit('process', entry);

    // Track timing
    this._lastSendTime = Date.now();
    this._consecutiveCount++;
    this._processing = false;

    // Schedule next
    this._scheduleNext();
  }

  /**
   * Handle send failure with retry logic.
   * @param {string} clientMessageId
   * @param {string} reason - failure reason
   * @returns {boolean} - true if will retry, false if max retries reached
   */
  handleFailure(clientMessageId, reason) {
    const entry = this._lookup.get(clientMessageId);
    if (!entry) return false;

    entry.retryCount++;
    entry.failureReason = reason;
    entry.updatedAt = new Date().toISOString();

    if (entry.retryCount >= MAX_RETRIES) {
      // Max retries reached - mark as failed
      const oldStatus = entry.status;
      entry.status = 'failed';
      logger.warn('Message failed after max retries', {
        clientMessageId,
        retryCount: entry.retryCount,
        reason,
      });
      this.emit('statusChange', { clientMessageId, oldStatus, newStatus: 'failed', entry });
      return false;
    }

    // Re-queue with exponential backoff
    const oldStatus = entry.status;
    entry.status = 'queued';
    const backoffDelay = BASE_RETRY_DELAY_MS * Math.pow(3, entry.retryCount - 1); // 3s, 9s, 27s

    logger.info('Message retry scheduled', {
      clientMessageId,
      retryCount: entry.retryCount,
      backoffMs: backoffDelay,
    });

    this.emit('statusChange', { clientMessageId, oldStatus, newStatus: 'queued', entry });

    // Schedule retry after backoff delay
    setTimeout(() => {
      if (this._running && !this._processing) {
        this._scheduleNext();
      }
    }, backoffDelay);

    return true;
  }
}

// Singleton instance
const queue = new MessageQueue();

module.exports = {
  queue,
  MessageQueue,
  enqueue: (messageData) => queue.enqueue(messageData),
  getStatus: (clientMessageId) => queue.getStatus(clientMessageId),
  getQueueSize: () => queue.getQueueSize(),
  getPendingCount: () => queue.getPendingCount(),
  start: () => queue.start(),
  stop: () => queue.stop(),
};
