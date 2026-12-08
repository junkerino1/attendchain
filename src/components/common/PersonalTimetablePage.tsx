import { printTimetable } from '../../lib/printTimetable';
import { useToast } from '../../context/ToastContext';
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Button, Empty, Select, Tag } from 'antd';
import { CalendarOutlined, PrinterOutlined } from '@ant-design/icons';
import { AppLayout } from '../layout/AppLayout';
import { Page } from '../layout/Page';
import { AcademicSurface } from './AcademicSurface';
import { LoadingIndicator } from './LoadingIndicator';
import { TimetableMatrix } from './TimetableMatrix';
import { CURRENT_TERM } from '../../config/academic';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import type { TimetableResult } from '../../services/timetable';

const WEEK = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
export const PersonalTimetablePage: React.FC<{ role: 'student' | 'tutor' }> = ({ role }) => {
  const { user } = useAuth();
  const { showToast } = useToast();
  const [printing, setPrinting] = useState(false);
  const [term, setTerm] = useState(CURRENT_TERM || '202701');
  const [terms, setTerms] = useState<string[]>([CURRENT_TERM || '202701']);
  const [loadingTerms, setLoadingTerms] = useState(true);
  const [viewedTerm, setViewedTerm] = useState('');
  const [timetables, setTimetables] = useState<TimetableResult[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const request = useRef<AbortController | null>(null);
  const load = useCallback(async (value: string) => {
    request.current?.abort();
    const controller = new AbortController(); request.current = controller;
    setLoading(true); setError(''); setTimetables([]); setViewedTerm(value.trim());
    try {
      const result = role === 'student' ? await api.getStudentTimetables(value.trim(), controller.signal)
        : await api.getTutorTimetables(value.trim(), controller.signal);
      if (!controller.signal.aborted) setTimetables(result);
    } catch (err) {
      if (!controller.signal.aborted) setError(err instanceof Error ? err.message : 'Could not load your timetable.');
    } finally { if (!controller.signal.aborted) setLoading(false); }
  }, [role, user?.email]);
  useEffect(() => {
    const initial = CURRENT_TERM || '202701'; setTerm(initial); void load(initial);
    return () => request.current?.abort();
  }, [load]);
  useEffect(() => {
    const controller = new AbortController();
    setLoadingTerms(true);
    api.getTermCodes(controller.signal)
      .then((values) => {
        if (!controller.signal.aborted) setTerms([...new Set([CURRENT_TERM || '202701', ...values])]);
      })
      .catch((err) => {
        if (!controller.signal.aborted) showToast(err instanceof Error ? err.message : 'Could not load terms.', 'error');
      })
      .finally(() => { if (!controller.signal.aborted) setLoadingTerms(false); });
    return () => controller.abort();
  }, [user?.email, showToast]);
  const hasSlots = timetables.some((timetable) => timetable.slots.length > 0);
  const handlePrint = async () => {
    if (printing) return;
    setPrinting(true);
    try { await printTimetable('Timetable · Term ' + viewedTerm + (user?.name ? ' · ' + user.name : '')); }
    catch (error) { showToast(error instanceof Error ? error.message : 'Could not print the timetable.', 'error'); }
    finally { setPrinting(false); }
  };
  return <AppLayout heading="Timetable"><AcademicSurface>
    <Page title="My timetable" width="full" actions={<Button icon={<PrinterOutlined />} loading={printing} disabled={loading || !hasSlots} onClick={() => void handlePrint()}>Print timetable</Button>}>
      <div className="course-directory-toolbar relative z-20 p-4 sm:p-5">
        <form onSubmit={(event) => { event.preventDefault(); void load(term); }} className="flex flex-wrap items-end gap-3">
          <div className="w-full sm:w-52"><label htmlFor="personal-timetable-term" className="block text-[13px] font-medium text-ink mb-2">Term</label>
            <Select id="personal-timetable-term" aria-label="Term" size="large" className="w-full" showSearch optionFilterProp="label" value={term}
              onChange={setTerm} disabled={loading} loading={loadingTerms} options={terms.map((value) => ({ value, label: value }))} /></div>
          <Button type="primary" htmlType="submit" size="large" icon={<CalendarOutlined />} loading={loading}>View timetable</Button>
        </form>
      </div>
      <div aria-live="polite" aria-busy={loading}>
        {loading ? <LoadingIndicator label="Loading your timetable" /> : error ? <Alert type="error" showIcon title="Could not load your timetable" description={error}
          action={<Button onClick={() => void load(term)}>Retry</Button>} /> : !hasSlots ? <div className="course-directory-empty"><Empty description={`No timetable is available for your account in term ${viewedTerm}.`} /></div>
          : <div className="space-y-5">{timetables.map((timetable) => <section key={timetable.id} className="space-y-3 academic-timetable">
            {timetables.length > 1 && <div><Tag>Term {timetable.term}</Tag><Tag>Version {timetable.version}</Tag></div>}
            <TimetableMatrix slots={timetable.slots} showTutor days={timetable.slots.some((slot) => slot.day_idx === 7) ? WEEK : WEEK.slice(0, 6)} />
          </section>)}</div>}
      </div>
    </Page>
  </AcademicSurface></AppLayout>;
};
