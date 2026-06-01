'use strict';

/**
 * Phone number normalization utilities for Indonesian WhatsApp numbers.
 * Mirrors the logic of formatPhoneWA() in includes/helpers.php.
 */

const COUNTRY_CODE = '62';

/**
 * Normalize an Indonesian phone number to international format (digits only, starting with 62).
 *
 * Rules:
 * - Remove all non-digit characters (spaces, dashes, +, parentheses, etc.)
 * - If starts with '0', replace leading 0 with '62'
 * - If starts with '8' (local mobile without prefix), prepend '62'
 * - If starts with '+62' (after stripping non-digits, the '+' is already removed)
 * - Return the normalized number (digits only, starting with 62)
 *
 * @param {string} phone - Raw phone number input
 * @returns {string} Normalized phone number (digits only, starting with 62)
 */
function normalizePhone(phone) {
  if (!phone || typeof phone !== 'string') {
    return '';
  }

  // Remove all non-digit characters
  let normalized = phone.replace(/[^0-9]/g, '');

  if (normalized === '') {
    return '';
  }

  // If starts with '0', replace leading 0 with country code
  if (normalized.startsWith('0')) {
    normalized = COUNTRY_CODE + normalized.substring(1);
  }
  // If starts with '8' (local mobile number without any prefix), prepend country code
  else if (normalized.startsWith('8')) {
    normalized = COUNTRY_CODE + normalized;
  }
  // If already starts with '62', keep as-is (covers +62 case since + is already stripped)
  // If starts with something else (e.g. another country code), keep as-is

  return normalized;
}

/**
 * Validate whether a normalized phone number is a valid Indonesian mobile number.
 *
 * A valid phone number:
 * - Is 10-15 digits long (after normalization)
 * - Starts with '62'
 *
 * @param {string} phone - Raw or normalized phone number
 * @returns {boolean} True if the phone number is valid
 */
function isValidPhone(phone) {
  const normalized = normalizePhone(phone);

  if (!normalized) {
    return false;
  }

  // Must be 10-15 digits and start with country code
  return normalized.length >= 10 && normalized.length <= 15 && normalized.startsWith(COUNTRY_CODE);
}

module.exports = {
  normalizePhone,
  isValidPhone,
  COUNTRY_CODE,
};
