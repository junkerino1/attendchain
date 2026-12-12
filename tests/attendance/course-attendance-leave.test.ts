import { describe, expect, it } from 'vitest';
import { summarizeClassAttendance } from '../../src/services/courseAttendance';
import type { AttendanceRecordStaff } from '../../src/services/attendance';

const record = (outcome: string) => ({ course_code: 'TEST', class_code: 'T1', class_type: 'tutorial', outcome, verification_status: 'verified' } as AttendanceRecordStaff);
const summary = (outcomes: string[]) => summarizeClassAttendance(outcomes.map(record), 'TEST', { class_code: 'T1', class_type: 'tutorial' });

describe('attendance percentages exclude approved leave', () => {
  it('keeps the same rate when leave is added to present and absent records', () => {
    expect(summary(['present', 'absent']).rate).toBe(50);
    expect(summary(['present', 'absent', 'excused'])).toMatchObject({ attended: 1, total: 2, excused: 1, rate: 50 });
  });
  it('has no applicable percentage for leave only', () => {
    expect(summary(['excused'])).toMatchObject({ attended: 0, total: 0, excused: 1, pending: 0, rate: null });
  });
  it('still counts late attendance while excluding leave', () => {
    expect(summary(['late', 'excused'])).toMatchObject({ total: 1, attended: 1, rate: 100 });
  });
});

import { buildAttendanceTrend, trendPercentage, type TrendRecord } from '../../src/services/attendanceTrend';

it('excludes leave from daily, weekly and monthly trend denominators', () => {
  const records = ['present', 'absent', 'excused'].map(outcome => ({ session_date: '2026-12-08', outcome,
    official_reportable: true, verification_status: 'verified', demonstration: null } as TrendRecord));
  for (const period of ['day', 'week', 'month'] as const) {
    const [bucket] = buildAttendanceTrend(records, { from: '2026-12-08', to: '2026-12-08' }, period);
    expect(bucket).toMatchObject({ total: 2, attended: 1 });
    expect(trendPercentage(bucket.attended, bucket.total)).toBe(50);
    const [leaveOnly] = buildAttendanceTrend([records[2]], { from: '2026-12-08', to: '2026-12-08' }, period);
    expect(trendPercentage(leaveOnly.attended, leaveOnly.total)).toBeNull();
  }
});