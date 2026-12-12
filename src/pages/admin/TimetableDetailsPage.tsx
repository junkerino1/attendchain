import { formatTermCode } from '../../config/academic';
import type { TimetableSlot } from '../../types';
import { printTimetable } from '../../lib/printTimetable';
import React, { useEffect, useRef, useState } from 'react';
import { useParams } from 'react-router-dom';
import { Alert, Button, Empty, Segmented, Select } from 'antd';
import { PrinterOutlined, ReloadOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { TimetableMatrix } from '../../components/common/TimetableMatrix';
import { TimetableCalendarSummary, calendarDayLabels } from '../../components/common/TimetableCalendarSummary';
import { TimetableStatusModal, TimetableStateTag } from '../../components/common/TimetableStatusModal';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import { api } from '../../services/api';
import { filterTimetableSlots, resolveCurrentTeachingWeek, type TimetableResult } from '../../services/timetable';

const WEEK = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
export const TimetableDetailsPage: React.FC = () => {
  const { timetableId = '' } = useParams();
  const { user } = useAuth();
  const { showToast } = useToast();
  const [data, setData] = useState<TimetableResult | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [refresh, setRefresh] = useState(0);
  const [editing, setEditing] = useState(false);
  const [printing, setPrinting] = useState(false);
  const lockRequests = useRef(new Map<number, AbortController>());
  const [lockingSlotIds, setLockingSlotIds] = useState<ReadonlySet<number>>(new Set());
  const [viewMode, setViewMode] = useState<'academicGroup' | 'tutor'>('academicGroup');
  const [selectedValue, setSelectedValue] = useState<string | undefined>();
  const [scheduleView, setScheduleView] = useState<'weekly' | 'calendar'>('weekly');
  const [selectedWeek, setSelectedWeek] = useState<number>();
  const [week, setWeek] = useState(1);
  const [totalWeeks, setTotalWeeks] = useState<number>();
  useEffect(() => {
    setSelectedValue(undefined); setScheduleView('weekly'); setSelectedWeek(undefined); setWeek(1); setTotalWeeks(undefined);
  }, [timetableId, user?.email]);
  useEffect(() => {
    const controller = new AbortController();
    const id = /^\d+$/.test(timetableId) ? Number(timetableId) : NaN;
    setLoading(true); setError(''); setData(null); setEditing(false); setLockingSlotIds(new Set());
    const load = async () => {
      try {
        if (scheduleView === 'weekly') {
          const result = await api.getTimetableVersion(id, { view: 'weekly' }, controller.signal);
          if (!controller.signal.aborted) {
            setData(result);
            if (result.total_weeks != null) setTotalWeeks(result.total_weeks);
          }
          return;
        }
        const requestedWeek = selectedWeek ?? 1;
        let result = await api.getTimetableVersion(id, { view: 'calendar', week: requestedWeek }, controller.signal);
        const targetWeek = selectedWeek ?? resolveCurrentTeachingWeek([result]);
        if (targetWeek !== requestedWeek && !controller.signal.aborted) {
          result = await api.getTimetableVersion(id, { view: 'calendar', week: targetWeek }, controller.signal);
        }
        if (!controller.signal.aborted) {
          setData(result);
          setWeek(targetWeek);
          if (result.total_weeks != null) setTotalWeeks(result.total_weeks);
        }
      } catch (err) {
        if (!controller.signal.aborted) setError(err instanceof Error ? err.message : 'Could not load this timetable.');
      } finally {
        if (!controller.signal.aborted) setLoading(false);
      }
    };
    void load();
    return () => { controller.abort(); lockRequests.current.forEach((pending) => pending.abort()); lockRequests.current.clear(); };
  }, [timetableId, user?.email, refresh, scheduleView, selectedWeek]);
  const selected = Boolean(selectedValue);
  const slots = filterTimetableSlots(data?.slots ?? [], viewMode === 'academicGroup' ? { academicGroup: selectedValue } : { tutor: selectedValue });
  const toggleSlotLock = async (slot: TimetableSlot) => {
    const id = slot.slot_id;
    if (user?.role !== 'admin' || data?.state !== 'draft' || data.view !== 'weekly' || id == null || lockRequests.current.has(id)) return;
    const versionId = data.id;
    const locked = !slot.is_locked;
    const controller = new AbortController();
    lockRequests.current.set(id, controller); setLockingSlotIds(new Set(lockRequests.current.keys()));
    try {
      await api.setTimetableSlotLock(id, locked, controller.signal);
      if (!controller.signal.aborted) setData((current) => current?.id === versionId && current.state === 'draft'
        ? { ...current, slots: current.slots.map((item) => item.slot_id === id ? { ...item, is_locked: locked } : item) } : current);
    } catch (error) {
      if (!controller.signal.aborted) showToast(error instanceof Error ? error.message : 'Could not update the slot lock.', 'error');
    } finally {
      if (lockRequests.current.get(id) === controller) lockRequests.current.delete(id);
      if (!controller.signal.aborted) setLockingSlotIds(new Set(lockRequests.current.keys()));
    }
  };
  const handlePrint = async () => {
    if (!data || printing) return;
    setPrinting(true);
    const label = viewMode === 'academicGroup' ? selectedValue : data.filters.tutors.find((item) => item.tutor_number === selectedValue)?.name;
    try { await printTimetable('Term ' + data.term + ' · Version ' + data.version + (data.view === 'calendar' ? ' · Week ' + data.week : ' · Weekly template') + (data.is_preview ? ' · Draft preview' : '') + (label ? ' · ' + label : '')); }
    catch (error) { showToast(error instanceof Error ? error.message : 'Could not print the timetable.', 'error'); }
    finally { setPrinting(false); }
  };
  return <AppLayout heading="Timetable version"><AcademicSurface>
    <Page title={data ? `Term ${formatTermCode(data.term)} · Version ${data.version}` : 'Timetable version'} width="full" back={{ to: '/admin/timetable', label: 'Timetables' }}
      titleExtra={data && <TimetableStateTag state={data.state} />}
      actions={<>
        <Button icon={<ReloadOutlined />} loading={loading} disabled={lockingSlotIds.size > 0} onClick={() => setRefresh((value) => value + 1)}>Refresh</Button>
        <Button icon={<PrinterOutlined />} loading={printing} disabled={loading || !selected || !slots.length} onClick={() => void handlePrint()}>Print</Button>
        <Button type="primary" disabled={!data || loading || lockingSlotIds.size > 0} onClick={() => setEditing(true)}>Change status</Button>
      </>}>
      <div aria-live="polite" aria-busy={loading}>
        {loading ? <LoadingIndicator label="Loading timetable version" /> : error ? <Alert type="error" showIcon title="Could not load timetable" description={error} /> : data && <div className="space-y-5">
          <div className="course-directory-toolbar relative z-20 flex flex-wrap items-end gap-5 p-5">
            <div className="w-full sm:w-auto"><span className="block text-[13px] font-medium mb-2">Schedule</span>
              <Segmented aria-label="Schedule view" size="large" value={scheduleView} disabled={lockingSlotIds.size > 0}
                options={[{ value: 'weekly', label: 'Weekly template' }, { value: 'calendar', label: 'Calendar' }]}
                onChange={(value) => setScheduleView(value as 'weekly' | 'calendar')} />
            </div>
            {scheduleView === 'calendar' && <div className="w-full sm:w-36">
              <label htmlFor="version-week" className="block text-[13px] font-medium mb-2">Week</label>
              <Select id="version-week" aria-label="Week" size="large" className="w-full" value={week}
                onChange={(value) => { setSelectedWeek(value); setWeek(value); }}
                options={Array.from({ length: totalWeeks ?? 1 }, (_, index) => ({ value: index + 1, label: `Week ${index + 1}` }))} />
            </div>}
            <div className="w-full sm:w-auto"><span className="block text-[13px] font-medium mb-2">View by</span>
              <Segmented aria-label="Timetable view type" size="large" value={viewMode}
                options={[{ value: 'academicGroup', label: 'Academic group' }, { value: 'tutor', label: 'Tutor' }]}
                onChange={(value) => { setViewMode(value as 'academicGroup' | 'tutor'); setSelectedValue(undefined); }} />
            </div>
            <div className="w-full sm:flex-1 sm:min-w-64 sm:max-w-md">
              <label htmlFor="version-filter" className="block text-[13px] font-medium mb-2">{viewMode === 'academicGroup' ? 'Academic group' : 'Tutor'}</label>
              <Select key={viewMode} id="version-filter" aria-label={viewMode === 'academicGroup' ? 'Academic group' : 'Tutor'}
                allowClear showSearch optionFilterProp="label" size="large" className="w-full"
                placeholder={viewMode === 'academicGroup' ? 'Select an academic group' : 'Select a tutor'} value={selectedValue} onChange={setSelectedValue}
                options={viewMode === 'academicGroup'
                  ? data.filters.academic_groups.map((item) => ({ value: item.code, label: item.code }))
                  : data.filters.tutors.map((item) => ({ value: item.tutor_number, label: item.name + ' · ' + item.tutor_number }))} />
            </div>
          </div>
          <TimetableCalendarSummary timetables={[data]} />
          {!selected ? <div className="course-directory-empty"><Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="Choose an academic group or tutor to view its timetable." /></div>
            : !slots.length ? <div className="course-directory-empty"><Empty description="No classes found for this selection."><Button onClick={() => setSelectedValue(undefined)}>Clear selection</Button></Empty></div>
            : <div className="academic-timetable"><TimetableMatrix slots={slots} showTutor showStatus={data.view === 'calendar'} dayLabels={calendarDayLabels(data)}
                onToggleSlotLock={user?.role === 'admin' && data.state === 'draft' && data.view === 'weekly' ? (slot) => void toggleSlotLock(slot) : undefined}
                lockingSlotIds={lockingSlotIds} days={data.view === 'calendar' ? WEEK.filter((day) => Boolean(calendarDayLabels(data)[day])) : slots.some((slot) => slot.day_idx === 7) ? WEEK : WEEK.slice(0, 6)} /></div>}
        </div>}
      </div>
    </Page>
    {editing && data && <TimetableStatusModal key={data.id} timetable={data} onClose={() => setEditing(false)} onSaved={() => {
      setEditing(false); showToast('Timetable status updated.', 'success'); setRefresh((value) => value + 1);
    }} />}
  </AcademicSurface></AppLayout>;
};
