/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Localhosted 3rd-Party Blockchain Verification API
 * Description: Zero-dependency Node.js ES module implementing a localhosted
 *              SHA-256 hash-linked blockchain verification microservice for
 *              AttendChain immutable audit log anchoring and tamper detection.
 */

import http from 'node:http';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

// ============================================================
// Runtime Environment Configuration
// Compatible with Node.js 18, 20, 22 and later
// ============================================================

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const ENV_FILE = path.resolve(__dirname, '.env');

/**
 * Load environment variables from a local .env file
 * without requiring any external npm dependencies.
 *
 * Existing system environment variables take precedence.
 *
 * @param {string} envFile
 * @returns {boolean}
 */
function loadLocalEnv(envFile) {
  if (!fs.existsSync(envFile)) {
    console.warn(
      `[ENV] No .env file found at ${envFile}. ` +
      'Using system environment variables.'
    );

    return false;
  }

  try {
    const content = fs
      .readFileSync(envFile, 'utf8')
      .replace(/^\uFEFF/, '');

    const lines = content.split(/\r?\n/);
    const variables = new Map();

    for (const rawLine of lines) {
      const line = rawLine.trim();

      // Ignore empty lines and comments.
      if (!line || line.startsWith('#')) {
        continue;
      }

      // Support KEY=value and export KEY=value.
      const match = line.match(
        /^(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/
      );

      if (!match) {
        continue;
      }

      const key = match[1];
      let value = match[2].trim();

      // Handle double-quoted values.
      if (value.startsWith('"')) {
        const quoted = value.match(
          /^"((?:\\.|[^"\\])*)"\s*(?:#.*)?$/
        );

        if (!quoted) {
          throw new Error(`Invalid quoted value for ${key}`);
        }

        value = quoted[1].replace(
          /\\([nrt"\\])/g,
          (_, char) => ({
            n: '\n',
            r: '\r',
            t: '\t',
            '"': '"',
            '\\': '\\',
          })[char]
        );
      }

      // Handle single-quoted values.
      else if (value.startsWith("'")) {
        const quoted = value.match(
          /^'([^']*)'\s*(?:#.*)?$/
        );

        if (!quoted) {
          throw new Error(`Invalid quoted value for ${key}`);
        }

        value = quoted[1];
      }

      // Remove inline comments from unquoted values.
      else {
        value = value.replace(/#.*$/, '').trim();
      }

      variables.set(key, value);
    }

    let loadedCount = 0;

    for (const [key, value] of variables) {
      // Do not override existing system environment variables.
      if (process.env[key] === undefined) {
        process.env[key] = value;
        loadedCount++;
      }
    }

    console.log(`[ENV] Configuration loaded from ${envFile}`);
    console.log(`[ENV] ${loadedCount} environment variables loaded.`);

    return true;

  } catch (err) {
    throw new Error(
      `Failed to load environment configuration: ${err.message}`
    );
  }
}

// Use native implementation when available,
// otherwise fall back to the Node.js 18-compatible loader.
if (
  typeof process.loadEnvFile === 'function' &&
  fs.existsSync(ENV_FILE)
) {
  process.loadEnvFile(ENV_FILE);

  console.log(`[ENV] Configuration loaded from ${ENV_FILE}`);
} else {
  loadLocalEnv(ENV_FILE);
}

// ============================================================
// Service Constants
// ============================================================

const SERVICE_NAME = 'attendchain-local-blockchain';
const MAX_BODY_BYTES = 64 * 1024;
const ZERO_HASH = '0'.repeat(64);
const SHA256_HEX_REGEX = /^[a-f0-9]{64}$/i;
const GENESIS_MINED_AT = '2026-01-01T00:00:00.000Z';

// ============================================================
// Runtime Configuration
// ============================================================

/**
 * Resolve runtime configuration from explicit options
 * and environment variables.
 *
 * Configuration priority:
 * 1. Explicit options
 * 2. System environment variables
 * 3. Local .env file
 * 4. Default values
 *
 * @param {object} [options]
 * @returns {{
 *   host: string,
 *   port: number,
 *   apiKey: string,
 *   ledgerFile: string
 * }}
 */
