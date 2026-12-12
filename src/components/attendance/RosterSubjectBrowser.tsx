import { formatTermCode } from '../../config/academic';
import { useMemo, useState } from 'react';
import { api } from '../../services/api';
import { useAttendanceQuery } from '../../hooks/useAttendanceQuery';
import { Card } from '../common/Card';
import { Button } from '../common/Button';
import { LoadingIndicator, LoadingOverlay } from '../common/LoadingIndicator';
import { SelectField, TextField } from '../common/Field';
import { Notice } from './AttendanceCommon';

/** Subjects come from the complete authorised class catalogue, not a page of weekly sessions. */
export function RosterSubjectBrowser({ onSelect }: { onSelect: (courseId: number) => void }) {
  const [term, setTerm] = useState('');
  const [search, setSearch] = useState('');
  const result = useAttendanceQuery('roster-subjects', signal => api.attendance.sessions({ page: 1, per_page: 1 }, signal));
  const subjects = useMemo(() => {
    const grouped = new Map<number, { id: number; code: string; name: string; classes: Set<number>; terms: Set<number> }>();
    const needle = search.trim().toLowerCase();
    for (const item of result.data?.classes ?? []) {
      if (term && item.academic_term_id !== Number(term)) continue;
      if (needle && !`${item.course_code} ${item.course_name}`.toLowerCase().includes(needle)) continue;
      let subject = grouped.get(item.course_id);
      if (!subject) {
        subject = { id: item.course_id, code: item.course_code, name: item.course_name, classes: new Set(), terms: new Set() };
        grouped.set(item.course_id, subject);
      }
      subject.classes.add(item.id);
      subject.terms.add(item.academic_term_id);
    }
    return [...grouped.values()].sort((a, b) => a.code.localeCompare(b.code));
  }, [result.data, term, search]);

  return <Card title="Subjects" subtitle="Choose a subject to view its attendance sessions and student records." actions={<Button variant="secondary" onClick={result.reload} loading={result.loading} disabled={result.loading}>Refresh subjects</Button>}>
    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
      <SelectField label="Academic term" value={term} onChange={event => setTerm(event.target.value)}>
        <option value="">All authorised terms</option>
        {result.data?.terms.map(item => <option key={item.id} value={item.id}>{formatTermCode(item.code)}</option>)}
      </SelectField>
      <TextField label="Find subject" value={search} onChange={event => setSearch(event.target.value)} />
    </div>
    {result.error && <Notice error>{result.error}</Notice>}
    {result.loading && !result.data && <LoadingIndicator compact label="Loading your subjects…" />}
    <LoadingOverlay spinning={result.loading && Boolean(result.data)} label="Loading your subjects…">
      <div className="space-y-3">{subjects.map(subject => <article key={subject.id} className="border border-line rounded-lg p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div className="space-y-1 min-w-0">
          <strong className="font-mono">{subject.code}</strong>
          <p className="text-sm">{subject.name}</p>
          <p className="text-sm text-ink-2">{subject.classes.size} teaching {subject.classes.size === 1 ? 'class' : 'classes'} - {[...subject.terms].map(id => formatTermCode(result.data?.terms.find(item => item.id === id)?.code)).filter(Boolean).join(', ')}</p>
        </div>
        <Button variant="secondary" onClick={() => onSelect(subject.id)}>View subject roster</Button>
      </article>)}</div>
    </LoadingOverlay>
    {!result.loading && !result.error && subjects.length === 0 && <Notice>{term || search.trim() ? 'No subjects match these filters.' : 'No subjects are assigned to your attendance roster yet.'}</Notice>}
  </Card>;
}
