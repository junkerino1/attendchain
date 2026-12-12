import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Spin } from 'antd';
import { ReloadOutlined, SendOutlined, SlidersOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { TextField } from '../../components/common/Field';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { Code, EmptyState } from '../../components/common/Primitives';
import { api } from '../../services/api';
import { AlertPolicyConfig, CriticalStudent } from '../../types';
import { useToast } from '../../context/ToastContext';

export const AdminRiskPage: React.FC = () => {
  const [students, setStudents] = useState<CriticalStudent[]>([]);
  const [dataSource, setDataSource] = useState('loading');
  const [loading, setLoading] = useState(true);
  const [policy, setPolicy] = useState<AlertPolicyConfig>({
    academic_term_id: null,
    min_attendance_percentage: 80,
    late_warning_threshold: 3,
    alert_cooldown_days: 7,
  });
  const [savingPolicy, setSavingPolicy] = useState(false);
  const [showPolicy, setShowPolicy] = useState(false);
  const [dispatchingKey, setDispatchingKey] = useState<string | null>(null);
  const { showToast } = useToast();

  const loadData = useCallback(async () => {
    setLoading(true);
    try {
      const a = await api.getAnalytics();
      setDataSource(a.source ?? 'unavailable');
      setStudents(a.critical_low_attendance_students);
      if (a.active_policy) {
        setPolicy(a.active_policy);
      }
      if (api.isExternalBackendEnabled()) {
        try {
          const policiesRes = await api.getAlertPolicies();
          if (policiesRes.effective_global_policy) {
            setPolicy((prev) => ({
              ...prev,
              min_attendance_percentage: Number(
                policiesRes.effective_global_policy.min_attendance_percentage ?? prev.min_attendance_percentage
              ),
              late_warning_threshold: Number(
                policiesRes.effective_global_policy.late_warning_threshold ?? prev.late_warning_threshold
              ),
              alert_cooldown_days: Number(
                policiesRes.effective_global_policy.alert_cooldown_days ?? prev.alert_cooldown_days
              ),
            }));
          }
        } catch {
          // Fallback to active_policy returned inside analytics overview
        }
      }
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadData();
  }, [loadData]);

  const handleSavePolicy = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!api.isExternalBackendEnabled()) {
      showToast('Alert threshold preview updated.', 'info');
      return;
    }
    setSavingPolicy(true);
    try {
      const updated = await api.updateAlertPolicy({
        academic_term_id: null,
        min_attendance_percentage: Number(policy.min_attendance_percentage),
        late_warning_threshold: Number(policy.late_warning_threshold),
        alert_cooldown_days: Number(policy.alert_cooldown_days),
        is_active: true,
      });
      setPolicy(updated);
      await loadData();
      showToast(
        `Saved global alert policy (${updated.min_attendance_percentage}% min, ${updated.alert_cooldown_days}d cooldown).`
      );
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Failed to update alert policy.', 'error');
    } finally {
      setSavingPolicy(false);
    }
  };

  const handleIssueNotice = async (student: CriticalStudent, force: boolean = false) => {
    const key = `${student.id}-${student.course}`;
    if (!api.isExternalBackendEnabled() || !student.student_db_id) {
      showToast(`Warning letter queued for ${student.name} (${student.id}).`);
      return;
    }
    setDispatchingKey(key);
    try {
      const result = await api.triggerLowAttendanceAlerts({
        student_id: student.student_db_id,
        course_offering_id: student.course_offering_id,
        academic_term_id: student.academic_term_id,
        force,
      });
      await loadData();
      if (result.notifications_created > 0) {
        showToast(
          `Dispatched ${result.notifications_created} low-attendance alert(s) for ${student.name} (${student.course}).`
        );
      } else if (result.skipped_cooldown > 0) {
        showToast(
          `Skipped ${student.name}: ${policy.alert_cooldown_days}-day cooldown active. Click "Force resend" to override.`,
          'info'
        );
      } else {
        showToast(`No new alerts required for ${student.name}.`, 'info');
      }
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Failed to dispatch alert.', 'error');
    } finally {
      setDispatchingKey(null);
    }
  };

  const handleBatchTrigger = async () => {
    if (!api.isExternalBackendEnabled()) {
      showToast(`Queued notices for ${students.length} at-risk students.`);
      return;
    }
    setDispatchingKey('batch');
    try {
      const result = await api.triggerLowAttendanceAlerts({});
      await loadData();
      showToast(
        `Evaluated ${result.evaluated_at_risk} at-risk rows: ${result.notifications_created} alerts sent, ${result.skipped_cooldown} skipped by cooldown.`
      );
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Batch alert dispatch failed.', 'error');
    } finally {
      setDispatchingKey(null);
    }
  };

  return (
    <AppLayout heading="Debarment Risk">
      <Page
        title="Students at risk"
        description={`Students below the ${policy.min_attendance_percentage}% attendance requirement or exceeding late warnings under TAR UMT Senate Rule 4.2.`}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Button
              variant="outline"
              size="sm"
              onClick={() => void loadData()}
              loading={loading}
            >
              {!loading && <ReloadOutlined aria-hidden />}
              <span>Refresh</span>
            </Button>
            <Button
              variant="ghost"
              size="sm"
              onClick={() => setShowPolicy((open) => !open)}
              aria-expanded={showPolicy}
            >
              <SlidersOutlined aria-hidden />
              <span>{showPolicy ? 'Hide policy' : 'Threshold policy'}</span>
            </Button>
            <Button
              variant="secondary"
              size="sm"
              onClick={handleBatchTrigger}
              loading={dispatchingKey === 'batch'}
              disabled={dataSource === 'unavailable' || dataSource === 'empty' || loading}
            >
              {dispatchingKey !== 'batch' && <SendOutlined aria-hidden />}
              <span>{dispatchingKey === 'batch' ? 'Dispatching…' : 'Notify all at-risk'}</span>
            </Button>
          </div>
        }
      >
        {dataSource === 'demo' && (
          <Alert
            type="info"
            showIcon
            title="Demo data"
            description="Sample students are shown; notices are not sent."
            className="!rounded-xl"
          />
        )}
        {dataSource === 'unavailable' && (
          <Alert
            type="error"
            showIcon
            role="alert"
            title="Analytics unavailable"
            description="Check the connection and try again."
            action={
              <Button variant="outline" size="sm" loading={loading} onClick={() => void loadData()}>
                Retry
              </Button>
            }
            className="!rounded-xl"
          />
        )}
        {showPolicy && <Card
          title="Senate Rule 4.2 alert policy"
          subtitle="Configure active attendance threshold, late-arrival warning limit, and parent notification cooldown."
        >
          <form onSubmit={handleSavePolicy} className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
            <TextField
              label="Min attendance (%)"
              type="number"
              min={1}
              max={100}
              step={0.5}
              value={policy.min_attendance_percentage}
              onChange={(e) =>
                setPolicy((p) => ({ ...p, min_attendance_percentage: Number(e.target.value) }))
              }
              className="font-mono tabular-nums"
            />
            <TextField
              label="Late warning limit"
              type="number"
              min={1}
              max={50}
              value={policy.late_warning_threshold}
              onChange={(e) =>
                setPolicy((p) => ({ ...p, late_warning_threshold: Number(e.target.value) }))
              }
              className="font-mono tabular-nums"
            />
            <TextField
              label="Alert cooldown (days)"
              type="number"
              min={0}
              max={90}
              value={policy.alert_cooldown_days}
              onChange={(e) =>
                setPolicy((p) => ({ ...p, alert_cooldown_days: Number(e.target.value) }))
              }
              className="font-mono tabular-nums"
            />
            <div>
              <Button type="submit" variant="primary" size="md" className="w-full sm:w-auto h-11 sm:h-10" loading={savingPolicy}>
                {savingPolicy ? 'Saving…' : 'Save policy'}
              </Button>
            </div>
          </form>
        </Card>}

        <Card padding="p-0">
          {loading && students.length === 0 ? (
            <LoadingIndicator compact label="Loading at-risk students…" />
          ) : students.length === 0 ? (
            <EmptyState
              title={dataSource === 'unavailable' ? 'Analytics unavailable' : dataSource === 'empty' ? 'No attendance data' : 'No students at risk'}
              message={dataSource === 'unavailable' ? 'Check the connection and try again.' : dataSource === 'empty' ? 'Attendance records are needed to assess risk.' : 'No at-risk students were returned.'}
            />
          ) : (
            <Spin spinning={loading} description="Refreshing at-risk students…">
              <div className="md:hidden divide-y divide-line">
                {students.map((st) => {
                  const rowKey = `${st.id}-${st.course}`;
                  const busy = dispatchingKey === rowKey;
                  return (
                    <div key={rowKey} className="p-4 space-y-3">
                      <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                          <div className="font-medium text-ink">{st.name}</div>
                          <div className="t-caption text-ink-2">
                            <Code className="text-[12px]">{st.id}</Code> · <Code className="text-[12px]">{st.course}</Code>
                          </div>
                        </div>
                        <Badge variant={st.risk_level === 'late_warning' ? 'warning' : 'danger'} className="font-mono shrink-0">
                          {st.attendance}%
                        </Badge>
                      </div>
                      <div className="t-caption text-ink-2">{st.status}</div>

                      <div className="flex flex-wrap items-center justify-between gap-2 t-caption text-ink-2 tabular-nums">
                        <span>
                          {st.absent_count} missed
                          {typeof st.late_count === 'number' && st.late_count > 0 ? ` · ${st.late_count} late` : ''} · {st.tutor}
                        </span>
                        {st.cooldown_active && <Badge variant="neutral" size="sm">Cooldown</Badge>}
                      </div>
                      <Button
                        variant="secondary"
                        size="sm"
                        className="w-full"
                        loading={busy}
                        onClick={() => handleIssueNotice(st, Boolean(st.cooldown_active))}
                      >
                        {busy ? 'Sending…' : st.cooldown_active ? 'Force resend' : 'Send notice'}
                      </Button>
                    </div>
                  );
                })}
              </div>

              <div className="hidden md:block overflow-x-auto">
              <table className="data-table">
                <thead className="bg-surface-2/70">
                  <tr>
                    <th>Student</th>
                    <th>Module</th>
                    <th>Tutor</th>

                    <th>Absences</th>
                    <th>Rate</th>
                    <th className="text-right">Action</th>
                  </tr>
                </thead>
                <tbody>
                  {students.map((st) => {
                    const rowKey = `${st.id}-${st.course}`;
                    const busy = dispatchingKey === rowKey;
                    return (
                      <tr key={rowKey}>
                        <td>
                          <div className="font-medium text-ink">{st.name}</div>
                          <Code className="text-ink-2">{st.id}</Code>
                        </td>
                        <td>
                          <Code className="text-ink">{st.course}</Code>
                        </td>
                        <td className="text-ink-2">{st.tutor}</td>

                        <td className="tabular-nums text-ink-2">
                          {st.absent_count} missed
                          {typeof st.late_count === 'number' && st.late_count > 0 ? ` · ${st.late_count} late` : ''}
                        </td>
                        <td>
                          <div className="flex items-center gap-1.5">
                            <Badge variant={st.risk_level === 'late_warning' ? 'warning' : 'danger'} className="font-mono">
                              {st.attendance}%
                            </Badge>
                            {st.cooldown_active && (
                              <Badge variant="neutral" size="sm">
                                Cooldown
                              </Badge>
                            )}
                          </div>
                          <div className="t-caption text-ink-2">{st.status}</div>
                        </td>
                        <td className="text-right">
                          <Button
                            variant="secondary"
                            size="sm"
                            loading={busy}
                            onClick={() => handleIssueNotice(st, Boolean(st.cooldown_active))}
                          >
                            {busy ? 'Sending…' : st.cooldown_active ? 'Force resend' : 'Send notice'}
                          </Button>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
            </Spin>
          )}
        </Card>
      </Page>
    </AppLayout>
  );
};