export function resolveConfig(options = {}) {
  const host =
    options.host ??
    process.env.BLOCKCHAIN_HOST ??
    '127.0.0.1';

  const rawPort =
    options.port ??
    process.env.BLOCKCHAIN_PORT ??
    '8545';

  const port = Number(String(rawPort).trim());

  const apiKey =
    options.apiKey ??
    process.env.BLOCKCHAIN_API_KEY;

  const rawLedgerFile =
    options.ledgerFile ??
    process.env.BLOCKCHAIN_LEDGER_FILE ??
    './data/chain.json';

  // Validate host.
  if (typeof host !== 'string' || host.trim().length === 0) {
    throw new Error('BLOCKCHAIN_HOST must be a valid non-empty string.');
  }

  // Validate port.
  if (
    !/^\d+$/.test(String(rawPort).trim()) ||
    !Number.isInteger(port) ||
    port < 0 ||
    port > 65535
  ) {
    throw new Error(`Invalid BLOCKCHAIN_PORT: ${rawPort}`);
  }

  // Require an explicitly configured API key.
  if (
    typeof apiKey !== 'string' ||
    apiKey.trim().length === 0
  ) {
    throw new Error(
      'BLOCKCHAIN_API_KEY is missing. ' +
      'Configure it in the local .env file or system environment.'
    );
  }

  // Validate ledger file path.
  if (
    typeof rawLedgerFile !== 'string' ||
    rawLedgerFile.trim().length === 0
  ) {
    throw new Error(
      'BLOCKCHAIN_LEDGER_FILE must be a valid file path.'
    );
  }

  // Relative paths are resolved against server.mjs directory.
  const ledgerFile = path.resolve(__dirname, rawLedgerFile);

  return {
    host: host.trim(),
    port,
    apiKey,
    ledgerFile,
  };
}

// ============================================================
// Blockchain Cryptographic Functions
// ============================================================

/**
 * Compute deterministic SHA-256 hash for a block
 * using the canonical field order.
 *
 * @param {object} block
 * @returns {string}
 */
export function computeBlockHash(block) {
  const canonical = JSON.stringify({
    block_index: block.block_index,
    previous_block_hash: block.previous_block_hash,
    record_digest: block.record_digest,
    prev_ref: block.prev_ref ?? null,
    origin_service: block.origin_service,
    record_meta: block.record_meta ?? null,
    mined_at: block.mined_at,
  });

  return crypto
    .createHash('sha256')
    .update(canonical, 'utf8')
    .digest('hex');
}

/**
 * Create the deterministic Genesis block (index 0).
 *
 * @returns {object}
 */
export function createGenesisBlock() {
  const base = {
    block_index: 0,
    previous_block_hash: ZERO_HASH,
    record_digest: ZERO_HASH,
    prev_ref: null,
    origin_service: SERVICE_NAME,
    record_meta: {
      type: 'genesis',
      network: 'attendchain-local-v1',
    },
    mined_at: GENESIS_MINED_AT,
  };

  return {
    block_index: base.block_index,
    block_hash: computeBlockHash(base),
    previous_block_hash: base.previous_block_hash,
    record_digest: base.record_digest,
    prev_ref: base.prev_ref,
    origin_service: base.origin_service,
    record_meta: base.record_meta,
    mined_at: base.mined_at,
  };
}

// ============================================================
// Blockchain Ledger Storage
// ============================================================

/**
 * Atomically persist the blockchain array to disk
 * using a temporary file followed by rename.
 *
 * @param {string} ledgerFile
 * @param {Array<object>} chain
 */
function saveChainAtomic(ledgerFile, chain) {
  const dir = path.dirname(ledgerFile);

  fs.mkdirSync(dir, {
    recursive: true,
  });

  const suffix = [
    process.pid,
    Date.now(),
    crypto.randomBytes(4).toString('hex'),
  ].join('.');

  const tmpFile = `${ledgerFile}.${suffix}.tmp`;

  const serialized = `${JSON.stringify(chain, null, 2)}\n`;

  try {
    fs.writeFileSync(tmpFile, serialized, {
      encoding: 'utf8',
      mode: 0o600,
    });

    fs.renameSync(tmpFile, ledgerFile);
  } catch (err) {
    try {
      if (fs.existsSync(tmpFile)) {
        fs.unlinkSync(tmpFile);
      }
    } catch {
      // Ignore secondary cleanup failure.
    }

    throw err;
  }
}

