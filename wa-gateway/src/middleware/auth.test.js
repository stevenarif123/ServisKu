/**
 * Unit tests for auth middleware
 */

const authMiddleware = require('./auth.js');
const config = require('../config.js');

// Mock config
jest.mock('../config.js', () => ({
  authToken: 'test-secret-token-12345',
}));

describe('authMiddleware', () => {
  let req, res, next;

  beforeEach(() => {
    req = { headers: {} };
    res = {
      status: jest.fn().mockReturnThis(),
      json: jest.fn().mockReturnThis(),
    };
    next = jest.fn();
  });

  it('should call next() when valid Bearer token is provided', () => {
    req.headers['authorization'] = 'Bearer test-secret-token-12345';

    authMiddleware(req, res, next);

    expect(next).toHaveBeenCalled();
    expect(res.status).not.toHaveBeenCalled();
  });

  it('should return 401 when Authorization header is missing', () => {
    authMiddleware(req, res, next);

    expect(res.status).toHaveBeenCalledWith(401);
    expect(res.json).toHaveBeenCalledWith({
      error: 'unauthorized',
      message: 'Invalid or missing authentication token',
    });
    expect(next).not.toHaveBeenCalled();
  });

  it('should return 401 when Authorization header does not start with Bearer', () => {
    req.headers['authorization'] = 'Basic some-credentials';

    authMiddleware(req, res, next);

    expect(res.status).toHaveBeenCalledWith(401);
    expect(res.json).toHaveBeenCalledWith({
      error: 'unauthorized',
      message: 'Invalid or missing authentication token',
    });
    expect(next).not.toHaveBeenCalled();
  });

  it('should return 401 when token does not match configured token', () => {
    req.headers['authorization'] = 'Bearer wrong-token';

    authMiddleware(req, res, next);

    expect(res.status).toHaveBeenCalledWith(401);
    expect(res.json).toHaveBeenCalledWith({
      error: 'unauthorized',
      message: 'Invalid or missing authentication token',
    });
    expect(next).not.toHaveBeenCalled();
  });

  it('should return 401 when Bearer prefix is present but token is empty', () => {
    req.headers['authorization'] = 'Bearer ';

    authMiddleware(req, res, next);

    expect(res.status).toHaveBeenCalledWith(401);
    expect(res.json).toHaveBeenCalledWith({
      error: 'unauthorized',
      message: 'Invalid or missing authentication token',
    });
    expect(next).not.toHaveBeenCalled();
  });
});
