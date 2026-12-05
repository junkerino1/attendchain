<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Immutable DTO capturing the blockchain anchoring receipt returned by
 *              any BlockchainLedgerInterface adapter.
 */

namespace App\DTOs\Audit;

readonly class BlockchainAnchorReceipt
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $txHash,
        public int $blockIndex,
        public string $payloadHash,
        public string $previousHash,
        public string $provider,
        public string $anchoredAt,
        public bool $anchored = true,
        public array $metadata = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'tx_hash' => $this->txHash,
            'block_index' => $this->blockIndex,
            'payload_hash' => $this->payloadHash,
            'previous_hash' => $this->previousHash,
            'provider' => $this->provider,
            'anchored_at' => $this->anchoredAt,
            'anchored' => $this->anchored,
            'metadata' => $this->metadata,
        ];
    }
}
