/**
 * WA Gateway - Logger Utility
 * Winston logger with daily file rotation and console output.
 */

const path = require('path');
const winston = require('winston');
const DailyRotateFile = require('winston-daily-rotate-file');
const config = require('../config');

// Custom log format: timestamp + level + message
const logFormat = winston.format.combine(
  winston.format.timestamp({ format: 'YYYY-MM-DD HH:mm:ss' }),
  winston.format.printf(({ timestamp, level, message, ...meta }) => {
    const metaStr = Object.keys(meta).length ? ' ' + JSON.stringify(meta) : '';
    return `${timestamp} [${level.toUpperCase()}] ${message}${metaStr}`;
  })
);

// Daily rotate file transport
const fileTransport = new DailyRotateFile({
  dirname: config.logsPath,
  filename: 'gateway-%DATE%.log',
  datePattern: 'YYYY-MM-DD',
  maxFiles: '30d',
  format: logFormat,
});

// Console transport for development
const consoleTransport = new winston.transports.Console({
  format: winston.format.combine(
    winston.format.colorize(),
    winston.format.timestamp({ format: 'HH:mm:ss' }),
    winston.format.printf(({ timestamp, level, message, ...meta }) => {
      const metaStr = Object.keys(meta).length ? ' ' + JSON.stringify(meta) : '';
      return `${timestamp} ${level}: ${message}${metaStr}`;
    })
  ),
});

const logger = winston.createLogger({
  level: process.env.LOG_LEVEL || 'info',
  transports: [fileTransport, consoleTransport],
});

module.exports = logger;
