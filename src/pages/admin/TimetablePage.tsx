import { formatTermCode } from '../../config/academic';
import React, { useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Alert, Button, Card, Empty, Select, Table, Typography } from 'antd';
import type { TableColumnsType } from 'antd';
import { EyeOutlined, PlusOutlined, ReloadOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { TimetableStatusModal, TimetableStateTag, TIMETABLE_STATES } from '../../components/common/TimetableStatusModal';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import { api } from '../../services/api';
import { timetableCreatedAt, type TimetableState, type TimetableVersion } from '../../services/timetable';

export const TimetablePage: React.FC = () => {
  const navigate = useNavigate();
  const [params, setParams] = useSearchParams();
  const { user } = useAuth();
  const { showToast } = useToast();
  const term = params.get('term') ?? '';
  const state = TIMETABLE_STATES.some((item) => item.value === params.get('state')) ? params.get('state') as TimetableState : undefined;
  const [versions, setVersions] = useState<TimetableVersion[]>([]);
  const [terms, setTerms] = useState<string[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [refresh, setRefresh] = useState(0);
  const [editing, setEditing] = useState<TimetableVersion | null>(null);
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true); setError(''); setVersions([]); setEditing(null);
    api.getTimetableVersions({ term, state }, controller.signal)
      .then((items) => { if (!controller.signal.aborted) {
        setVersions(items); setTerms((previous) => [...new Set([...previous, ...items.map((item) => item.term)])].sort().reverse());
      } })
      .catch((err) => { if (!controller.signal.aborted) setError(err instanceof Error ? err.message : 'Could not load timetable versions.'); })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [term, state, refresh, user?.email]);
  const filter = (key: string, value?: string) => {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value); else next.delete(key);
    setParams(next);
  };
  const actions = (item: TimetableVersion) => <div className="flex flex-wrap gap-2">
    <Button icon={<EyeOutlined />} aria-label={`View version ${item.version}`} onClick={() => navigate(`/admin/timetable/${item.id}`)}>View</Button>
    <Button aria-label={`Change status for version ${item.version}`} onClick={() => setEditing(item)}>Change status</Button>
  </div>;
  const columns: TableColumnsType<TimetableVersion> = [
    { title: 'Term', dataIndex: 'term', render: (value) => <Typography.Text strong>{value}</Typography.Text> },
    { title: 'Version', dataIndex: 'version', render: (value) => `Version ${value}` },
    { title: 'Status', dataIndex: 'state', render: (value) => <TimetableStateTag state={value} /> },
    { title: 'Created At', dataIndex: 'created_at', render: timetableCreatedAt },
    { title: 'Actions', key: 'actions', width: 260, render: (_, item) => actions(item) },
  ];
  const termOptions = [...new Set([...terms, ...(term ? [term] : [])])].map((value) => ({ value, label: value }));
  return <AppLayout heading="Timetable"><AcademicSurface>
    <Page title="Timetable" actions={<>
      <Button icon={<ReloadOutlined />} loading={loading} onClick={() => setRefresh((value) => value + 1)}>Refresh</Button>
      <Button type="primary" icon={<PlusOutlined />} onClick={() => navigate('/admin/timetable/new')}>Generate draft</Button>
    </>}>
      <div className="course-directory-toolbar flex flex-wrap gap-3 p-4">
        <Select aria-label="Filter timetable term" allowClear showSearch optionFilterProp="label" placeholder="All terms" size="large"
          className="w-full sm:w-52" value={term || undefined} options={termOptions} onChange={(value) => filter('term', value)} />
        <Select aria-label="Filter timetable status" allowClear placeholder="All statuses" size="large" className="w-full sm:w-52"
          value={state} options={TIMETABLE_STATES} onChange={(value) => filter('state', value)} />
      </div>
      <div aria-live="polite" aria-busy={loading}>
        {loading ? <LoadingIndicator label="Loading timetable versions" /> : error ? <Alert type="error" showIcon title="Could not load timetables" description={error}
          action={<Button loading={loading} onClick={() => setRefresh((value) => value + 1)}>Retry</Button>} /> : <Card className="course-directory-card" styles={{ body: { padding: 0 } }}>
          <div className="hidden lg:block"><Table<TimetableVersion> rowKey="id" columns={columns} dataSource={versions}
            pagination={versions.length > 10 ? { pageSize: 10, showSizeChanger: false } : false} locale={{ emptyText: <Empty description="No timetable versions found." /> }} /></div>
          <div className="lg:hidden divide-y divide-line">{versions.length ? versions.map((item) => <article key={item.id} className="p-5 space-y-4">
            <div className="flex justify-between gap-3"><Typography.Text strong>Term {formatTermCode(item.term)} · Version {item.version}</Typography.Text><TimetableStateTag state={item.state} /></div>
            <Typography.Text type="secondary" className="block text-[13px]">{timetableCreatedAt(item.created_at)} (UTC+8)</Typography.Text>
            <div><Typography.Text type="secondary" className="block !text-[12px] mb-2">Actions</Typography.Text>{actions(item)}</div>
          </article>) : <div className="py-8"><Empty description="No timetable versions found." /></div>}</div>
        </Card>}
      </div>
    </Page>
    {editing && <TimetableStatusModal key={editing.id} timetable={editing} onClose={() => setEditing(null)} onSaved={() => {
      setEditing(null); showToast('Timetable status updated.', 'success'); setRefresh((value) => value + 1);
    }} />}
  </AcademicSurface></AppLayout>;
};
