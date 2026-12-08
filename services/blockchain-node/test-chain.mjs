/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Localhosted 3rd-Party Blockchain Verification API
 * Description: Automated verification test suite using node:assert that validates
 *              health checks, API key auth, block mining, hash chaining, block lookup,
 *              payload bounds, and on-disk ledger tamper detection.
 */

import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { createBlockchainServer, computeBlockHash } from './server.mjs';

const TEST_API_KEY = 'test-attendchain-blockchain-key-2026';

/**
 * Start a blockchain server bound to an ephemeral localhost port.
 *
 * @param {string} ledgerFile
 * @returns {Promise<{ server: import('node:http').Server, baseUrl: string }>}
 */
async function startEphemeralServer(ledgerFile) {
  const server = createBlockchainServer({
    host: '127.0.0.1',
    port: 0,
    apiKey: TEST_API_KEY,
    ledgerFile,
  });

  await new Promise((resolve, reject) => {
    server.once('error', reject);
    server.listen(0, '127.0.0.1', resolve);
  });

  const addr = server.address();
  assert.ok(addr && typeof addr === 'object', 'Server must bind to an ephemeral TCP port');

  return {
    server,
    baseUrl: `http://127.0.0.1:${addr.port}`,
  };
}

/**
 * Close an HTTP server cleanly.
 *
 * @param {import('node:http').Server} server
 * @returns {Promise<void>}
 */
async function closeServer(server) {
  await new Promise((resolve, reject) => {
    server.close((err) => (err ? reject(err) : resolve()));
  });
}

/**
 * Helper for JSON HTTP requests against the ephemeral test server.
 *
 * @param {string} url
 * @param {RequestInit} [init]
 * @returns {Promise<{ status: number, body: any }>}
 */
async function requestJson(url, init = {}) {
  const response = await fetch(url, init);
  const body = await response.json();
  return { status: response.status, body };
}

