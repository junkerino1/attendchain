import React, { useEffect, useState } from 'react';
import { Alert } from 'antd';
import { ReloadOutlined, SearchOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { EmptyState } from '../../components/common/Primitives';
import { TutorCard } from '../../components/common/TutorCard';
import { TextField } from '../../components/common/Field';
import { TutorEligibilityModal } from '../../components/common/TutorEligibilityModal';
import { useToast } from '../../context/ToastContext';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import type { TutorEligibility } from '../../services/tutorEligibility';

export const TutorEligibilityPage: React.FC = () => {
  const { user } = useAuth();
  const { showToast } = useToast();
  const [editingTutor, setEditingTutor] = useState<TutorEligibility | null>(null);
  const [tutors, setTutors] = useState<TutorEligibility[]>([]);
  const [query, setQuery] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [refresh, setRefresh] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    setEditingTutor(null);
    setLoading(true);
    setError(null);
    setTutors([]);
    api.getTutorEligibility(controller.signal)
      .then((result) => { if (!controller.signal.aborted) setTutors(result); })
      .catch((err) => {
        if (!controller.signal.aborted) setError(err instanceof TypeError ? 'Could not connect to the tutor service. Please try again.' :
          err instanceof Error ? err.message : 'Could not load tutor eligibility. Please try again.');
      })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => { controller.abort(); };
  }, [user?.email, user?.faculty, refresh]);

  const search = query.trim().toLowerCase();
  const matches = tutors.filter((tutor) => [tutor.name, tutor.tutor_number,
    ...tutor.eligible_courses.flatMap((course) => [course.code, course.name])]
    .some((value) => value.toLowerCase().includes(search)));

  return (
    <AppLayout heading="Tutor eligibility">
      <Page title="Tutor" width="wide" description="Browse teaching staff and manage their course eligibility."
        actions={
          <Button variant="outline" size="sm" disabled={loading} onClick={() => setRefresh((value) => value + 1)}>
            <ReloadOutlined spin={loading} aria-hidden />
            <span>Refresh</span>
          </Button>
        }>
        <div aria-live="polite" aria-busy={loading}>
          {loading ? (
            <LoadingIndicator label="Loading tutor eligibility" />
          ) : error ? (
            <Alert
              type="error"
              showIcon
              role="alert"
              title="Could not load tutor eligibility"
              description={error}
              action={
                <Button variant="outline" size="sm" onClick={() => setRefresh((value) => value + 1)}>
                  Retry
                </Button>
              }
              className="!rounded-xl"
            />
          ) : tutors.length === 0 ? (
            <Card padding="p-0">
              <EmptyState
                title="No tutors found"
                message="Teaching staff for your faculty will appear here once assigned."
              />
            </Card>
          ) : (
            <div className="space-y-5">
              <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                <div className="w-full sm:flex-1">
                  <TextField label="Search tutors" placeholder="Tutor name, number or eligible course" type="search"
                    value={query} onChange={(event) => setQuery(event.target.value)}
                    leadingIcon={<SearchOutlined />} />
                </div>
                <p className="t-caption text-ink-3 pb-2 shrink-0" role="status">{matches.length} of {tutors.length} tutors</p>
              </div>
              {matches.length === 0 ? (
                <Card padding="p-0">
                  <EmptyState
                    title="No matching tutors"
                    message="Try another tutor name, number or course."
                    action={<Button variant="ghost" size="sm" onClick={() => setQuery('')}>Clear search</Button>}
                  />
                </Card>
              ) : (
                <ul className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4 sm:gap-5 items-stretch" aria-label="Tutors">
                  {matches.map((tutor) => (
                    <li key={tutor.tutor_number} className="min-w-0">
                      <TutorCard tutor={tutor} onEdit={() => setEditingTutor(tutor)} />
                    </li>
                  ))}
                </ul>
              )}
            </div>
          )}
        </div>
      </Page>
      {editingTutor && <TutorEligibilityModal key={editingTutor.tutor_number} tutor={editingTutor}
        onClose={() => setEditingTutor(null)}
        onSaved={(updated) => {
          setTutors((current) => current.map((tutor) => tutor.tutor_number === updated.tutor_number ? updated : tutor));
          setEditingTutor(null);
          showToast(`Eligibility updated for ${updated.name}.`, 'success');
        }} />}
    </AppLayout>
  );
};