/**
 * Ensure the blockchain ledger exists.
 * Initialize it with the Genesis block if absent.
 *
 * @param {string} ledgerFile
 */
function ensureLedgerInitialized(ledgerFile) {
  if (!fs.existsSync(ledgerFile)) {
    console.log('[LEDGER] Initializing blockchain ledger.');

    saveChainAtomic(
      ledgerFile,
      [createGenesisBlock()]
    );

    console.log(`[LEDGER] Genesis block created: ${ledgerFile}`);
  }
}

/**
 * Read and parse the blockchain ledger directly from disk.
 *
 * @param {string} ledgerFile
 * @returns {Array<object>}
 */
function readChainFromDisk(ledgerFile) {
  ensureLedgerInitialized(ledgerFile);

  const raw = fs.readFileSync(ledgerFile, 'utf8');
  const parsed = JSON.parse(raw);

  if (!Array.isArray(parsed) || parsed.length === 0) {
    throw new Error(
      'Ledger file does not contain a non-empty block array.'
    );
  }

  return parsed;
}

// ============================================================
// Blockchain Integrity Verification
// ============================================================

/**
 * Recompute SHA-256 hashes and verify previous_block_hash
 * links across the entire blockchain.
 *
 * @param {Array<object>} chain
 * @returns {object}
 */
export function validateChain(chain) {
  if (!Array.isArray(chain) || chain.length === 0) {
    return {
      chain_valid: false,
      block_count: 0,
      broken_indices: [0],
      errors: [
        'Ledger contains no blocks (missing genesis block).',
      ],
      latest_block_hash: null,
    };
  }

  const brokenSet = new Set();
  const errors = [];

  for (let i = 0; i < chain.length; i += 1) {
    const block = chain[i];

    if (
      !block ||
      typeof block !== 'object' ||
      Array.isArray(block)
    ) {
      brokenSet.add(i);

      errors.push(
        `Block #${i} is not a valid block object.`
      );

      continue;
    }

    // Verify sequential block index.
    if (block.block_index !== i) {
      brokenSet.add(i);

      errors.push(
        `Block index discontinuity at position ${i} ` +
        `(found ${String(block.block_index)}).`
      );
    }

    // Verify Genesis block.
    if (i === 0) {
      if (
        block.previous_block_hash !== ZERO_HASH ||
        block.record_digest !== ZERO_HASH
      ) {
        brokenSet.add(0);

        errors.push(
          'Genesis block #0 previous_block_hash ' +
          'or record_digest is invalid.'
        );
      }
    } else {
      // Verify hash linkage with previous block.
      const prevBlock = chain[i - 1];

      if (
        !prevBlock ||
        typeof prevBlock.block_hash !== 'string' ||
        block.previous_block_hash !== prevBlock.block_hash
      ) {
        brokenSet.add(i);

        errors.push(
          `Broken previous_block_hash link at block #${i}.`
        );
      }
    }

    // Recompute and verify SHA-256 block hash.
    const expectedHash = computeBlockHash(block);

    if (
      typeof block.block_hash !== 'string' ||
      block.block_hash !== expectedHash
    ) {
      brokenSet.add(i);

      errors.push(
        `Block #${i} SHA-256 hash mismatch (ledger tampered).`
      );
    }
  }

  const brokenIndices = Array
    .from(brokenSet)
    .sort((a, b) => a - b);

  const latestBlock = chain[chain.length - 1];

  const latestBlockHash =
    latestBlock &&
    typeof latestBlock.block_hash === 'string'
      ? latestBlock.block_hash
      : null;

  return {
    chain_valid: brokenIndices.length === 0,
    block_count: chain.length,
    broken_indices: brokenIndices,
    errors,
    latest_block_hash: latestBlockHash,
  };
}

// ============================================================
// API Authentication
// ============================================================

/**
 * Constant-time API key comparison using SHA-256
 * and crypto.timingSafeEqual().
 *
 * @param {string|string[]|undefined} providedHeader
 * @param {string} expectedKey
 * @returns {boolean}
 */
