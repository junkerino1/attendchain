import React, { useState, useEffect } from 'react';
import { Alert, Spin } from 'antd';
import { EyeOutlined, ReloadOutlined, SlidersOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { TextField } from '../../components/common/Field';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { Code, EmptyState } from '../../components/common/Primitives';
import { AttachmentPreviewModal } from '../../components/leave/AttachmentPreviewModal';
import { RejectConfirmModal } from '../../components/leave/RejectConfirmModal';
import { api } from '../../services/api';
import { LeaveQuotaOverview, LeaveRequest } from '../../types';
import { useToast } from '../../context/ToastContext';

export const LeavesPage: React.FC = () => {
  const [leaves, setLeaves] = useState<LeaveRequest[]>([]);
  const [quotaOverview, setQuotaOverview] = useState<LeaveQuotaOverview | null>(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<string | null>(null);
  const [busyAction, setBusyAction] = useState<'Approved' | 'Rejected' | null>(null);
  const [rejectTarget, setRejectTarget] = useState<LeaveRequest | null>(null);
  const [rejectRemarks, setRejectRemarks] = useState('');
  const [savingPolicy, setSavingPolicy] = useState(false);
  const [showQuotaPolicy, setShowQuotaPolicy] = useState(false);
  const [previewTarget, setPreviewTarget] = useState<{ leaveId: number; filename: string } | null>(null);
  const [policyForm, setPolicyForm] = useState({
    annual_limit: 10,
    medical_limit: 14,
    emergency_limit: 5,
    carry_forward_days: 0,
  });
  const { showToast } = useToast();

  const loadData = async () => {
    setLoading(true);
    setLoadError(null);
    try {
      const [leaveList, quotaData] = await Promise.all([
        api.getLeaves(),
        api.getLeaveQuotas(),
      ]);
      setLeaves(leaveList);
      setQuotaOverview(quotaData);
      if (quotaData?.effective_default_policy) {
        setPolicyForm({
          annual_limit: quotaData.effective_default_policy.annual_limit,
          medical_limit: quotaData.effective_default_policy.medical_limit,
          emergency_limit: quotaData.effective_default_policy.emergency_limit,
          carry_forward_days: quotaData.effective_default_policy.carry_forward_days ?? 0,
        });
      }
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to load leave approvals.';
      setLoadError(message);
      showToast(message, 'error');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const handleLeaveDecision = async (
    lv: LeaveRequest,
    action: 'Approved' | 'Rejected',
    remarks?: string
  ) => {
    const targetId = lv.backend_id ?? lv.id;
    setBusyId(lv.id);
    setBusyAction(action);
    try {
      await api.updateLeaveStatus(targetId, action, remarks);
      setRejectTarget(null);
      setRejectRemarks('');
      await loadData();
      showToast(`Leave ${lv.id} marked ${action.toLowerCase()}.`);
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Unable to update leave status.', 'error');
    } finally {
      setBusyId(null);
      setBusyAction(null);
    }
  };

  const handleSaveQuotaPolicy = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingPolicy(true);
    try {
      await api.upsertLeaveQuotaPolicy({
        student_id: null,
        academic_term_id: quotaOverview?.effective_default_policy.academic_term_id ?? null,
        annual_limit: Number(policyForm.annual_limit),
        medical_limit: Number(policyForm.medical_limit),
        emergency_limit: Number(policyForm.emergency_limit),
        carry_forward_days: Number(policyForm.carry_forward_days),
        is_active: true,
        remarks: 'Updated via Faculty Admin Portal',
      });
      await loadData();
      showToast('Default term leave quota policy updated.');
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Failed to update leave quota policy.', 'error');
    } finally {
      setSavingPolicy(false);
    }
  };

  const pendingCount = leaves.filter((l) => l.status === 'Pending').length;

  return (
    <AppLayout heading="Approvals">
      <Page
        title="Approvals"
        description="Student medical certificates, compassionate leave claims, and university representation exemptions."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Button
              variant="outline"
              size="sm"
              loading={loading}
              onClick={() => void loadData()}
            >
              {!loading && <ReloadOutlined aria-hidden />}
              <span>Refresh</span>
            </Button>
            <Button
              variant="ghost"
              size="sm"
              onClick={() => setShowQuotaPolicy((open) => !open)}
              aria-expanded={showQuotaPolicy}
            >
              <SlidersOutlined aria-hidden />
              <span>{showQuotaPolicy ? 'Hide quota policy' : 'Quota policy'}</span>
            </Button>
            {pendingCount > 0 ? (
              <Badge variant="warning">{pendingCount} awaiting decision</Badge>
            ) : (
              <Badge variant="neutral">All caught up</Badge>
            )}
          </div>
        }
      >
        {loadError && (
          <Alert
            type="error"
            showIcon
            role="alert"
            title="Unable to load leave approvals"
            description={loadError}
            action={
              <Button variant="outline" size="sm" loading={loading} onClick={() => void loadData()}>
                Retry
              </Button>
            }
            className="!rounded-xl"
          />
        )}
        {showQuotaPolicy && <Card
          title="Term default leave quota policy"
          subtitle="Default leave allowance for the current academic term"
        >
          <form onSubmit={handleSaveQuotaPolicy} className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
            <TextField
              label="Annual limit (days)"
              type="number"
              min={1}
              max={60}
              value={policyForm.annual_limit}
              onChange={(e) => setPolicyForm({ ...policyForm, annual_limit: Number(e.target.value) })}
              required
            />
            <TextField
              label="Medical cap (days)"
              type="number"
              min={1}
              max={90}
              value={policyForm.medical_limit}
              onChange={(e) => setPolicyForm({ ...policyForm, medical_limit: Number(e.target.value) })}
              required
            />
            <TextField
              label="Emergency cap (days)"
              type="number"
              min={1}
              max={30}
              value={policyForm.emergency_limit}
              onChange={(e) => setPolicyForm({ ...policyForm, emergency_limit: Number(e.target.value) })}
              required
            />
            <TextField
              label="Carry forward"
              type="number"
              min={0}
              max={30}
              value={policyForm.carry_forward_days}
              onChange={(e) => setPolicyForm({ ...policyForm, carry_forward_days: Number(e.target.value) })}
            />
            <div>
              <Button variant="secondary" type="submit" loading={savingPolicy} disabled={loading} className="w-full h-11 sm:h-10">
                {savingPolicy ? 'Saving…' : 'Save quota policy'}
              </Button>
            </div>
          </form>
        </Card>}

        <Card padding="p-0">
          {loading && leaves.length === 0 ? (
            <LoadingIndicator compact label="Loading leave applications…" />
          ) : leaves.length === 0 ? (
            <EmptyState
              title="No leave applications"
              message="Student medical, compassionate, and academic event leave applications will appear here."
            />
          ) : (
            <Spin spinning={loading} description="Refreshing leave applications…">
              <div className="md:hidden divide-y divide-line">
                {leaves.map((lv) => (
                  <div key={lv.id} className="p-4 space-y-3">
                    <div className="flex items-start justify-between gap-3">
                      <div className="min-w-0">
                        <div className="font-medium text-ink">{lv.student_name}</div>
                        <div className="t-caption text-ink-3">
                          <Code className="text-[12px] text-ink-2">{lv.id}</Code> · {lv.student_id} · {lv.programme}
                        </div>
                      </div>
                      <Badge
                        variant={
                          lv.status === 'Approved'
                            ? 'success'
                            : lv.status === 'Pending'
                            ? 'warning'
                            : lv.status === 'Cancelled'
                            ? 'neutral'
                            : 'danger'
                        }
                      >
                        {lv.status}
                      </Badge>
                    </div>

                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 t-callout text-ink-2">
                      <span className="font-medium text-ink">{lv.leave_type}</span>
                      <span className="tabular-nums">
                        {lv.start_date} – {lv.end_date} ({lv.days}d)
                      </span>
                      {lv.course_code && <Code className="text-[12px]">{lv.course_code}</Code>}
                      <span className="t-caption text-ink-3 tabular-nums">
                        Quota: {lv.quota_balance_before}d → {lv.quota_balance_after}d
                      </span>
                    </div>

                    <p className="t-callout text-ink-2">{lv.reason}</p>

                    {lv.proof_document && (
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-mono text-[12px] text-ink-3 truncate max-w-[200px]">{lv.proof_document}</span>
                        {lv.has_attachment_file && lv.backend_id && (
                          <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setPreviewTarget({ leaveId: lv.backend_id!, filename: lv.proof_document })}
                          >
                            <EyeOutlined aria-hidden />
                            <span>View attachment</span>
                          </Button>
                        )}
                      </div>
                    )}

                    {lv.review_remarks && lv.status !== 'Pending' && (
                      <div className="t-caption text-ink-3">Remarks: {lv.review_remarks}</div>
                    )}

                    {lv.status === 'Pending' ? (
                      <div className="grid grid-cols-2 gap-2 pt-1">
                        <Button
                          variant="primary"
                          size="sm"
                          loading={busyId === lv.id && busyAction === 'Approved'}
                          disabled={busyId === lv.id}
                          onClick={() => handleLeaveDecision(lv, 'Approved')}
                        >
                          Approve
                        </Button>
                        <Button
                          variant="secondary"
                          size="sm"
                          loading={busyId === lv.id && busyAction === 'Rejected'}
                          disabled={busyId === lv.id}
                          onClick={() => {
                            setRejectTarget(lv);
                            setRejectRemarks('');
                          }}
                        >
                          Reject
                        </Button>
                      </div>
                    ) : (
                      <div className="t-caption text-ink-3">
                        {lv.status === 'Cancelled' ? 'Withdrawn' : lv.approved_by || 'Reviewed'}
                      </div>
                    )}
                  </div>
                ))}
              </div>

              <div className="hidden md:block overflow-x-auto">
              <table className="data-table">
                <thead className="bg-surface-2/70">
                  <tr>
                    <th className="!px-2.5">Reference & student</th>
                    <th className="!px-2.5">Type & dates</th>
                    <th className="!px-2.5">Reason & attachment</th>
                    <th className="!px-2.5">Quota</th>
                    <th className="!px-2.5">Status</th>
                    <th className="!px-2.5 !text-right">Decision</th>
                  </tr>
                </thead>
                <tbody>
                  {leaves.map((lv) => (
                    <tr key={lv.id}>
                      <td className="!px-2.5 whitespace-nowrap">
                        <Code className="text-ink-2">{lv.id}</Code>
                        <div className="font-medium text-ink">{lv.student_name}</div>
                        <div className="t-caption text-ink-3">
                          {lv.student_id} · {lv.programme}
                        </div>
                      </td>
                      <td className="!px-2.5 whitespace-nowrap">
                        <div className="text-ink font-medium">{lv.leave_type}</div>
                        <div className="t-caption text-ink-2 tabular-nums">
                          {lv.start_date} – {lv.end_date}
                        </div>
                        <div className="t-caption text-ink-3">
                          {lv.days} {lv.days === 1 ? 'day' : 'days'}
                          {lv.course_code ? ` · ${lv.course_code}` : ''}
                        </div>
                      </td>
                      <td className="!px-2.5 max-w-[190px]">
                        <p className="t-callout text-ink-2 line-clamp-2">{lv.reason}</p>
                        <div className="flex items-center gap-1.5 mt-1 min-w-0">
                          <span
                            className="font-mono text-[12px] text-ink-3 truncate max-w-[95px]"
                            title={lv.proof_document}
                          >
                            {lv.proof_document}
                          </span>
                          {lv.has_attachment_file && lv.backend_id && (
                            <button
                              type="button"
                              onClick={() =>
                                setPreviewTarget({ leaveId: lv.backend_id!, filename: lv.proof_document })
                              }
                              className="inline-flex items-center gap-1 rounded-md border border-line bg-canvas px-1.5 py-0.5 text-[12px] font-medium text-ink hover:bg-surface whitespace-nowrap shrink-0 cursor-pointer"
                            >
                              <EyeOutlined className="text-[12px]" aria-hidden />
                              <span>View</span>
                            </button>
                          )}
                        </div>
                        {lv.review_remarks && lv.status !== 'Pending' && (
                          <div className="t-caption text-ink-3 mt-1 truncate" title={lv.review_remarks}>
                            Remarks: {lv.review_remarks}
                          </div>
                        )}
                      </td>
                      <td className="!px-2.5 tabular-nums t-callout text-ink-2 whitespace-nowrap">
                        {lv.quota_balance_before}d → <span className="text-ink font-medium">{lv.quota_balance_after}d</span>
                      </td>
                      <td className="!px-2.5 whitespace-nowrap">
                        <Badge
                          variant={
                            lv.status === 'Approved'
                              ? 'success'
                              : lv.status === 'Pending'
                              ? 'warning'
                              : lv.status === 'Cancelled'
                              ? 'neutral'
                              : 'danger'
                          }
                        >
                          {lv.status}
                        </Badge>
                      </td>
                      <td className="!px-2.5 text-right whitespace-nowrap">
                        {lv.status === 'Pending' ? (
                          <div className="inline-flex items-center justify-end gap-1.5">
                            <Button
                              variant="primary"
                              size="sm"
                              loading={busyId === lv.id && busyAction === 'Approved'}
                              disabled={busyId === lv.id}
                              onClick={() => handleLeaveDecision(lv, 'Approved')}
                            >
                              Approve
                            </Button>
                            <Button
                              variant="secondary"
                              size="sm"
                              loading={busyId === lv.id && busyAction === 'Rejected'}
                              disabled={busyId === lv.id}
                              onClick={() => {
                                setRejectTarget(lv);
                                setRejectRemarks('');
                              }}
                            >
                              Reject
                            </Button>
                          </div>
                        ) : (
                          <span className="t-caption text-ink-3">
                            {lv.status === 'Cancelled' ? 'Withdrawn' : lv.approved_by || 'Reviewed'}
                          </span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            </Spin>
          )}
        </Card>
      </Page>
      <AttachmentPreviewModal
        leaveId={previewTarget?.leaveId ?? null}
        filename={previewTarget?.filename ?? ''}
        onClose={() => setPreviewTarget(null)}
      />
      <RejectConfirmModal
        open={rejectTarget !== null}
        title="Reject leave application?"
        referenceCode={rejectTarget?.id ?? ''}
        detail={
          rejectTarget
            ? `${rejectTarget.student_name} · ${rejectTarget.leave_type} (${rejectTarget.days}d)`
            : ''
        }
        consequenceNote="This will reject the request and release any reserved pending leave days back to the student's quota."
        remarks={rejectRemarks}
        busy={rejectTarget !== null && busyId === rejectTarget.id}
        onRemarksChange={setRejectRemarks}
        onCancel={() => {
          setRejectTarget(null);
          setRejectRemarks('');
        }}
        onConfirm={() => {
          if (rejectTarget) {
            void handleLeaveDecision(rejectTarget, 'Rejected', rejectRemarks.trim());
          }
        }}
      />
    </AppLayout>
  );
};
