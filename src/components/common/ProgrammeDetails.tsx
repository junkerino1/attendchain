import { formatTermCode } from '../../config/academic';
import React, { useState } from 'react';
import { BookOpen, ChevronRight, Users } from 'lucide-react';
import { Card } from './Card';
import { Badge } from './Badge';
import { PopUpSelect } from './PopUpSelect';
import { CURRENT_TERM } from '../../config/academic';
import type { Programme, ProgrammeLevel } from '../../services/programmes';

const formatDate = (value: string) => new Date(`${value}T00:00:00Z`).toLocaleDateString('en-GB', {
  day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC',
});
const levelTerms = (level: ProgrammeLevel) => [...new Set([
  ...level.academic_groups.map((group) => group.term), ...level.course_offerings.map((offering) => offering.term),
])].sort().reverse();
const courseTitle = (value: string) => value === value.toUpperCase()
  ? value.toLowerCase().replace(/\b[a-z]/g, (letter) => letter.toUpperCase()) : value;

export const ProgrammeDetails: React.FC<{ programme: Programme; initialLevel?: { year: number; semester: number; term: string } }> = ({ programme, initialLevel }) => {
  const requested = programme.academic_levels.find((level) => level.year === initialLevel?.year && level.semester === initialLevel?.semester);
  const initial = requested ?? programme.academic_levels.find((level) => levelTerms(level).includes(CURRENT_TERM)) ?? programme.academic_levels[0];
  const [selectedLevel, setSelectedLevel] = useState(String(initial?.id ?? ''));
  const [requestedTerm, setRequestedTerm] = useState(initialLevel?.term || CURRENT_TERM);
  const level = programme.academic_levels.find((item) => String(item.id) === selectedLevel) ?? initial;

  if (!level) return <Card><p className="t-body text-ink-2">No academic levels have been added yet.</p></Card>;

  const levels = [...programme.academic_levels].sort((a, b) => a.year - b.year || a.semester - b.semester);
  const terms = levelTerms(level);
  const term = terms.includes(requestedTerm) ? requestedTerm : terms[0] ?? '';
  const groups = level.academic_groups.filter((group) => !term || group.term === term);
  const students = groups.reduce((sum, group) => sum + group.total_students, 0);
  const intakes = [...new Set(groups.map((group) => group.intake_code))];
  const periods = new Set(groups.map((group) => `${group.start_date}|${group.end_date}`));
  const commonPeriod = periods.size === 1 && groups[0]?.start_date && groups[0]?.end_date
    ? `${formatDate(groups[0].start_date)} – ${formatDate(groups[0].end_date)}` : null;
  const offeredCourses = new Set(level.course_offerings.filter((offering) => offering.term === term).map((offering) => offering.course_code));

  return (
    <div className={levels.length > 1 ? 'grid grid-cols-1 lg:grid-cols-[200px_minmax(0,1fr)] gap-5 items-start' : ''}>
      {levels.length > 1 && (
        <nav aria-label="Academic levels" className="lg:sticky lg:top-20">
          <div className="flex items-center justify-between mb-3 px-1">
            <h2 className="t-callout font-medium text-ink-2">Academic levels</h2>
            <span className="t-caption text-ink-3 tabular-nums">{levels.length}</span>
          </div>
          <div className="grid grid-cols-2 lg:grid-cols-1 gap-2">
            {levels.map((item) => {
              const active = item.id === level.id;
              return (
                <button key={item.id} type="button" aria-pressed={active} aria-controls="academic-level-panel"
                  onClick={() => setSelectedLevel(String(item.id))}
                  className={`flex items-center justify-between gap-2 text-left rounded-xl border px-4 py-3.5 cursor-pointer transition-colors focus-visible:outline-2 focus-visible:outline-focus focus-visible:outline-offset-2 ${
                    active ? 'bg-brand-tint border-brand text-brand shadow-sm' : 'bg-transparent border-transparent text-ink-2 hover:bg-fill hover:text-ink'}`}>
                  <span>
                    <span className="block text-[15px] font-semibold">Year {item.year}</span>
                    <span className="block t-callout mt-0.5">Semester {item.semester}</span>
                    <span className="block text-[12px] text-ink-3 mt-2">{item.academic_level}</span>
                  </span>
                  {active && <ChevronRight className="h-4 w-4 shrink-0 text-ink-3" aria-hidden />}
                </button>
              );
            })}
          </div>
        </nav>
      )}

      <Card id="academic-level-panel" className="course-directory-card relative min-w-0" style={{ overflow: 'visible' }} padding="p-0">
        <div className="relative z-20 rounded-t-[var(--radius-card)] bg-surface-2/60 border-b border-line p-5 sm:p-6">
          <div className="flex flex-wrap items-start justify-between gap-4">
            <div>
              <p className="text-[12px] text-ink-3 mb-2">{level.academic_level}</p>
              <h2 className="text-[24px] font-semibold tracking-tight leading-tight text-ink">Year {level.year} <span className="font-normal text-ink-3">/</span> Semester {level.semester}</h2>
            </div>
            {terms.length > 1 ? (
              <div className="min-w-32">
                <label htmlFor="academic-level-term" className="block t-caption text-ink-3 mb-1.5">Term</label>
                <PopUpSelect id="academic-level-term" value={term} onChange={setRequestedTerm}
                  options={terms.map((value) => ({ value, label: formatTermCode(value) }))} size="sm" />
              </div>
            ) : term && <div className="rounded-lg border border-line bg-surface px-3 py-2"><span className="t-caption text-ink-3 mr-2">Term</span><span className="text-[13px] text-ink">{term}</span></div>}
          </div>
          {(intakes.length > 0 || commonPeriod) && (
            <div className="mt-4 flex flex-wrap items-center gap-x-5 gap-y-1 t-caption text-ink-3">
              {intakes.length > 0 && <span>Intake <span className="text-ink-2">{intakes.join(', ')}</span></span>}
              {commonPeriod && <span>{commonPeriod}</span>}
            </div>
          )}
        </div>

        <section aria-labelledby="academic-level-courses" className="relative z-0 p-5 sm:p-6">
          <div className="flex items-center justify-between gap-3 mb-4">
            <h3 id="academic-level-courses" className="t-headline text-ink inline-flex items-center gap-2"><BookOpen className="h-4 w-4 text-ink-3" aria-hidden />Courses</h3>
            <span className="t-caption text-ink-3">{level.courses.length} {level.courses.length === 1 ? 'course' : 'courses'}</span>
          </div>
          {level.courses.length ? (
            <ul className="divide-y divide-line">
              {level.courses.map((course) => (
                <li key={course.code} className="flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-4 py-3.5 first:pt-0 last:pb-0">
                  <span className="text-[12px] font-medium text-ink-3 sm:w-24 shrink-0">{course.code}</span>
                  <div className="min-w-0 flex-1">
                    <p className="text-[14px] font-medium text-ink leading-snug" title={course.name}>{courseTitle(course.name)}</p>
                    {level.course_offerings.length > 0 && term && !offeredCourses.has(course.code) && <p className="t-caption text-ink-3 mt-1">Not offered in this term</p>}
                  </div>
                  {course.requirement_type.toLowerCase() !== 'compulsory' && <Badge size="sm" className="capitalize self-start sm:self-center">{course.requirement_type}</Badge>}
                </li>
              ))}
            </ul>
          ) : <p className="t-callout text-ink-3 py-3">No courses assigned to this level.</p>}
        </section>

        <section aria-labelledby="academic-level-groups" className="border-t border-line p-5 sm:p-6">
          <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
            <h3 id="academic-level-groups" className="t-headline text-ink inline-flex items-center gap-2"><Users className="h-4 w-4 text-ink-3" aria-hidden />Academic groups</h3>
            <span className="t-caption text-ink-3">{groups.length} {groups.length === 1 ? 'group' : 'groups'} · {students} students</span>
          </div>
          {groups.length ? (
            <ul className="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-2.5">
              {groups.map((group) => (
                <li key={group.id} className="rounded-lg border border-line bg-surface-2 px-3 py-3 min-w-0">
                  <h4 className="text-[12px] font-medium text-ink break-words">{group.academic_group}</h4>
                  <p className="t-caption text-ink-3 mt-2"><span className="text-[16px] tabular-nums text-ink mr-1">{group.total_students}</span>students</p>
                  {intakes.length > 1 && <p className="t-caption text-ink-3 mt-1">Intake {group.intake_code}</p>}
                  {periods.size > 1 && group.start_date && group.end_date && <p className="t-caption text-ink-3 mt-1">{formatDate(group.start_date)} – {formatDate(group.end_date)}</p>}
                </li>
              ))}
            </ul>
          ) : <p className="t-callout text-ink-3 py-3">No academic groups for this term.</p>}
        </section>
      </Card>
    </div>
  );
};
