<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Object Adapter adapting LocalBlockchainHttpClient to BlockchainLedgerInterface
 *              for anchoring and verifying audit digests against a local Node.js blockchain API.
 */

namespace App\Patterns\Adapter\Blockchain;

use App\Contracts\Audit\BlockchainLedgerInterface;
use App\DTOs\Audit\BlockchainAnchorReceipt;
use App\DTOs\Audit\BlockchainVerificationResult;
use App\Patterns\Adapter\Blockchain\Adaptees\LocalBlockchainHttpClient;
use RuntimeException;
use Throwable;

class LocalBlockchainApiAdapter implements BlockchainLedgerInterface
{
    public function __construct(
        private readonly LocalBlockchainHttpClient $httpClient
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function anchorHash(string $payloadHash, array $metadata = []): BlockchainAnchorReceipt
    {
        $prevRef = isset($metadata['previous_hash']) && is_string($metadata['previous_hash'])
            ? $metadata['previous_hash']
            : null;
        $requestId = isset($metadata['request_id']) && is_string($metadata['request_id'])
            ? $metadata['request_id']
            : null;
        $emittedAt = isset($metadata['emitted_at']) && is_string($metadata['emitted_at'])
            ? $metadata['emitted_at']
            : null;

        $response = $this->httpClient->mineRecord(
            recordDigest: $payloadHash,
            prevRef: $prevRef,
            recordMeta: $metadata,
            requestId: $requestId,
            emittedAt: $emittedAt,
        );

        $block = $this->extractBlockPayload($response);
        $txHash = (string) ($block['block_hash'] ?? $block['tx_hash'] ?? $block['hash'] ?? '');

        if ($txHash === '') {
            throw new RuntimeException('Local blockchain API did not return a block/transaction hash.');
        }

        $blockIndex = (int) ($block['index'] ?? $block['block_index'] ?? 0);
        $previousHash = (string) ($block['previous_hash'] ?? $block['previous_block_hash'] ?? $block['prev_ref'] ?? ($prevRef ?? str_repeat('0', 64)));
        $anchoredAt = (string) ($block['timestamp'] ?? $block['mined_at'] ?? $block['emitted_at'] ?? now()->utc()->format('Y-m-d\TH:i:s\Z'));

        return new BlockchainAnchorReceipt(
            txHash: $txHash,
            blockIndex: $blockIndex,
            payloadHash: (string) ($block['record_digest'] ?? $block['payload_hash'] ?? $payloadHash),
            previousHash: $previousHash,
            provider: $this->providerName(),
            anchoredAt: $anchoredAt,
            anchored: true,
            metadata: $block,
        );
    }

    public function verifyHash(string $txHash, string $expectedPayloadHash): BlockchainVerificationResult
    {
        try {
            $response = $this->httpClient->fetchBlockByHash($txHash);
        } catch (Throwable $exception) {
            return new BlockchainVerificationResult(
                matched: false,
                txHash: $txHash,
                expectedPayloadHash: $expectedPayloadHash,
                onChainPayloadHash: null,
                blockIndex: null,
                provider: $this->providerName(),
                reason: 'Blockchain verification request error: '.$exception->getMessage(),
                rawEvidence: [],
            );
        }

        if ($response === null) {
            return new BlockchainVerificationResult(
                matched: false,
                txHash: $txHash,
                expectedPayloadHash: $expectedPayloadHash,
                onChainPayloadHash: null,
                blockIndex: null,
                provider: $this->providerName(),
                reason: 'Blockchain transaction hash was not found on the remote ledger.',
                rawEvidence: [],
            );
        }

        $block = $this->extractBlockPayload($response);
        $onChainDigest = isset($block['record_digest'])
            ? (string) $block['record_digest']
            : (isset($block['payload_hash']) ? (string) $block['payload_hash'] : null);
        $blockIndex = isset($block['index'])
            ? (int) $block['index']
            : (isset($block['block_index']) ? (int) $block['block_index'] : null);

        $rawHashIntact = $block['hash_intact']
            ?? $response['hash_intact']
            ?? ($response['data']['hash_intact'] ?? true);
        $hashIntact = $rawHashIntact === true;

        $digestMatched = $onChainDigest !== null
            && $onChainDigest !== ''
            && hash_equals($expectedPayloadHash, $onChainDigest);
        $matched = $digestMatched && $hashIntact;

        $reason = null;
        if (! $hashIntact) {
            $reason = 'On-chain block SHA-256 integrity check failed (hash_intact is false; block ledger tampered).';
        } elseif (! $digestMatched) {
            $reason = 'On-chain record digest does not match recomputed audit payload hash.';
        }

        $evidence = $block;
        if (! array_key_exists('hash_intact', $evidence)) {
            $evidence['hash_intact'] = $hashIntact;
        }

        return new BlockchainVerificationResult(
            matched: $matched,
            txHash: (string) ($block['block_hash'] ?? $block['tx_hash'] ?? $txHash),
            expectedPayloadHash: $expectedPayloadHash,
            onChainPayloadHash: $onChainDigest,
            blockIndex: $blockIndex,
            provider: $this->providerName(),
            reason: $reason,
            rawEvidence: $evidence,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function verifyChainIntegrity(): array
    {
        try {
            $response = $this->httpClient->validateRemoteChain();
            $payload = isset($response['data']) && is_array($response['data']) ? $response['data'] : $response;

            $valid = (bool) ($payload['valid'] ?? $payload['chain_valid'] ?? $payload['is_valid'] ?? false);
            $blockCount = (int) ($payload['block_count'] ?? $payload['length'] ?? 0);
            $errors = is_array($payload['errors'] ?? null) ? $payload['errors'] : [];
            $headHash = $payload['head_hash'] ?? $payload['latest_block_hash'] ?? null;

            return [
                'valid' => $valid,
                'block_count' => $blockCount,
                'head_hash' => is_string($headHash) ? $headHash : null,
                'broken_indices' => is_array($payload['broken_indices'] ?? null) ? $payload['broken_indices'] : [],
                'errors' => $errors,
                'provider' => $this->providerName(),
            ];
        } catch (Throwable $exception) {
            return [
                'valid' => false,
                'block_count' => 0,
                'head_hash' => null,
                'errors' => ['Remote blockchain validation error: '.$exception->getMessage()],
                'provider' => $this->providerName(),
            ];
        }
    }

    public function providerName(): string
    {
        return 'local_blockchain_api';
    }

    /**
     * Normalize nested `{data: {block: ...}}`, `{block: ...}`, or flat block payloads.
     *
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    private function extractBlockPayload(array $response): array
    {
        $candidate = $response;

        if (isset($candidate['data']) && is_array($candidate['data'])) {
            $candidate = $candidate['data'];
        }

        if (isset($candidate['block']) && is_array($candidate['block'])) {
            $candidate = $candidate['block'];
        }

        return $candidate;
    }
}
