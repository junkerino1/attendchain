<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Object Adapter adapting EmbeddedHashChainEngine to BlockchainLedgerInterface
 *              for local file-backed or in-memory SHA-256 hash-chain anchoring and auditing.
 */

namespace App\Patterns\Adapter\Blockchain;

use App\Contracts\Audit\BlockchainLedgerInterface;
use App\DTOs\Audit\BlockchainAnchorReceipt;
use App\DTOs\Audit\BlockchainVerificationResult;
use App\Patterns\Adapter\Blockchain\Adaptees\EmbeddedHashChainEngine;

class EmbeddedHashChainAdapter implements BlockchainLedgerInterface
{
    public function __construct(
        private readonly EmbeddedHashChainEngine $engine
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function anchorHash(string $payloadHash, array $metadata = []): BlockchainAnchorReceipt
    {
        $block = $this->engine->appendBlockEntry($payloadHash, $metadata);

        return new BlockchainAnchorReceipt(
            txHash: (string) $block['block_hash'],
            blockIndex: (int) $block['index'],
            payloadHash: (string) $block['record_digest'],
            previousHash: (string) $block['previous_block_hash'],
            provider: $this->providerName(),
            anchoredAt: (string) $block['timestamp'],
            anchored: true,
            metadata: is_array($block['metadata'] ?? null) ? $block['metadata'] : [],
        );
    }

    public function verifyHash(string $txHash, string $expectedPayloadHash): BlockchainVerificationResult
    {
        $block = $this->engine->inspectBlockDigest($txHash);

        if ($block === null) {
            return new BlockchainVerificationResult(
                matched: false,
                txHash: $txHash,
                expectedPayloadHash: $expectedPayloadHash,
                onChainPayloadHash: null,
                blockIndex: null,
                provider: $this->providerName(),
                reason: 'Blockchain block hash was not found in the embedded ledger.',
                rawEvidence: [],
            );
        }

        $hashIntact = (bool) ($block['hash_intact'] ?? false);
        $onChainDigest = isset($block['record_digest']) ? (string) $block['record_digest'] : null;
        $digestMatches = $onChainDigest !== null && hash_equals($expectedPayloadHash, $onChainDigest);
        $matched = $hashIntact && $digestMatches;

        $reason = null;
        if (! $hashIntact) {
            $reason = 'Embedded blockchain block hash failed internal recomputation check (ledger tampered).';
        } elseif (! $digestMatches) {
            $reason = 'Embedded blockchain record digest does not match recomputed audit payload hash.';
        }

        return new BlockchainVerificationResult(
            matched: $matched,
            txHash: (string) $block['block_hash'],
            expectedPayloadHash: $expectedPayloadHash,
            onChainPayloadHash: $onChainDigest,
            blockIndex: isset($block['index']) ? (int) $block['index'] : null,
            provider: $this->providerName(),
            reason: $reason,
            rawEvidence: $block,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function verifyChainIntegrity(): array
    {
        return $this->engine->auditLedgerFile();
    }

    public function providerName(): string
    {
        return 'embedded_hash_chain';
    }
}