function verifyApiKey(providedHeader, expectedKey) {
  if (
    typeof providedHeader !== 'string' ||
    providedHeader.length === 0
  ) {
    return false;
  }

  if (
    typeof expectedKey !== 'string' ||
    expectedKey.length === 0
  ) {
    return false;
  }

  const providedHash = crypto
    .createHash('sha256')
    .update(providedHeader, 'utf8')
    .digest();

  const expectedHash = crypto
    .createHash('sha256')
    .update(expectedKey, 'utf8')
    .digest();

  return crypto.timingSafeEqual(
    providedHash,
    expectedHash
  );
}

// ============================================================
// HTTP Utilities
// ============================================================

/**
 * Send a structured JSON HTTP response.
 *
 * @param {http.ServerResponse} res
 * @param {number} statusCode
 * @param {object} payload
 */
function sendJson(res, statusCode, payload) {
  const body = JSON.stringify(payload);

  res.writeHead(statusCode, {
    'Content-Type': 'application/json; charset=utf-8',
    'Content-Length': Buffer.byteLength(body, 'utf8'),
    'X-Content-Type-Options': 'nosniff',
    'Cache-Control': 'no-store',
  });

  res.end(body);
}

/**
 * Read request body up to MAX_BODY_BYTES.
 *
 * @param {http.IncomingMessage} req
 * @param {number} maxBytes
 * @returns {Promise<string>}
 */
function readRequestBody(
  req,
  maxBytes = MAX_BODY_BYTES
) {
  return new Promise((resolve, reject) => {
    const chunks = [];

    let totalBytes = 0;
    let settled = false;

    const fail = (err) => {
      if (!settled) {
        settled = true;
        reject(err);
      }
    };

    req.on('data', (chunk) => {
      if (settled) {
        return;
      }

      totalBytes += chunk.length;

      if (totalBytes > maxBytes) {
        const err = new Error(
          `Request payload exceeds maximum size ` +
          `of ${maxBytes} bytes.`
        );

        err.statusCode = 413;

        fail(err);
        req.resume();

        return;
      }

      chunks.push(chunk);
    });

    req.on('end', () => {
      if (!settled) {
        settled = true;

        resolve(
          Buffer.concat(chunks).toString('utf8')
        );
      }
    });

    req.on('error', (err) => {
      fail(err);
    });

    req.on('aborted', () => {
      fail(new Error('Request was aborted by the client.'));
    });
  });
}

// ============================================================
// Request Payload Validation
// ============================================================

/**
 * Validate POST /api/v1/chain/mine request payload.
 *
 * @param {unknown} payload
 * @returns {object}
 */
function validateMinePayload(payload) {
  const errors = {};

  if (
    !payload ||
    typeof payload !== 'object' ||
    Array.isArray(payload)
  ) {
    return {
      valid: false,
      errors: {
        body: 'Request body must be a JSON object.',
      },
    };
  }

  // Validate SHA-256 record digest.
  if (
    typeof payload.record_digest !== 'string' ||
    !SHA256_HEX_REGEX.test(payload.record_digest)
  ) {
    errors.record_digest =
      'record_digest must be a 64-character ' +
      'hexadecimal SHA-256 string.';
  }

  // Validate originating service.
  if (
    typeof payload.origin_service !== 'string' ||
    payload.origin_service.trim().length === 0
  ) {
    errors.origin_service =
      'origin_service must be a non-empty string.';
  } else if (
    payload.origin_service.trim().length > 128
  ) {
    errors.origin_service =
      'origin_service must not exceed 128 characters.';
  }

  // Validate optional previous reference.
  if (
    payload.prev_ref !== undefined &&
    payload.prev_ref !== null
  ) {
    if (
      typeof payload.prev_ref !== 'string' ||
      payload.prev_ref.length > 255
    ) {
      errors.prev_ref =
        'prev_ref must be a string (max 255 chars) or null.';
    }
  }

  // Validate optional request ID.
  if (
    payload.request_id !== undefined &&
    payload.request_id !== null
  ) {
    if (
      typeof payload.request_id !== 'string' ||
      payload.request_id.trim().length === 0 ||
      payload.request_id.length > 128
    ) {
      errors.request_id =
        'request_id must be a non-empty string ' +
        '(max 128 chars) when provided.';
    }
  }

  // Validate optional emitted timestamp.
  if (
    payload.emitted_at !== undefined &&
    payload.emitted_at !== null
  ) {
    if (
      typeof payload.emitted_at !== 'string' ||
      Number.isNaN(Date.parse(payload.emitted_at))
    ) {
      errors.emitted_at =
        'emitted_at must be a valid timestamp string ' +
        'when provided.';
    }
  }

  if (Object.keys(errors).length > 0) {
    return {
      valid: false,
      errors,
    };
  }

  const requestId =
    typeof payload.request_id === 'string' &&
    payload.request_id.trim().length > 0
      ? payload.request_id.trim()
      : crypto.randomUUID();

  return {
    valid: true,
    data: {
      record_digest: payload.record_digest.toLowerCase(),
      origin_service: payload.origin_service.trim(),
      prev_ref: payload.prev_ref ?? null,
      record_meta: payload.record_meta ?? null,
      request_id: requestId,
      emitted_at: payload.emitted_at ?? null,
    },
  };
}

