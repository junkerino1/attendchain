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
    public function summarize(array $redactedLogPayload, string $blockchainHash): AiSummaryResult
    {
        $configuredModel = (string) config('audit_user.ai.gemini_model', 'gemini-2.0-flash');

        try {
            $response = $this->geminiClient->generateNarrative($redactedLogPayload, $blockchainHash);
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
                    'finish_reason' => $response['finish_reason'],
                ],
            );
        } catch (Throwable $exception) {
            $fallbackSummary = $this->fallbackNarrator->narrateAuditRecord($redactedLogPayload, $blockchainHash);

            return new AiSummaryResult(
                summary: $fallbackSummary,
                provider: 'gemini_fallback_rule_based',
                status: Log::AI_STATUS_FALLBACK,
                model: $configuredModel,
                error: mb_substr($exception->getMessage(), 0, 250),
                metadata: [
                    'fallback_used' => true,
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
