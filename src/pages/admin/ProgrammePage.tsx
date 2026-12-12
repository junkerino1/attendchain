import React, { useEffect, useState } from 'react';
import { Alert, Button, Empty, Input } from 'antd';
import { PlusOutlined, ReloadOutlined, SearchOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { ProgrammeCard } from '../../components/common/ProgrammeCard';
import { AddProgrammeModal } from '../../components/common/AddProgrammeModal';
import { PopUpSelect } from '../../components/common/PopUpSelect';
import { api } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import type { Programme } from '../../services/programmes';

const programmeStudents = (programme: Programme) =>
  programme.total_students ??
  (programme.cohorts.length > 0
    ? programme.cohorts.reduce((sum, cohort) => sum + cohort.total_students, 0)
    : programme.academic_levels.reduce(
        (sum, level) => sum + level.academic_groups.reduce((groupSum, group) => groupSum + group.total_students, 0),
        0,
      ));

const programmeGroups = (programme: Programme) =>
  programme.total_groups ??
  programme.academic_levels.reduce((sum, level) => sum + level.academic_groups.length, 0);

export const ProgrammePage: React.FC = () => {
  const { user } = useAuth();
  const { showToast } = useToast();
  const [programmes, setProgrammes] = useState<Programme[]>([]);
  const [search, setSearch] = useState('');
  const [sort, setSort] = useState('code');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [refresh, setRefresh] = useState(0);
  const [adding, setAdding] = useState(false);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError('');
    setProgrammes([]);
    api.getProgrammes(controller.signal)
      .then((value) => { if (!controller.signal.aborted) setProgrammes(value); })
      .catch((value) => { if (!controller.signal.aborted) setError(value instanceof Error ? value.message : 'Could not load programmes.'); })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [user?.email, user?.faculty, refresh]);

  const query = search.trim().toLowerCase();
  const matches = programmes
    .filter((programme) => `${programme.code} ${programme.name}`.toLowerCase().includes(query))
    .sort((a, b) =>
      sort === 'name'
        ? a.name.localeCompare(b.name)
        : sort === 'groups'
          ? programmeGroups(b) - programmeGroups(a) || a.code.localeCompare(b.code)
          : sort === 'students'
            ? programmeStudents(b) - programmeStudents(a) || a.code.localeCompare(b.code)
            : a.code.localeCompare(b.code),
    );

  return (
    <AppLayout heading="Programme">
      <AcademicSurface>
        <Page
          title="Programme"
          width="wide"
          actions={
            <div className="flex flex-wrap items-center gap-2">
              <Button icon={<ReloadOutlined />} loading={loading} onClick={() => setRefresh((value) => value + 1)}>
                Refresh
              </Button>
              <Button type="primary" icon={<PlusOutlined aria-hidden="true" />} onClick={() => setAdding(true)}>
                Add programme
              </Button>
            </div>
          }
        >
          <div aria-live="polite" aria-busy={loading}>
            {loading ? (
              <LoadingIndicator label="Loading programmes" />
            ) : error ? (
              <Alert
                type="error"
                showIcon
                role="alert"
                title="Could not load programmes"
                description={error}
                action={<Button loading={loading} onClick={() => setRefresh((value) => value + 1)}>Retry</Button>}
                className="!rounded-xl"
              />
            ) : programmes.length === 0 ? (
              <div className="course-directory-empty">
                <Empty description="No programmes available.">
                  <Button type="primary" icon={<PlusOutlined aria-hidden="true" />} onClick={() => setAdding(true)}>
                    Add programme
                  </Button>
                </Empty>
              </div>
            ) : (
              <div className="space-y-6">
                <div className="course-directory-toolbar flex flex-wrap items-center gap-3 p-4">
                  <Input
                    size="large"
                    allowClear
                    prefix={<SearchOutlined className="text-ink-3" />}
                    aria-label="Search programmes"
                    placeholder="Programme code or name"
                    className="!w-full sm:!w-auto sm:flex-1 sm:min-w-[220px]"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                  />
                  <PopUpSelect
                    ariaLabel="Sort programmes"
                    value={sort}
                    onChange={setSort}
                    className="w-full sm:w-48"
                    options={[
                      { value: 'code', label: 'Sort by code' },
                      { value: 'name', label: 'Sort by name' },
                      { value: 'students', label: 'Most students' },
                      { value: 'groups', label: 'Most groups' },
                    ]}
                  />
                </div>

                {matches.length === 0 ? (
                  <div className="course-directory-empty">
                    <Empty description="No matching programmes. Try another code or name.">
                      <Button onClick={() => setSearch('')}>Clear search</Button>
                    </Empty>
                  </div>
                ) : (
                  <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5 items-stretch" aria-label="Programmes">
                    {matches.map((programme) => (
                      <ProgrammeCard key={programme.id} programme={programme} />
                    ))}
                  </div>
                )}
              </div>
            )}
          </div>
        </Page>
        {adding && (
          <AddProgrammeModal
            onClose={() => setAdding(false)}
            onCreated={(_, message) => {
              setAdding(false);
              showToast(message, 'success');
              setRefresh((value) => value + 1);
            }}
          />
        )}
      </AcademicSurface>
    </AppLayout>
  );
};
