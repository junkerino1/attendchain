<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Object Adapter Adaptee providing deterministic rule-based English narration
 *              of redacted audit JSON payloads and immutable blockchain hash references.
 */

namespace App\Patterns\Adapter\Ai\Adaptees;

class RuleBasedJsonLogNarrator
{
    /**
     * Build a structured compliance narrative from a redacted audit event payload.
     *
     * @param  array<string, mixed>  $redactedRecord
     */
    public function narrateAuditRecord(array $redactedRecord, string $blockchainHash): string
    {
        $actorName = trim((string) ($redactedRecord['actor_name'] ?? ''));
        $actorId = $redactedRecord['actor_id'] ?? null;
        $actorLabel = $actorName !== ''
            ? ($actorId !== null ? sprintf('%s (User #%s)', $actorName, (string) $actorId) : $actorName)
            : ($actorId !== null ? sprintf('User #%s', (string) $actorId) : 'System Actor');

        $actorRole = trim((string) ($redactedRecord['actor_role'] ?? 'unknown'));
        $module = trim((string) ($redactedRecord['module'] ?? 'system'));
        $eventType = trim((string) ($redactedRecord['event_type'] ?? 'general'));
        $action = trim((string) ($redactedRecord['action'] ?? 'performed an audited action'));

        $payload = is_array($redactedRecord['payload'] ?? null) ? $redactedRecord['payload'] : [];
        $detailsSummary = $this->summarizeFields($payload);

        $hashDisplay = trim($blockchainHash) !== '' ? trim($blockchainHash) : 'unanchored';

        $sentence = sprintf(
            '[%s | %s] %s (%s) executed "%s".',
            $module,
            $eventType,
            $actorLabel,
            $actorRole,
            $action
        );

        if ($detailsSummary !== '') {
            $sentence .= sprintf(' Affected fields: %s.', $detailsSummary);
        }

        $sentence .= sprintf(' Immutable blockchain ref: %s.', $hashDisplay);

        $proofParts = $this->buildShortProofParts($redactedRecord, $hashDisplay);
        if ($proofParts !== []) {
            $sentence .= sprintf(' [%s]', implode(' | ', $proofParts));
        }

        return $sentence;
    }

    /**
     * Build short hash proof tags ([Hash: <first12>… | TX: <first12>…]) when hashes are present.
     *
     * @param  array<string, mixed>  $redactedRecord
     * @return list<string>
     */
    private function buildShortProofParts(array $redactedRecord, string $hashDisplay): array
    {
        $parts = [];

        $payloadHash = trim((string) ($redactedRecord['payload_hash'] ?? ''));
        if ($payloadHash !== '') {
            $parts[] = sprintf('Hash: %s', $this->truncateHash($payloadHash));
        }

        $txHash = trim((string) ($redactedRecord['blockchain_tx_hash'] ?? ''));
        if ($txHash === '' && $hashDisplay !== 'unanchored') {
            $txHash = $hashDisplay;
        }
        if ($txHash !== '' && $txHash !== 'unanchored') {
            $parts[] = sprintf('TX: %s', $this->truncateHash($txHash));
        }

        return $parts;
    }

    private function truncateHash(string $hash): string
    {
        return mb_strlen($hash) > 12 ? mb_substr($hash, 0, 12).'…' : $hash;
    }

    /**
     * Render up to six concise scalar/flat key-value highlights from the redacted payload.
     *
     * @param  array<string, mixed>  $payload
     */
    private function summarizeFields(array $payload): string
    {
        $highlights = [];

        foreach ($payload as $key => $value) {
            if (count($highlights) >= 6) {
                break;
            }

            $keyLabel = (string) $key;
            if (is_scalar($value)) {
                $rendered = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
                $highlights[] = sprintf('%s=%s', $keyLabel, mb_substr($rendered, 0, 80));
            } elseif (is_array($value)) {
                $highlights[] = sprintf('%s=[%d items]', $keyLabel, count($value));
            }
        }

        return implode(', ', $highlights);
    }
}
