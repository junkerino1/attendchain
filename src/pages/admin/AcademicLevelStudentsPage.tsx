import React, { useEffect, useState } from 'react';
import { useParams, useSearchParams } from 'react-router-dom';
import { Alert, Button, Empty, Menu, Select, Table, Tag, Typography } from 'antd';
import { PlusOutlined, ReloadOutlined, TeamOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { StudentDistributionModal } from '../../components/common/StudentDistributionModal';
import { api } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import type { Programme } from '../../services/programmes';
import type { DistributionResult, GroupRoster } from '../../services/studentEnrolment';

export const AcademicLevelStudentsPage: React.FC = () => {
  const { programmeCode = '', academicLevel = '' } = useParams();
  const [params, setParams] = useSearchParams();
  const { user } = useAuth();
  const [programme, setProgramme] = useState<Programme | null>(null);
  const [currentTerm, setCurrentTerm] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [refresh, setRefresh] = useState(0);
  const [roster, setRoster] = useState<GroupRoster | null>(null);
  const [rosterLoading, setRosterLoading] = useState(false);
  const [rosterError, setRosterError] = useState('');
  const [rosterRefresh, setRosterRefresh] = useState(0);
  const [page, setPage] = useState(1);
  const [enrolling, setEnrolling] = useState(false);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError('');
    Promise.all([api.getProgramme(programmeCode, controller.signal), api.catalogue.currentTerm(controller.signal)])
      .then(([selected, current]) => {
        if (controller.signal.aborted) return;
        if (!selected.academic_levels.some((level) => level.academic_level === academicLevel)) {
          throw new Error('This academic level was not found in your programme.');
        }
        setProgramme(selected);
        setCurrentTerm(current);
      })
      .catch((value) => {
        if (!controller.signal.aborted) {
          setError(value instanceof Error ? value.message : 'Could not load academic groups.');
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [programmeCode, academicLevel, user?.email, user?.faculty, refresh]);

  const level =
    programme?.code === programmeCode
      ? programme.academic_levels.find((item) => item.academic_level === academicLevel)
      : undefined;
  const term = currentTerm;
  const groups =
    level?.academic_groups
      .filter((group) => !term || group.term === term)
      .sort((a, b) => a.group_number - b.group_number || a.id - b.id) ?? [];
  const requestedGroup = params.get('group');
  const selectedGroup =
    groups.find((group) => String(group.id) === requestedGroup) ?? (loading && requestedGroup ? undefined : groups[0]);
  const groupId = selectedGroup?.id;

  useEffect(() => {
    if (loading || !level || !term) return;
    const desired = groupId == null ? '' : String(groupId);
    if ((params.get('group') ?? '') !== desired) {
      setParams(desired ? { group: desired } : {}, { replace: true });
    }
  }, [loading, level, term, groupId, params, setParams]);

  useEffect(() => {
    const controller = new AbortController();
    setRoster(null);
    setRosterError('');
    setPage(1);
    if (!groupId) {
      setRosterLoading(false);
      return () => controller.abort();
    }
    setRosterLoading(true);
    api.catalogue
      .groupStudents(groupId, controller.signal)
      .then((value) => {
        if (controller.signal.aborted) return;
        if (term && value.term !== term) {
          throw new Error('The group’s term has changed. Refresh the academic groups.');
        }
        setRoster(value);
      })
      .catch((value) => {
        if (!controller.signal.aborted) {
          setRosterError(value instanceof Error ? value.message : 'Could not load students.');
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setRosterLoading(false);
      });
    return () => controller.abort();
  }, [groupId, term, rosterRefresh, user?.email]);

  const changeGroup = (id: number) => setParams({ group: String(id) });
  const refreshAll = () => {
    setRefresh((value) => value + 1);
    setRosterRefresh((value) => value + 1);
  };
  const saved = (result: DistributionResult) => {
    setLoading(true);
    setRefresh((value) => value + 1);
    setRosterRefresh((value) => value + 1);
    const target = result.groups.find((group) => group.id === groupId) ?? result.groups[0];
    setParams(target ? { group: String(target.id) } : {}, { replace: true });
  };

  const students = roster?.students ?? [];
  const canEnrol = Boolean(level && currentTerm && !loading && !error && user?.role === 'admin');

  return (
    <AppLayout
      heading="Programme"
      breadcrumbs={[
        { label: 'Programme', to: '/admin/programmes' },
        { label: programmeCode, to: `/admin/programmes/${encodeURIComponent(programmeCode)}` },
        { label: academicLevel },
      ]}
    >
      <AcademicSurface>
        <Page
          title={academicLevel}
          width="wide"
          flush
          back={{ to: `/admin/programmes/${encodeURIComponent(programmeCode)}`, label: programme?.name ?? programmeCode }}
          actions={
            <>
              <Button icon={<ReloadOutlined />} loading={loading || rosterLoading} onClick={refreshAll}>
                Refresh
              </Button>
              <Button
                type="primary"
                icon={<PlusOutlined aria-hidden="true" />}
                disabled={!canEnrol}
                onClick={() => setEnrolling(true)}
              >
                Enrol students
              </Button>
            </>
          }
        >
          {loading && !level ? (
            <div className="p-6">
              <LoadingIndicator label="Loading academic groups" />
            </div>
          ) : error ? (
            <div className="p-4 sm:p-6">
              <Alert
                type="error"
                showIcon
                title="Could not load academic groups"
                description={error}
                action={<Button loading={loading} onClick={refreshAll}>Retry</Button>}
                className="!rounded-xl"
              />
            </div>
          ) : (
            level && (
              !groups.length ? (
                <div className="p-6 sm:p-10">
                  <Empty description="No academic groups found.">
                    {canEnrol && (
                      <Button type="primary" icon={<PlusOutlined aria-hidden="true" />} onClick={() => setEnrolling(true)}>
                        Enrol students to create groups
                      </Button>
                    )}
                  </Empty>
                </div>
              ) : (
                <div className="flex flex-col md:flex-row min-h-[calc(100vh-11rem)] bg-surface">
                  <aside className="w-full md:w-[260px] shrink-0 border-b md:border-b-0 md:border-r border-line bg-surface-2/40 flex flex-col">
                      <div className="px-4 py-3.5 border-b border-line flex items-center justify-between gap-2">
                        <Typography.Text strong className="!text-[14px]">
                          Academic groups
                        </Typography.Text>
                        <Tag style={{ margin: 0 }} className="tabular-nums">
                          {groups.length}
                        </Tag>
                      </div>

                      <div className="hidden md:block p-2 flex-1">
                        <Menu
                          aria-label="Academic groups"
                          mode="inline"
                          className="!border-e-0 !bg-transparent"
                          selectedKeys={groupId ? [String(groupId)] : []}
                          onClick={({ key }) => {
                            const group = groups.find((item) => String(item.id) === key);
                            if (group) changeGroup(group.id);
                          }}
                          items={groups.map((group) => ({
                            key: String(group.id),
                            icon: <TeamOutlined />,
                            style: { height: 'auto', lineHeight: 'normal', paddingTop: 10, paddingBottom: 10, marginBottom: 4 },
                            label: (
                              <div className="flex w-full justify-between items-center gap-2">
                                <span className="font-mono font-semibold truncate">{group.academic_group}</span>
                                <Tag className="!m-0 tabular-nums shrink-0">
                                  {roster?.academic_group_id === group.id ? roster.total_students : group.total_students}
                                </Tag>
                              </div>
                            ),
                          }))}
                        />
                      </div>

                      <div className="md:hidden p-4">
                        <label htmlFor="mobile-academic-group" className="sr-only">
                          Academic group
                        </label>
                        <Select
                          id="mobile-academic-group"
                          aria-label="Academic group"
                          size="large"
                          className="w-full"
                          value={groupId}
                          onChange={(id) => {
                            const group = groups.find((item) => item.id === id);
                            if (group) changeGroup(group.id);
                          }}
                          options={groups.map((group) => ({
                            value: group.id,
                            label: group.academic_group,
                          }))}
                        />
                      </div>
                    </aside>

                    <section className="flex-1 min-w-0 flex flex-col">
                      <div aria-live="polite" aria-busy={rosterLoading} className="flex-1">
                        {rosterLoading ? (
                          <LoadingIndicator label="Loading group students" />
                        ) : rosterError ? (
                          <div className="p-5">
                            <Alert
                              type="error"
                              showIcon
                              title="Could not load students"
                              description={rosterError}
                              action={<Button loading={rosterLoading} onClick={() => setRosterRefresh((value) => value + 1)}>Retry</Button>}
                            />
                          </div>
                        ) : (
                          <Table
                            rowKey="student_number"
                            dataSource={students}
                            pagination={
                              students.length > 20
                                ? { current: page, pageSize: 20, showSizeChanger: false, onChange: setPage }
                                : false
                            }
                            locale={{
                              emptyText: (
                                <Empty
                                  image={Empty.PRESENTED_IMAGE_SIMPLE}
                                  description="No students enrolled in this group."
                                />
                              ),
                            }}
                            columns={[
                              {
                                title: '#',
                                width: 64,
                                align: 'center',
                                render: (_, __, index) => (
                                  <Typography.Text type="secondary" className="tabular-nums">
                                    {(page - 1) * 20 + index + 1}
                                  </Typography.Text>
                                ),
                              },
                              {
                                title: 'Student number',
                                dataIndex: 'student_number',
                                width: '36%',
                                render: (number) => (
                                  <Typography.Text strong className="font-mono tabular-nums">
                                    {number}
                                  </Typography.Text>
                                ),
                              },
                              {
                                title: 'Name',
                                dataIndex: 'name',
                                render: (name) =>
                                  name ?? (
                                    <Typography.Text type="secondary" aria-label="Account name not available">
                                      —
                                    </Typography.Text>
                                  ),
                              },
                            ]}
                          />
                        )}
                      </div>
                    </section>
                </div>
              )
            )
          )}
          {enrolling && level && (
            <StudentDistributionModal
              academicLevel={level.academic_level}
              currentTerm={currentTerm}
              onClose={() => setEnrolling(false)}
              onSaved={saved}
              onViewGroup={(id) => {
                setEnrolling(false);
                setParams({ group: String(id) });
              }}
            />
          )}
        </Page>
      </AcademicSurface>
    </AppLayout>
  );
};
