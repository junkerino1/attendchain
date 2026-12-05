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

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const SERVICE_NAME = 'attendchain-local-blockchain';
const MAX_BODY_BYTES = 64 * 1024; // 64KB hard payload cap
const ZERO_HASH = '0'.repeat(64);
const SHA256_HEX_REGEX = /^[a-f0-9]{64}$/i;
const GENESIS_MINED_AT = '2026-01-01T00:00:00.000Z';

/**
 * Resolve runtime configuration from explicit options and environment variables.
 *
 * @param {object} [options]
 * @returns {{ host: string, port: number, apiKey: string, ledgerFile: string }}
 */
export function resolveConfig(options = {}) {
  const host = options.host ?? process.env.BLOCKCHAIN_HOST ?? '127.0.0.1';
  const rawPort = options.port ?? process.env.BLOCKCHAIN_PORT ?? 8545;
  const port = Number.parseInt(String(rawPort), 10);
  const apiKey = options.apiKey ?? process.env.BLOCKCHAIN_API_KEY ?? 'attendchain-local-chain-key';

  const envLedger = process.env.BLOCKCHAIN_LEDGER_FILE;
  const defaultLedger = path.resolve(__dirname, 'data', 'chain.json');
  const ledgerFile = options.ledgerFile
    ? path.resolve(options.ledgerFile)
    : envLedger
      ? path.resolve(process.cwd(), envLedger)
      : defaultLedger;

  return {
    host,
    port: Number.isNaN(port) ? 8545 : port,
    apiKey,
    ledgerFile,
  };
}

/**
 * Compute deterministic SHA-256 hash for a block using the canonical field order.
 *
 * Formula:
 * SHA-256(JSON.stringify({ block_index, previous_block_hash, record_digest, prev_ref, origin_service, record_meta, mined_at }))
 *
 * @param {object} block
 * @returns {string} 64-char lowercase hex SHA-256 digest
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

  return crypto.createHash('sha256').update(canonical, 'utf8').digest('hex');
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

/**
 * Atomically persist the blockchain array to disk via temp-file + rename.
 *
 * @param {string} ledgerFile
 * @param {Array<object>} chain
 */
function saveChainAtomic(ledgerFile, chain) {
  const dir = path.dirname(ledgerFile);
  fs.mkdirSync(dir, { recursive: true });

  const suffix = `${process.pid}.${Date.now()}.${crypto.randomBytes(4).toString('hex')}`;
  const tmpFile = `${ledgerFile}.${suffix}.tmp`;
  const serialized = `${JSON.stringify(chain, null, 2)}\n`;

  try {
    fs.writeFileSync(tmpFile, serialized, { encoding: 'utf8', mode: 0o600 });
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
 * Ensure the ledger file exists on disk; initialize with Genesis block if absent.
 *
 * @param {string} ledgerFile
 */
function ensureLedgerInitialized(ledgerFile) {
  if (!fs.existsSync(ledgerFile)) {
    saveChainAtomic(ledgerFile, [createGenesisBlock()]);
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
    throw new Error('Ledger file does not contain a non-empty block array.');
  }

  return parsed;
}

/**
 * Recompute SHA-256 hashes and verify previous_block_hash links across the entire chain.
 *
 * @param {Array<object>} chain
 * @returns {{ chain_valid: boolean, block_count: number, broken_indices: number[], latest_block_hash: string | null }}
 */
export function validateChain(chain) {
  if (!Array.isArray(chain) || chain.length === 0) {
    return {
      chain_valid: false,
      block_count: 0,
      broken_indices: [0],
      errors: ['Ledger contains no blocks (missing genesis block).'],
      latest_block_hash: null,
    };
  }

  const brokenSet = new Set();
  const errors = [];

  for (let i = 0; i < chain.length; i += 1) {
    const block = chain[i];

    if (!block || typeof block !== 'object') {
      brokenSet.add(i);
      errors.push(`Block #${i} is not a valid block object.`);
      continue;
    }

    if (block.block_index !== i) {
      brokenSet.add(i);
      errors.push(`Block index discontinuity at position ${i} (found ${String(block.block_index)}).`);
    }

    if (i === 0) {
      if (block.previous_block_hash !== ZERO_HASH || block.record_digest !== ZERO_HASH) {
        brokenSet.add(0);
        errors.push('Genesis block #0 previous_block_hash or record_digest is invalid.');
      }
    } else {
      const prevBlock = chain[i - 1];
      if (!prevBlock || typeof prevBlock.block_hash !== 'string' || block.previous_block_hash !== prevBlock.block_hash) {
        brokenSet.add(i);
        errors.push(`Broken previous_block_hash link at block #${i}.`);
      }
    }

    const expectedHash = computeBlockHash(block);
    if (typeof block.block_hash !== 'string' || block.block_hash !== expectedHash) {
      brokenSet.add(i);
      errors.push(`Block #${i} SHA-256 hash mismatch (ledger tampered).`);
    }
  }

  const brokenIndices = Array.from(brokenSet).sort((a, b) => a - b);
  const latestBlock = chain[chain.length - 1];
  const latestBlockHash = latestBlock && typeof latestBlock.block_hash === 'string'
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

/**
 * Constant-time API key comparison using SHA-256 digests + crypto.timingSafeEqual.
 *
 * @param {string | string[] | undefined} providedHeader
 * @param {string} expectedKey
 * @returns {boolean}
 */
function verifyApiKey(providedHeader, expectedKey) {
  if (typeof providedHeader !== 'string' || providedHeader.length === 0) {
    return false;
  }
  if (typeof expectedKey !== 'string' || expectedKey.length === 0) {
    return false;
  }

  const providedHash = crypto.createHash('sha256').update(providedHeader, 'utf8').digest();
  const expectedHash = crypto.createHash('sha256').update(expectedKey, 'utf8').digest();

  return crypto.timingSafeEqual(providedHash, expectedHash);
}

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
 * Read a request body stream up to MAX_BODY_BYTES.
 *
 * @param {http.IncomingMessage} req
 * @param {number} maxBytes
 * @returns {Promise<string>}
 */
function readRequestBody(req, maxBytes = MAX_BODY_BYTES) {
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
        const err = new Error(`Request payload exceeds maximum size of ${maxBytes} bytes.`);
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
        resolve(Buffer.concat(chunks).toString('utf8'));
      }
    });

    req.on('error', (err) => {
      fail(err);
    });
  });
}