// ============================================================
// Blockchain HTTP API Server
// ============================================================

/**
 * Create a configured Node.js HTTP server for
 * the AttendChain local blockchain API.
 *
 * @param {object} [options]
 * @param {string} [options.host]
 * @param {number} [options.port]
 * @param {string} [options.apiKey]
 * @param {string} [options.ledgerFile]
 * @returns {http.Server}
 */
export function createBlockchainServer(options = {}) {
  const config = resolveConfig(options);

  ensureLedgerInitialized(config.ledgerFile);

  // Serialize append operations to prevent race conditions
  // during concurrent mining requests within this process.
  let writeQueue = Promise.resolve();

  const enqueueWrite = (task) => {
    const next = writeQueue.then(task, task);

    writeQueue = next.catch(() => {});

    return next;
  };

  const server = http.createServer(async (req, res) => {
    const timestamp = new Date().toISOString();

    const method = (req.method ?? 'GET').toUpperCase();

    try {
      const requestUrl = new URL(
        req.url ?? '/',
        'http://127.0.0.1'
      );

      const pathname = requestUrl.pathname;

      // ======================================================
      // 1. Public Health Check
      // GET /api/v1/chain/health
      // ======================================================

      if (pathname === '/api/v1/chain/health') {
        if (method !== 'GET') {
          sendJson(res, 405, {
            error: 'Method Not Allowed',
            message: 'Use GET for /api/v1/chain/health.',
            timestamp,
          });

          return;
        }

        const chain = readChainFromDisk(
          config.ledgerFile
        );

        const latest = chain[chain.length - 1];

        sendJson(res, 200, {
          ok: true,
          service: SERVICE_NAME,
          chain_length: chain.length,
          latest_block_hash: latest?.block_hash ?? null,
          timestamp,
        });

        return;
      }

      // ======================================================
      // Protected Route Matching
      // ======================================================

      const isMineRoute =
        pathname === '/api/v1/chain/mine';

      const isValidateRoute =
        pathname === '/api/v1/chain/validate';

      const blockMatch = pathname.match(
        /^\/api\/v1\/chain\/blocks\/([^/]+)$/
      );

      if (
        !isMineRoute &&
        !isValidateRoute &&
        !blockMatch
      ) {
        sendJson(res, 404, {
          error: 'Not Found',
          message: `Route ${method} ${pathname} does not exist.`,
          timestamp,
        });

        return;
      }

      // ======================================================
      // Protected API Authentication
      // ======================================================

      const providedKey =
        req.headers['x-blockchain-api-key'];

      if (!verifyApiKey(providedKey, config.apiKey)) {
        sendJson(res, 401, {
          error: 'Unauthorized',
          message:
            'Missing or invalid X-Blockchain-Api-Key header.',
          timestamp,
        });

        return;
      }

      // ======================================================
      // 2. Mine New Block
      // POST /api/v1/chain/mine
      // ======================================================

      if (isMineRoute) {
        if (method !== 'POST') {
          sendJson(res, 405, {
            error: 'Method Not Allowed',
            message: 'Use POST for /api/v1/chain/mine.',
            timestamp,
          });

          return;
        }

        let rawBody;

        try {
          rawBody = await readRequestBody(
            req,
            MAX_BODY_BYTES
          );
        } catch (err) {
          if (err?.statusCode === 413) {
            sendJson(res, 413, {
              error: 'Payload Too Large',
              message: 'Request body exceeds the 64KB limit.',
              timestamp,
            });

            return;
          }

          throw err;
        }

        // Parse request JSON.
        let parsedBody;

        try {
          parsedBody =
            rawBody.trim().length > 0
              ? JSON.parse(rawBody)
              : null;
        } catch {
          sendJson(res, 400, {
            error: 'Bad Request',
            message: 'Request body must be valid JSON.',
            timestamp,
          });

          return;
        }

        // Validate request payload.
        const validation = validateMinePayload(parsedBody);

        if (!validation.valid) {
          sendJson(res, 422, {
            error: 'Validation Failed',
            errors: validation.errors,
            timestamp,
          });

          return;
        }

        const {
          record_digest,
          origin_service,
          prev_ref,
          record_meta,
          request_id,
        } = validation.data;

        // Queue blockchain append operation.
        const minedBlock = await enqueueWrite(() => {
          const chain = readChainFromDisk(
            config.ledgerFile
          );

          const latest = chain[chain.length - 1];

          const minedAt = new Date().toISOString();

          const blockFields = {
            block_index: latest.block_index + 1,
            previous_block_hash: latest.block_hash,
            record_digest,
            prev_ref,
            origin_service,
            record_meta,
            mined_at: minedAt,
          };

          const newBlock = {
            block_index: blockFields.block_index,
            block_hash: computeBlockHash(blockFields),
            previous_block_hash:
              blockFields.previous_block_hash,
            record_digest: blockFields.record_digest,
            prev_ref: blockFields.prev_ref,
            origin_service: blockFields.origin_service,
            record_meta: blockFields.record_meta,
            mined_at: blockFields.mined_at,
          };

          chain.push(newBlock);

          saveChainAtomic(
            config.ledgerFile,
            chain
          );

          return newBlock;
        });

        sendJson(res, 201, {
          accepted: true,
          request_id,
          block: minedBlock,
          timestamp: new Date().toISOString(),
        });

        return;
      }

      // ======================================================
      // 3. Retrieve Block by SHA-256 Hash
      // GET /api/v1/chain/blocks/:block_hash
      // ======================================================

      if (blockMatch) {
        if (method !== 'GET') {
          sendJson(res, 405, {
            error: 'Method Not Allowed',
            message:
              'Use GET for /api/v1/chain/blocks/:block_hash.',
            timestamp,
          });

          return;
        }

        let targetHash;

        try {
          targetHash = decodeURIComponent(blockMatch[1])
            .trim()
            .toLowerCase();
        } catch {
          sendJson(res, 400, {
            error: 'Bad Request',
            message: 'Invalid block hash encoding.',
            timestamp,
          });

          return;
        }

        const chain = readChainFromDisk(
          config.ledgerFile
        );

        const foundBlock = chain.find(
          (blk) =>
            typeof blk?.block_hash === 'string' &&
            blk.block_hash.toLowerCase() === targetHash
        );

        if (!foundBlock) {
          sendJson(res, 404, {
            found: false,
            error: 'Block not found',
            timestamp,
          });

          return;
        }

        const expectedHash = computeBlockHash(foundBlock);
        const hashIntact = typeof foundBlock.block_hash === 'string' && foundBlock.block_hash === expectedHash;

        sendJson(res, 200, {
          found: true,
          hash_intact: hashIntact,
          block: foundBlock,
          timestamp,
        });

        return;
      }

      // ======================================================
      // 4. Validate Entire Blockchain
      // GET /api/v1/chain/validate
      // ======================================================

      if (isValidateRoute) {
        if (method !== 'GET') {
          sendJson(res, 405, {
            error: 'Method Not Allowed',
            message: 'Use GET for /api/v1/chain/validate.',
            timestamp,
          });

          return;
        }

        let chain;

        try {
          chain = readChainFromDisk(
            config.ledgerFile
          );
        } catch (err) {
          const message =
            err instanceof Error
              ? err.message
              : 'Ledger file is corrupted.';

          sendJson(res, 200, {
            chain_valid: false,
            valid: false,
            block_count: 0,
            broken_indices: [0],
            errors: [message],
            latest_block_hash: null,
            head_hash: null,
            error: message,
            timestamp,
          });

          return;
        }

        const result = validateChain(chain);

        sendJson(res, 200, {
          chain_valid: result.chain_valid,
          valid: result.chain_valid,
          block_count: result.block_count,
          broken_indices: result.broken_indices,
          errors: result.errors,
          latest_block_hash: result.latest_block_hash,
          head_hash: result.latest_block_hash,
          timestamp,
        });

        return;
      }
    } catch (err) {
      console.error(
        `[${SERVICE_NAME}] Request processing error:`,
        err
      );

      if (!res.headersSent && !res.destroyed) {
        sendJson(res, 500, {
          error: 'Internal Server Error',
          message:
            err instanceof Error
              ? err.message
              : 'Unexpected blockchain node error.',
          timestamp: new Date().toISOString(),
        });
      } else if (!res.destroyed) {
        res.destroy();
      }
    }
  });

  server.blockchainConfig = config;

  return server;
}

