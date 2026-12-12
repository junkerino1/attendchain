import React, { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { ExternalLink, FileText, X } from 'lucide-react';
import { api } from '../../services/api';
import { Button } from '../common/Button';
import { LoadingIndicator } from '../common/LoadingIndicator';

interface AttachmentPreviewModalProps {
  leaveId: number | null;
  filename: string;
  onClose: () => void;
}

export const AttachmentPreviewModal: React.FC<AttachmentPreviewModalProps> = ({
  leaveId,
  filename,
  onClose,
}) => {
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [preview, setPreview] = useState<{ url: string; mime: string } | null>(null);

  useEffect(() => {
    if (!leaveId) return;
    let cancelled = false;
    let objectUrl: string | null = null;

    setLoading(true);
    setError(null);
    setPreview(null);

    api
      .fetchLeaveAttachmentBlob(leaveId)
      .then((res) => {
        if (cancelled) {
          URL.revokeObjectURL(res.url);
          return;
        }
        objectUrl = res.url;
        setPreview(res);
      })
      .catch((err) => {
        if (!cancelled) {
          setError(err instanceof Error ? err.message : 'Unable to preview attachment.');
        }
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [leaveId]);

  if (!leaveId) return null;

  const isImage = Boolean(preview?.mime.startsWith('image/'));
  const isPdf = preview?.mime === 'application/pdf';

  const modal = (
    <div
      className="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-0 sm:p-4"
      role="dialog"
      aria-modal="true"
      aria-label={`Supporting document preview: ${filename}`}
      onClick={onClose}
    >
      <div
        className="w-full max-w-2xl rounded-t-2xl sm:rounded-xl bg-surface border border-line shadow-xl overflow-hidden pb-[env(safe-area-inset-bottom)] sm:pb-0"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="sm:hidden flex justify-center pt-2.5 pb-1" aria-hidden>
          <span className="w-9 h-1 rounded-full bg-line-strong" />
        </div>
        <div className="flex items-center justify-between px-4 py-3 border-b border-line">
          <div className="flex items-center gap-2 min-w-0">
            <FileText className="w-4 h-4 text-ink-2 shrink-0" aria-hidden />
            <span className="font-mono text-[13px] text-ink truncate">{filename}</span>
          </div>
          <div className="flex items-center gap-2">
            {preview && (
              <a
                href={preview.url}
                download={filename}
                className="inline-flex items-center gap-1 text-[12px] text-ink-2 hover:text-ink px-2 py-1 rounded border border-line"
              >
                <ExternalLink className="w-3.5 h-3.5" aria-hidden />
                <span>Download</span>
              </a>
            )}
            <Button variant="secondary" size="sm" onClick={onClose} aria-label="Close preview">
              <X className="w-4 h-4" aria-hidden />
            </Button>
          </div>
        </div>

        <div className="p-4 max-h-[75vh] overflow-auto bg-canvas flex items-center justify-center min-h-[240px]">
          {loading && <LoadingIndicator compact label="Loading attachment…" />}
          {error && <span className="t-callout text-attention">{error}</span>}
          {!loading && !error && preview && isImage && (
            <img
              src={preview.url}
              alt={filename}
              className="max-w-full max-h-[65vh] rounded-lg object-contain border border-line"
            />
          )}
          {!loading && !error && preview && isPdf && (
            <iframe
              src={preview.url}
              title={filename}
              className="w-full h-[65vh] rounded-lg border border-line bg-white"
            />
          )}
          {!loading && !error && preview && !isImage && !isPdf && (
            <div className="text-center space-y-2 py-8">
              <p className="t-callout text-ink-2">Preview is not available for this file format ({preview.mime}).</p>
              <a
                href={preview.url}
                download={filename}
                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-ink text-surface text-[13px] font-medium"
              >
                Download {filename}
              </a>
            </div>
          )}
        </div>
      </div>
    </div>
  );

  return typeof document !== 'undefined' ? createPortal(modal, document.body) : modal;
};
