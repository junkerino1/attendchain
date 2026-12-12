import React, { useEffect, useMemo, useState } from 'react';
import { Alert, Button, Modal, Table, Typography } from 'antd';
import type { ColumnsType } from 'antd/es/table';
import {
  DeleteOutlined,
  EditOutlined,
  PlusOutlined,
  ReloadOutlined,
  UndoOutlined,
} from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { PopUpSelect } from '../../components/common/PopUpSelect';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import { api } from '../../services/api';
import {
  DAY_OF_WEEK_LABELS,
  DEFAULT_PREFERENCE_END_TIME,
  DEFAULT_PREFERENCE_START_TIME,
  WEEKDAY_OPTIONS,
  formatTime12Hour,
  getTimeOptions12Hour,
  prepareTutorAvailability,
  sortTutorAvailability,
  type TutorAvailability,
  type TutorAvailabilityWindow,
} from '../../services/tutorAvailability';

interface PreferenceRow extends TutorAvailabilityWindow {
  rowIndex: number;
  key: string;
}

export const TutorPreferencesPage: React.FC = () => {
  const { user } = useAuth();
  const { showToast } = useToast();
  const [saved, setSaved] = useState<TutorAvailability | null>(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [actionError, setActionError] = useState('');
  const [saving, setSaving] = useState(false);
  const [savingKind, setSavingKind] = useState<'reset' | 'modal' | number | null>(null);
  const [refresh, setRefresh] = useState(0);

  const [modalOpen, setModalOpen] = useState(false);
  const [editingIndex, setEditingIndex] = useState<number | null>(null);
  const [formDay, setFormDay] = useState('1');
  const [formStart, setFormStart] = useState(DEFAULT_PREFERENCE_START_TIME);
  const [formEnd, setFormEnd] = useState(DEFAULT_PREFERENCE_END_TIME);
  const [modalError, setModalError] = useState('');

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setLoadError('');
    setActionError('');
    api
      .getTutorAvailability(controller.signal)
      .then((data) => {
        if (!controller.signal.aborted) {
          setSaved(data);
        }
      })
      .catch((err) => {
        if (!controller.signal.aborted) {
          setLoadError(err instanceof Error ? err.message : 'Could not load your availability preferences.');
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [user?.email, refresh]);

  const sortedWindows = useMemo(
    () => sortTutorAvailability(saved?.availability ?? []),
    [saved],
  );

  const rows: PreferenceRow[] = useMemo(
    () =>
      sortedWindows.map((win, index) => ({
        ...win,
        rowIndex: index,
        key: `${win.day_of_week}-${win.start_time}-${win.end_time}-${index}`,
      })),
    [sortedWindows],
  );

  const isCustomMode = saved?.availability_mode === 'custom' || rows.length > 0;

  const timeOptions = useMemo(
    () => getTimeOptions12Hour(formStart, formEnd),
    [formStart, formEnd],
  );

  const openAddModal = () => {
    const usedDays = new Set(sortedWindows.map((win) => win.day_of_week));
    const firstAvailableDay = [1, 2, 3, 4, 5].find((day) => !usedDays.has(day)) ?? 1;
    setEditingIndex(null);
    setFormDay(String(firstAvailableDay));
    setFormStart(DEFAULT_PREFERENCE_START_TIME);
    setFormEnd(DEFAULT_PREFERENCE_END_TIME);
    setModalError('');
    setModalOpen(true);
  };

  const openEditModal = (row: PreferenceRow) => {
    setEditingIndex(row.rowIndex);
    setFormDay(String(Math.min(5, Math.max(1, row.day_of_week))));
    setFormStart(row.start_time);
    setFormEnd(row.end_time);
    setModalError('');
    setModalOpen(true);
  };

  const persistAvailability = async (
    nextWindows: TutorAvailabilityWindow[],
    successMessage: string,
    kind: 'reset' | number,
  ) => {
    setSaving(true);
    setSavingKind(kind);
    setActionError('');
    try {
      const prepared = nextWindows.length === 0 ? [] : prepareTutorAvailability(nextWindows);
      const updated = await api.updateTutorAvailability(prepared);
      setSaved(updated);
      showToast(successMessage, 'success');
      return true;
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Could not update teaching preferences.';
      setActionError(message);
      return false;
    } finally {
      setSaving(false);
      setSavingKind(null);
    }
  };

  const handleModalSave = async () => {
    if (saving) return;
    setModalError('');
    const dayNumber = Number(formDay);
    if (!Number.isSafeInteger(dayNumber) || dayNumber < 1 || dayNumber > 5) {
      setModalError('Choose a weekday from Monday to Friday.');
      return;
    }

    const candidate: TutorAvailabilityWindow = {
      day_of_week: dayNumber,
      start_time: formStart,
      end_time: formEnd,
    };

    const nextList =
      editingIndex === null
        ? [...sortedWindows, candidate]
        : sortedWindows.map((item, idx) => (idx === editingIndex ? candidate : item));

    try {
      const prepared = prepareTutorAvailability(nextList);
      setSaving(true);
      setSavingKind('modal');
      const updated = await api.updateTutorAvailability(prepared);
      setSaved(updated);
      setModalOpen(false);
      setActionError('');
      showToast(
        editingIndex === null ? 'Teaching preference added.' : 'Teaching preference updated.',
        'success',
      );
    } catch (err) {
      setModalError(err instanceof Error ? err.message : 'Could not save teaching preference.');
    } finally {
      setSaving(false);
      setSavingKind(null);
    }
  };

  const handleRemove = async (rowIndex: number) => {
    if (saving) return;
    const remaining = sortedWindows.filter((_, idx) => idx !== rowIndex);
    await persistAvailability(
      remaining,
      remaining.length === 0
        ? 'Restored default teaching availability.'
        : 'Teaching preference removed.',
      rowIndex,
    );
  };

  const handleResetToDefault = async () => {
    if (saving) return;
    await persistAvailability([], 'Restored default teaching availability.', 'reset');
  };

  const columns: ColumnsType<PreferenceRow> = [
    {
      title: 'Day',
      dataIndex: 'day_of_week',
      key: 'day',
      width: 200,
      render: (day: number) => (
        <Typography.Text strong className="!text-[14px]">
          {DAY_OF_WEEK_LABELS[day] ?? `Day ${day}`}
        </Typography.Text>
      ),
    },
    {
      title: 'Preferred time',
      key: 'time',
      render: (_, row) => (
        <span className="font-mono text-[13px] tabular-nums text-ink">
          {formatTime12Hour(row.start_time)} – {formatTime12Hour(row.end_time)}
        </span>
      ),
    },
    {
      title: 'Action',
      key: 'action',
      align: 'right',
      width: 140,
      render: (_, row) => {
        const dayLabel = DAY_OF_WEEK_LABELS[row.day_of_week] ?? `Day ${row.day_of_week}`;
        return (
          <div className="inline-flex items-center justify-end gap-1">
            {row.day_of_week >= 1 && row.day_of_week <= 5 && (
              <Button
                type="text"
                icon={<EditOutlined />}
                aria-label={`Edit ${dayLabel} preference (${formatTime12Hour(row.start_time)} to ${formatTime12Hour(row.end_time)})`}
                disabled={saving}
                onClick={() => openEditModal(row)}
              />
            )}
            <Button
              type="text"
              danger
              icon={<DeleteOutlined />}
              aria-label={`Remove ${dayLabel} preference (${formatTime12Hour(row.start_time)} to ${formatTime12Hour(row.end_time)})`}
              loading={savingKind === row.rowIndex}
              disabled={saving}
              onClick={() => void handleRemove(row.rowIndex)}
            />
          </div>
        );
      },
    },
  ];

  return (
    <AppLayout heading="Preferences">
      <AcademicSurface>
        <Page
          title="Preferences"
          description="View and manage your preferred teaching days and time windows for timetable scheduling."
          width="wide"
          actions={
            <div className="flex flex-wrap items-center gap-2">
              <Button
                icon={<ReloadOutlined />}
                loading={loading}
                disabled={loading || saving}
                onClick={() => setRefresh((v) => v + 1)}
              >
                Refresh
              </Button>
              {isCustomMode && (
                <Button
                  icon={<UndoOutlined />}
                  loading={savingKind === 'reset'}
                  disabled={loading || saving}
                  onClick={() => void handleResetToDefault()}
                >
                  Reset to default
                </Button>
              )}
              <Button
                type="primary"
                icon={<PlusOutlined />}
                disabled={loading || Boolean(loadError) || saving}
                onClick={openAddModal}
              >
                Add preference
              </Button>
            </div>
          }
        >
          <div aria-live="polite" aria-busy={loading}>
            {loading && !saved ? (
              <LoadingIndicator compact label="Loading teaching preferences…" />
            ) : loadError && !saved ? (
              <Alert
                type="error"
                showIcon
                role="alert"
                title="Could not load teaching preferences"
                description={loadError}
                action={<Button onClick={() => setRefresh((v) => v + 1)}>Retry</Button>}
                className="!rounded-xl"
              />
            ) : (
              <div className="space-y-4">
                {loadError && (
                  <Alert
                    type="error"
                    showIcon
                    role="alert"
                    title="Could not refresh teaching preferences"
                    description={loadError}
                    action={<Button onClick={() => setRefresh((v) => v + 1)}>Retry</Button>}
                    className="!rounded-xl"
                  />
                )}
                {actionError && (
                  <Alert
                    type="error"
                    showIcon
                    role="alert"
                    title={actionError}
                    className="!rounded-xl"
                  />
                )}

                <Table<PreferenceRow>
                  rowKey="key"
                  columns={columns}
                  dataSource={rows}
                  loading={loading || saving}
                  pagination={false}
                  locale={{
                    emptyText: (
                      <Alert
                        type="info"
                        showIcon
                        className="!text-left"
                        title="Using default teaching schedule (Monday – Friday, 8:00 AM – 5:00 PM)"
                        description="No custom windows configured yet. Click Add preference above to set specific days (Monday to Friday) and preferred hours."
                      />
                    ),
                  }}
                />
              </div>
            )}
          </div>
        </Page>
      </AcademicSurface>

      <Modal
        title={editingIndex === null ? 'Add preference' : 'Edit preference'}
        open={modalOpen}
        onCancel={() => {
          if (!saving) setModalOpen(false);
        }}
        onOk={() => void handleModalSave()}
        okText={editingIndex === null ? 'Add preference' : 'Save changes'}
        confirmLoading={saving}
        cancelButtonProps={{ disabled: saving }}
        destroyOnHidden
      >
        <div className="space-y-4 pt-2">
          <div>
            <label htmlFor="pref-day" className="block text-[13px] font-medium text-ink mb-1.5">
              Day of week
            </label>
            <PopUpSelect
              id="pref-day"
              ariaLabel="Day of week"
              value={formDay}
              options={WEEKDAY_OPTIONS}
              onChange={(value) => {
                setFormDay(value);
                setModalError('');
              }}
              disabled={saving}
            />
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label htmlFor="pref-start" className="block text-[13px] font-medium text-ink mb-1.5">
                Start time
              </label>
              <PopUpSelect
                id="pref-start"
                ariaLabel="Start time"
                value={formStart}
                options={timeOptions}
                onChange={(value) => {
                  setFormStart(value);
                  setModalError('');
                }}
                disabled={saving}
              />
            </div>

            <div>
              <label htmlFor="pref-end" className="block text-[13px] font-medium text-ink mb-1.5">
                End time
              </label>
              <PopUpSelect
                id="pref-end"
                ariaLabel="End time"
                value={formEnd}
                options={timeOptions}
                onChange={(value) => {
                  setFormEnd(value);
                  setModalError('');
                }}
                disabled={saving}
              />
            </div>
          </div>

          {modalError && (
            <Alert type="error" showIcon role="alert" title={modalError} />
          )}
        </div>
      </Modal>
    </AppLayout>
  );
};
