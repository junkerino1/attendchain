<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Object Adapter adapting RuleBasedJsonLogNarrator to AiLogSummarizerInterface
 *              for zero-dependency deterministic audit summary generation.
 */

namespace App\Patterns\Adapter\Ai;

use App\Contracts\Audit\AiLogSummarizerInterface;
use App\DTOs\Audit\AiSummaryResult;
use App\Models\Log;
use App\Patterns\Adapter\Ai\Adaptees\RuleBasedJsonLogNarrator;

class RuleBasedLogSummarizerAdapter implements AiLogSummarizerInterface
{
    public function __construct(
        private readonly RuleBasedJsonLogNarrator $narrator
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function summarize(
        array $redactedLogPayload,
        string|array $blockchainHash = '',
        array $options = [],
    ): AiSummaryResult {
        if (is_array($blockchainHash)) {
            $options = $blockchainHash;
            $resolvedHash = trim((string) (
                $redactedLogPayload['blockchain_tx_hash']
                ?? $redactedLogPayload['payload_hash']
                ?? ''
            ));
        } else {
            $resolvedHash = $blockchainHash;
        }

        $tier = strtolower(trim((string) ($options['tier'] ?? 'fast'))) === 'deep' ? 'deep' : 'fast';
        $summary = $this->narrator->narrateAuditRecord($redactedLogPayload, $resolvedHash);

        return new AiSummaryResult(
            summary: $summary,
            provider: $this->providerName(),
            status: Log::AI_STATUS_GENERATED,
            model: 'rule-based-v1',
            error: null,
            metadata: [
                'deterministic' => true,
                'tier' => $tier,
                'thinking_level' => 'NONE',
            ],
        );
    }

    public function providerName(): string
    {
        return 'rule_based';
    }
}
