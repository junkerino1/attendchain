<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Object Adapter Adaptee implementing a self-contained append-only JSON
 *              SHA-256 hash-chain ledger with file locking, genesis block, and audit checks.
 */

namespace App\Patterns\Adapter\Blockchain\Adaptees;

use RuntimeException;

class EmbeddedHashChainEngine
{
    private const GENESIS_PREVIOUS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';
    private const GENESIS_TIMESTAMP = '2026-01-01T00:00:00Z';

    /** @var array<int, array<string, mixed>>|null */
    private ?array $memoryBlocks = null;

    public function __construct(
        private readonly ?string $overrideLedgerPath = null
    ) {
    }

    /**
     * Append a new SHA-256 chained block containing the given audit record digest.
     *
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public function appendBlockEntry(string $recordDigest, array $metadata = []): array
    {
        $normalizedMetadata = $this->canonicalizeArray($metadata);
        $timestamp = now()->utc()->format('Y-m-d\TH:i:s\Z');

        if ($this->isInMemory()) {
            $blocks = $this->ensureMemoryInitialized();
            $previousBlock = $blocks[array_key_last($blocks)];
            $newBlock = $this->createBlock(
                index: (int) $previousBlock['index'] + 1,
                previousBlockHash: (string) $previousBlock['block_hash'],
                recordDigest: $recordDigest,
                metadata: $normalizedMetadata,
                timestamp: $timestamp,
            );
            $blocks[] = $newBlock;
            $this->memoryBlocks = $blocks;

            return $newBlock;
        }

        return $this->withFileLock(function (array $blocks) use ($recordDigest, $normalizedMetadata, $timestamp): array {
            $previousBlock = $blocks[array_key_last($blocks)];
            $newBlock = $this->createBlock(
                index: (int) $previousBlock['index'] + 1,
                previousBlockHash: (string) $previousBlock['block_hash'],
                recordDigest: $recordDigest,
                metadata: $normalizedMetadata,
                timestamp: $timestamp,
            );
            $blocks[] = $newBlock;

            return ['blocks' => $blocks, 'result' => $newBlock];
        });
    }

    /**
     * Look up a block by its block hash and verify its internal SHA-256 integrity.
     *
     * @return array<string, mixed>|null
     */
    public function inspectBlockDigest(string $blockHash): ?array
    {
        if (trim($blockHash) === '') {
            return null;
        }

        $blocks = $this->readBlocks();

        foreach ($blocks as $block) {
            $storedBlockHash = (string) ($block['block_hash'] ?? '');
            if ($storedBlockHash !== '' && hash_equals($storedBlockHash, $blockHash)) {
                $expectedHash = $this->computeBlockHash(
                    index: (int) ($block['index'] ?? -1),
                    previousBlockHash: (string) ($block['previous_block_hash'] ?? ''),
                    recordDigest: (string) ($block['record_digest'] ?? ''),
                    metadata: is_array($block['metadata'] ?? null) ? $block['metadata'] : [],
                    timestamp: (string) ($block['timestamp'] ?? ''),
                );

                return array_merge($block, [
                    'hash_intact' => hash_equals($expectedHash, $storedBlockHash),
                ]);
            }
        }

        return null;
    }

    /**
     * Audit the entire hash-chain ledger from genesis through the latest block.
     *
     * @return array<string, mixed>
     */
    public function auditLedgerFile(): array
    {
        $blocks = $this->readBlocks();
        $errors = [];

        if ($blocks === []) {
            return [
                'valid' => false,
                'block_count' => 0,
                'head_hash' => null,
                'errors' => ['Ledger contains no blocks (missing genesis block).'],
                'provider' => 'embedded_hash_chain',
            ];
        }

        $expectedGenesis = $this->buildGenesisBlock();
        $firstBlock = $blocks[0];
        if (! hash_equals((string) $expectedGenesis['block_hash'], (string) ($firstBlock['block_hash'] ?? ''))) {
            $errors[] = 'Genesis block hash mismatch.';
        }

        $previousHash = self::GENESIS_PREVIOUS_HASH;

        foreach ($blocks as $expectedIndex => $block) {
            $index = (int) ($block['index'] ?? -1);
            if ($index !== $expectedIndex) {
                $errors[] = sprintf('Block index discontinuity at position %d (found %d).', $expectedIndex, $index);
            }

            $storedPrev = (string) ($block['previous_block_hash'] ?? '');
            if (! hash_equals($previousHash, $storedPrev)) {
                $errors[] = sprintf('Broken previous_block_hash link at block #%d.', $expectedIndex);
            }

            $recomputed = $this->computeBlockHash(
                index: $index,
                previousBlockHash: $storedPrev,
                recordDigest: (string) ($block['record_digest'] ?? ''),
                metadata: is_array($block['metadata'] ?? null) ? $block['metadata'] : [],
                timestamp: (string) ($block['timestamp'] ?? ''),
            );

            $storedHash = (string) ($block['block_hash'] ?? '');
            if (! hash_equals($recomputed, $storedHash)) {
                $errors[] = sprintf('Block #%d hash integrity mismatch (ledger tampered).', $expectedIndex);
            }

            $previousHash = $storedHash;
        }

        $head = $blocks[array_key_last($blocks)];

        return [
            'valid' => $errors === [],
            'block_count' => count($blocks),
            'head_hash' => isset($head['block_hash']) ? (string) $head['block_hash'] : null,
            'errors' => $errors,
            'provider' => 'embedded_hash_chain',
        ];
    }

