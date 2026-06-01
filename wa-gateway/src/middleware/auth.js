/**
 * WA Gateway - Authentication Middleware
 * Validates Bearer token from Authorization header against WA_AUTH_TOKEN.
 */

const config = require('../config.js');

/**
 * Express middleware that validates the Authorization: Bearer <token> header.
 * Returns HTTP 401 with JSON error if token is missing or invalid.
 */
function authMiddleware(req, res, next) {
  const authHeader = req.headers['authorization'];

  if (!authHeader || !authHeader.startsWith('Bearer ')) {
    return res.status(401).json({
      error: 'unauthorized',
      message: 'Invalid or missing authentication token',
    });
  }

  const token = authHeader.slice(7); // Remove "Bearer " prefix

  if (!config.authToken || token !== config.authToken) {
    return res.status(401).json({
      error: 'unauthorized',
      message: 'Invalid or missing authentication token',
    });
  }

  next();
}

module.exports = authMiddleware;
