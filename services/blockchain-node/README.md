<!--
  Author: Leong Kai Sheng
  Module: Module 6 - Localhosted 3rd-Party Blockchain Verification API
  Description: Documentation, configuration, API contract, and live tamper-detection
               demo guide for the AttendChain localhosted blockchain microservice.
-->

# AttendChain Localhosted Blockchain Verification Node

Zero-dependency Node.js (`>= 18` / ES Module) microservice acting as AttendChain's localhosted 3rd-party blockchain anchoring & verification node for **Module 6 (Blockchain Audit Logging & Verification)**.

It maintains an append-only, SHA-256 hash-linked ledger persisted atomically to JSON on disk, initialized with a deterministic Genesis block (`block_index: 0`).

---

## Quick Start

```bash
# Start the local blockchain API on http://127.0.0.1:8545
node services/blockchain-node/server.mjs
```

### Run Automated Verification Tests

```bash
node --check services/blockchain-node/server.mjs
node services/blockchain-node/test-chain.mjs
```

The test suite spins up an ephemeral localhost instance with an isolated temporary ledger file, verifies health checks, API key authentication (`401`), payload size caps (`413`), block mining (`201`), hash lookup (`200`/`404`), chain validation (`chain_valid: true`), and live on-disk tamper detection (`chain_valid: false`).

---

## Environment Variables

| Variable | Default | Description |
| --- | --- | --- |
| `BLOCKCHAIN_HOST` | `127.0.0.1` | Bind address for the HTTP server. |
| `BLOCKCHAIN_PORT` | `8545` | TCP port for the HTTP server. |
| `BLOCKCHAIN_API_KEY` | `attendchain-local-chain-key` | Shared secret expected in the `X-Blockchain-Api-Key` header (compared in constant time via `crypto.timingSafeEqual`). |
| `BLOCKCHAIN_LEDGER_FILE` | `services/blockchain-node/data/chain.json` | Persistent JSON ledger file path (created automatically with Genesis block on first run). |

Example startup with custom settings:

```bash
BLOCKCHAIN_HOST=127.0.0.1 \
BLOCKCHAIN_PORT=8545 \
BLOCKCHAIN_API_KEY=attendchain-local-chain-key \
BLOCKCHAIN_LEDGER_FILE=services/blockchain-node/data/chain.json \
node services/blockchain-node/server.mjs
```

---

## Block Hash Specification

Every block's `block_hash` is computed deterministically as:

```text
SHA-256(JSON.stringify({
  block_index,
  previous_block_hash,
  record_digest,
  prev_ref,
  origin_service,
  record_meta,
  mined_at
}))
```

- **Genesis block (`block_index: 0`)**: `previous_block_hash` = `0000...0000` (64 zeros), `record_digest` = `0000...0000` (64 zeros).
- **Subsequent blocks (`block_index >= 1`)**: `previous_block_hash` must equal the `block_hash` of block `block_index - 1`.

---

## REST API Contract

All non-health endpoints require the header:

```http
X-Blockchain-Api-Key: attendchain-local-chain-key
```

### 1. `GET /api/v1/chain/health` *(Public)*

Returns node health and current chain tip metadata.

**Response (`200 OK`)**
```json
{
  "ok": true,
  "service": "attendchain-local-blockchain",
  "chain_length": 1,
  "latest_block_hash": "a3f1...",
  "timestamp": "2026-12-05T08:00:00.000Z"
}
```

### 2. `POST /api/v1/chain/mine` *(Protected)*

Validates and appends a new SHA-256 anchored block atomically to the ledger file. Rejects request bodies larger than **64 KB** (`413 Payload Too Large`).

**Request Body**
```json
{
  "record_digest": "64-character lowercase hex SHA-256 hash",
  "origin_service": "attendchain-laravel-api",
  "prev_ref": "optional previous log hash or null",
  "record_meta": { "log_id": 1, "action": "ATTENDANCE_MARKED" },
  "request_id": "optional-idempotency-or-trace-id",
  "emitted_at": "2026-12-05T08:05:00.000Z"
}
```

