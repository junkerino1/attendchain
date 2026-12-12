import React, { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Alert, Button as AntButton, Input, InputNumber } from 'antd';
import { PlusOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { TextField, SelectField, FormActions } from '../../components/common/Field';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import { api } from '../../services/api';
import { prepareCourseDefaults } from '../../services/catalogue';
import type { Tutor, Venue } from '../../types';

const LiveCreateCoursePage: React.FC = () => {
  const { user } = useAuth();
  const { showToast } = useToast();
  const navigate = useNavigate();
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [lectureHours, setLectureHours] = useState<number | null>(2);
  const [tutorialHours, setTutorialHours] = useState<number | null>(1);
  const [practicalHours, setPracticalHours] = useState<number | null>(2);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (saving) return;
    setError(null);
    try {
      const payload = prepareCourseDefaults({
        code: code.trim().toUpperCase(),
        name: name.trim(),
        faculty_code: user?.faculty ?? '',
        lecture_hours: lectureHours ?? 0,
        tutorial_hours: tutorialHours ?? 0,
        practical_hours: practicalHours ?? 0,
      });
      setSaving(true);
      await api.catalogue.createCourse(payload);
      showToast(`Created ${payload.code} (${payload.name}).`, 'success');
      navigate('/admin/courses');
    } catch (err) {
      setError(
        err instanceof TypeError
          ? 'Could not connect to create the course. Please try again.'
          : err instanceof Error
            ? err.message
            : 'Could not create the course. Please try again.',
      );
    } finally {
      setSaving(false);
    }
  };

  return (
    <AppLayout
      heading="Courses"
      breadcrumbs={[
        { label: 'Courses', to: '/admin/courses' },
        { label: 'Create course' },
      ]}
    >
      <AcademicSurface>
        <Page
          title="Create course"
          back={saving ? undefined : { to: '/admin/courses', label: 'Courses' }}
          width="narrow"
        >
          <Card title="Course details">
            <form onSubmit={handleSubmit} className="space-y-5">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label htmlFor="course-code" className="block text-[13px] font-medium text-ink mb-1.5">
                    Course code <span className="text-attention">*</span>
                  </label>
                  <Input
                    id="course-code"
                    aria-label="Course code"
                    placeholder="BMIT3173"
                    size="large"
                    className="font-mono"
                    value={code}
                    required
                    disabled={saving}
                    onChange={(event) => {
                      setError(null);
                      setCode(event.target.value.toUpperCase());
                    }}
                  />
                </div>
                <div>
                  <label htmlFor="course-faculty" className="block text-[13px] font-medium text-ink mb-1.5">
                    Faculty code <span className="text-attention">*</span>
                  </label>
                  <Input
                    id="course-faculty"
                    aria-label="Faculty code"
                    size="large"
                    className="font-mono"
                    value={user?.faculty ?? ''}
                    readOnly
                    disabled={saving}
                  />
                </div>
              </div>

              <div>
                <label htmlFor="course-name" className="block text-[13px] font-medium text-ink mb-1.5">
                  Course name <span className="text-attention">*</span>
                </label>
                <Input
                  id="course-name"
                  aria-label="Course name"
                  placeholder="Integrative Programming"
                  size="large"
                  value={name}
                  required
                  disabled={saving}
                  onChange={(event) => {
                    setError(null);
                    setName(event.target.value);
                  }}
                />
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                  <label htmlFor="course-lecture-hours" className="block text-[13px] font-medium text-ink mb-1.5">
                    Lecture hours
                  </label>
                  <InputNumber
                    id="course-lecture-hours"
                    aria-label="Lecture hours"
                    min={0}
                    max={4}
                    step={0.5}
                    size="large"
                    className="!w-full font-mono tabular-nums"
                    value={lectureHours}
                    disabled={saving}
                    onChange={(value) => {
                      setError(null);
                      setLectureHours(value);
                    }}
                  />
                </div>
                <div>
                  <label htmlFor="course-tutorial-hours" className="block text-[13px] font-medium text-ink mb-1.5">
                    Tutorial hours
                  </label>
                  <InputNumber
                    id="course-tutorial-hours"
                    aria-label="Tutorial hours"
                    min={0}
                    max={4}
                    step={0.5}
                    size="large"
                    className="!w-full font-mono tabular-nums"
                    value={tutorialHours}
                    disabled={saving}
                    onChange={(value) => {
                      setError(null);
                      setTutorialHours(value);
                    }}
                  />
                </div>
                <div>
                  <label htmlFor="course-practical-hours" className="block text-[13px] font-medium text-ink mb-1.5">
                    Practical hours
                  </label>
                  <InputNumber
                    id="course-practical-hours"
                    aria-label="Practical hours"
                    min={0}
                    max={4}
                    step={0.5}
                    size="large"
                    className="!w-full font-mono tabular-nums"
                    value={practicalHours}
                    disabled={saving}
                    onChange={(value) => {
                      setError(null);
                      setPracticalHours(value);
                    }}
                  />
                </div>
              </div>

              {error && <Alert type="error" showIcon role="alert" title={error} />}

              <div className="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 border-t border-line pt-4 [&>*]:w-full sm:[&>*]:w-auto">
                <AntButton disabled={saving} onClick={() => navigate('/admin/courses')}>
                  Cancel
                </AntButton>
                <AntButton
                  type="primary"
                  htmlType="submit"
                  icon={<PlusOutlined aria-hidden="true" />}
                  loading={saving}
                  disabled={saving || !user?.faculty}
                >
                  Create course
                </AntButton>
              </div>
            </form>
          </Card>
        </Page>
      </AcademicSurface>
    </AppLayout>
  );
};

const DemoCreateCoursePage: React.FC = () => {
  const [tutors, setTutors] = useState<Tutor[]>([]);
  const [venues, setVenues] = useState<Venue[]>([]);
  const [loadingOptions, setLoadingOptions] = useState(true);
  const [saving, setSaving] = useState(false);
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
    let active = true;
    setLoadingOptions(true);
    Promise.all([api.getTutors(), api.getVenues()])
      .then(([t, v]) => {
        if (!active) return;
        setTutors(t);
        setVenues(v);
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
    if (!form.code.trim() || !form.name.trim()) {
      setError('Enter both a course code and a subject title.');
      return;
    }
    setSaving(true);
    try {
      await api.createCourse({
        code: form.code.trim().toUpperCase(),
        name: form.name.trim(),
        credit_hours: Number(form.credit_hours),
        tutor: form.tutor,
        programme: form.programme,
      });
      showToast(`Created ${form.code.toUpperCase()} (${form.name}).`);
      navigate('/admin/courses');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Unable to save course.');
    } finally {
      setSaving(false);
    }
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
          {loadingOptions ? (
            <LoadingIndicator compact label="Loading tutors and venues…" />
          ) : (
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
              <Button variant="primary" type="submit" loading={saving}>
                {saving ? 'Saving…' : 'Save course'}
              </Button>
            </FormActions>
          </form>
          )}
        </Card>
      </Page>
    </AppLayout>
  );
};

export const CreateCoursePage: React.FC = () =>
  api.isExternalBackendEnabled() ? <LiveCreateCoursePage /> : <DemoCreateCoursePage />;
