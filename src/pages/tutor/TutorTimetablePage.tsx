import React, { useState, useEffect, useRef } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Button } from '../../components/common/Button';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { Card } from '../../components/common/Card';
import { TextField } from '../../components/common/Field';
import { CURRENT_TERM } from '../../config/academic';
import { WeekNavigator } from '../../components/common/WeekNavigator';
import { TimetableMatrix } from '../../components/common/TimetableMatrix';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import { timetableWeeks, timetablesForWeek, type TimetableResult } from '../../services/timetable';

const WEEK = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

export const TutorTimetablePage: React.FC = () => {
  const { user } = useAuth();
  const [selectedWeek, setSelectedWeek] = useState('');
  const [term, setTerm] = useState(CURRENT_TERM || '202701');
  const [timetables, setTimetables] = useState<TimetableResult[]>([]);
  const [viewedTerm, setViewedTerm] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const request = useRef<AbortController | null>(null);

  useEffect(() => {
    setTimetables([]);
    setSelectedWeek('');
    setViewedTerm(null);
    setError(null);
    setLoading(false);
    return () => { request.current?.abort(); };
  }, [user?.id_number, user?.email]);

  const handleView = async (event: React.FormEvent) => {
    event.preventDefault();
    request.current?.abort();
    const controller = new AbortController();
    request.current = controller;
    setLoading(true);
    setError(null);
    setTimetables([]);
    setSelectedWeek('');
    setViewedTerm(null);
    try {
      const result = await (user?.role === 'admin' ? api.getAdminTimetables : api.getTutorTimetables)(term.trim(), controller.signal);
      if (!controller.signal.aborted) {
        setTimetables(result);
        const availableWeeks = timetableWeeks(result);
        setSelectedWeek(availableWeeks.includes(Number(selectedWeek)) ? selectedWeek : String(availableWeeks[0] ?? ''));
        setViewedTerm(term);
      }
    } catch (err) {
      if (!controller.signal.aborted) {
        setError(err instanceof TypeError ? 'Could not connect to the timetable service. Please try again.' :
          err instanceof Error ? err.message : 'Could not load your timetable. Please try again.');
      }
    } finally {
      if (!controller.signal.aborted) setLoading(false);
    }
  };

  const weeks = timetableWeeks(timetables);
  const visibleTimetables = timetablesForWeek(timetables, selectedWeek);
  const hasSlots = visibleTimetables.some((timetable) => timetable.slots.length > 0);

  return (
    <AppLayout heading="Teaching Schedule">
      <Page
        title="Timetable"
        description={`Weekly lectures, tutorials, and practical blocks assigned to ${user?.name ?? 'you'}.`}
        width="full"
        actions={
          <>{user?.role === 'admin' && <Button href="/admin/timetable/new">Generate draft</Button>}
          <Button variant="secondary" size="sm" disabled={loading || !hasSlots} onClick={() => window.print()}>
            Print schedule
          </Button></>
        }
      >
        <Card className="relative z-20" style={{ overflow: 'visible' }}>
          <form onSubmit={handleView} className="flex flex-col sm:flex-row sm:items-end gap-3">
            <div className="w-full sm:w-56">
              <TextField label="Term" value={term} required maxLength={30} onChange={e => setTerm(e.target.value)} disabled={loading} />
            </div>
            <Button type="submit" disabled={loading} className="w-full sm:w-auto">View</Button>
          </form>
        </Card>

        <div className="relative z-0" aria-live="polite" aria-busy={loading}>
          {loading ? (
            <LoadingIndicator label="Loading your timetable" />
          ) : error ? (
            <Card><p className="t-body text-ink-2" role="alert">{error}</p></Card>
          ) : viewedTerm === null ? (
            <Card><p className="t-body text-ink-2">Select a term and press View to load your timetable.</p></Card>
          ) : !hasSlots ? (
            <Card><p className="t-body text-ink-2">No classes found for term {viewedTerm}{selectedWeek ? `, week ${selectedWeek}` : ''}.</p></Card>
          ) : (
            <div className="space-y-4">
              {selectedWeek && <WeekNavigator weeks={weeks} value={selectedWeek} onChange={setSelectedWeek} disabled={loading} />}
              {visibleTimetables.map((timetable, index) => (
                <section key={`${timetable.term}-${timetable.version}-${index}`} className="space-y-3">
                  {user?.role === 'admin' && <h2 className="t-headline">{timetable.term} · Version {timetable.version} · {timetable.state}</h2>}
                  <TimetableMatrix slots={timetable.slots} showTutor={true} showStatus={true}
                    days={timetable.slots.some((slot) => slot.day_idx === 7) ? WEEK : WEEK.slice(0, 6)} />
                </section>
              ))}
            </div>
          )}
        </div>
      </Page>
    </AppLayout>
  );
};