// ============================================================
// Direct Execution and Graceful Shutdown
// ============================================================

/**
 * Automatically start the service when invoked directly:
 *
 * node services/blockchain-node/server.mjs
 */

const isDirectRun =
  process.argv[1] !== undefined &&
  path.resolve(process.argv[1]) === __filename;

if (isDirectRun) {
  try {
    const config = resolveConfig();

    const server = createBlockchainServer(config);

    server.on('error', (err) => {
      console.error(
        `[${SERVICE_NAME}] Server error:`,
        err.message
      );

      process.exit(1);
    });

    server.listen(config.port, config.host, () => {
      const address = server.address();

      const boundPort =
        typeof address === 'object' && address
          ? address.port
          : config.port;

      const displayHost =
        config.host.includes(':')
          ? `[${config.host}]`
          : config.host;

      console.log('');
      console.log('================================================');
      console.log(' AttendChain Blockchain Verification API');
      console.log('================================================');
      console.log(` Service      : ${SERVICE_NAME}`);
      console.log(` Environment  : ${process.env.NODE_ENV ?? 'production'}`);
      console.log(` Node.js      : ${process.version}`);
      console.log(` Host         : ${config.host}`);
      console.log(` Port         : ${boundPort}`);
      console.log(` Environment  : ${ENV_FILE}`);
      console.log(` Ledger       : ${config.ledgerFile}`);
      console.log(' API Key      : Configured (hidden)');
      console.log(' Authentication: X-Blockchain-Api-Key');
      console.log('------------------------------------------------');
      console.log(` Base URL     : http://${displayHost}:${boundPort}`);
      console.log(` Health       : /api/v1/chain/health`);
      console.log(` Mine         : /api/v1/chain/mine`);
      console.log(` Validate     : /api/v1/chain/validate`);
      console.log(` Block Lookup : /api/v1/chain/blocks/:block_hash`);
      console.log('================================================');
      console.log('');
    });

    let shuttingDown = false;

    const shutdown = (signal) => {
      if (shuttingDown) {
        return;
      }

      shuttingDown = true;

      console.log(
        `[${SERVICE_NAME}] Received ${signal}, ` +
        'shutting down cleanly...'
      );

      server.close(() => {
        console.log(
          `[${SERVICE_NAME}] HTTP server closed.`
        );

        process.exit(0);
      });

      // Force shutdown if active connections do not close.
      const shutdownTimer = setTimeout(() => {
        console.error(
          `[${SERVICE_NAME}] Graceful shutdown timed out.`
        );

        process.exit(1);
      }, 10000);

      shutdownTimer.unref();
    };

    process.on('SIGINT', () => shutdown('SIGINT'));
    process.on('SIGTERM', () => shutdown('SIGTERM'));
  } catch (err) {
    console.error(
      `[${SERVICE_NAME}] Startup failed:`,
      err.message
    );

    process.exit(1);
  }
}