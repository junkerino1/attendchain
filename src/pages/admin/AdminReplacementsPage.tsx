import React, { useEffect, useState } from 'react';
import { Alert, Spin } from 'antd';
import { ReloadOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { Code, EmptyState } from '../../components/common/Primitives';
import { RejectConfirmModal } from '../../components/leave/RejectConfirmModal';
import { api } from '../../services/api';
import { ReplacementRequest } from '../../types';
import { useToast } from '../../context/ToastContext';

export const AdminReplacementsPage: React.FC = () => {
  const [replacements, setReplacements] = useState<ReplacementRequest[]>([]);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<string | null>(null);
  const [busyAction, setBusyAction] = useState<'Approved' | 'Rejected' | null>(null);
  const [rejectTarget, setRejectTarget] = useState<ReplacementRequest | null>(null);
  const [rejectRemarks, setRejectRemarks] = useState('');
  const { showToast } = useToast();

  const loadData = async () => {
    setLoading(true);
    setLoadError(null);
    try {
      const r = await api.getReplacements();
      setReplacements(r);
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to load replacement requests.';
      setLoadError(message);
      showToast(message, 'error');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const handleDecision = async (
    cr: ReplacementRequest,
    action: 'Approved' | 'Rejected',
    remarks?: string
  ) => {
    const targetId = cr.backend_id ?? cr.id;
    setBusyId(cr.id);
    setBusyAction(action);
    try {
      await api.updateReplacementStatus(targetId, action, remarks);
      setRejectTarget(null);
      setRejectRemarks('');
      await loadData();
      showToast(`Replacement request ${cr.id} marked ${action.toLowerCase()}.`);
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Unable to update replacement request.', 'error');
    } finally {
      setBusyId(null);
      setBusyAction(null);
    }
  };

  const pendingCount = replacements.filter((cr) => cr.status === 'Pending Approval').length;
  const conflictCount = replacements.filter(
    (cr) => cr.status === 'Pending Approval' && (cr.has_venue_conflict || cr.has_tutor_conflict)
  ).length;

  return (
    <AppLayout heading="Approvals">
      <Page
        title="Approvals"
        description="Rescheduled lectures and laboratory sessions requested by faculty tutors."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="outline" size="sm" loading={loading} onClick={() => void loadData()}>
              {!loading && <ReloadOutlined aria-hidden />}
              <span>Refresh</span>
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
            title="Unable to load replacement requests"
            description={loadError}
            action={
              <Button variant="outline" size="sm" loading={loading} onClick={() => void loadData()}>
                Retry
              </Button>
            }
            className="!rounded-xl"
          />
        )}
        {conflictCount > 0 && (
          <Alert
            type="warning"
            showIcon
            title={`${conflictCount} pending ${conflictCount === 1 ? 'request has' : 'requests have'} scheduling conflicts`}
            description="Review flagged venue conflicts or tutor clashes before approving."
            className="!rounded-xl"
          />
        )}
        <Card padding="p-0">
          {loading && replacements.length === 0 ? (
            <LoadingIndicator compact label="Loading replacement requests…" />
          ) : replacements.length === 0 ? (
            <EmptyState
              title="No replacement requests"
              message="Tutor requests for class replacements will appear here for Faculty Admin review."
            />
          ) : (
            <Spin spinning={loading} description="Refreshing replacement requests…">
              <div className="md:hidden divide-y divide-line">
                {replacements.map((cr) => (
                  <div key={cr.id} className="p-4 space-y-3">
                    <div className="flex items-start justify-between gap-3">
                      <div className="min-w-0">
                        <div className="font-medium text-ink">
                          {cr.course_code} · {cr.class_group}
                        </div>
                        <div className="t-caption text-ink-3">
                          <Code className="text-[12px] text-ink-2">{cr.id}</Code> · {cr.tutor}
                        </div>
                      </div>
                      <Badge
                        variant={
                          cr.status === 'Approved'
                            ? 'success'
                            : cr.status === 'Pending Approval'
                            ? 'warning'
                            : cr.status === 'Cancelled'
                            ? 'neutral'
                            : 'danger'
                        }
                      >
                        {cr.status}
                      </Badge>
                    </div>

                    <div className="t-callout text-ink-2 space-y-0.5 tabular-nums">
                      <div>Original: {cr.original_date}</div>
                      <div className="text-ink font-medium">
                        Proposed: {cr.proposed_date} · {cr.proposed_time_block} · <Code>{cr.venue}</Code>
                      </div>
                    </div>

                    <p className="t-callout text-ink-2">{cr.reason}</p>

                    {(cr.has_venue_conflict || cr.has_tutor_conflict) && (
                      <div className="flex flex-wrap gap-1.5">
                        {cr.has_venue_conflict && <Badge variant="danger" size="sm">Venue conflict</Badge>}
                        {cr.has_tutor_conflict && <Badge variant="danger" size="sm">Tutor clash</Badge>}
                      </div>
                    )}

                    {cr.status === 'Pending Approval' ? (
                      <div className="grid grid-cols-2 gap-2 pt-1">
                        <Button
                          variant="primary"
                          size="sm"
                          loading={busyId === cr.id && busyAction === 'Approved'}
                          disabled={busyId === cr.id}
                          onClick={() => handleDecision(cr, 'Approved')}
                        >
                          Approve
                        </Button>
                        <Button
                          variant="secondary"
                          size="sm"
                          loading={busyId === cr.id && busyAction === 'Rejected'}
                          disabled={busyId === cr.id}
                          onClick={() => {
                            setRejectTarget(cr);
                            setRejectRemarks('');
                          }}
                        >
                          Reject
                        </Button>
                      </div>
                    ) : (
                      <div className="t-caption text-ink-3">
                        {cr.status === 'Cancelled' ? 'Withdrawn' : cr.approved_by || 'Reviewed'}
                      </div>
                    )}
                  </div>
                ))}
              </div>

              <div className="hidden md:block overflow-x-auto">
              <table className="data-table">
                <thead className="bg-surface-2/70">
                  <tr>
                    <th className="!px-2.5">Request & module</th>
                    <th className="!px-2.5">Tutor</th>
                    <th className="!px-2.5">Original date</th>
                    <th className="!px-2.5">Proposed slot & venue</th>
                    <th className="!px-2.5">Status</th>
                    <th className="!px-2.5 !text-right">Decision</th>
                  </tr>
                </thead>
                <tbody>
                  {replacements.map((cr) => (
                    <tr key={cr.id}>
                      <td className="!px-2.5 max-w-[200px]">
                        <Code className="text-ink-2">{cr.id}</Code>
                        <div className="font-medium text-ink">
                          {cr.course_code} · {cr.class_group}
                        </div>
                        <div className="t-caption text-ink-3 line-clamp-2">{cr.reason}</div>
                        {(cr.has_venue_conflict || cr.has_tutor_conflict) && (
                          <div className="mt-1 flex gap-1.5">
                            {cr.has_venue_conflict && <Badge variant="danger" size="sm">Venue conflict</Badge>}
                            {cr.has_tutor_conflict && <Badge variant="danger" size="sm">Tutor clash</Badge>}
                          </div>
                        )}
                      </td>
                      <td className="!px-2.5 text-ink whitespace-nowrap">{cr.tutor}</td>
                      <td className="!px-2.5 tabular-nums text-ink-2 whitespace-nowrap">{cr.original_date}</td>
                      <td className="!px-2.5 whitespace-nowrap">
                        <div className="text-ink font-medium tabular-nums">{cr.proposed_date}</div>
                        <div className="t-caption text-ink-2">
                          {cr.proposed_time_block} · <Code>{cr.venue}</Code>
                        </div>
                      </td>
                      <td className="!px-2.5 whitespace-nowrap">
                        <Badge
                          variant={
                            cr.status === 'Approved'
                              ? 'success'
                              : cr.status === 'Pending Approval'
                              ? 'warning'
                              : cr.status === 'Cancelled'
                              ? 'neutral'
                              : 'danger'
                          }
                        >
                          {cr.status}
                        </Badge>
                      </td>
                      <td className="!px-2.5 text-right whitespace-nowrap">
                        {cr.status === 'Pending Approval' ? (
                          <div className="inline-flex items-center justify-end gap-1.5">
                            <Button
                              variant="primary"
                              size="sm"
                              loading={busyId === cr.id && busyAction === 'Approved'}
                              disabled={busyId === cr.id}
                              onClick={() => handleDecision(cr, 'Approved')}
                            >
                              Approve
                            </Button>
                            <Button
                              variant="secondary"
                              size="sm"
                              loading={busyId === cr.id && busyAction === 'Rejected'}
                              disabled={busyId === cr.id}
                              onClick={() => {
                                setRejectTarget(cr);
                                setRejectRemarks('');
                              }}
                            >
                              Reject
                            </Button>
                          </div>
                        ) : (
                          <span className="t-caption text-ink-3">
                            {cr.status === 'Cancelled' ? 'Withdrawn' : cr.approved_by || 'Reviewed'}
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
      <RejectConfirmModal
        open={rejectTarget !== null}
        title="Reject replacement request?"
        referenceCode={rejectTarget?.id ?? ''}
        detail={
          rejectTarget
            ? `${rejectTarget.course_code} · ${rejectTarget.proposed_date} (${rejectTarget.proposed_time_block})`
            : ''
        }
        consequenceNote="This will decline the tutor's proposed replacement slot without scheduling a makeup session."
        remarks={rejectRemarks}
        busy={rejectTarget !== null && busyId === rejectTarget.id}
        onRemarksChange={setRejectRemarks}
        onCancel={() => {
          setRejectTarget(null);
          setRejectRemarks('');
        }}
        onConfirm={() => {
          if (rejectTarget) {
            void handleDecision(rejectTarget, 'Rejected', rejectRemarks.trim());
          }
        }}
      />
    </AppLayout>
  );
};
