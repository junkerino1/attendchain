<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Immutable DTO representing the verification outcome of an audit payload
 *              digest checked against a blockchain ledger adapter.
 */

namespace App\DTOs\Audit;

readonly class BlockchainVerificationResult
{
    /**
     * @param  array<string, mixed>  $rawEvidence
     */
    public function __construct(
        public bool $matched,
        public ?string $txHash,
        public string $expectedPayloadHash,
        public ?string $onChainPayloadHash,
        public ?int $blockIndex,
        public string $provider,
        public ?string $reason = null,
        public array $rawEvidence = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'matched' => $this->matched,
            'tx_hash' => $this->txHash,
            'expected_payload_hash' => $this->expectedPayloadHash,
            'on_chain_payload_hash' => $this->onChainPayloadHash,
            'block_index' => $this->blockIndex,
            'provider' => $this->provider,
            'reason' => $this->reason,
            'raw_evidence' => $this->rawEvidence,
        ];
    }
}
