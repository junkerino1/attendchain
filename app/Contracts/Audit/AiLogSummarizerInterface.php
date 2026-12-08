<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Object Adapter Target interface abstracting AI-assisted and deterministic
 *              human-readable audit log summarization providers.
 */

namespace App\Contracts\Audit;

use App\DTOs\Audit\AiSummaryResult;

interface AiLogSummarizerInterface
{
    /**
     * Generate a concise human-readable narrative from a redacted audit payload.
     *
     * @param  array<string, mixed>  $redactedLogPayload
     * @param  string|array<string, mixed>  $blockchainHash  Blockchain/payload hash string, or options array when hash is embedded in payload.
     * @param  array<string, mixed>  $options  Optional execution settings (e.g. ['tier' => 'fast'|'deep']).
     */
    public function summarize(
        array $redactedLogPayload,
        string|array $blockchainHash = '',
        array $options = [],
    ): AiSummaryResult;

    /**
     * Return the canonical identifier for this AI summarizer provider.
     */
    public function providerName(): string;
}
