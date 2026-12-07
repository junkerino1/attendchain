import React, { useEffect, useState } from 'react';
import { Modal } from './Modal';
import { Button } from './Button';
import { TextField } from './Field';
import { LoadingIndicator } from './LoadingIndicator';
import { api } from '../../services/api';
import { eligibilityCourseOptions, type TutorEligibility } from '../../services/tutorEligibility';

type CourseOption = { code: string; name: string };
interface TutorEligibilityModalProps {
  tutor: TutorEligibility;
  onClose: () => void;
  onSaved: (tutor: TutorEligibility) => void;
}

export const TutorEligibilityModal: React.FC<TutorEligibilityModalProps> = ({ tutor, onClose, onSaved }) => {
  const [options, setOptions] = useState<CourseOption[]>([]);
  const [selected, setSelected] = useState<string[]>(() => [...new Set(tutor.eligible_courses.map((course) => course.code))]);
  const [query, setQuery] = useState('');
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [saveError, setSaveError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [retry, setRetry] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setLoadError(null);
    api.getFacultyCourses(controller.signal)
      .then((courses) => { if (!controller.signal.aborted) setOptions(eligibilityCourseOptions(courses, tutor.eligible_courses)); })
      .catch((err) => {
        if (!controller.signal.aborted) setLoadError(err instanceof TypeError ? 'Could not connect to the course service. Please try again.' :
          err instanceof Error ? err.message : 'Could not load courses. Please try again.');
      })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => { controller.abort(); };
  }, [tutor, retry]);

  const changed = [...selected].sort().join(',') !== [...new Set(tutor.eligible_courses.map((course) => course.code))].sort().join(',');
  const visible = options.filter((course) => `${course.code} ${course.name}`.toLowerCase().includes(query.trim().toLowerCase()));
  const toggle = (code: string) => {
    setSelected((current) => current.includes(code) ? current.filter((value) => value !== code) : [...current, code]);
    setSaveError(null);
  };
  const close = () => { if (!saving) onClose(); };
  const save = async (event: React.FormEvent) => {
    event.preventDefault();
    if (loading || loadError || saving || !changed) return;
    setSaving(true);
    setSaveError(null);
    try {
      await api.updateTutorEligibility(tutor.tutor_number, selected);
      onSaved({ ...tutor, eligible_courses: options.filter((course) => selected.includes(course.code)) });
    } catch (err) {
      setSaveError(err instanceof TypeError ? 'Could not connect to save your changes. Please try again.' :
        err instanceof Error ? err.message : 'Could not save eligibility. Please try again.');
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal isOpen onClose={close} title="Edit tutor eligibility" subtitle={`${tutor.name} · ${tutor.tutor_number}`} maxWidth="max-w-2xl">
      <form onSubmit={save}>
        {loading || saving ? <LoadingIndicator label={saving ? 'Saving tutor eligibility' : 'Loading eligible course choices'} /> : loadError ? (
          <div className="py-8 space-y-4">
            <p className="t-body text-ink-2" role="alert">{loadError}</p>
            <Button variant="outline" onClick={() => setRetry((value) => value + 1)}>Try again</Button>
          </div>
        ) : (
          <div className="space-y-4">
            <p className="t-callout text-ink-2">Select all courses this tutor is eligible to teach. Existing assignments are already selected.</p>
            <TextField label="Search courses" type="search" placeholder="Course code or name" value={query}
              onChange={(event) => setQuery(event.target.value)} />
            <div className="t-caption text-ink-2" role="status">{selected.length} {selected.length === 1 ? 'course' : 'courses'} selected</div>
            <fieldset>
              <legend className="sr-only">Eligible courses for {tutor.name}</legend>
              <div className="max-h-[40vh] overflow-y-auto space-y-2 p-1 -m-1">
                {visible.map((course) => (
                  <label key={course.code} className={`flex items-start gap-3 rounded-lg border p-3 cursor-pointer transition-colors ${
                    selected.includes(course.code) ? 'border-line-strong bg-fill' : 'border-line hover:bg-surface-2'}`}>
                    <input type="checkbox" name="eligible_courses" value={course.code} checked={selected.includes(course.code)}
                      onChange={() => toggle(course.code)}
                      className="mt-0.5 h-4 w-4 shrink-0 accent-ink cursor-pointer focus-visible:outline-2 focus-visible:outline-focus focus-visible:outline-offset-2" />
                    <span className="min-w-0">
                      <span className="block font-mono text-[13px] font-medium text-ink">{course.code}</span>
                      <span className="block t-callout text-ink-2 mt-1">{course.name}</span>
                    </span>
                  </label>
                ))}
                {visible.length === 0 && <p className="t-callout text-ink-3 py-5 text-center">{options.length ? 'No courses match your search.' : 'No courses available.'}</p>}
              </div>
            </fieldset>
            {saveError && <p role="alert" className="t-callout text-attention">{saveError}</p>}
          </div>
        )}
        <div className="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 border-t border-line pt-4 mt-5 [&>*]:w-full sm:[&>*]:w-auto">
          <Button variant="ghost" disabled={saving} onClick={close}>Cancel</Button>
          <Button type="submit" disabled={loading || Boolean(loadError) || saving || !changed}>Save eligibility</Button>
        </div>
      </form>
    </Modal>
  );
};
