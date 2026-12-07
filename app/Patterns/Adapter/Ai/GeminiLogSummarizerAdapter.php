<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Object Adapter adapting GeminiGenerateContentClient to AiLogSummarizerInterface
 *              with resilient fallback to deterministic rule-based narration on missing keys or errors.
 */

namespace App\Patterns\Adapter\Ai;

use App\Contracts\Audit\AiLogSummarizerInterface;
use App\DTOs\Audit\AiSummaryResult;
use App\Models\Log;
use App\Patterns\Adapter\Ai\Adaptees\GeminiGenerateContentClient;
use App\Patterns\Adapter\Ai\Adaptees\RuleBasedJsonLogNarrator;
use Throwable;

class GeminiLogSummarizerAdapter implements AiLogSummarizerInterface
{
    public function __construct(
        private readonly GeminiGenerateContentClient $geminiClient,
        private readonly RuleBasedJsonLogNarrator $fallbackNarrator,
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
        $configuredModel = isset($options['tier']) || isset($options['model'])
            ? $this->geminiClient->resolveModelForTier($tier, $options)
            : $this->geminiClient->resolveLegacyCompatibleFastModel();
        $thinkingLevel = $this->geminiClient->resolveThinkingLevel($tier, $options);

        try {
            $response = $this->geminiClient->generateNarrative($redactedLogPayload, $resolvedHash, $options);
            $cleanText = $this->sanitizeModelOutput($response['text']);

            if ($cleanText === '') {
                throw new \RuntimeException('Sanitized Gemini narrative output was empty.');
            }

            return new AiSummaryResult(
                summary: $cleanText,
                provider: $this->providerName(),
                status: Log::AI_STATUS_GENERATED,
                model: $response['model'],
                error: null,
                metadata: [
                    'tier' => $tier,
                    'thinking_level' => $response['thinking_level'],
                    'finish_reason' => $response['finish_reason'],
                    'thought_parts_skipped' => $response['thought_parts_skipped'],
                    'usage' => $response['usage'],
                ],
            );
        } catch (Throwable $exception) {
            $fallbackSummary = $this->fallbackNarrator->narrateAuditRecord($redactedLogPayload, $resolvedHash);
            $fallbackReason = mb_substr($this->sanitizeModelOutput($exception->getMessage()), 0, 250);

            return new AiSummaryResult(
                summary: $fallbackSummary,
                provider: 'gemini_fallback_rule_based',
                status: Log::AI_STATUS_FALLBACK,
                model: $configuredModel,
                error: $fallbackReason,
                metadata: [
                    'fallback_used' => true,
                    'fallback_reason' => $fallbackReason,
                    'tier' => $tier,
                    'thinking_level' => $thinkingLevel,
                ],
            );
        }
    }

    public function providerName(): string
    {
        return 'gemini';
    }

    private function sanitizeModelOutput(string $text): string
    {
        $stripped = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', '', $text) ?? $text;
        $singleLine = preg_replace('/\s+/', ' ', trim($stripped)) ?? trim($stripped);

        return mb_substr($singleLine, 0, 1000);
    }
}
