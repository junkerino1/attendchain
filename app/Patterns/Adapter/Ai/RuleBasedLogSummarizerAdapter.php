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
    public function summarize(array $redactedLogPayload, string $blockchainHash): AiSummaryResult
    {
        $summary = $this->narrator->narrateAuditRecord($redactedLogPayload, $blockchainHash);

        return new AiSummaryResult(
            summary: $summary,
            provider: $this->providerName(),
            status: Log::AI_STATUS_GENERATED,
            model: 'rule-based-v1',
            error: null,
            metadata: [
                'deterministic' => true,
            ],
        );
    }

    public function providerName(): string
    {
        return 'rule_based';
    }
}