/**
 * Validate POST /api/v1/chain/mine request payload.
 *
 * @param {unknown} payload
 * @returns {{ valid: true, data: object } | { valid: false, errors: Record<string, string> }}
 */
function validateMinePayload(payload) {
  const errors = {};

  if (!payload || typeof payload !== 'object' || Array.isArray(payload)) {
    return {
      valid: false,
      errors: { body: 'Request body must be a JSON object.' },
    };
  }

  if (typeof payload.record_digest !== 'string' || !SHA256_HEX_REGEX.test(payload.record_digest)) {
    errors.record_digest = 'record_digest must be a 64-character hexadecimal SHA-256 string.';
  }

  if (typeof payload.origin_service !== 'string' || payload.origin_service.trim().length === 0) {
    errors.origin_service = 'origin_service must be a non-empty string.';
  } else if (payload.origin_service.trim().length > 128) {
    errors.origin_service = 'origin_service must not exceed 128 characters.';
  }

  if (payload.prev_ref !== undefined && payload.prev_ref !== null) {
    if (typeof payload.prev_ref !== 'string' || payload.prev_ref.length > 255) {
      errors.prev_ref = 'prev_ref must be a string (max 255 chars) or null.';
    }
  }

  if (payload.request_id !== undefined && payload.request_id !== null) {
    if (typeof payload.request_id !== 'string' || payload.request_id.trim().length === 0 || payload.request_id.length > 128) {
      errors.request_id = 'request_id must be a non-empty string (max 128 chars) when provided.';
    }
  }

  if (payload.emitted_at !== undefined && payload.emitted_at !== null) {
    if (typeof payload.emitted_at !== 'string' || Number.isNaN(Date.parse(payload.emitted_at))) {
      errors.emitted_at = 'emitted_at must be a valid ISO-8601 timestamp string when provided.';
    }
  }

  if (Object.keys(errors).length > 0) {
    return { valid: false, errors };
  }

  const requestId = typeof payload.request_id === 'string' && payload.request_id.trim().length > 0
    ? payload.request_id.trim()
    : crypto.randomUUID();

  return {
    valid: true,
    data: {
      record_digest: payload.record_digest.toLowerCase(),
      origin_service: payload.origin_service.trim(),
      prev_ref: payload.prev_ref ?? null,
      record_meta: payload.record_meta !== undefined ? payload.record_meta : null,
      request_id: requestId,
      emitted_at: payload.emitted_at ?? null,
    },
  };
}

