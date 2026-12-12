import React, { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Alert, Button, Card, Input, Select } from 'antd';
import { ArrowRightOutlined, ReloadOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { TextArea } from '../../components/common/Field';
import { api } from '../../services/api';
import type { ReplacementFormOptions } from '../../types';
import { useToast } from '../../context/ToastContext';
import { useAuth } from '../../context/AuthContext';
import {
  isReplacementDate, isAfterOriginalClass, earliestReplacementDate, placementKey, replacementDate, replacementTime,
  type ReplacementAvailability,
} from '../../services/replacementAvailability';

type Session = ReplacementFormOptions['sessions'][number];
const timeRange = (start: string, end: string) => `${replacementTime(start)} – ${replacementTime(end)}`;

const EMPTY_FORM = { course: '', class_type: '', class_session_id: '', proposed_date: '', time: '', venue: '', reason: '' };
const typeLabel = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);
export const TutorNewReplacementPage: React.FC = () => {
  const navigate = useNavigate();
  const { showToast } = useToast();
  const { user } = useAuth();
  const [sessions, setSessions] = useState<Session[]>([]);
  const [loadingOptions, setLoadingOptions] = useState(true);
  const [optionsError, setOptionsError] = useState('');
  const [optionsAttempt, setOptionsAttempt] = useState(0);
  const [form, setForm] = useState(EMPTY_FORM);
  const [availability, setAvailability] = useState<ReplacementAvailability | null>(null);
  const [loadingAvailability, setLoadingAvailability] = useState(false);
  const [availabilityError, setAvailabilityError] = useState('');
  const [availabilityAttempt, setAvailabilityAttempt] = useState(0);
  const [submitting, setSubmitting] = useState(false);
  const submitPending = useRef(false);

  useEffect(() => {
    const controller = new AbortController();
    setLoadingOptions(true); setOptionsError(''); setSessions([]);
    setForm(EMPTY_FORM);
    api.getReplacementOptions(controller.signal).then((options) => {
      if (controller.signal.aborted) return;
      if (!options || !Array.isArray(options.sessions) || !options.sessions.every((session) => session && Number.isSafeInteger(session.id)
        && session.id > 0 && typeof session.course_code === 'string' && typeof session.session_date === 'string'
        && typeof session.start_time === 'string' && typeof session.end_time === 'string'
        && typeof session.class_type === 'string' && typeof session.class_code === 'string' && typeof session.course_name === 'string')) {
        throw new Error('The assigned class sessions could not be loaded. Please try again.');
      }
      setSessions(options.sessions);
    }).catch((error) => {
      if (!controller.signal.aborted) setOptionsError(error instanceof Error ? error.message : 'Could not load your class sessions.');
    }).finally(() => { if (!controller.signal.aborted) setLoadingOptions(false); });
    return () => controller.abort();
  }, [user?.email, optionsAttempt]);

  const courses = [...new Map(sessions.map((session) => [session.course_code, { code: session.course_code, name: session.course_name }])).values()]
    .sort((a, b) => a.code.localeCompare(b.code));
  const courseSessions = sessions.filter((session) => session.course_code === form.course);
  const classTypes = [...new Set(courseSessions.map((session) => session.class_type.trim().toLowerCase()))].sort();
  const matchingSessions = courseSessions.filter((session) => session.class_type.trim().toLowerCase() === form.class_type)
    .sort((a, b) => a.session_date.localeCompare(b.session_date) || a.start_time.localeCompare(b.start_time) || a.class_code.localeCompare(b.class_code));
  const selectedSession = matchingSessions.find((session) => String(session.id) === form.class_session_id);
  const validDate = Boolean(selectedSession && isAfterOriginalClass(form.proposed_date, selectedSession.session_date));
  const dateError = selectedSession && form.proposed_date && !validDate
    ? isReplacementDate(selectedSession.session_date.slice(0, 10))
      ? `Choose a replacement date after ${replacementDate(selectedSession.session_date)}.`
      : 'The original class date is unavailable. Choose another class session.'
    : undefined;
  useEffect(() => {
    const controller = new AbortController();
    setAvailability(null); setAvailabilityError(''); setLoadingAvailability(false);
    setForm((previous) => ({ ...previous, time: '', venue: '' }));
    if (!selectedSession || !isAfterOriginalClass(form.proposed_date, selectedSession.session_date)) return () => controller.abort();
    setLoadingAvailability(true);
    api.getReplacementAvailability(selectedSession.id, form.proposed_date, controller.signal)
      .then((result) => { if (!controller.signal.aborted) setAvailability(result); })
      .catch((error) => { if (!controller.signal.aborted) setAvailabilityError(error instanceof Error ? error.message : 'Could not load available placements.'); })
      .finally(() => { if (!controller.signal.aborted) setLoadingAvailability(false); });
    return () => controller.abort();
  }, [selectedSession?.id, selectedSession?.session_date, form.proposed_date, availabilityAttempt, user?.email]);

  const currentAvailability = validDate && availability?.class_session_id === selectedSession?.id && availability?.date === form.proposed_date ? availability : null;
  const placements = currentAvailability?.options.filter((option) => option.venues.length > 0) ?? [];
  const selectedTime = placements.find((option) => placementKey(option) === form.time);
  const selectedVenue = selectedTime?.venues.find((venue) => String(venue.id) === form.venue);
  const canSubmit = Boolean(validDate && selectedSession && currentAvailability && selectedTime && selectedVenue
    && !loadingOptions && !loadingAvailability && !availabilityError && form.reason.trim().length >= 5);

  const changeCourse = (course: string) => {
    setAvailability(null); setAvailabilityError('');
    setForm((previous) => ({ ...EMPTY_FORM, course, reason: previous.reason }));
  };
  const changeType = (class_type: string) => {
    setAvailability(null); setAvailabilityError('');
    setForm((previous) => ({ ...EMPTY_FORM, course: previous.course, class_type, reason: previous.reason }));
  };
  const changeScope = (field: 'class_session_id' | 'proposed_date', value: string) => {
    setAvailability(null); setAvailabilityError('');
    setForm((previous) => ({ ...previous, [field]: value, time: '', venue: '' }));
  };
  const refreshAvailability = () => {
    setAvailability(null); setForm((previous) => ({ ...previous, time: '', venue: '' }));
    setAvailabilityAttempt((value) => value + 1);
  };
  const handleSubmit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (submitPending.current || !canSubmit || !selectedSession || !selectedTime || !selectedVenue) return;
    submitPending.current = true; setSubmitting(true);
    try {
      await api.submitReplacement({
        class_session_id: selectedSession.id, proposed_venue_id: selectedVenue.id,
        proposed_date: form.proposed_date, proposed_start_time: selectedTime.start_time, proposed_end_time: selectedTime.end_time,
        proposed_time_block: `${selectedTime.start_time} - ${selectedTime.end_time}`,
        course_code: selectedSession.course_code, course_name: selectedSession.course_name, class_group: selectedSession.class_code,
        venue: selectedVenue.code, tutor: selectedSession.tutor_name, original_date: selectedSession.session_date, reason: form.reason.trim(),
      });
      showToast('Replacement class proposal submitted for faculty approval.');
      navigate('/tutor/replacements');
    } catch (error) {
      showToast(error instanceof Error ? error.message : 'Failed to submit replacement proposal.', 'error');
      refreshAvailability();
    } finally { submitPending.current = false; setSubmitting(false); }
  };

  return <AppLayout heading="Propose replacement"><AcademicSurface>
    <Page title="Propose replacement class" back={{ to: '/tutor/replacements', label: 'Replacements' }}>
      <Card className="course-directory-card" styles={{ body: { padding: 0 } }}>
        {loadingOptions ? <LoadingIndicator compact label="Loading assigned class sessions…" /> : optionsError ? <div className="p-5"><Alert type="error" showIcon title="Could not load class sessions" description={optionsError}
          action={<Button onClick={() => setOptionsAttempt((value) => value + 1)}>Retry</Button>} /></div> : !sessions.length ? <div className="p-5"><Alert type="info" showIcon title="No assigned class sessions available" /></div> : <form onSubmit={handleSubmit} className="divide-y divide-line">
          <section aria-labelledby="original-class-heading" className="p-5 sm:p-6 space-y-5">
            <h2 id="original-class-heading" className="text-[16px] font-semibold text-ink">Original class</h2>
            <div className="grid grid-cols-1 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,.8fr)_minmax(0,1.6fr)] gap-5">
              <div className="min-w-0"><label htmlFor="replacement-course" className="block text-[13px] font-medium text-ink mb-2">Course</label>
                <Select id="replacement-course" aria-label="Course" size="large" className="w-full" showSearch optionFilterProp="label"
                  placeholder="Choose a course" value={form.course || undefined} disabled={submitting} onChange={changeCourse}
                  options={courses.map((course) => ({ value: course.code, label: `${course.code} · ${course.name}` }))}
                  optionRender={(option) => <div className="py-1 whitespace-normal"><div className="font-medium">{option.value}</div><div className="text-[13px] text-ink-2">{courses.find((course) => course.code === option.value)?.name}</div></div>} /></div>
              <div className="min-w-0"><label htmlFor="replacement-type" className="block text-[13px] font-medium text-ink mb-2">Class type</label>
                <Select id="replacement-type" aria-label="Class type" size="large" className="w-full" placeholder="Choose a type" value={form.class_type || undefined}
                  disabled={submitting || !form.course} onChange={changeType} options={classTypes.map((type) => ({ value: type, label: typeLabel(type) }))} /></div>
              <div className="min-w-0"><label htmlFor="replacement-class" className="block text-[13px] font-medium text-ink mb-2">Original session</label>
                <Select id="replacement-class" aria-label="Original session" size="large" className="w-full" showSearch optionFilterProp="label"
                  placeholder="Choose date and time" value={form.class_session_id || undefined} disabled={submitting || !form.class_type}
                  onChange={(value) => changeScope('class_session_id', value)}
                  options={matchingSessions.map((session) => ({ value: String(session.id), label: `${replacementDate(session.session_date)} · ${timeRange(session.start_time, session.end_time)} · ${session.class_code}`, session }))}
                  optionRender={(option) => <div className="py-1 whitespace-normal"><div className="font-medium">{replacementDate(option.data.session.session_date)} · {timeRange(option.data.session.start_time, option.data.session.end_time)}</div><div className="text-[13px] text-ink-2">{option.data.session.class_code}</div></div>} /></div>
            </div>
          </section>

          <section aria-labelledby="replacement-heading" className="p-5 sm:p-6 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3"><h2 id="replacement-heading" className="text-[16px] font-semibold text-ink">Replacement</h2>
              {validDate && <Button type="text" size="small" icon={<ReloadOutlined />} loading={loadingAvailability} disabled={loadingAvailability || submitting} onClick={refreshAvailability}>Refresh availability</Button>}
            </div>
            <div className="grid grid-cols-1 md:grid-cols-3 gap-5 items-start">
              <div><label htmlFor="replacement-date" className="block text-[13px] font-medium text-ink mb-2">Replacement date</label>
                <Input id="replacement-date" aria-label="Replacement date" type="date" size="large" className="w-full" value={form.proposed_date} required disabled={submitting || !selectedSession}
                  min={selectedSession ? earliestReplacementDate(selectedSession.session_date) : undefined} status={dateError ? 'error' : undefined}
                  aria-invalid={Boolean(dateError) || undefined} aria-describedby={dateError ? 'replacement-date-error' : undefined}
                  onChange={(event) => changeScope('proposed_date', event.target.value)} />
                {dateError && <p id="replacement-date-error" role="alert" className="mt-1.5 text-[12px] text-attention">{dateError}</p>}
              </div>
              <div><label htmlFor="replacement-time" className="block text-[13px] font-medium text-ink mb-2">Available time</label>
                <Select id="replacement-time" aria-label="Available time" size="large" className="w-full" placeholder="Choose a time"
                  disabled={submitting || loadingAvailability || !placements.length} value={form.time || undefined} loading={loadingAvailability}
                  onChange={(value) => setForm((previous) => ({ ...previous, time: value, venue: '' }))}
                  options={placements.map((placement) => ({ value: placementKey(placement), label: timeRange(placement.start_time, placement.end_time) }))} /></div>
              <div><label htmlFor="replacement-venue" className="block text-[13px] font-medium text-ink mb-2">Available venue</label>
                <Select id="replacement-venue" aria-label="Available venue" size="large" className="w-full" showSearch optionFilterProp="label"
                  placeholder={selectedTime ? 'Choose a venue' : 'Choose a time first'} disabled={submitting || !selectedTime} value={form.venue || undefined}
                  onChange={(value) => setForm((previous) => ({ ...previous, venue: value }))}
                  options={selectedTime?.venues.map((venue) => ({ value: String(venue.id), label: `${venue.code} · ${venue.venue_type.replace(/_/g, ' ')} · ${venue.capacity} seats` })) ?? []} /></div>
            </div>
            {loadingAvailability ? <LoadingIndicator compact label="Searching available times and venues…" /> : availabilityError ? <Alert type="error" showIcon title="Could not load availability" description={availabilityError}
              action={<Button onClick={refreshAvailability}>Retry</Button>} /> : currentAvailability && !placements.length
                ? <Alert type="info" showIcon title="No available placements" description={currentAvailability.reason || 'No available times and venues were found on the selected date.'} /> : null}
            <TextArea label="Reason for rescheduling" value={form.reason} disabled={submitting} required minLength={5} rows={3}
              onChange={(event) => setForm((previous) => ({ ...previous, reason: event.target.value }))} placeholder="Explain why this class needs to be rescheduled" />
          </section>

          {selectedSession && <section aria-labelledby="review-heading" className="p-5 sm:p-6">
            <div className="rounded-lg border border-brand/20 bg-brand/5 p-4 sm:p-5 space-y-4">
            <h2 id="review-heading" className="text-[16px] font-semibold text-ink">Review changes</h2>
            <table aria-label="Replacement changes" className="w-full table-fixed text-[13px]">
              <colgroup><col className="w-[16%]" /><col className="w-[36%]" /><col className="w-[8%]" /><col className="w-[40%]" /></colgroup>
              <thead><tr className="border-b border-line"><th scope="col" className="pb-3 text-left"><span className="sr-only">Detail</span></th>
                <th scope="col" className="pb-3 text-left text-ink-2 font-medium">Original</th>
                <th scope="col" className="pb-3 text-center text-ink-3"><span className="sr-only">Changes to</span><ArrowRightOutlined aria-hidden /></th>
                <th scope="col" className="pb-3 text-left text-ink font-medium">Replacement</th></tr></thead>
              <tbody className="divide-y divide-line">{[
                ['Date', replacementDate(selectedSession.session_date), form.proposed_date ? replacementDate(form.proposed_date) : 'Choose a date'],
                ['Time', timeRange(selectedSession.start_time, selectedSession.end_time), selectedTime ? timeRange(selectedTime.start_time, selectedTime.end_time) : 'Choose a time'],
                ['Venue', selectedSession.venue_code || 'Not assigned', selectedVenue?.code || 'Choose a venue'],
              ].map(([label, original, replacement]) => <tr key={label}>
                <th scope="row" className="py-3 pr-2 text-left font-normal text-ink-3 align-top">{label}</th>
                <td className="py-3 pr-2 text-ink-2 align-top break-words">{original}</td><td aria-hidden />
                <td className="py-3 font-medium text-ink align-top break-words">{replacement}</td>
              </tr>)}</tbody>
            </table>
            </div>
          </section>}
          <div className="flex justify-end gap-3 p-5 sm:px-6">
            <Button disabled={submitting} onClick={() => navigate('/tutor/replacements')}>Cancel</Button>
            <Button type="primary" htmlType="submit" loading={submitting} disabled={!canSubmit || submitting}>Submit proposal</Button>
          </div>
        </form>}
      </Card>
    </Page>
  </AcademicSurface></AppLayout>;
};
