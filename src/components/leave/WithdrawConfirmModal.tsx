import React from 'react';
import { AlertTriangle } from 'lucide-react';
import { Button } from '../common/Button';
import { Modal } from '../common/Modal';

interface WithdrawConfirmModalProps {
  open: boolean;
  title: string;
  referenceCode: string;
  detail: string;
  consequenceNote: string;
  busy?: boolean;
  onCancel: () => void;
  onConfirm: () => void;
}

export const WithdrawConfirmModal: React.FC<WithdrawConfirmModalProps> = ({
  open,
  title,
  referenceCode,
  detail,
  consequenceNote,
  busy = false,
  onCancel,
  onConfirm,
}) => {
  return (
    <Modal isOpen={open} onClose={() => { if (!busy) onCancel(); }} title={title} maxWidth="max-w-md">
      <div className="space-y-4">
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

        <div className="pt-3 border-t border-line flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 [&>*]:w-full sm:[&>*]:w-auto">
          <Button variant="secondary" disabled={busy} onClick={onCancel}>
            Keep request
          </Button>
          <Button variant="danger" loading={busy} disabled={busy} onClick={onConfirm}>
            {busy ? 'Withdrawing…' : 'Confirm withdraw'}
          </Button>
        </div>
      </div>
    </Modal>
  );
};
