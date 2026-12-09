import React, { useState, useEffect } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { StatCard } from '../../components/common/StatCard';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { AttendanceSummary } from '../../components/attendance/AttendanceSummary';
import { Code, LinkRow } from '../../components/common/Primitives';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import { Student, Course } from '../../types';

export const StudentDashboard: React.FC = () => {
  const { user } = useAuth();
  const [loadError, setLoadError] = useState<string | null>(null);
  const [student, setStudent] = useState<Student | null>(null);
  const [courses, setCourses] = useState<Course[]>([]);

  useEffect(() => {
    let alive = true;
    Promise.all([api.getStudents(), api.getCourses()])
      .then(([allStudents, allCourses]) => {
        if (!alive) return;
        if (!Array.isArray(allStudents) || !allStudents[0] || !Array.isArray(allCourses)) {
          throw new Error('Overview data is unavailable.');
        }
        setStudent(allStudents[0]);
        setCourses(allCourses);
      })
      .catch(() => {
        if (alive) setLoadError('The overview is unavailable. You can still open your timetable from the menu.');
      });
    return () => { alive = false; };
  }, []);

  if (!student) return (
    <AppLayout heading="Student overview">
      <Page title="Overview" description={`Welcome, ${user?.name ?? 'student'}.`}
        actions={<Button href="/student/timetable">View my timetable</Button>}>
        {loadError ? (
          <Card><p className="t-body text-ink-2" role="alert">{loadError}</p></Card>
        ) : <LoadingIndicator label="Loading your overview" />}
      </Page>
    </AppLayout>
  );


  return (
    <AppLayout heading={`${user?.name ?? student.name} · ${user?.id_number ?? student.id}`}>
      <Page
        title="Overview"
        description={`${student.programme} · ${student.year_sem}`}
        actions={
          <Button variant="primary" size="sm" href="/student/check-in">
            Check in to class
          </Button>
        }
      >
        <p className="t-caption text-ink-2">Overview figures are demo data. Your timetable uses your signed-in account.</p>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <StatCard label="My attendance" value="View records" hint="Actual attendance and verification" to="/student/attendance" />

          <StatCard
            label="Leave balance"
            value={`${student.leave_balance} days`}
            hint="Medical & personal exemption quota"
            to="/student/leave"
          />

          <StatCard
            label="Parent access"
            value={student.parent_linked ? 'Linked' : 'Not linked'}
            hint={student.parent_name || 'Invite a parent or guardian'}
            to="/student/parent"
          />
        </div>

        <Card
          title="Registered modules"
          subtitle="Course information"
          padding="p-0"
          footer={
            <div className="flex items-center justify-between t-callout">
              <span className="text-ink-2">17 credit hours registered</span>
              <Button variant="ghost" size="sm" href="/student/attendance">
                Full subject register →
              </Button>
            </div>
          }
        >
          <div className="overflow-x-auto">
            <table className="data-table">
              <thead>
                <tr>
                  <th>Module</th>
                  <th>Tutor</th>
                </tr>
              </thead>
              <tbody>
                {courses.map((c) => (
                  <tr key={c.code}>
                    <td>
                      <Code className="font-medium text-ink">{c.code}</Code>
                      <div className="t-callout text-ink-2">{c.name}</div>
                    </td>
                    <td className="text-ink-2">{c.tutor}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>

        <AttendanceSummary student />

        <Card title="Quick actions" padding="p-0">
          <LinkRow
            to="/student/check-in"
            title="Check in to an active lecture or practical"
            detail="Scan the live classroom QR code with your mobile phone"
          />
          <LinkRow
            to="/student/leave/new"
            title="Submit a medical certificate or leave request"
            detail="Exemption claims approved by FOCS do not count against your 80% threshold"
          />
          <LinkRow
            to="/student/attendance?tab=history"
            title="View attendance references"
            detail="Actual recording, verification and attendance history"
          />
        </Card>
      </Page>
    </AppLayout>
  );
};
