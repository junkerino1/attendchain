import React, { useEffect, useRef } from 'react';
import { AlertTriangle } from 'lucide-react';
import { Button } from '../common/Button';
import { Modal } from '../common/Modal';

interface RejectConfirmModalProps {
  open: boolean;
  title: string;
  referenceCode: string;
  detail: string;
  consequenceNote: string;
  remarks: string;
  busy?: boolean;
  onRemarksChange: (value: string) => void;
  onCancel: () => void;
  onConfirm: () => void;
}

export const RejectConfirmModal: React.FC<RejectConfirmModalProps> = ({
  open,
  title,
  referenceCode,
  detail,
  consequenceNote,
  remarks,
  busy = false,
  onRemarksChange,
  onCancel,
  onConfirm,
}) => {
  const inputRef = useRef<HTMLTextAreaElement | null>(null);

  useEffect(() => {
    if (!open) return;
    const timer = window.setTimeout(() => inputRef.current?.focus(), 0);
    return () => window.clearTimeout(timer);
  }, [open]);

  const trimmedLength = remarks.trim().length;
  const canConfirm = !busy && trimmedLength >= 3;

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (canConfirm) {
      onConfirm();
    }
  };

  return (
    <Modal isOpen={open} onClose={() => { if (!busy) onCancel(); }} title={title} maxWidth="max-w-md">
      <form onSubmit={handleSubmit} className="space-y-4">
        <div className="flex items-start gap-3">
          <div className="w-9 h-9 rounded-full bg-attention-tint text-attention flex items-center justify-center shrink-0 mt-0.5">
            <AlertTriangle className="w-4 h-4" aria-hidden />
          </div>
          <div className="min-w-0 space-y-1">
            <div className="t-callout text-ink-2">
              <span className="font-mono text-[12px] text-ink font-medium">{referenceCode}</span>
              {detail ? ` · ${detail}` : ''}
            </div>
            <p className="t-caption text-ink-3">{consequenceNote}</p>
          </div>
        </div>

        <div className="space-y-1.5">
          <label htmlFor="reject-remarks-input" className="block text-[13px] font-medium text-ink">
            Rejection reason
          </label>
          <textarea
            id="reject-remarks-input"
            ref={inputRef}
            rows={3}
            value={remarks}
            disabled={busy}
            onChange={(e) => onRemarksChange(e.target.value)}
            placeholder="Enter reason visible to applicant (minimum 3 characters)…"
            className="w-full px-3.5 py-2.5 rounded-[var(--radius-control)] bg-surface border border-line-strong text-[16px] sm:text-[14px] text-ink placeholder:text-ink-3 focus:outline-none focus:border-focus focus:ring-[3px] focus:ring-focus/20 resize-none"
          />
          <div className="t-caption text-ink-3">
            {trimmedLength < 3
              ? `Minimum 3 characters required (${trimmedLength}/3).`
              : 'This reason will be visible to the applicant and included in sent notifications.'}
          </div>
        </div>

        <div className="pt-3 border-t border-line flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 [&>*]:w-full sm:[&>*]:w-auto">
          <Button type="button" variant="secondary" disabled={busy} onClick={onCancel}>
            Cancel
          </Button>
          <Button type="submit" variant="danger" loading={busy} disabled={!canConfirm}>
            {busy ? 'Rejecting…' : 'Confirm reject'}
          </Button>
        </div>
      </form>
    </Modal>
  );
};
