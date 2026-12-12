import { useEffect, useState } from 'react';
import { Alert } from 'antd';
import { AppLayout } from '../components/layout/AppLayout';
import { Page } from '../components/layout/Page';
import { Card } from '../components/common/Card';
import { Button } from '../components/common/Button';
import { LinkRow } from '../components/common/Primitives';
import { StatCard } from '../components/common/StatCard';
import { useAuth } from '../context/AuthContext';
import { api } from '../services/api';

export function PortalOverview() {
  const { user } = useAuth();
  const student = user?.role === 'student';
  const root = student ? '/student' : '/tutor';
  const [counts, setCounts] = useState<{ pending: number; unread: number }>();
  const [error, setError] = useState('');
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    let active = true;
    setError('');
    setCounts(undefined);
    Promise.all([student ? api.getLeaves() : api.getReplacements(), api.getNotifications()])
      .then(([requests, notes]) => {
        if (active) {
          setCounts({
            pending: requests.filter((r) => r.status.startsWith('Pending')).length,
            unread: notes.filter((n) => !n.is_read).length,
          });
        }
      })
      .catch((e) => {
        if (active) setError(e instanceof Error ? e.message : 'Unable to load your overview.');
      });
    return () => {
      active = false;
    };
  }, [student, user?.id, attempt]);

  return (
    <AppLayout heading="Overview">
      <Page
        title={user?.name || 'Overview'}
        actions={
          <Button size="sm" href={root + '/timetable'}>
            View timetable
          </Button>
        }
      >
        {error ? (
          <Alert
            type="error"
            showIcon
            role="alert"
            title="Unable to load overview"
            description={error}
            action={
              <Button variant="outline" size="sm" onClick={() => setAttempt((n) => n + 1)}>
                Retry
              </Button>
            }
            className="!rounded-xl"
          />
        ) : !counts ? (
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4" role="status" aria-live="polite" aria-label="Loading your overview">
            <StatCard
              label={student ? 'Pending leave applications' : 'Pending replacement requests'}
              value="—"
              loading
            />
            <StatCard label="Unread in recent notifications" value="—" loading />
          </div>
        ) : (
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <StatCard
              label={student ? 'Pending leave applications' : 'Pending replacement requests'}
              value={String(counts.pending)}
              to={root + (student ? '/leave' : '/replacements')}
            />
            <StatCard label="Unread in recent notifications" value={String(counts.unread)} to="/notifications" />
          </div>
        )}
        <Card title="My workspace" padding="p-0">
          <LinkRow
            to={student ? '/student/leave/new' : '/tutor/replacements/new'}
            title={student ? 'Apply for leave' : 'Request a replacement class'}
            detail={
              student
                ? 'Submit a medical certificate, compassionate claim, or event exemption'
                : 'Propose a replacement slot for an assigned class session'
            }
          />
          <LinkRow
            to={student ? '/student/parent' : '/tutor/analytics'}
            title={student ? 'Parent access' : 'Class analytics'}
            detail={
              student
                ? 'Manage linked parents and single-use invitation codes'
                : 'Review attendance trends across your assigned classes'
            }
          />
          <LinkRow
            to="/account"
            title="My account"
            detail="View your account details"
          />
        </Card>
      </Page>
    </AppLayout>
  );
}

export function UnavailablePage({ title, message }: { title: string; message: string }) {
  return (
    <AppLayout heading={title}>
      <Page title={title} width="narrow">
        <Alert
          type="warning"
          showIcon
          title="Not available"
          description={message}
          className="!rounded-xl"
        />
      </Page>
    </AppLayout>
  );
}
