import type { Session } from '../../services/attendance';
import React, { useState, useEffect } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { StatCard } from '../../components/common/StatCard';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { Code, LinkRow } from '../../components/common/Primitives';
import { api } from '../../services/api';
import { INITIAL_TIMETABLE_SLOTS } from '../../data/mockData';
import { TimetableSlot } from '../../types';

export const TutorDashboard: React.FC = () => {
  const [session, setSession] = useState<Session | null>(null);
  const [slots, setSlots] = useState<TimetableSlot[]>(() =>
    INITIAL_TIMETABLE_SLOTS.filter((s) => s.tutor === 'Dr. Ooi Jun Kang')
  );

  useEffect(() => {
    api.attendance.sessions({ per_page: 1, direction: 'desc' }).then(data => setSession(data.sessions[0] ?? null)).catch(() => setSession(null));
    api.getTimetable().then(allSlots => {
      if (Array.isArray(allSlots)) {
        setSlots(allSlots.filter((s) => s.tutor === 'Dr. Ooi Jun Kang'));
      }
    });
  }, []);

  const counts = session?.attendance_counts;

  return (
    <AppLayout heading="Dr. Ooi Jun Kang">
      <Page
        title="Overview"
        description="Attendance from the latest assigned session."
        actions={
          <Button variant="primary" size="sm" href="/tutor/session">
            Display check-in code
          </Button>
        }
      >
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <StatCard
            label="Recorded attendance"
            value={counts ? `${counts.present + counts.late} / ${counts.total}` : 'Not recorded'}
            change={null}
            trend="up"
            hint={session ? `${session.course_code} · ${session.class_code}` : 'No recorded session selected'}
            to="/tutor/session/roster"
          >
          </StatCard>

          <StatCard
            label="Absent in session"
            value={counts?.absent ?? '—'}
            change={counts && counts.absent > 0 ? 'Recorded absence' : null}
            trend={counts && counts.absent > 0 ? 'down' : 'neutral'}
            hint="Click to open live roster"
            to="/tutor/session/roster"
          />

          <StatCard
            label="Weekly teaching load"
            value={`${slots.length} classes`}
            hint="12 contact hours across FOCS"
            to="/tutor/timetable"
          />
        </div>

        <Card
          title="Assigned classes this week"
          subtitle="Lectures and practicals for Dr. Ooi Jun Kang"
          padding="p-0"
          footer={
            <div className="flex items-center justify-between t-callout">
              <span className="text-ink-2">Need to reschedule a session?</span>
              <Button variant="ghost" size="sm" href="/tutor/replacements/new">
                Propose replacement →
              </Button>
            </div>
          }
        >
          <div className="overflow-x-auto">
            <table className="data-table">
              <thead>
                <tr>
                  <th>Day & time</th>
                  <th>Module</th>
                  <th>Type</th>
                  <th>Group</th>
                  <th>Venue</th>
                  <th className="text-right">Status</th>
                </tr>
              </thead>
              <tbody>
                {slots.map((s) => (
                  <tr key={s.id}>
                    <td>
                      <div className="font-medium text-ink">{s.day}</div>
                      <Code className="text-ink-2">
                        {s.start_time} – {s.end_time}
                      </Code>
                    </td>
                    <td>
                      <Code className="font-medium text-ink">{s.course_code}</Code>
                      <div className="t-callout text-ink-2">{s.course_name}</div>
                    </td>
                    <td className="text-ink-2">{s.type}</td>
                    <td>
                      <Code className="text-ink-2">{s.group}</Code>
                    </td>
                    <td>
                      <Code className="font-medium text-ink">{s.venue}</Code>
                    </td>
                    <td className="text-right">
                      <Badge variant={s.status === 'Active Today' ? 'success' : 'neutral'}>
                        {s.status}
                      </Badge>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>

        <Card title="Quick actions" padding="p-0">
          <LinkRow
            to="/tutor/session"
            title="Project classroom check-in QR code"
            detail="Rotates every 30 seconds for students inside the venue"
          />
          <LinkRow
            to="/tutor/session/roster"
            title="Review or override student attendance"
            detail="Record manual verification with an audit reason"
          />
          <LinkRow
            to="/tutor/analytics/at-risk"
            title="Students below the 80% threshold"
            detail="Check which students in your groups are at risk of debarment"
          />
        </Card>
      </Page>
    </AppLayout>
  );
};
