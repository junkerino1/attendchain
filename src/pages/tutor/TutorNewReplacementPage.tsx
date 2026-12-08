import React, { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { TextField, SelectField, TextArea, FormActions } from '../../components/common/Field';
import { api } from '../../services/api';
import { ReplacementFormOptions } from '../../types';
import { useToast } from '../../context/ToastContext';

const suggestSaturdayAfter = (sessionDate?: string): string => {
  if (!sessionDate) return '2026-12-12';
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(sessionDate.trim());
  if (!match) return '2026-12-12';
  const utc = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
  const day = utc.getUTCDay();
  const daysUntilSaturday = day === 6 ? 7 : 6 - day;
  utc.setUTCDate(utc.getUTCDate() + daysUntilSaturday);
  return utc.toISOString().slice(0, 10);
};

const parseMinutes = (hhmm?: string): number | null => {
  if (!hhmm) return null;
  const match = /^(\d{2}):(\d{2})/.exec(hhmm.trim());
  if (!match) return null;
  return Number(match[1]) * 60 + Number(match[2]);
};

const formatMinutes = (totalMinutes: number): string => {
  const clamped = Math.max(0, Math.min(23 * 60 + 59, totalMinutes));
  const h = String(Math.floor(clamped / 60)).padStart(2, '0');
  const m = String(clamped % 60).padStart(2, '0');
  return `${h}:${m}`;
};

const getDurationMinutes = (start?: string, end?: string): number | null => {
  const s = parseMinutes(start);
  const e = parseMinutes(end);
  if (s === null || e === null || e <= s) return null;
  return e - s;
};

export const TutorNewReplacementPage: React.FC = () => {
  const [options, setOptions] = useState<ReplacementFormOptions>({ sessions: [], venues: [] });
  const [loadingOptions, setLoadingOptions] = useState(true);
  const [submitting, setSubmitting] = useState(false);
  const navigate = useNavigate();
  const { showToast } = useToast();

  const [form, setForm] = useState({
    class_session_id: '',
    proposed_venue_id: '',
    proposed_date: '2026-12-12',
    proposed_start_time: '09:00',
    proposed_end_time: '11:00',
    reason: '',
  });

  useEffect(() => {
    api
      .getReplacementOptions()
      .then((opts) => {
        setOptions(opts);
        const firstSession = opts.sessions[0];
        const firstDuration = getDurationMinutes(firstSession?.start_time, firstSession?.end_time);
        setForm((prev) => {
          const startMins = parseMinutes(prev.proposed_start_time);
          const nextEndTime =
            firstDuration && startMins !== null && startMins + firstDuration <= 20 * 60
              ? formatMinutes(startMins + firstDuration)
              : prev.proposed_end_time;
          return {
            ...prev,
            class_session_id: firstSession ? String(firstSession.id) : '',
            proposed_date: firstSession?.session_date
              ? suggestSaturdayAfter(firstSession.session_date)
              : prev.proposed_date,
            proposed_end_time: nextEndTime,
            proposed_venue_id:
              firstSession?.venue_id
                ? String(firstSession.venue_id)
                : opts.venues[0]
                ? String(opts.venues[0].id)
                : '',
          };
        });
      })
      .catch((err) => {
        showToast(err instanceof Error ? err.message : 'Failed to load sessions and venues.', 'error');
      })
      .finally(() => setLoadingOptions(false));
  }, []);

  const selectedSession = options.sessions.find((s) => String(s.id) === form.class_session_id);
  const selectedVenue = options.venues.find((v) => String(v.id) === form.proposed_venue_id);
  const originalDurationMinutes = getDurationMinutes(selectedSession?.start_time, selectedSession?.end_time);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!form.reason.trim()) return;

    if (api.isExternalBackendEnabled() && !form.class_session_id) {
      showToast('No class session available to replace.', 'error');
      return;
    }

    const proposedDurationMinutes = getDurationMinutes(form.proposed_start_time, form.proposed_end_time);
    if (
      originalDurationMinutes !== null &&
      proposedDurationMinutes !== null &&
      proposedDurationMinutes !== originalDurationMinutes
    ) {
      showToast(
        `Replacement duration (${proposedDurationMinutes} min) must match original class duration (${originalDurationMinutes} min).`,
        'error'
      );
      return;
    }

    setSubmitting(true);
    try {
      await api.submitReplacement({
        class_session_id: form.class_session_id ? Number(form.class_session_id) : undefined,
        proposed_venue_id: form.proposed_venue_id ? Number(form.proposed_venue_id) : undefined,
        proposed_date: form.proposed_date,
        proposed_start_time: form.proposed_start_time,
        proposed_end_time: form.proposed_end_time,
        proposed_time_block: `${form.proposed_start_time} - ${form.proposed_end_time}`,
        course_code: selectedSession?.course_code || 'BMIT3173',
        course_name: selectedSession?.course_name || 'Integrative Programming',
        class_group: selectedSession?.class_code || 'P1',
        venue: selectedVenue?.code || 'DK-B204',
        tutor: selectedSession?.tutor_name || 'Dr. Ooi Jun Kang',
        reason: form.reason.trim(),
      });
      showToast('Replacement class proposal submitted for faculty approval.');
      navigate('/tutor/replacements');
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Failed to submit replacement proposal.', 'error');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <AppLayout heading="Propose Replacement">
      <Page
        title="Propose replacement class"
        description="Once approved by the Faculty Admin Office, a replacement class session is scheduled automatically."
        back={{ to: '/tutor/replacements', label: 'Replacements' }}
        width="narrow"
      >
        <Card>
          <form onSubmit={handleSubmit} className="space-y-4">
            <SelectField
              label="Original class session"
              value={form.class_session_id}
              onChange={(e) => {
                const nextSession = options.sessions.find((s) => String(s.id) === e.target.value);
                const nextDuration = getDurationMinutes(nextSession?.start_time, nextSession?.end_time);
                const startMins = parseMinutes(form.proposed_start_time);
                const nextEndTime =
                  nextDuration && startMins !== null && startMins + nextDuration <= 20 * 60
                    ? formatMinutes(startMins + nextDuration)
                    : form.proposed_end_time;
                setForm({
                  ...form,
                  class_session_id: e.target.value,
                  proposed_date: nextSession?.session_date
                    ? suggestSaturdayAfter(nextSession.session_date)
                    : form.proposed_date,
                  proposed_end_time: nextEndTime,
                  proposed_venue_id: nextSession?.venue_id
                    ? String(nextSession.venue_id)
                    : form.proposed_venue_id,
                });
              }}
              disabled={loadingOptions || options.sessions.length === 0}
              hint={
                loadingOptions
                  ? 'Loading assigned class sessions…'
                  : options.sessions.length === 0
                  ? 'No assigned class sessions available.'
                  : undefined
              }
            >
              {options.sessions.map((s) => (
                <option key={s.id} value={String(s.id)}>
                  {s.course_code} ({s.class_code}) · {s.session_date} {s.start_time}–{s.end_time} [{s.venue_code}]
                </option>
              ))}
            </SelectField>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <TextField
                label="Proposed replacement date"
                type="date"
                value={form.proposed_date}
                onChange={(e) => setForm({ ...form, proposed_date: e.target.value })}
                hint="Monday to Saturday only (Sunday closed)"
                required
              />

              <SelectField
                label="Proposed venue"
                value={form.proposed_venue_id}
                onChange={(e) => setForm({ ...form, proposed_venue_id: e.target.value })}
              >
                {options.venues.map((v) => (
                  <option key={v.id} value={String(v.id)}>
                    {v.code} · {v.venue_type} (cap {v.capacity})
                  </option>
                ))}
              </SelectField>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <TextField
                label="Start time"
                type="time"
                min="08:00"
                max="20:00"
                value={form.proposed_start_time}
                onChange={(e) => {
                  const nextStart = e.target.value;
                  const startMins = parseMinutes(nextStart);
                  const autoEnd =
                    originalDurationMinutes && startMins !== null && startMins + originalDurationMinutes <= 20 * 60
                      ? formatMinutes(startMins + originalDurationMinutes)
                      : form.proposed_end_time;
                  setForm({
                    ...form,
                    proposed_start_time: nextStart,
                    proposed_end_time: autoEnd,
                  });
                }}
                hint="TAR UMT operating hours: 08:00 – 20:00"
                required
              />
              <TextField
                label="End time"
                type="time"
                min="08:00"
                max="20:00"
                value={form.proposed_end_time}
                onChange={(e) => setForm({ ...form, proposed_end_time: e.target.value })}
                hint={
                  originalDurationMinutes !== null
                    ? `Must match original class duration (${originalDurationMinutes} min)`
                    : undefined
                }
                required
              />
            </div>

            <TextArea
              label="Reason for rescheduling"
              value={form.reason}
              onChange={(e) => setForm({ ...form, reason: e.target.value })}
              placeholder="e.g. Public holiday or official academic workshop attendance (min 5 characters)"
              minLength={5}
              required
            />

            <FormActions>
              <Button variant="secondary" href="/tutor/replacements">
                Cancel
              </Button>
              <Button variant="primary" type="submit" disabled={submitting}>
                {submitting ? 'Submitting…' : 'Submit proposal'}
              </Button>
            </FormActions>
          </form>
        </Card>
      </Page>
    </AppLayout>
  );
};
