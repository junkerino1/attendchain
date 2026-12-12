import { formatTermCode } from '../../config/academic';
import { Card } from '../../components/common/Card';
import { Code, EmptyState } from '../../components/common/Primitives';
import type { ParentStudentOverview } from '../../types';

const dayNames = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

export function ParentWeeklyTimetable({ studentName, slots }: {
  studentName: string;
  slots: ParentStudentOverview['weekly_timetable'];
}) {
  return (
  <Card
    title="Weekly class timetable"
    subtitle={`Published schedule for ${studentName}`}
    padding="p-0"
  >
    {slots.length === 0 ? (
      <EmptyState
        title="No timetable slots"
        message="No published weekly classes are assigned to this student yet."
      />
    ) : (
      <>
        <div className="md:hidden divide-y divide-line">
          {slots.map((slot) => {
            return (
              <div key={slot.slot_id} className="p-4 space-y-1.5">
                <div className="flex items-center justify-between gap-2">
                  <span className="font-medium text-ink">{dayNames[slot.day_of_week] ?? `Day ${slot.day_of_week}`}</span>
                  <Code className="text-[12px] text-ink-2 tabular-nums">
                    {slot.start_time.slice(0, 5)} – {slot.end_time.slice(0, 5)}
                  </Code>
                </div>
                <div>
                  <Code className="font-medium text-ink">{slot.course_code}</Code>{' '}
                  <span className="t-callout text-ink-2">{slot.course_name}</span>
                </div>
                <div className="flex flex-wrap gap-x-3 gap-y-1 t-caption text-ink-2">
                  <span>
                    <Code className="text-[12px]">{slot.class_code}</Code> ({slot.class_type})
                  </span>
                  <span>
                    Venue: <Code className="text-[12px] text-ink">{slot.venue_code}</Code>
                  </span>
                  <span>{slot.teacher_name || 'TBA'}</span>
                  {slot.academic_term_code && <span>Term {formatTermCode(slot.academic_term_code)}</span>}
                </div>
              </div>
            );
          })}
        </div>

        <div className="hidden md:block overflow-x-auto">
          <table className="data-table">
            <thead>
              <tr>
                <th>Day & time</th>
                <th>Module</th>
                <th>Class</th>
                <th>Venue</th>
                <th className="text-right">Tutor</th>
              </tr>
            </thead>
            <tbody>
              {slots.map((slot) => {
                return (
                  <tr key={slot.slot_id}>
                    <td>
                      <div className="font-medium text-ink">{dayNames[slot.day_of_week] ?? `Day ${slot.day_of_week}`}</div>
                      <Code className="text-ink-2 tabular-nums">
                        {slot.start_time.slice(0, 5)} – {slot.end_time.slice(0, 5)}
                      </Code>
                    </td>
                    <td>
                      <Code className="font-medium text-ink">{slot.course_code}</Code>
                      <div className="t-caption text-ink-2">{slot.course_name}</div>
                      {slot.academic_term_code && <div className="t-caption text-ink-2">Term {formatTermCode(slot.academic_term_code)}</div>}
                    </td>
                    <td className="text-ink-2">
                      <Code className="text-ink-2">{slot.class_code}</Code> ({slot.class_type})
                    </td>
                    <td>
                      <Code className="text-ink">{slot.venue_code}</Code>
                    </td>
                    <td className="text-right text-ink-2">{slot.teacher_name || 'TBA'}</td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </>
    )}
  </Card>
  );
}
