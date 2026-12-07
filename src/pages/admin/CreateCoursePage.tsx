import React, { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { TextField, SelectField, FormActions } from '../../components/common/Field';
import { api } from '../../services/api';
import { Tutor, Venue } from '../../types';
import { useToast } from '../../context/ToastContext';

export const CreateCoursePage: React.FC = () => {
  const [tutors, setTutors] = useState<Tutor[]>([]);
  const [venues, setVenues] = useState<Venue[]>([]);
  const [error, setError] = useState<string | null>(null);
  const navigate = useNavigate();
  const { showToast } = useToast();

  const [form, setForm] = useState({
    code: '',
    name: '',
    credit_hours: 3,
    tutor: 'Dr. Ooi Jun Kang',
    venue: 'CB102',
    class_group: 'RSW G1',
    programme: 'RSW (Software Engineering)',
  });

  useEffect(() => {
    Promise.all([api.getTutors(), api.getVenues()]).then(([t, v]) => {
      setTutors(t);
      setVenues(v);
    });
  }, []);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!form.code.trim() || !form.name.trim()) {
      setError('Enter both a course code and a subject title.');
      return;
    }
    await api.createCourse({
      code: form.code.trim().toUpperCase(),
      name: form.name.trim(),
      credit_hours: Number(form.credit_hours),
      tutor: form.tutor,
      programme: form.programme,
    });
    showToast(`Created ${form.code.toUpperCase()} (${form.name}).`);
    navigate('/admin/courses');
  };

  return (
    <AppLayout heading="New Course">
      <Page
        title="New course & class group"
        description="Register a module, assign its lead tutor, and allocate a primary laboratory or lecture hall."
        back={{ to: '/admin/courses', label: 'Courses' }}
        width="narrow"
      >
        <Card>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <TextField
                label="Course code"
                value={form.code}
                onChange={(e) => {
                  setError(null);
                  setForm({ ...form, code: e.target.value });
                }}
                placeholder="BMIT3173"
                hint="8-character faculty code"
                error={error}
                className="font-mono"
                required
              />

              <SelectField
                label="Credit hours"
                value={form.credit_hours}
                onChange={(e) => setForm({ ...form, credit_hours: Number(e.target.value) })}
              >
                <option value={2}>2 credit hours</option>
                <option value={3}>3 credit hours</option>
                <option value={4}>4 credit hours</option>
              </SelectField>
            </div>

            <TextField
              label="Subject title"
              value={form.name}
              onChange={(e) => setForm({ ...form, name: e.target.value })}
              placeholder="Integrative Programming"
              required
            />

            <SelectField
              label="Undergraduate programme"
              value={form.programme}
              onChange={(e) => setForm({ ...form, programme: e.target.value })}
            >
              <option value="RSW (Software Engineering)">RSW · Software Engineering</option>
              <option value="RCS (Computer Science)">RCS · Computer Science</option>
              <option value="RDS (Data Science)">RDS · Data Science</option>
              <option value="RIS (Information Security)">RIS · Information Security</option>
            </SelectField>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <SelectField
                label="Lead tutor"
                value={form.tutor}
                onChange={(e) => setForm({ ...form, tutor: e.target.value })}
              >
                {tutors.map((t) => (
                  <option key={t.id} value={t.name}>
                    {t.name} ({t.department})
                  </option>
                ))}
              </SelectField>

              <SelectField
                label="Primary venue"
                value={form.venue}
                onChange={(e) => setForm({ ...form, venue: e.target.value })}
              >
                {venues.map((v) => (
                  <option key={v.id} value={v.id}>
                    {v.id} · {v.name} (cap. {v.capacity})
                  </option>
                ))}
              </SelectField>
            </div>

            <FormActions>
              <Button variant="secondary" href="/admin/courses">
                Cancel
              </Button>
              <Button variant="primary" type="submit">
                Save course
              </Button>
            </FormActions>
          </form>
        </Card>
      </Page>
    </AppLayout>
  );
};