async function runTests() {
  const tempDir = fs.mkdtempSync(path.join(os.tmpdir(), 'attendchain-chain-test-'));
  const ledgerFile = path.join(tempDir, 'chain.json');

  let activeServer = null;

  try {
    const started = await startEphemeralServer(ledgerFile);
    activeServer = started.server;
    const { baseUrl } = started;

    // 1. Public health check (Genesis block should exist)
    {
      const { status, body } = await requestJson(`${baseUrl}/api/v1/chain/health`);
      assert.equal(status, 200, 'Health endpoint should return HTTP 200');
      assert.equal(body.ok, true);
      assert.equal(body.service, 'attendchain-local-blockchain');
      assert.equal(body.chain_length, 1, 'Fresh chain must start with Genesis block only');
      assert.match(body.latest_block_hash, /^[a-f0-9]{64}$/);
      assert.ok(typeof body.timestamp === 'string' && !Number.isNaN(Date.parse(body.timestamp)));
      console.log('  [PASS] GET /api/v1/chain/health returns genesis status');
    }

    // 2. Unauthorized mining rejected with 401 (missing key & wrong key)
    {
      const sampleDigest = crypto.createHash('sha256').update('unauth-attempt').digest('hex');

      const missingKeyRes = await requestJson(`${baseUrl}/api/v1/chain/mine`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          record_digest: sampleDigest,
          origin_service: 'attendchain-laravel-api',
        }),
      });
      assert.equal(missingKeyRes.status, 401, 'Missing API key must return HTTP 401');

      const wrongKeyRes = await requestJson(`${baseUrl}/api/v1/chain/mine`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Blockchain-Api-Key': 'wrong-key-value',
        },
        body: JSON.stringify({
          record_digest: sampleDigest,
          origin_service: 'attendchain-laravel-api',
        }),
      });
      assert.equal(wrongKeyRes.status, 401, 'Invalid API key must return HTTP 401');
      console.log('  [PASS] Unauthorized mining rejected with 401');
    }

    // 3. Oversized payload (>64KB) rejected with 413
    {
      const oversizedPayload = JSON.stringify({
        record_digest: crypto.createHash('sha256').update('oversized').digest('hex'),
        origin_service: 'attendchain-laravel-api',
        record_meta: { padding: 'x'.repeat(70 * 1024) },
      });

      const res = await requestJson(`${baseUrl}/api/v1/chain/mine`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Blockchain-Api-Key': TEST_API_KEY,
        },
        body: oversizedPayload,
      });
      assert.equal(res.status, 413, 'Payload larger than 64KB must return HTTP 413');
      console.log('  [PASS] Oversized mine payload (>64KB) rejected with 413');
    }

    // 4. Mine 2 linked blocks and assert distinct SHA-256 hashes and strict chaining
    let block1;
    let block2;
    {
      const digest1 = crypto.createHash('sha256').update('audit-log-1:ATTENDANCE_MARKED').digest('hex');
      const digest2 = crypto.createHash('sha256').update('audit-log-2:LEAVE_APPROVED').digest('hex');

      const res1 = await requestJson(`${baseUrl}/api/v1/chain/mine`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Blockchain-Api-Key': TEST_API_KEY,
        },
        body: JSON.stringify({
          request_id: 'req-audit-001',
          record_digest: digest1,
          prev_ref: '0'.repeat(64),
          origin_service: 'attendchain-laravel-api',
          record_meta: { log_id: 101, action: 'ATTENDANCE_MARKED', actor_id: 4 },
          emitted_at: '2026-12-05T08:30:00.000Z',
        }),
      });

      assert.equal(res1.status, 201, 'Mining block 1 must return HTTP 201');
      assert.equal(res1.body.accepted, true);
      assert.equal(res1.body.request_id, 'req-audit-001');
      block1 = res1.body.block;
      assert.equal(block1.block_index, 1);
      assert.equal(block1.record_digest, digest1);
      assert.equal(block1.block_hash, computeBlockHash(block1));

      const res2 = await requestJson(`${baseUrl}/api/v1/chain/mine`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Blockchain-Api-Key': TEST_API_KEY,
        },
        body: JSON.stringify({
          request_id: 'req-audit-002',
          record_digest: digest2,
          prev_ref: digest1,
          origin_service: 'attendchain-laravel-api',
          record_meta: { log_id: 102, action: 'LEAVE_APPROVED', actor_id: 1 },
          emitted_at: '2026-12-05T09:15:00.000Z',
        }),
      });

      assert.equal(res2.status, 201, 'Mining block 2 must return HTTP 201');
      assert.equal(res2.body.accepted, true);
      assert.equal(res2.body.request_id, 'req-audit-002');
      block2 = res2.body.block;
      assert.equal(block2.block_index, 2);
      assert.equal(block2.record_digest, digest2);
      assert.notEqual(block1.block_hash, block2.block_hash, 'Mined block hashes must be distinct');
      assert.equal(block2.previous_block_hash, block1.block_hash, 'Block 2 must link to block 1 hash');
      assert.equal(block2.block_hash, computeBlockHash(block2));
      console.log('  [PASS] Mined 2 linked blocks (201) with verified SHA-256 hashes');
    }

    // 5. Lookup existing block by hash (200) and unknown hash (404)
    {
      const foundRes = await requestJson(`${baseUrl}/api/v1/chain/blocks/${block1.block_hash}`, {
        headers: { 'X-Blockchain-Api-Key': TEST_API_KEY },
      });
      assert.equal(foundRes.status, 200);
      assert.equal(foundRes.body.found, true);
      assert.equal(foundRes.body.hash_intact, true, 'Intact block lookup must report hash_intact: true');
      assert.equal(foundRes.body.block.block_hash, block1.block_hash);
      assert.equal(foundRes.body.block.block_index, 1);

      const unknownHash = 'f'.repeat(64);
      const notFoundRes = await requestJson(`${baseUrl}/api/v1/chain/blocks/${unknownHash}`, {
        headers: { 'X-Blockchain-Api-Key': TEST_API_KEY },
      });
      assert.equal(notFoundRes.status, 404);
      assert.equal(notFoundRes.body.found, false);
      assert.equal(notFoundRes.body.error, 'Block not found');
      console.log('  [PASS] GET /api/v1/chain/blocks/:hash finds mined block and returns 404 for unknown');
    }

    // 6. Validate untampered chain -> chain_valid: true
    {
      const validateRes = await requestJson(`${baseUrl}/api/v1/chain/validate`, {
        headers: { 'X-Blockchain-Api-Key': TEST_API_KEY },
      });
      assert.equal(validateRes.status, 200);
      assert.equal(validateRes.body.chain_valid, true);
      assert.equal(validateRes.body.valid, true);
      assert.equal(validateRes.body.block_count, 3);
      assert.deepEqual(validateRes.body.broken_indices, []);
      assert.deepEqual(validateRes.body.errors, []);
      assert.equal(validateRes.body.latest_block_hash, block2.block_hash);
      assert.equal(validateRes.body.head_hash, block2.block_hash);
      console.log('  [PASS] GET /api/v1/chain/validate returns chain_valid: true for intact ledger');
    }

    // 7. Tamper with block 1 in the JSON ledger on disk and verify tamper detection
    {
      const rawLedger = JSON.parse(fs.readFileSync(ledgerFile, 'utf8'));
      rawLedger[1].record_meta.action = 'ATTENDANCE_FORGED';
      fs.writeFileSync(ledgerFile, `${JSON.stringify(rawLedger, null, 2)}\n`, 'utf8');

      // Direct check on running server (reads live ledger from disk)
      const directTamperRes = await requestJson(`${baseUrl}/api/v1/chain/validate`, {
        headers: { 'X-Blockchain-Api-Key': TEST_API_KEY },
      });
      assert.equal(directTamperRes.status, 200);
      assert.equal(directTamperRes.body.chain_valid, false, 'Tampered ledger must fail validation');
      assert.equal(directTamperRes.body.valid, false);
      assert.ok(
        directTamperRes.body.broken_indices.includes(1),
        'broken_indices must include tampered block index 1',
      );
      assert.ok(Array.isArray(directTamperRes.body.errors) && directTamperRes.body.errors.length > 0);

      // Single-block lookup must also detect tampering via hash_intact: false
      const tamperedBlockLookup = await requestJson(`${baseUrl}/api/v1/chain/blocks/${block1.block_hash}`, {
        headers: { 'X-Blockchain-Api-Key': TEST_API_KEY },
      });
      assert.equal(tamperedBlockLookup.status, 200);
      assert.equal(tamperedBlockLookup.body.found, true);
      assert.equal(
        tamperedBlockLookup.body.hash_intact,
        false,
        'Mutating block metadata without recomputing block_hash must set hash_intact: false',
      );

      // Restart a fresh server instance against the tampered ledger to verify cold-reload detection
      await closeServer(activeServer);
      activeServer = null;

      const restarted = await startEphemeralServer(ledgerFile);
      activeServer = restarted.server;

      const reloadedTamperRes = await requestJson(`${restarted.baseUrl}/api/v1/chain/validate`, {
        headers: { 'X-Blockchain-Api-Key': TEST_API_KEY },
      });
      assert.equal(reloadedTamperRes.status, 200);
      assert.equal(reloadedTamperRes.body.chain_valid, false);
      assert.equal(reloadedTamperRes.body.valid, false);
      assert.deepEqual(reloadedTamperRes.body.broken_indices, [1]);

      const reloadedBlockLookup = await requestJson(`${restarted.baseUrl}/api/v1/chain/blocks/${block1.block_hash}`, {
        headers: { 'X-Blockchain-Api-Key': TEST_API_KEY },
      });
      assert.equal(reloadedBlockLookup.status, 200);
      assert.equal(reloadedBlockLookup.body.found, true);
      assert.equal(reloadedBlockLookup.body.hash_intact, false);
      console.log('  [PASS] On-disk tampering detected via validate & single-block hash_intact immediately and across reload (broken_indices: [1])');
    }

    console.log('\nAll AttendChain local blockchain verification tests passed.');
  } finally {
    if (activeServer) {
      await closeServer(activeServer);
    }
    fs.rmSync(tempDir, { recursive: true, force: true });
  }
}

runTests().catch((err) => {
  console.error('\nBlockchain verification test failed:', err);
  process.exit(1);
});
