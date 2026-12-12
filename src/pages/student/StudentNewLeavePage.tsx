import { formatTermCode } from '../../config/academic';
import React, { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { FileText, Upload, X } from 'lucide-react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { LoadingOverlay } from '../../components/common/LoadingIndicator';
import { TextField, SelectField, TextArea, FormActions } from '../../components/common/Field';
import { api } from '../../services/api';
import { LeaveFormOptions } from '../../types';
import { useToast } from '../../context/ToastContext';

export const StudentNewLeavePage: React.FC = () => {
  const [options, setOptions] = useState<LeaveFormOptions>({
    student: null,
    leave_types: [
      { value: 'medical', label: 'Medical Leave' },
      { value: 'compassionate', label: 'Compassionate / Emergency' },
      { value: 'academic_event', label: 'Academic / University Event' },
      { value: 'personal', label: 'Personal Leave' },
      { value: 'other', label: 'Other Leave' },
    ],
    course_offerings: [],
    academic_terms: [],
  });
  const [loadingOptions, setLoadingOptions] = useState(true);
  const [submitting, setSubmitting] = useState(false);
  const [attachmentFile, setAttachmentFile] = useState<File | null>(null);
  const [previewUrl, setPreviewUrl] = useState<string | null>(null);
  const navigate = useNavigate();
  const { showToast } = useToast();

  const [form, setForm] = useState({
    leave_type: 'medical',
    course_offering_id: '',
    start_date: '2026-12-08',
    end_date: '2026-12-09',
    reason: '',
  });

  useEffect(() => {
    let active = true;
    setLoadingOptions(true);
    api
      .getLeaveOptions()
      .then((opts) => {
        if (!active) return;
        setOptions(opts);
        setForm((prev) => ({
          ...prev,
          leave_type: opts.leave_types[0]?.value || prev.leave_type,
          course_offering_id: opts.course_offerings[0] ? String(opts.course_offerings[0].id) : '',
        }));
      })
      .catch((err) => {
        if (active) showToast(err instanceof Error ? err.message : 'Failed to load leave form options.', 'error');
      })
      .finally(() => {
        if (active) setLoadingOptions(false);
      });
    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    return () => {
      if (previewUrl) URL.revokeObjectURL(previewUrl);
    };
  }, [previewUrl]);

  const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0] ?? null;
    if (previewUrl) {
      URL.revokeObjectURL(previewUrl);
      setPreviewUrl(null);
    }

    if (!file) {
      setAttachmentFile(null);
      return;
    }

    if (file.size > 5 * 1024 * 1024) {
      showToast('Supporting document must not exceed 5 MB.', 'error');
      e.target.value = '';
      setAttachmentFile(null);
      return;
    }

    setAttachmentFile(file);
    if (file.type.startsWith('image/')) {
      setPreviewUrl(URL.createObjectURL(file));
    }
  };

  const clearAttachment = () => {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    setPreviewUrl(null);
    setAttachmentFile(null);
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!form.reason.trim()) return;

    setSubmitting(true);
    try {
      const selectedTypeLabel =
        options.leave_types.find((t) => t.value === form.leave_type)?.label || form.leave_type;

      await api.submitLeave({
        leave_type: selectedTypeLabel,
        leave_type_code: form.leave_type,
        course_offering_id: form.course_offering_id ? Number(form.course_offering_id) : null,
        start_date: form.start_date,
        end_date: form.end_date,
        proof_document: attachmentFile?.name,
        attachmentFile,
        reason: form.reason.trim(),
      });
      showToast(`Submitted ${selectedTypeLabel} application.`);
      navigate('/student/leave');
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Failed to submit leave application.', 'error');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <AppLayout heading="Apply for Leave">
      <Page
        title="Apply for leave"
        description="Submit a medical certificate, compassionate claim, or university representation letter for FOCS review."
        back={{ to: '/student/leave', label: 'Leave' }}
        width="narrow"
      >
        <Card>
          <LoadingOverlay spinning={loadingOptions} label="Loading leave form options…">
            <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <SelectField
                label="Leave category"
                value={form.leave_type}
                onChange={(e) => setForm({ ...form, leave_type: e.target.value })}
              >
                {options.leave_types.map((t) => (
                  <option key={t.value} value={t.value}>
                    {t.label}
                  </option>
                ))}
              </SelectField>

              <SelectField
                label="Affected course offering"
                value={form.course_offering_id}
                onChange={(e) => setForm({ ...form, course_offering_id: e.target.value })}
              >
                <option value="">All enrolled courses</option>
                {options.course_offerings.map((o) => (
                  <option key={o.id} value={String(o.id)}>
                    {o.course_code} · {o.course_name} ({formatTermCode(o.academic_term_code)})
                  </option>
                ))}
              </SelectField>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <TextField
                label="Start date"
                type="date"
                value={form.start_date}
                onChange={(e) => setForm({ ...form, start_date: e.target.value })}
                required
              />
              <TextField
                label="End date"
                type="date"
                value={form.end_date}
                onChange={(e) => setForm({ ...form, end_date: e.target.value })}
                required
              />
            </div>

            <div className="space-y-2">
              <label className="block text-[13px] font-medium text-ink">
                Supporting document (MC photo / PDF / letter)
              </label>
              <label className="flex flex-col items-center justify-center gap-1.5 rounded-lg border border-dashed border-line-strong bg-canvas/50 px-4 py-4 text-center cursor-pointer hover:bg-canvas transition-colors">
                <Upload className="w-4 h-4 text-ink-2" aria-hidden />
                <span className="t-callout text-ink">
                  {attachmentFile ? 'Click to replace uploaded file' : 'Choose a file to upload (optional)'}
                </span>
                <span className="t-caption text-ink-3">
                  PDF, JPG, PNG, DOC, DOCX up to 5 MB · stored privately for Faculty Admin review
                </span>
                <input
                  type="file"
                  accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                  onChange={handleFileChange}
                  className="sr-only"
                />
              </label>

              {attachmentFile && (
                <div className="flex items-center justify-between gap-3 rounded-lg border border-line bg-surface p-2.5">
                  <div className="flex items-center gap-3 min-w-0">
                    {previewUrl ? (
                      <img
                        src={previewUrl}
                        alt={attachmentFile.name}
                        className="w-12 h-12 rounded object-cover border border-line shrink-0"
                      />
                    ) : (
                      <div className="w-10 h-10 rounded bg-canvas border border-line flex items-center justify-center shrink-0">
                        <FileText className="w-4 h-4 text-ink-2" aria-hidden />
                      </div>
                    )}
                    <div className="min-w-0">
                      <div className="font-mono text-[12px] text-ink truncate">{attachmentFile.name}</div>
                      <div className="t-caption text-ink-3">
                        {(attachmentFile.size / 1024).toFixed(1)} KB
                      </div>
                    </div>
                  </div>
                  <Button
                    type="button"
                    variant="secondary"
                    size="sm"
                    onClick={clearAttachment}
                    aria-label="Remove uploaded file"
                  >
                    <X className="w-3.5 h-3.5" aria-hidden />
                  </Button>
                </div>
              )}
            </div>

            <TextArea
              label="Reason"
              value={form.reason}
              onChange={(e) => setForm({ ...form, reason: e.target.value })}
              placeholder="Briefly describe the reason and affected classes (min 5 characters)…"
              minLength={5}
              required
            />

            <FormActions>
              <Button variant="secondary" href="/student/leave">
                Cancel
              </Button>
              <Button variant="primary" type="submit" loading={submitting} disabled={loadingOptions}>
                {submitting ? 'Submitting…' : 'Submit application'}
              </Button>
            </FormActions>
          </form>
          </LoadingOverlay>
        </Card>
      </Page>
    </AppLayout>
  );
};
