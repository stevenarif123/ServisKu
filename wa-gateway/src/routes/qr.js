/**
 * WA Gateway - QR Code Route (with wait support)
 * GET /api/qr - Returns QR code, waits up to 15s if QR not yet available.
 */

const { Router } = require('express');
const sessionManager = require('../services/session-manager');
const whatsapp = require('../services/whatsapp');

const router = Router();

/**
 * Wait for QR to become available (max waitMs milliseconds)
 */
function waitForQr(maxWaitMs = 15000) {
  return new Promise((resolve) => {
    // Check immediately
    const qr = sessionManager.getQrDataUri();
    if (qr) return resolve(qr);

    const timeout = setTimeout(() => {
      whatsapp.emitter.removeListener('qr', onQr);
      resolve(null);
    }, maxWaitMs);

    function onQr() {
      clearTimeout(timeout);
      whatsapp.emitter.removeListener('qr', onQr);
      // Give a tiny delay for session-manager to process the QR
      setTimeout(() => resolve(sessionManager.getQrDataUri()), 200);
    }

    whatsapp.emitter.once('qr', onQr);
  });
}

router.get('/', async (req, res) => {
  const state = sessionManager.getConnectionState();

  if (state === 'connected') {
    return res.status(409).json({
      error: 'already_connected',
      message: 'Session already active',
    });
  }

  // If QR is already available, return immediately
  let qrDataUri = sessionManager.getQrDataUri();
  let qrRaw = sessionManager.getQrRaw();

  if (qrDataUri || qrRaw) {
    return res.status(200).json({
      qr: qrDataUri,
      qrRaw: qrRaw,
      expiresIn: 30,
      pairingCode: sessionManager.getCachedPairingCode() || null,
    });
  }

  // QR not yet available - wait up to 15 seconds
  if (state === 'qr_pending' || state === 'disconnected') {
    qrDataUri = await waitForQr(15000);

    if (qrDataUri) {
      return res.status(200).json({
        qr: qrDataUri,
        qrRaw: sessionManager.getQrRaw(),
        expiresIn: 30,
        pairingCode: sessionManager.getCachedPairingCode() || null,
      });
    }
  }

  return res.status(404).json({
    error: 'qr_not_ready',
    message: 'QR code belum tersedia. Coba lagi dalam beberapa detik.',
  });
});

module.exports = router;