**Response (`201 Created`)**
```json
{
  "accepted": true,
  "request_id": "optional-idempotency-or-trace-id",
  "block": {
    "block_index": 1,
    "block_hash": "...",
    "previous_block_hash": "...",
    "record_digest": "...",
    "prev_ref": "...",
    "origin_service": "attendchain-laravel-api",
    "record_meta": { "log_id": 1, "action": "ATTENDANCE_MARKED" },
    "mined_at": "2026-12-05T08:05:00.123Z"
  },
  "timestamp": "2026-12-05T08:05:00.124Z"
}
```

### 3. `GET /api/v1/chain/blocks/:block_hash` *(Protected)*

Looks up a mined block by its 64-character SHA-256 `block_hash`.

- **`200 OK`**: `{ "found": true, "block": { ... }, "timestamp": "..." }`
- **`404 Not Found`**: `{ "found": false, "error": "Block not found", "timestamp": "..." }`

### 4. `GET /api/v1/chain/validate` *(Protected)*

Reads the ledger from disk, recomputes every block's SHA-256 hash, and verifies every `previous_block_hash` link from Genesis (`0`) to the tip.

**Response (`200 OK`)**
```json
{
  "chain_valid": true,
  "valid": true,
  "block_count": 3,
  "broken_indices": [],
  "errors": [],
  "latest_block_hash": "...",
  "head_hash": "...",
  "timestamp": "2026-12-05T08:06:00.000Z"
}
```

---

## Live `curl` Demo & Tamper-Detection Walkthrough

### Step 1: Start the Blockchain Node

```bash
node services/blockchain-node/server.mjs
```

### Step 2: Check Node Health

```bash
curl -s http://127.0.0.1:8545/api/v1/chain/health | jq
```

### Step 3: Verify Unauthorized Mining Is Rejected (`401`)

```bash
curl -i -X POST http://127.0.0.1:8545/api/v1/chain/mine \
  -H "Content-Type: application/json" \
  -d '{"record_digest":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","origin_service":"attendchain-laravel-api"}'
```

### Step 4: Mine a Verified Audit Block (`201`)

```bash
DIGEST=$(printf '%s' '{"action":"ATTENDANCE_MARKED","student":"25WMR09801"}' | shasum -a 256 | awk '{print $1}')

BLOCK_JSON=$(curl -s -X POST http://127.0.0.1:8545/api/v1/chain/mine \
  -H "Content-Type: application/json" \
  -H "X-Blockchain-Api-Key: attendchain-local-chain-key" \
  -d "{
    \"request_id\": \"demo-req-001\",
    \"record_digest\": \"${DIGEST}\",
    \"prev_ref\": \"0000000000000000000000000000000000000000000000000000000000000000\",
    \"origin_service\": \"attendchain-laravel-api\",
    \"record_meta\": {\"log_id\": 1, \"action\": \"ATTENDANCE_MARKED\"}
  }")

echo "$BLOCK_JSON" | jq
BLOCK_HASH=$(echo "$BLOCK_JSON" | jq -r '.block.block_hash')
```

### Step 5: Retrieve Block by Hash & Validate Chain

```bash
curl -s "http://127.0.0.1:8545/api/v1/chain/blocks/${BLOCK_HASH}" \
  -H "X-Blockchain-Api-Key: attendchain-local-chain-key" | jq

curl -s http://127.0.0.1:8545/api/v1/chain/validate \
  -H "X-Blockchain-Api-Key: attendchain-local-chain-key" | jq
```

Expected: `"chain_valid": true`, `"broken_indices": []`.

### Step 6: Simulate On-Disk Ledger Tampering & Detect It Live

Modify any field inside `services/blockchain-node/data/chain.json` (for example, alter block 1's `record_meta.action`):

```bash
node -e '
  const fs = require("node:fs");
  const file = "services/blockchain-node/data/chain.json";
  const chain = JSON.parse(fs.readFileSync(file, "utf8"));
  chain[1].record_meta.action = "ATTENDANCE_FORGED";
  fs.writeFileSync(file, JSON.stringify(chain, null, 2) + "\n");
'
```

Now re-run chain validation:

```bash
curl -s http://127.0.0.1:8545/api/v1/chain/validate \
  -H "X-Blockchain-Api-Key: attendchain-local-chain-key" | jq
```

Expected: `"chain_valid": false`, `"broken_indices": [1]`.
