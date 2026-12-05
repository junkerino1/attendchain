<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Object Adapter Target interface abstracting blockchain anchoring and
 *              tamper verification across external HTTP and embedded hash-chain engines.
 */

namespace App\Contracts\Audit;

use App\DTOs\Audit\BlockchainAnchorReceipt;
use App\DTOs\Audit\BlockchainVerificationResult;

interface BlockchainLedgerInterface
{
    /**
     * Anchor a SHA-256 audit payload hash onto the ledger.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function anchorHash(string $payloadHash, array $metadata = []): BlockchainAnchorReceipt;

    /**
     * Verify that a blockchain transaction hash contains the expected audit payload hash.
     */
    public function verifyHash(string $txHash, string $expectedPayloadHash): BlockchainVerificationResult;

    /**
     * Verify full integrity of the underlying blockchain ledger.
     *
     * @return array<string, mixed>
     */
    public function verifyChainIntegrity(): array;

    /**
     * Return the canonical identifier for this blockchain adapter provider.
     */
    public function providerName(): string;
}