/**
 * Create a configured Node.js HTTP server for the AttendChain local blockchain API.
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

  // Serialize append operations to avoid race conditions during concurrent mining.
  let writeQueue = Promise.resolve();

  const enqueueWrite = (task) => {
    const next = writeQueue.then(task, task);
    writeQueue = next.catch(() => {});
    return next;
  };

  const server = http.createServer(async (req, res) => {
    const timestamp = new Date().toISOString();
    const method = (req.method ?? 'GET').toUpperCase();
    const requestUrl = new URL(req.url ?? '/', `http://${req.headers.host ?? '127.0.0.1'}`);
    const pathname = requestUrl.pathname;

    try {
      // 1. Public health check: GET /api/v1/chain/health
      if (pathname === '/api/v1/chain/health') {
        if (method !== 'GET') {
          sendJson(res, 405, {
            error: 'Method Not Allowed',
            message: 'Use GET for /api/v1/chain/health.',
            timestamp,
          });
          return;
        }

        const chain = readChainFromDisk(config.ledgerFile);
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

      // Match protected endpoints
      const isMineRoute = pathname === '/api/v1/chain/mine';
      const isValidateRoute = pathname === '/api/v1/chain/validate';
      const blockMatch = pathname.match(/^\/api\/v1\/chain\/blocks\/([^/]+)$/);

      if (!isMineRoute && !isValidateRoute && !blockMatch) {
        sendJson(res, 404, {
          error: 'Not Found',
          message: `Route ${method} ${pathname} does not exist.`,
          timestamp,
        });
        return;
      }

      // Constant-time API key authentication for all non-health endpoints
      const providedKey = req.headers['x-blockchain-api-key'];
      if (!verifyApiKey(providedKey, config.apiKey)) {
        sendJson(res, 401, {
          error: 'Unauthorized',
          message: 'Missing or invalid X-Blockchain-Api-Key header.',
          timestamp,
        });
        return;
      }

      // 2. Mine a new block: POST /api/v1/chain/mine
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
          rawBody = await readRequestBody(req, MAX_BODY_BYTES);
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

        let parsedBody;
        try {
          parsedBody = rawBody.trim().length > 0 ? JSON.parse(rawBody) : null;
        } catch {
          sendJson(res, 400, {
            error: 'Bad Request',
            message: 'Request body must be valid JSON.',
            timestamp,
          });
          return;
        }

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

        const minedBlock = await enqueueWrite(() => {
          const chain = readChainFromDisk(config.ledgerFile);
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
            previous_block_hash: blockFields.previous_block_hash,
            record_digest: blockFields.record_digest,
            prev_ref: blockFields.prev_ref,
            origin_service: blockFields.origin_service,
            record_meta: blockFields.record_meta,
            mined_at: blockFields.mined_at,
          };

          chain.push(newBlock);
          saveChainAtomic(config.ledgerFile, chain);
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

      // 3. Look up block by hash: GET /api/v1/chain/blocks/:block_hash
      if (blockMatch) {
        if (method !== 'GET') {
          sendJson(res, 405, {
            error: 'Method Not Allowed',
            message: 'Use GET for /api/v1/chain/blocks/:block_hash.',
            timestamp,
          });
          return;
        }

        const targetHash = decodeURIComponent(blockMatch[1]).trim().toLowerCase();
        const chain = readChainFromDisk(config.ledgerFile);
        const foundBlock = chain.find(
          (blk) => typeof blk?.block_hash === 'string' && blk.block_hash.toLowerCase() === targetHash,
        );

        if (!foundBlock) {
          sendJson(res, 404, {
            found: false,
            error: 'Block not found',
            timestamp,
          });
          return;
        }

        sendJson(res, 200, {
          found: true,
          block: foundBlock,
          timestamp,
        });
        return;
      }

      // 4. Validate entire chain integrity: GET /api/v1/chain/validate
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
          chain = readChainFromDisk(config.ledgerFile);
        } catch (err) {
          const message = err instanceof Error ? err.message : 'Ledger file is corrupted.';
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
      }
    } catch (err) {
      sendJson(res, 500, {
        error: 'Internal Server Error',
        message: err instanceof Error ? err.message : 'Unexpected blockchain node error.',
        timestamp: new Date().toISOString(),
      });
    }
  });

  server.blockchainConfig = config;
  return server;
}

// Auto-start when invoked directly via `node services/blockchain-node/server.mjs`
const isDirectRun =
  process.argv[1] !== undefined &&
  path.resolve(process.argv[1]) === __filename;

if (isDirectRun) {
  const config = resolveConfig();
  const server = createBlockchainServer(config);

  server.listen(config.port, config.host, () => {
    const address = server.address();
    const boundPort = typeof address === 'object' && address ? address.port : config.port;
    console.log(
      `[${SERVICE_NAME}] Listening on http://${config.host}:${boundPort} (ledger: ${config.ledgerFile})`,
    );
  });

  const shutdown = (signal) => {
    console.log(`[${SERVICE_NAME}] Received ${signal}, shutting down cleanly...`);
    server.close(() => {
      process.exit(0);
    });
  };

  process.on('SIGINT', () => shutdown('SIGINT'));
  process.on('SIGTERM', () => shutdown('SIGTERM'));
}
