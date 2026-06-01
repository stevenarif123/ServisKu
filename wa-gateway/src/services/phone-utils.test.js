'use strict';

const { normalizePhone, isValidPhone, COUNTRY_CODE } = require('./phone-utils');

describe('phone-utils', () => {
  describe('normalizePhone', () => {
    it('should strip non-digit characters', () => {
      expect(normalizePhone('+62 812-3456-7890')).toBe('6281234567890');
      expect(normalizePhone('(0812) 345 6789')).toBe('628123456789');
    });

    it('should replace leading 0 with 62', () => {
      expect(normalizePhone('081234567890')).toBe('6281234567890');
      expect(normalizePhone('08123456789')).toBe('628123456789');
    });

    it('should prepend 62 when starting with 8', () => {
      expect(normalizePhone('81234567890')).toBe('6281234567890');
      expect(normalizePhone('8123456789')).toBe('628123456789');
    });

    it('should keep number as-is when already starting with 62', () => {
      expect(normalizePhone('6281234567890')).toBe('6281234567890');
      expect(normalizePhone('628123456789')).toBe('628123456789');
    });

    it('should handle +62 prefix (plus is stripped as non-digit)', () => {
      expect(normalizePhone('+6281234567890')).toBe('6281234567890');
    });

    it('should return empty string for null/undefined/empty input', () => {
      expect(normalizePhone(null)).toBe('');
      expect(normalizePhone(undefined)).toBe('');
      expect(normalizePhone('')).toBe('');
    });

    it('should return empty string for non-string input', () => {
      expect(normalizePhone(12345)).toBe('');
      expect(normalizePhone({})).toBe('');
    });

    it('should return empty string for input with no digits', () => {
      expect(normalizePhone('abc')).toBe('');
      expect(normalizePhone('++--')).toBe('');
    });

    it('should handle numbers with spaces and dashes', () => {
      expect(normalizePhone('0812 3456 7890')).toBe('6281234567890');
      expect(normalizePhone('0812-3456-7890')).toBe('6281234567890');
    });
  });

  describe('isValidPhone', () => {
    it('should return true for valid Indonesian mobile numbers', () => {
      expect(isValidPhone('081234567890')).toBe(true);   // 13 digits after normalization
      expect(isValidPhone('6281234567890')).toBe(true);  // 13 digits
      expect(isValidPhone('+6281234567890')).toBe(true); // 13 digits
      expect(isValidPhone('8123456789')).toBe(true);     // 12 digits after normalization
    });

    it('should return true for numbers at boundary lengths (10-15 digits)', () => {
      expect(isValidPhone('6212345678')).toBe(true);     // 10 digits - minimum
      expect(isValidPhone('621234567890123')).toBe(true); // 15 digits - maximum
    });

    it('should return false for numbers shorter than 10 digits', () => {
      expect(isValidPhone('621234567')).toBe(false);     // 9 digits
      expect(isValidPhone('6212')).toBe(false);          // 4 digits
    });

    it('should return false for numbers longer than 15 digits', () => {
      expect(isValidPhone('6212345678901234')).toBe(false); // 16 digits
    });

    it('should return false for empty/null/invalid input', () => {
      expect(isValidPhone('')).toBe(false);
      expect(isValidPhone(null)).toBe(false);
      expect(isValidPhone(undefined)).toBe(false);
    });

    it('should return false for non-string input', () => {
      expect(isValidPhone(12345)).toBe(false);
    });

    it('should return false for input with no digits', () => {
      expect(isValidPhone('abc')).toBe(false);
    });
  });

  describe('COUNTRY_CODE', () => {
    it('should be 62 (Indonesia)', () => {
      expect(COUNTRY_CODE).toBe('62');
    });
  });
});
