import React, { useState, useEffect } from 'react';
import { Plus } from 'lucide-react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { LoadingIndicator, LoadingOverlay } from '../../components/common/LoadingIndicator';
import { Code, EmptyState } from '../../components/common/Primitives';
import { WithdrawConfirmModal } from '../../components/leave/WithdrawConfirmModal';
import { api } from '../../services/api';
import { ReplacementRequest } from '../../types';
import { useToast } from '../../context/ToastContext';

export const TutorReplacementPage: React.FC = () => {
  const [replacements, setReplacements] = useState<ReplacementRequest[]>([]);
  const [loading, setLoading] = useState(true);
  const [busyId, setBusyId] = useState<string | null>(null);
  const [confirmRep, setConfirmRep] = useState<ReplacementRequest | null>(null);
  const { showToast } = useToast();

  const loadData = async () => {
    setLoading(true);
    try {
      const r = await api.getReplacements();
      // Backend already scopes GET /api/replacements to the authenticated tutor;
      // in offline mock mode (no backend_id), preserve demo filtering cleanly.
      const filtered = api.isExternalBackendEnabled()
        ? r
        : r.filter((rep) => rep.tutor === 'Dr. Ooi Jun Kang');
      setReplacements(filtered);
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Failed to load replacement requests.', 'error');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const handleCancel = async (rep: ReplacementRequest) => {
    setBusyId(rep.id);
    try {
      await api.cancelReplacement(rep.backend_id ?? rep.id, 'Withdrawn by tutor.');
      setConfirmRep(null);
      await loadData();
      showToast(`Replacement request ${rep.id} cancelled.`);
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Unable to cancel replacement request.', 'error');
    } finally {
      setBusyId(null);
    }
  };

  return (
    <AppLayout heading="Replacements">
      <Page
        title="Replacements"
        description="Rescheduled lectures and practical sessions submitted to the Faculty Admin Office."
        actions={
          <Button variant="primary" size="sm" href="/tutor/replacements/new">
            <Plus className="w-4 h-4" aria-hidden />
            <span>Propose replacement</span>
          </Button>
        }
      >
        <Card padding="p-0">
          {loading && replacements.length === 0 ? (
            <LoadingIndicator compact label="Loading replacement requests…" />
          ) : replacements.length === 0 ? (
            <EmptyState
              title="No replacement requests"
              message="Propose a replacement slot whenever a scheduled lecture or practical needs to be moved."
              action={
                <Button variant="primary" size="sm" href="/tutor/replacements/new">
                  Propose replacement
                </Button>
              }
            />
          ) : (
            <LoadingOverlay spinning={loading} label="Loading replacement requests…">
              <div className="md:hidden divide-y divide-line">
                {replacements.map((rep) => (
                  <div key={rep.id} className="p-4 space-y-3">
                    <div className="flex items-start justify-between gap-3">
                      <div className="min-w-0">
                        <div className="font-medium text-ink">
                          {rep.course_code} · {rep.class_group}
                        </div>
                        <Code className="text-[12px] text-ink-2">{rep.id}</Code>
                      </div>
                      <Badge
                        variant={
                          rep.status === 'Approved'
                            ? 'success'
                            : rep.status === 'Pending Approval'
                            ? 'warning'
                            : rep.status === 'Cancelled'
                            ? 'neutral'
                            : 'danger'
                        }
                      >
                        {rep.status}
                      </Badge>
                    </div>

                    <div className="t-callout text-ink-2 space-y-0.5 tabular-nums">
                      <div>Original: {rep.original_date}</div>
                      <div className="text-ink font-medium">
                        Proposed: {rep.proposed_date} · {rep.proposed_time_block} · <Code>{rep.venue}</Code>
                      </div>
                    </div>

                    <p className="t-callout text-ink-2">{rep.reason}</p>

                    {rep.review_remarks && rep.status !== 'Pending Approval' && (
                      <div className="t-caption text-ink-3">Remarks: {rep.review_remarks}</div>
                    )}

                    {rep.status === 'Pending Approval' ? (
                      <Button
                        variant="secondary"
                        size="sm"
                        className="w-full"
                        loading={busyId === rep.id}
                        disabled={busyId === rep.id}
                        onClick={() => setConfirmRep(rep)}
                      >
                        Withdraw
                      </Button>
                    ) : (
                      <div className="t-caption text-ink-3">
                        {rep.status === 'Cancelled' ? 'Withdrawn' : rep.approved_by || 'Reviewed'}
                      </div>
                    )}
                  </div>
                ))}
              </div>

              <div className="hidden md:block overflow-x-auto">
              <table className="data-table">
                <thead>
                  <tr>
                    <th>Reference & module</th>
                    <th>Original date</th>
                    <th>Proposed date & time</th>
                    <th>Venue</th>
                    <th>Status</th>
                    <th className="!text-right">Action</th>
                  </tr>
                </thead>
                <tbody>
                  {replacements.map((rep) => (
                    <tr key={rep.id}>
                      <td>
                        <Code className="text-ink-2">{rep.id}</Code>
                        <div className="font-medium text-ink">
                          {rep.course_code} · {rep.class_group}
                        </div>
                        <div className="t-caption text-ink-3">{rep.reason}</div>
                        {rep.review_remarks && rep.status !== 'Pending Approval' && (
                          <div className="t-caption text-ink-3 mt-1">Remarks: {rep.review_remarks}</div>
                        )}
                      </td>
                      <td className="tabular-nums text-ink-2">{rep.original_date}</td>
                      <td>
                        <div className="font-medium text-ink tabular-nums">{rep.proposed_date}</div>
                        <div className="t-caption text-ink-2">{rep.proposed_time_block}</div>
                      </td>
                      <td>
                        <Code className="text-ink">{rep.venue}</Code>
                      </td>
                      <td>
                        <Badge
                          variant={
                            rep.status === 'Approved'
                              ? 'success'
                              : rep.status === 'Pending Approval'
                              ? 'warning'
                              : rep.status === 'Cancelled'
                              ? 'neutral'
                              : 'danger'
                          }
                        >
                          {rep.status}
                        </Badge>
                      </td>
                      <td className="text-right">
                        {rep.status === 'Pending Approval' ? (
                          <Button
                            variant="secondary"
                            size="sm"
                            loading={busyId === rep.id}
                            disabled={busyId === rep.id}
                            onClick={() => setConfirmRep(rep)}
                          >
                            Withdraw
                          </Button>
                        ) : (
                          <span className="t-caption text-ink-3">
                            {rep.status === 'Cancelled' ? 'Withdrawn' : rep.approved_by || 'Reviewed'}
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
      <WithdrawConfirmModal
        open={confirmRep !== null}
        title="Withdraw replacement request?"
        referenceCode={confirmRep?.id ?? ''}
        detail={
          confirmRep
            ? `${confirmRep.course_code} (${confirmRep.proposed_date} ${confirmRep.proposed_time_block})`
            : ''
        }
        consequenceNote="Once withdrawn, this replacement proposal transitions to Cancelled and cannot be undone."
        busy={confirmRep !== null && busyId === confirmRep.id}
        onCancel={() => setConfirmRep(null)}
        onConfirm={() => {
          if (confirmRep) void handleCancel(confirmRep);
        }}
      />
    </AppLayout>
  );
};
