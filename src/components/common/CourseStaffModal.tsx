import React, { useEffect, useState } from 'react';
import { Modal } from './Modal';
import { Button } from 'antd';
import { PopUpSelect, MultiPopUpSelect } from './PopUpSelect';
import { LoadingIndicator } from './LoadingIndicator';
import { api } from '../../services/api';
import { courseStaffInput, type EligibleCourseStaff, type CourseOfferingAssignments } from '../../services/courseAssignments';

export const CourseStaffModal: React.FC<{
  code: string; offering: CourseOfferingAssignments; onClose: () => void; onSaved: () => void;
}> = ({ code, offering, onClose, onSaved }) => {
  const [people, setPeople] = useState<EligibleCourseStaff[]>([]);
  const [lecturer, setLecturer] = useState(offering.lecturers[0]?.tutor_number ?? '');
  const [tutors, setTutors] = useState([...new Set(offering.tutors.map((person) => person.tutor_number))]);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [saveError, setSaveError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [retry, setRetry] = useState(0);
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true); setLoadError(null);
    api.getCourseEligibleStaff(code, controller.signal)
      .then((result) => { if (!controller.signal.aborted) setPeople(result); })
      .catch((error) => { if (!controller.signal.aborted) setLoadError(error instanceof Error ? error.message : 'Could not load eligible staff.'); })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [code, retry]);

  const options = people.map((person) => ({ value: person.tutor_number, label: person.name, detail: person.tutor_number }));
  // Keep previous assignments visible even if eligibility has since been removed.
  const unavailable = [...new Map([...offering.lecturers, ...offering.tutors].map((person) => [person.tutor_number, person])).values()]
    .filter((person) => !people.some((eligible) => eligible.tutor_number === person.tutor_number))
    .map((person) => ({ value: person.tutor_number, label: `${person.name} (no longer eligible)`, disabled: true }));
  const save = async (event: React.FormEvent) => {
    event.preventDefault(); setSaveError(null);
    try {
      const input = courseStaffInput(offering, people, lecturer, tutors);
      setSaving(true);
      await api.assignCourseStaff(input);
      onSaved();
    } catch (error) {
      setSaveError(error instanceof Error ? error.message : 'Could not save staff assignments.');
    } finally { setSaving(false); }
  };
  return (
    <Modal isOpen onClose={() => { if (!saving) onClose(); }} title="Assign teaching staff" subtitle={offering.offering_code} maxWidth="max-w-xl">
      {loading ? <LoadingIndicator compact label="Loading eligible staff…" /> : loadError ? (
        <div className="space-y-4"><p role="alert" className="t-body text-attention">{loadError}</p>
          <Button onClick={() => setRetry((value) => value + 1)}>Try again</Button></div>
      ) : (
        <form onSubmit={save} className="space-y-5">
          {people.length === 0 && <p className="t-body text-ink-2">No eligible staff found. Add course eligibility from the Tutor page first.</p>}
          <div><label htmlFor="course-lecturer" className="block t-callout font-medium text-ink mb-1.5">Lecturer</label>
            <PopUpSelect id="course-lecturer" ariaLabel="Lecturer" value={lecturer} onChange={setLecturer} disabled={saving}
              options={[{ value: '', label: 'No lecturer' }, ...options, ...unavailable]} /></div>
          <div><label htmlFor="course-tutors" className="block t-callout font-medium text-ink mb-1.5">Tutors</label>
            <MultiPopUpSelect id="course-tutors" ariaLabel="Tutors" value={tutors} onChange={setTutors}
              options={[...options, ...unavailable]} disabled={saving} /></div>
          {saveError && <p role="alert" className="t-body text-attention">{saveError}</p>}
          <div className="flex justify-end gap-2 pt-4 border-t border-line">
            <Button onClick={onClose} disabled={saving}>Cancel</Button>
            <Button type="primary" htmlType="submit" loading={saving} disabled={people.length === 0}>{saving ? 'Saving…' : 'Save assignments'}</Button>
          </div>
        </form>
      )}
    </Modal>
  );
};