    /**
     * Reset ledger state to a clean genesis block (primarily for automated tests).
     */
    public function resetLedger(): void
    {
        if ($this->isInMemory()) {
            $this->memoryBlocks = [$this->buildGenesisBlock()];

            return;
        }

        $path = $this->resolveLedgerPath();
        $directory = dirname($path);
        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $payload = json_encode(
            ['version' => 1, 'blocks' => [$this->buildGenesisBlock()]],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        );

        if ($payload === false) {
            throw new RuntimeException('Unable to encode initial embedded blockchain ledger.');
        }

        file_put_contents($path, $payload, LOCK_EX);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function readBlocks(): array
    {
        if ($this->isInMemory()) {
            return $this->ensureMemoryInitialized();
        }

        $path = $this->resolveLedgerPath();
        if (! file_exists($path)) {
            $this->resetLedger();
        }

        $raw = file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return [$this->buildGenesisBlock()];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || ! isset($decoded['blocks']) || ! is_array($decoded['blocks'])) {
            return [];
        }

        return array_values($decoded['blocks']);
    }

    /**
     * Execute an atomic read-modify-write operation on the JSON ledger file under LOCK_EX.
     *
     * @param  callable(array<int, array<string, mixed>>): array{blocks: array<int, array<string, mixed>>, result: array<string, mixed>}  $callback
     * @return array<string, mixed>
     */
    private function withFileLock(callable $callback): array
    {
        $path = $this->resolveLedgerPath();
        $directory = dirname($path);
        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $handle = fopen($path, 'c+b');
        if ($handle === false) {
            throw new RuntimeException(sprintf('Unable to open embedded ledger file at "%s".', $path));
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                throw new RuntimeException('Unable to acquire exclusive lock on embedded blockchain ledger.');
            }

            $contents = stream_get_contents($handle);
            $decoded = is_string($contents) && trim($contents) !== '' ? json_decode($contents, true) : null;
            $blocks = (is_array($decoded) && isset($decoded['blocks']) && is_array($decoded['blocks']) && $decoded['blocks'] !== [])
                ? array_values($decoded['blocks'])
                : [$this->buildGenesisBlock()];

            $outcome = $callback($blocks);

            $encoded = json_encode(
                ['version' => 1, 'blocks' => $outcome['blocks']],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
            );

            if ($encoded === false) {
                throw new RuntimeException('Failed to encode updated embedded blockchain ledger.');
            }

            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, $encoded);
            fflush($handle);

            return $outcome['result'];
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function ensureMemoryInitialized(): array
    {
        if ($this->memoryBlocks === null || $this->memoryBlocks === []) {
            $this->memoryBlocks = [$this->buildGenesisBlock()];
        }

        return $this->memoryBlocks;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildGenesisBlock(): array
    {
        return $this->createBlock(
            index: 0,
            previousBlockHash: self::GENESIS_PREVIOUS_HASH,
            recordDigest: hash('sha256', 'ATTENDCHAIN_GENESIS_BLOCK_V1'),
            metadata: ['type' => 'genesis'],
            timestamp: self::GENESIS_TIMESTAMP,
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function createBlock(
        int $index,
        string $previousBlockHash,
        string $recordDigest,
        array $metadata,
        string $timestamp
    ): array {
        $canonicalMeta = $this->canonicalizeArray($metadata);
        $blockHash = $this->computeBlockHash($index, $previousBlockHash, $recordDigest, $canonicalMeta, $timestamp);

        return [
            'index' => $index,
            'previous_block_hash' => $previousBlockHash,
            'record_digest' => $recordDigest,
            'metadata' => $canonicalMeta,
            'timestamp' => $timestamp,
            'block_hash' => $blockHash,
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function computeBlockHash(
        int $index,
        string $previousBlockHash,
        string $recordDigest,
        array $metadata,
        string $timestamp
    ): string {
        $canonicalMeta = $this->canonicalizeArray($metadata);
        $metaJson = json_encode($canonicalMeta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';

        return hash('sha256', implode('|', [
            'embedded_block_v1',
            (string) $index,
            $previousBlockHash,
            $recordDigest,
            $metaJson,
            $timestamp,
        ]));
    }

    /**
     * @param  array<mixed>  $input
     * @return array<mixed>
     */
    private function canonicalizeArray(array $input): array
    {
        if (! array_is_list($input)) {
            ksort($input, SORT_STRING);
        }

        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $input[$key] = $this->canonicalizeArray($value);
            }
        }

        return $input;
    }

    private function resolveLedgerPath(): string
    {
        if ($this->overrideLedgerPath !== null && trim($this->overrideLedgerPath) !== '') {
            return $this->overrideLedgerPath;
        }

        return (string) config(
            'audit_user.blockchain.embedded_ledger_path',
            storage_path('app/private/blockchain_ledger.json')
        );
    }

    private function isInMemory(): bool
    {
        return $this->resolveLedgerPath() === ':memory:';
    }
}
