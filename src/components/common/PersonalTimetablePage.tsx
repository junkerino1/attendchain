import { formatTermCode } from '../../config/academic';
import { printTimetable } from '../../lib/printTimetable';
import { useToast } from '../../context/ToastContext';
import React, { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { Alert, Button, Empty, Select, Tag } from 'antd';
import { PrinterOutlined } from '@ant-design/icons';
import { AppLayout } from '../layout/AppLayout';
import { Page } from '../layout/Page';
import { AcademicSurface } from './AcademicSurface';
import { LoadingIndicator } from './LoadingIndicator';
import { TimetableMatrix } from './TimetableMatrix';
import { TimetableCalendarSummary, calendarDayLabels } from './TimetableCalendarSummary';
import { CURRENT_TERM } from '../../config/academic';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import { resolveCurrentTeachingWeek, type TimetableResult } from '../../services/timetable';

const WEEK = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
type Props = { role: 'student' | 'tutor' } | {
  role: 'parent';
  studentId: number;
  studentName: string;
  defaultTerm: string;
  studentPicker?: ReactNode;
};

export const PersonalTimetablePage: React.FC<Props> = (props) => {
  const { role } = props;
  const studentId = role === 'parent' ? props.studentId : undefined;
  const defaultTerm = (role === 'parent' ? props.defaultTerm : CURRENT_TERM) || '202611';
  const { user } = useAuth();
  const timetableName = role === 'parent' ? props.studentName : user?.name;
  const { showToast } = useToast();
  const [printing, setPrinting] = useState(false);
  const [term, setTerm] = useState(defaultTerm);
  const [terms, setTerms] = useState<string[]>([defaultTerm]);
  const [loadingTerms, setLoadingTerms] = useState(true);
  const [viewedTerm, setViewedTerm] = useState('');
  const [selectedWeek, setSelectedWeek] = useState<number>();
  const [week, setWeek] = useState(1);
  const [totalWeeks, setTotalWeeks] = useState<number>();
  const [timetables, setTimetables] = useState<TimetableResult[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const request = useRef<AbortController | null>(null);
  const load = useCallback(async (value: string, selectedWeek?: number) => {
    request.current?.abort();
    const controller = new AbortController(); request.current = controller;
    setLoading(true); setError(''); setTimetables([]); setViewedTerm(value.trim());
    try {
      const requestedWeek = selectedWeek ?? 1;
      if (studentId !== undefined) {
        let result = await api.getParentTimetables(studentId, value.trim(), requestedWeek, controller.signal);
        const targetWeek = selectedWeek ?? result.currentWeek;
        if (targetWeek !== requestedWeek && !controller.signal.aborted) {
          result = await api.getParentTimetables(studentId, value.trim(), targetWeek, controller.signal);
        }
        if (!controller.signal.aborted) {
          setTimetables(result.timetables);
          setWeek(targetWeek);
          setTotalWeeks(result.totalWeeks);
        }
      } else {
        const fetchScoped = (target: number) =>
          role === 'student'
            ? api.getStudentTimetables(value.trim(), target, controller.signal)
            : api.getTutorTimetables(value.trim(), target, controller.signal);
        let result = await fetchScoped(requestedWeek);
        const targetWeek = selectedWeek ?? resolveCurrentTeachingWeek(result);
        if (targetWeek !== requestedWeek && !controller.signal.aborted) {
          result = await fetchScoped(targetWeek);
        }
        if (!controller.signal.aborted) {
          setTimetables(result);
          setWeek(targetWeek);
          setTotalWeeks((previous) => result[0]?.total_weeks ?? previous);
        }
      }
    } catch (err) {
      if (!controller.signal.aborted) setError(err instanceof Error ? err.message : 'Could not load your timetable.');
    } finally { if (!controller.signal.aborted) setLoading(false); }
  }, [role, studentId, user?.email]);
  useEffect(() => {
    void load(term, selectedWeek);
    return () => request.current?.abort();
  }, [load, term, selectedWeek]);
  useEffect(() => {
    const controller = new AbortController();
    setLoadingTerms(true);
    api.getTermCodes(controller.signal)
      .then((values) => {
        if (!controller.signal.aborted) setTerms([...new Set([defaultTerm, ...values])]);
      })
      .catch((err) => {
        if (!controller.signal.aborted) showToast(err instanceof Error ? err.message : 'Could not load terms.', 'error');
      })
      .finally(() => { if (!controller.signal.aborted) setLoadingTerms(false); });
    return () => controller.abort();
  }, [defaultTerm, user?.email, showToast]);
  const weeks = Array.from({ length: totalWeeks ?? 1 }, (_, index) => index + 1);
  const hasSlots = timetables.some((timetable) => timetable.slots.length > 0);
  const handlePrint = async () => {
    if (printing) return;
    setPrinting(true);
    try { await printTimetable('Timetable · Term ' + viewedTerm + (' · Week ' + week) + (timetableName ? ' · ' + timetableName : '')); }
    catch (error) { showToast(error instanceof Error ? error.message : 'Could not print the timetable.', 'error'); }
    finally { setPrinting(false); }
  };
  return <AppLayout heading="Timetable"><AcademicSurface>
    <Page title={role === 'parent' ? 'Timetable' : 'My timetable'} width="full"
      description={role === 'parent' ? `Weekly classes for ${props.studentName}.` : undefined}
      actions={<Button icon={<PrinterOutlined />} loading={printing} disabled={loading || !hasSlots} onClick={() => void handlePrint()}>Print timetable</Button>}>
      <div className="course-directory-toolbar relative z-20 p-4 sm:p-5">
        <div className="flex flex-wrap items-end gap-3">
          {role === 'parent' && props.studentPicker && <div className="w-full sm:w-56">{props.studentPicker}</div>}
          <div className="w-full sm:w-52"><label htmlFor="personal-timetable-term" className="block text-[13px] font-medium text-ink mb-2">Term</label>
            <Select id="personal-timetable-term" aria-label="Term" size="large" className="w-full" showSearch optionFilterProp="label" value={term}
              onChange={(value) => { setTerm(value); setSelectedWeek(undefined); setWeek(1); setTotalWeeks(undefined); }} loading={loadingTerms} options={terms.map((value) => ({ value, label: formatTermCode(value) }))} /></div>
          <div className="w-full sm:w-44"><label htmlFor="personal-timetable-week" className="block text-[13px] font-medium text-ink mb-2">Week</label>
            <Select id="personal-timetable-week" aria-label="Week" size="large" className="w-full" value={week}
              onChange={(value) => { setSelectedWeek(value); setWeek(value); }} disabled={!totalWeeks}
              options={weeks.map((value) => ({ value, label: `Week ${value}` }))} /></div>
        </div>
      </div>
      {!loading && <TimetableCalendarSummary timetables={timetables} />}
      <div aria-live="polite" aria-busy={loading}>
        {loading ? <LoadingIndicator label="Loading your timetable" /> : error ? <Alert type="error" showIcon title="Could not load your timetable" description={error}
          action={<Button onClick={() => void load(term, selectedWeek)}>Retry</Button>} /> : !hasSlots ? <div className="course-directory-empty"><Empty description={`No timetable is available for ${timetableName || 'your account'} in term ${viewedTerm} · Week ${week}.`} /></div>
          : <div className="space-y-5">{timetables.filter((timetable) => timetable.slots.length > 0).map((timetable) => <section key={timetable.id} className="space-y-3 academic-timetable">
            {timetables.length > 1 && <div className="flex flex-wrap gap-1.5"><Tag variant="outlined" className="!m-0">Term {timetable.term}</Tag><Tag variant="outlined" className="!m-0">Version {timetable.version}</Tag></div>}
            <TimetableMatrix slots={timetable.slots} showTutor showStatus dayLabels={calendarDayLabels(timetable)} days={WEEK.filter((day) => Boolean(calendarDayLabels(timetable)[day]))} />
          </section>)}</div>}
      </div>
    </Page>
  </AcademicSurface></AppLayout>;
};
