import React from 'react';
import { Tag } from 'antd';
import type { TimetableResult } from '../../services/timetable';

export const calendarDateLabel = (value: string) => new Intl.DateTimeFormat('en-GB', {
  timeZone: 'UTC', day: 'numeric', month: 'short', year: 'numeric',
}).format(new Date(value + 'T00:00:00Z'));

/** Calendar dates are application dates; do not convert them as UTC instants. */
export function calendarDayLabels(timetable?: TimetableResult): Record<string, string> {
  if (!timetable?.week_start || !timetable.week_end) return {};
  const labels: Record<string, string> = {};
  for (let day = Date.parse(timetable.week_start); day <= Date.parse(timetable.week_end); day += 86_400_000) {
    const date = new Date(day);
    const name = new Intl.DateTimeFormat('en-GB', { timeZone: 'UTC', weekday: 'long' }).format(date);
    const iso = date.toISOString().slice(0, 10);
    const holiday = timetable.holidays.filter((item) => item.date === iso).map((item) => item.reason).join(' · ');
    labels[name] = new Intl.DateTimeFormat('en-GB', { timeZone: 'UTC', day: 'numeric', month: 'short' }).format(date) + (holiday ? ' · ' + holiday : '');
  }
  return labels;
}

export const TimetableCalendarSummary: React.FC<{ timetables: TimetableResult[] }> = ({ timetables }) => {
  const calendar = timetables.find((item) => item.view === 'calendar');
  if (!calendar) return null;
  const holidays = [...new Map(timetables.flatMap((item) => item.holidays).map((holiday) => [holiday.id, holiday])).values()];
  return <div className="space-y-2 text-[13px] text-ink-2" aria-label="Calendar week details">
    <div className="flex flex-wrap items-center gap-2">
      <span className="font-medium text-ink">Week {calendar.week}</span>
      <span>{calendarDateLabel(calendar.week_start!)} – {calendarDateLabel(calendar.week_end!)}</span>
      {calendar.is_preview && <Tag color="blue">Draft preview</Tag>}
    </div>
    {holidays.length > 0 && <ul className="space-y-1" aria-label="Holidays">{holidays.map((holiday) => <li key={holiday.id}>
      <Tag color="gold">Holiday</Tag>{calendarDateLabel(holiday.date)} · {holiday.reason}
    </li>)}</ul>}
  </div>;
};
