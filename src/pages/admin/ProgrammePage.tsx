import React, { useEffect, useState } from 'react';
import { Alert } from 'antd';
import { PlusOutlined, ReloadOutlined, SearchOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { EmptyState } from '../../components/common/Primitives';
import { TextField } from '../../components/common/Field';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { ProgrammeCard } from '../../components/common/ProgrammeCard';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import type { Programme } from '../../services/programmes';

export const ProgrammePage: React.FC = () => {
  const { user } = useAuth();
  const [programmes, setProgrammes] = useState<Programme[]>([]);
  const [query, setQuery] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [refresh, setRefresh] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError(null);
    setProgrammes([]);
    api.getProgrammes(controller.signal)
      .then((result) => { if (!controller.signal.aborted) setProgrammes(result); })
      .catch((err) => {
        if (!controller.signal.aborted) setError(err instanceof TypeError ? 'Could not connect to the programme service. Please try again.' :
          err instanceof Error ? err.message : 'Could not load programmes. Please try again.');
      })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => { controller.abort(); };
  }, [user?.email, user?.faculty, refresh]);

  const search = query.trim().toLowerCase();
  const matches = programmes.filter((programme) => `${programme.code} ${programme.name}`.toLowerCase().includes(search));

  return (
    <AppLayout heading="Programme">
      <Page title="Programme" width="wide" description={`Manage programmes and enrolment for ${user?.faculty ?? 'your faculty'}.`}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="outline" size="sm" disabled={loading} aria-label="Refresh programmes" onClick={() => setRefresh((value) => value + 1)}>
              <ReloadOutlined spin={loading} aria-hidden />
              <span>Refresh</span>
            </Button>
            <Button size="sm" href="/admin/programmes/new">
              <PlusOutlined aria-hidden />
              <span>Add</span>
            </Button>
          </div>
        }>
        <div aria-live="polite" aria-busy={loading}>
          {loading ? <LoadingIndicator label="Loading programmes" /> : error ? (
            <Alert
              type="error"
              showIcon
              role="alert"
              title="Could not load programmes"
              description={error}
              action={
                <Button variant="outline" size="sm" onClick={() => setRefresh((value) => value + 1)}>
                  Retry
                </Button>
              }
              className="!rounded-xl"
            />
          ) : programmes.length === 0 ? (
            <Card padding="p-0">
              <EmptyState
                title="No programmes found"
                message="No programmes found for your faculty."
                action={<Button size="sm" href="/admin/programmes/new">Add programme</Button>}
              />
            </Card>
          ) : (
            <div className="space-y-5">
              <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                <div className="w-full sm:flex-1">
                  <TextField label="Search programmes" type="search" placeholder="Programme code or name" value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    leadingIcon={<SearchOutlined />} />
                </div>
                <p className="t-caption text-ink-3 pb-2 shrink-0" role="status">{matches.length} of {programmes.length} programmes</p>
              </div>
              {matches.length ? (
                <div className="grid grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3 gap-5 items-stretch">
                  {matches.map((programme) => <ProgrammeCard key={programme.id} programme={programme} />)}
                </div>
              ) : (
                <Card padding="p-0">
                  <EmptyState
                    title="No matching programmes"
                    message="Try another programme code or name."
                    action={<Button variant="ghost" size="sm" onClick={() => setQuery('')}>Clear search</Button>}
                  />
                </Card>
              )}
            </div>
          )}
        </div>
      </Page>
    </AppLayout>
  );
};
