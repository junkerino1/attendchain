import React, { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { Plus } from 'lucide-react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { TextField } from '../../components/common/Field';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import { CURRENT_TERM } from '../../config/academic';
import { api } from '../../services/api';
import type { FacultyCourse } from '../../services/courses';

export const CreateAcademicLevelPage: React.FC = () => {
  const { user } = useAuth();
  const { programmeCode = '' } = useParams<{ programmeCode: string }>();
  const backTo = `/admin/programmes/${encodeURIComponent(programmeCode)}`;
  const { showToast } = useToast();
  const navigate = useNavigate();
  const [form, setForm] = useState({ intake_code: '', year: '2', semester: '2', term: CURRENT_TERM, group_count: '5' });
  const [courses, setCourses] = useState<FacultyCourse[]>([]);
  const [selected, setSelected] = useState<string[]>([]);
  const [query, setQuery] = useState('');
  const [courseLoading, setCourseLoading] = useState(true);
  const [courseError, setCourseError] = useState<string | null>(null);
  const [loadedTerm, setLoadedTerm] = useState<string | null>(null);
  const [retry, setRetry] = useState(0);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    setCourses([]);
    setSelected([]);
    setLoadedTerm(null);
    setCourseError(null);
    if (!/^\d{6}$/.test(form.term)) {
      setCourseLoading(false);
      return () => { controller.abort(); };
    }
    setCourseLoading(true);
    api.getFacultyCourses(controller.signal, form.term)
      .then((result) => {
        if (!controller.signal.aborted) { setCourses(result); setLoadedTerm(form.term); }
      })
      .catch((err) => {
        if (!controller.signal.aborted) setCourseError(err instanceof TypeError ? 'Could not connect to the course service. Please try again.' :
          err instanceof Error ? err.message : 'Could not load courses. Please try again.');
      })
      .finally(() => { if (!controller.signal.aborted) setCourseLoading(false); });
    return () => { controller.abort(); };
  }, [form.term, user?.email, user?.faculty, retry]);

  const update = (key: keyof typeof form, value: string) => {
    setForm((current) => ({ ...current, [key]: value }));
    setError(null);
  };
  const toggle = (code: string) => setSelected((current) => current.includes(code) ? current.filter((value) => value !== code) : [...current, code]);
  const search = query.trim().toLowerCase();
  const visibleCourses = courses.filter((course) => `${course.code} ${course.name}`.toLowerCase().includes(search));
  const canSave = !courseLoading && loadedTerm === form.term && !courseError && Boolean(user?.faculty);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (saving || !canSave) return;
    setSaving(true);
    setError(null);
    try {
      const message = await api.createAcademicLevel(programmeCode, {
        intake_code: form.intake_code,
        year: Number(form.year), semester: Number(form.semester), term: form.term,
        group_count: Number(form.group_count), course_codes: selected,
      });
      showToast(message, 'success');
      const focus = new URLSearchParams({ year: form.year, semester: form.semester, term: form.term });
      navigate(`${backTo}?${focus}`);
    } catch (err) {
      setError(err instanceof TypeError ? 'Could not connect to add the academic level. Please try again.' :
        err instanceof Error ? err.message : 'Could not add the academic level. Please try again.');
    } finally { setSaving(false); }
  };

  return (
    <AppLayout heading="New academic level">
      <Page title="Add academic level" description={`Set up the intake, teaching groups and courses for ${programmeCode}.`}
        back={saving ? undefined : { to: backTo, label: programmeCode }} width="wide">
        {saving ? <LoadingIndicator label="Creating academic level" /> : (
          <form onSubmit={submit} className="space-y-6">
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
              <div className="space-y-6">
                <Card title="Academic structure" subtitle="Define the intake and the groups to create.">
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <TextField label="Intake code" placeholder="202601" value={form.intake_code} required inputMode="numeric" pattern="[0-9]{6}" maxLength={6}
                      onChange={(event) => update('intake_code', event.target.value)} className="font-mono" />
                    <TextField label="Term" value={form.term} required inputMode="numeric" pattern="[0-9]{6}" maxLength={6}
                      onChange={(event) => update('term', event.target.value)} className="font-mono" hint="The course list updates for this term." />
                    <TextField label="Year" type="number" min={1} step={1} value={form.year} required
                      onChange={(event) => update('year', event.target.value)} />
                    <TextField label="Semester" type="number" min={1} step={1} value={form.semester} required
                      onChange={(event) => update('semester', event.target.value)} />
                    <TextField label="Number of groups" type="number" min={1} step={1} value={form.group_count} required
                      onChange={(event) => update('group_count', event.target.value)} wrapperClassName="sm:col-span-2" />
                  </div>
                </Card>
              </div>
              <Card title="Courses" subtitle="Select the courses for this academic level.">
                {courseLoading ? <LoadingIndicator label="Loading programme course choices" /> : courseError ? (
                  <div className="space-y-4 py-4">
                    <p className="t-body text-ink-2" role="alert">{courseError}</p>
                    <Button variant="outline" onClick={() => setRetry((value) => value + 1)}>Try again</Button>
                  </div>
                ) : loadedTerm === null ? <p className="t-callout text-ink-3">Enter a six-digit term to load available courses.</p> : (
                  <div className="space-y-4">
                    <TextField label="Search courses" type="search" placeholder="Course code or name" value={query} onChange={(event) => setQuery(event.target.value)} />
                    <p className="t-caption text-ink-2" role="status">{selected.length} of {courses.length} courses selected</p>
                    <fieldset>
                      <legend className="sr-only">Academic level courses</legend>
                      <div className="max-h-[55vh] overflow-y-auto space-y-2 p-1 -m-1">
                        {visibleCourses.map((course) => (
                          <label key={course.code} className={`flex items-start gap-3 p-3 border rounded-lg cursor-pointer transition-colors ${selected.includes(course.code) ? 'border-line-strong bg-fill' : 'border-line hover:bg-surface-2'}`}>
                            <input type="checkbox" name="course_codes" value={course.code} checked={selected.includes(course.code)} onChange={() => toggle(course.code)}
                              className="mt-0.5 h-4 w-4 shrink-0 accent-ink focus-visible:outline-2 focus-visible:outline-focus focus-visible:outline-offset-2" />
                            <span><span className="block font-mono text-[13px] font-medium text-ink">{course.code}</span><span className="block t-callout text-ink-2 mt-1">{course.name}</span></span>
                          </label>
                        ))}
                        {visibleCourses.length === 0 && <p className="t-callout text-ink-3 text-center py-5">{courses.length ? 'No courses match your search.' : 'No courses available for this term.'}</p>}
                      </div>
                    </fieldset>
                  </div>
                )}
              </Card>
            </div>
            {error && <p className="t-callout text-attention" role="alert">{error}</p>}
            <div className="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 border-t border-line pt-5 [&>*]:w-full sm:[&>*]:w-auto">
              <Button variant="ghost" onClick={() => navigate(backTo)}>Cancel</Button>
              <Button type="submit" disabled={!canSave}><Plus className="h-4 w-4" aria-hidden />Add academic level</Button>
            </div>
          </form>
        )}
      </Page>
    </AppLayout>
  );
};
