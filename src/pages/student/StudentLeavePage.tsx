import React, { useState, useEffect } from 'react';
import { Eye, Plus } from 'lucide-react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { StatCard } from '../../components/common/StatCard';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { LoadingIndicator, LoadingOverlay } from '../../components/common/LoadingIndicator';
import { Code, EmptyState } from '../../components/common/Primitives';
import { AttachmentPreviewModal } from '../../components/leave/AttachmentPreviewModal';
import { WithdrawConfirmModal } from '../../components/leave/WithdrawConfirmModal';
import { api } from '../../services/api';
import { LeaveQuotaLedger, LeaveRequest } from '../../types';
import { useToast } from '../../context/ToastContext';

export const StudentLeavePage: React.FC = () => {
  const [quota, setQuota] = useState<LeaveQuotaLedger | null>(null);
  const [leaves, setLeaves] = useState<LeaveRequest[]>([]);
  const [loading, setLoading] = useState(true);
  const [busyId, setBusyId] = useState<string | null>(null);
  const [confirmLeave, setConfirmLeave] = useState<LeaveRequest | null>(null);
  const [previewTarget, setPreviewTarget] = useState<{ leaveId: number; filename: string } | null>(null);
  const { showToast } = useToast();

  const loadData = async () => {
    setLoading(true);
    try {
      const [options, allLeaves] = await Promise.all([
        api.getLeaveOptions(),
        api.getLeaves(),
      ]);
      const dateParts = new Intl.DateTimeFormat('en-US', {
        timeZone: 'Asia/Kuala_Lumpur', year: 'numeric', month: '2-digit', day: '2-digit',
      }).formatToParts(new Date());
      const datePart = (type: 'year' | 'month' | 'day') => dateParts.find((part) => part.type === type)?.value ?? '';
      const today = `${datePart('year')}-${datePart('month')}-${datePart('day')}`;
      const termsByStart = [...(Array.isArray(options.academic_terms) ? options.academic_terms : [])]
        .sort((a, b) => b.start_date.localeCompare(a.start_date));
      const currentTerm = termsByStart.find((term) => term.start_date.slice(0, 10) <= today && term.end_date.slice(0, 10) >= today);
      const displayTerm = currentTerm ?? termsByStart.find((term) => term.start_date.slice(0, 10) <= today) ?? termsByStart.at(-1);
      const quotaData = await api.getLeaveQuotas(displayTerm?.id);
      const studentLedgers = quotaData.ledgers.filter((q) => q.scope === 'student_ledger');
      const studentLedger =
        studentLedgers.find((q) => q.academic_term_id === displayTerm?.id) ??
        studentLedgers.find((q) => q.academic_term_id !== null) ??
        studentLedgers[0] ??
        null;
      setQuota(studentLedger);

      if (api.isExternalBackendEnabled()) {
        setLeaves(allLeaves);
      } else {
        const stList = await api.getStudents();
        const current = stList[0];
        setLeaves(allLeaves.filter((l) => l.student_id === current?.id));
      }
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Failed to load leave records.', 'error');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const handleCancelLeave = async (lv: LeaveRequest) => {
    setBusyId(lv.id);
    try {
      await api.cancelLeave(lv.backend_id ?? lv.id, 'Cancelled by student.');
      setConfirmLeave(null);
      await loadData();
      showToast(`Leave application ${lv.id} cancelled.`);
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Unable to cancel leave application.', 'error');
    } finally {
      setBusyId(null);
    }
  };

  const remainingDays = quota?.remaining_days ?? 0;
  const effectiveLimit = quota?.effective_total_limit ?? 10;
  const usedDays = quota?.used_days ?? 0;
  const pendingDays = quota?.pending_days ?? 0;
  const medicalCap = quota?.medical_limit ?? 14;
  const medicalUsed = quota?.medical_used_days ?? 0;
  const medicalPending = quota?.medical_pending_days ?? 0;
  const medicalRemaining = quota?.medical_remaining_days ?? medicalCap;
  const emergencyCap = quota?.emergency_limit ?? 5;
  const emergencyUsed = quota?.emergency_used_days ?? 0;
  const emergencyPending = quota?.emergency_pending_days ?? 0;
  const emergencyRemaining = quota?.emergency_remaining_days ?? emergencyCap;

  return (
    <AppLayout heading="Leave">
      <Page
        title="Leave"
        description="Medical certificates, compassionate leave claims, and university representation exemptions."
        actions={
          <Button variant="primary" size="sm" href="/student/leave/new">
            <Plus className="w-4 h-4" aria-hidden />
            <span>Apply for leave</span>
          </Button>
        }
      >
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <StatCard
            label="General leave quota"
            value={`${remainingDays} / ${effectiveLimit} days`}
            hint={`Used: ${usedDays}d · Pending: ${pendingDays}d`}
            loading={loading && !quota}
          />

          <StatCard
            label="Medical leave quota"
            value={`${medicalRemaining} / ${medicalCap} days`}
            hint={`Used: ${medicalUsed}d · Pending: ${medicalPending}d`}
            loading={loading && !quota}
          />

          <StatCard
            label="Compassionate quota"
            value={`${emergencyRemaining} / ${emergencyCap} days`}
            hint={`Used: ${emergencyUsed}d · Pending: ${emergencyPending}d`}
            loading={loading && !quota}
          />
        </div>

        <Card title="Leave applications" padding="p-0">
          {loading && leaves.length === 0 ? (
            <LoadingIndicator compact label="Loading leave applications…" />
          ) : leaves.length === 0 ? (
            <EmptyState
              title="No leave applications"
              message="Submit a leave request whenever you have a medical certificate or official exemption."
              action={
                <Button variant="primary" size="sm" href="/student/leave/new">
                  Apply for leave
                </Button>
              }
            />
          ) : (
            <LoadingOverlay spinning={loading} label="Refreshing leave applications…">
              <div className="md:hidden divide-y divide-line">
                {leaves.map((l) => (
                  <div key={l.id} className="p-4 space-y-3">
                    <div className="flex items-start justify-between gap-3">
                      <div className="min-w-0">
                        <div className="font-medium text-ink">{l.leave_type}</div>
                        <div className="t-caption text-ink-3">
                          <Code className="text-[12px] text-ink-2">{l.id}</Code>
                          {l.course_code ? ` · ${l.course_code}` : ''}
                        </div>
                      </div>
                      <Badge
                        variant={
                          l.status === 'Approved'
                            ? 'success'
                            : l.status === 'Pending'
                            ? 'warning'
                            : l.status === 'Cancelled'
                            ? 'neutral'
                            : 'danger'
                        }
                      >
                        {l.status}
                      </Badge>
                    </div>

                    <div className="t-callout text-ink-2 tabular-nums">
                      {l.start_date} – {l.end_date} ({l.days} {l.days === 1 ? 'day' : 'days'})
                    </div>

                    <p className="t-callout text-ink-2">{l.reason}</p>

                    {l.proof_document && (
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-mono text-[12px] text-ink-3 truncate max-w-[200px]">{l.proof_document}</span>
                        {l.has_attachment_file && l.backend_id && (
                          <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setPreviewTarget({ leaveId: l.backend_id!, filename: l.proof_document })}
                          >
                            <Eye className="w-3.5 h-3.5" aria-hidden />
                            <span>View file</span>
                          </Button>
                        )}
                      </div>
                    )}

                    {l.review_remarks && l.status !== 'Pending' && (
                      <div className="t-caption text-ink-3">Remarks: {l.review_remarks}</div>
                    )}

                    {l.status === 'Pending' ? (
                      <Button
                        variant="secondary"
                        size="sm"
                        className="w-full"
                        loading={busyId === l.id}
                        onClick={() => setConfirmLeave(l)}
                      >
                        Withdraw
                      </Button>
                    ) : (
                      <div className="t-caption text-ink-3">
                        {l.status === 'Cancelled' ? 'Withdrawn' : l.approved_by || 'Reviewed'}
                      </div>
                    )}
                  </div>
                ))}
              </div>

              <div className="hidden md:block overflow-x-auto">
              <table className="data-table">
                <thead>
                  <tr>
                    <th>Reference</th>
                    <th>Category</th>
                    <th>Dates</th>
                    <th>Reason & attachment</th>
                    <th>Status</th>
                    <th className="!text-right">Action</th>
                  </tr>
                </thead>
                <tbody>
                  {leaves.map((l) => (
                    <tr key={l.id}>
                      <td className="whitespace-nowrap">
                        <Code className="font-medium text-ink">{l.id}</Code>
                        {l.course_code && (
                          <div className="t-caption text-ink-3 mt-0.5">{l.course_code}</div>
                        )}
                      </td>
                      <td className="text-ink font-medium whitespace-nowrap">{l.leave_type}</td>
                      <td className="tabular-nums text-ink-2 whitespace-nowrap">
                        <div className="text-[13px]">{l.start_date} – {l.end_date}</div>
                        <div className="t-caption text-ink-3">{l.days} {l.days === 1 ? 'day' : 'days'}</div>
                      </td>
                      <td className="max-w-[240px]">
                        <div className="t-callout text-ink-2 line-clamp-2">{l.reason}</div>
                        <div className="flex items-center gap-2 mt-1 min-w-0">
                          <span
                            className="font-mono text-[12px] text-ink-3 truncate max-w-[140px]"
                            title={l.proof_document}
                          >
                            {l.proof_document}
                          </span>
                          {l.has_attachment_file && l.backend_id && (
                            <button
                              type="button"
                              onClick={() =>
                                setPreviewTarget({ leaveId: l.backend_id!, filename: l.proof_document })
                              }
                              className="inline-flex items-center gap-1 rounded-md border border-line bg-canvas px-2 py-0.5 text-[12px] font-medium text-ink hover:bg-surface whitespace-nowrap shrink-0"
                            >
                              <Eye className="w-3 h-3" aria-hidden />
                              <span>View file</span>
                            </button>
                          )}
                        </div>
                        {l.review_remarks && l.status !== 'Pending' && (
                          <div className="t-caption text-ink-3 mt-1">Remarks: {l.review_remarks}</div>
                        )}
                      </td>
                      <td className="whitespace-nowrap">
                        <Badge
                          variant={
                            l.status === 'Approved'
                              ? 'success'
                              : l.status === 'Pending'
                              ? 'warning'
                              : l.status === 'Cancelled'
                              ? 'neutral'
                              : 'danger'
                          }
                        >
                          {l.status}
                        </Badge>
                      </td>
                      <td className="text-right whitespace-nowrap">
                        {l.status === 'Pending' ? (
                          <Button
                            variant="secondary"
                            size="sm"
                            loading={busyId === l.id}
                            onClick={() => setConfirmLeave(l)}
                          >
                            Withdraw
                          </Button>
                        ) : (
                          <span className="t-caption text-ink-3">
                            {l.status === 'Cancelled' ? 'Withdrawn' : l.approved_by || 'Reviewed'}
                          </span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            </LoadingOverlay>
          )}
        </Card>
      </Page>
      <AttachmentPreviewModal
        leaveId={previewTarget?.leaveId ?? null}
        filename={previewTarget?.filename ?? ''}
        onClose={() => setPreviewTarget(null)}
      />
      <WithdrawConfirmModal
        open={confirmLeave !== null}
        title="Withdraw leave application?"
        referenceCode={confirmLeave?.id ?? ''}
        detail={
          confirmLeave
            ? `${confirmLeave.leave_type} (${confirmLeave.start_date} – ${confirmLeave.end_date})`
            : ''
        }
        consequenceNote="Once withdrawn, this request will be marked Cancelled and your reserved pending days will be released back to your quota. This action cannot be undone."
        busy={confirmLeave !== null && busyId === confirmLeave.id}
        onCancel={() => setConfirmLeave(null)}
        onConfirm={() => {
          if (confirmLeave) void handleCancelLeave(confirmLeave);
        }}
      />
    </AppLayout>
  );
};
