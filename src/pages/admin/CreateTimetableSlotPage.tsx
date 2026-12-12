import React, { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { TextField, SelectField, FormActions } from '../../components/common/Field';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { api } from '../../services/api';
import { Course, Tutor, Venue } from '../../types';
import { useToast } from '../../context/ToastContext';

const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

export const CreateTimetableSlotPage: React.FC = () => {
  const [courses, setCourses] = useState<Course[]>([]);
  const [venues, setVenues] = useState<Venue[]>([]);
  const [tutors, setTutors] = useState<Tutor[]>([]);
  const [loadingOptions, setLoadingOptions] = useState(true);
  const [saving, setSaving] = useState(false);
  const navigate = useNavigate();
  const { showToast } = useToast();

  const [form, setForm] = useState({
    course_code: 'BMIT3173',
    day: 'Monday',
    time_block: 'Morning',
    start_time: '08:30',
    end_time: '10:30',
    type: 'Lecture',
    venue: 'CB102',
    tutor: 'Dr. Ooi Jun Kang',
    group: 'RSW G1',
  });

  useEffect(() => {
    let active = true;
    setLoadingOptions(true);
    Promise.all([api.getCourses(), api.getVenues(), api.getTutors()])
      .then(([c, v, t]) => {
        if (!active) return;
        setCourses(c);
        setVenues(v);
        setTutors(t);
      })
      .finally(() => {
        if (active) setLoadingOptions(false);
      });
    return () => {
      active = false;
    };
  }, []);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (saving) return;
    setSaving(true);
    try {
      const course = courses.find((c) => c.code === form.course_code);
      await api.addTimetableSlot({
        ...form,
        course_name: course?.name || 'Academic Course',
        day_idx: DAYS.indexOf(form.day) + 1,
        color: form.type === 'Lecture' ? 'blue' : form.type === 'Practical' ? 'purple' : 'emerald',
      });
      showToast(`Scheduled ${form.course_code} on ${form.day} (${form.start_time}–${form.end_time}).`);
      navigate('/admin/timetable');
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Unable to schedule timetable slot.', 'error');
    } finally {
      setSaving(false);
    }
  };

  return (
    <AppLayout heading="Schedule Slot">
      <Page
        title="Schedule timetable slot"
        description="Assign a recurring weekly class session to a tutor and venue."
        back={{ to: '/admin/timetable', label: 'Timetable' }}
        width="narrow"
      >
        <Card>
          {loadingOptions ? (
            <LoadingIndicator compact label="Loading scheduling options…" />
          ) : (
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <SelectField
                label="Course"
                value={form.course_code}
                onChange={(e) => setForm({ ...form, course_code: e.target.value })}
              >
                {courses.map((c) => (
                  <option key={c.code} value={c.code}>
                    {c.code} · {c.name}
                  </option>
                ))}
              </SelectField>

              <SelectField
                label="Session type"
                value={form.type}
                onChange={(e) => setForm({ ...form, type: e.target.value })}
              >
                <option value="Lecture">Lecture</option>
                <option value="Practical">Practical</option>
                <option value="Tutorial">Tutorial</option>
              </SelectField>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
              <SelectField
                label="Day of week"
                value={form.day}
                onChange={(e) => setForm({ ...form, day: e.target.value })}
              >
                {DAYS.map((d) => (
                  <option key={d} value={d}>
                    {d}
                  </option>
                ))}
              </SelectField>

              <TextField
                label="Start time"
                value={form.start_time}
                onChange={(e) => setForm({ ...form, start_time: e.target.value })}
                placeholder="08:30"
                className="font-mono"
              />

              <TextField
                label="End time"
                value={form.end_time}
                onChange={(e) => setForm({ ...form, end_time: e.target.value })}
                placeholder="10:30"
                className="font-mono"
              />
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <SelectField
                label="Venue"
                value={form.venue}
                onChange={(e) => setForm({ ...form, venue: e.target.value })}
              >
                {venues.map((v) => (
                  <option key={v.id} value={v.id}>
                    {v.id} · {v.name}
                  </option>
                ))}
              </SelectField>

              <SelectField
                label="Tutor"
                value={form.tutor}
                onChange={(e) => setForm({ ...form, tutor: e.target.value })}
              >
                {tutors.map((t) => (
                  <option key={t.id} value={t.name}>
                    {t.name}
                  </option>
                ))}
              </SelectField>
            </div>

            <TextField
              label="Class group"
              value={form.group}
              onChange={(e) => setForm({ ...form, group: e.target.value })}
              placeholder="RSW G1"
              className="font-mono"
            />

            <FormActions>
              <Button variant="secondary" href="/admin/timetable">
                Cancel
              </Button>
              <Button variant="primary" type="submit" loading={saving}>
                {saving ? 'Scheduling…' : 'Schedule slot'}
              </Button>
            </FormActions>
          </form>
          )}
        </Card>
      </Page>
    </AppLayout>
  );
};
