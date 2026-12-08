import { useNavigate } from 'react-router-dom';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import React, { useEffect, useState } from 'react';
import { Alert } from 'antd';
import { PlusOutlined, ReloadOutlined, SearchOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from 'antd';
import { EmptyState } from '../../components/common/Primitives';
import { Input } from 'antd';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { ProgrammeCard } from '../../components/common/ProgrammeCard';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import type { Programme } from '../../services/programmes';

export const ProgrammePage: React.FC = () => {
  const navigate = useNavigate();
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
      <AcademicSurface>
      <Page title="Programme" width="wide"
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Button disabled={loading} aria-label="Refresh programmes" onClick={() => setRefresh((value) => value + 1)}>
              <ReloadOutlined spin={loading} aria-hidden />
              <span>Refresh</span>
            </Button>
            <Button type="primary" onClick={() => navigate('/admin/programmes/new')}>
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
                <Button onClick={() => setRefresh((value) => value + 1)}>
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
                action={<Button type="primary" onClick={() => navigate('/admin/programmes/new')}>Add programme</Button>}
              />
            </Card>
          ) : (
            <div className="space-y-5">
              <div className="course-directory-toolbar flex flex-wrap items-center gap-3 p-4">
                <div className="w-full">
                  <Input size="large" allowClear aria-label="Search programmes" type="search" placeholder="Programme code or name" value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    prefix={<SearchOutlined className="text-ink-3" />} />
                </div>

              </div>
              {matches.length ? (
                <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5 items-stretch">
                  {matches.map((programme) => <ProgrammeCard key={programme.id} programme={programme} />)}
                </div>
              ) : (
                <Card padding="p-0">
                  <EmptyState
                    title="No matching programmes"
                    message="Try another programme code or name."
                    action={<Button type="text" onClick={() => setQuery('')}>Clear search</Button>}
                  />
                </Card>
              )}
            </div>
          )}
        </div>
      </Page>
      </AcademicSurface>
    </AppLayout>
  );
};
