import React, { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Alert, Button, Card, Empty, Input, Table, Tag, Tooltip, Typography } from 'antd';
import type { TableColumnsType } from 'antd';
import { CalendarOutlined, EditOutlined, PlusOutlined, ReloadOutlined, SearchOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import type { VenueRecord } from '../../services/venues';
import { timetableCreatedAt } from '../../services/timetable';

const label = (value: string) => value.replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
const availability = (venue: VenueRecord) => <Tag color={venue.availability_status === 'available' ? 'green' : venue.availability_status === 'unavailable' ? 'gold' : 'default'}>
  {label(venue.availability_status)}
</Tag>;
const closures = (venue: VenueRecord) => <div className="space-y-3">{venue.unavailabilities.map((closure) => <div key={closure.id} className="flex flex-wrap items-center justify-between gap-2">
  <div><Typography.Text strong>{closure.reason || 'Closure'}</Typography.Text>
    <Typography.Text type="secondary" className="block !text-[13px]">{timetableCreatedAt(closure.start_at)} – {timetableCreatedAt(closure.end_at)} (UTC+8)</Typography.Text></div>
  <Tag>{label(closure.status)}</Tag>
</div>)}</div>;

export const VenuesPage: React.FC = () => {
  const { user } = useAuth();
  const navigate = useNavigate();
  const [venues, setVenues] = useState<VenueRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [search, setSearch] = useState('');
  const [refresh, setRefresh] = useState(0);
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true); setError(''); setVenues([]);
    api.getVenueList(controller.signal)
      .then((items) => { if (!controller.signal.aborted) setVenues(items); })
      .catch((err) => { if (!controller.signal.aborted) setError(err instanceof Error ? err.message : 'Could not load venues.'); })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [user?.email, refresh]);
  const actions = (venue: VenueRecord) => <div className="flex justify-end gap-2">
    <Tooltip title="Edit"><Button icon={<EditOutlined />} aria-label={`Edit ${venue.code}`} onClick={() => navigate(`/admin/venues/${venue.id}/edit`)} /></Tooltip>
    <Tooltip title="Closure"><Button icon={<CalendarOutlined />} aria-label={`Closure for ${venue.code}`} onClick={() => navigate(`/admin/venues/${venue.id}/closure`)} /></Tooltip>
  </div>;
  const columns: TableColumnsType<VenueRecord> = [
    { title: 'Venue', dataIndex: 'code', sorter: (a, b) => a.code.localeCompare(b.code), render: (value) => <Typography.Text strong>{value}</Typography.Text> },
    { title: 'Type', dataIndex: 'venue_type', render: label },
    { title: 'Capacity', dataIndex: 'capacity', render: (value) => `${value} seats` },
    { title: 'Access', dataIndex: 'access_type', render: (value) => value === 'all' ? 'Everyone' : label(value) },
    { title: 'Availability', dataIndex: 'availability_status', render: (_, venue) => availability(venue) },
    { title: 'Action', key: 'action', align: 'right', width: 120, render: (_, venue) => actions(venue) },
  ];
  const query = search.trim().toLowerCase();
  const filtered = venues.filter((venue) => `${venue.code} ${venue.venue_type}`.toLowerCase().includes(query));
  return <AppLayout heading="Venues"><AcademicSurface><Page title="Venues" actions={<>
    <Button icon={<ReloadOutlined />} disabled={loading} onClick={() => setRefresh((value) => value + 1)}>Refresh</Button>
    <Button type="primary" icon={<PlusOutlined />} onClick={() => navigate('/admin/venues/new')}>Add venue</Button>
  </>}>
    <div className="course-directory-toolbar p-4"><Input size="large" allowClear prefix={<SearchOutlined className="text-ink-3" />} placeholder="Search venues" aria-label="Search venues" className="w-full sm:!w-80" value={search} onChange={(event) => setSearch(event.target.value)} /></div>
    <div aria-live="polite" aria-busy={loading}>
      {loading ? <LoadingIndicator label="Loading venues" /> : error ? <Alert type="error" showIcon title="Could not load venues" description={error} action={<Button onClick={() => setRefresh((value) => value + 1)}>Retry</Button>} /> : <Card className="course-directory-card" styles={{ body: { padding: 0 } }}>
        <div className="hidden lg:block"><Table<VenueRecord> rowKey="id" columns={columns} dataSource={filtered}
          expandable={{ rowExpandable: (venue) => venue.unavailabilities.length > 0, expandedRowRender: closures }}
          pagination={filtered.length > 10 ? { pageSize: 10, showSizeChanger: false } : false} locale={{ emptyText: <Empty description="No venues found." /> }} /></div>
        <div className="lg:hidden divide-y divide-line">{filtered.length ? filtered.map((venue) => <article key={venue.id} className="p-5 space-y-4">
          <div className="flex justify-between items-center gap-3"><Typography.Text strong>{venue.code}</Typography.Text>{availability(venue)}</div>
          <Typography.Text type="secondary" className="block">{label(venue.venue_type)} · {venue.capacity} seats · {venue.access_type === 'all' ? 'Everyone' : label(venue.access_type)}</Typography.Text>
          {venue.unavailabilities.length > 0 && <details><summary className="cursor-pointer text-[13px] text-ink-2 mb-3">Closures ({venue.unavailabilities.length})</summary>{closures(venue)}</details>}
          <div className="flex justify-between items-center border-t border-line pt-3"><Typography.Text type="secondary">Action</Typography.Text>{actions(venue)}</div>
        </article>) : <div className="py-8"><Empty description="No venues found." /></div>}</div>
      </Card>}
    </div>
  </Page></AcademicSurface></AppLayout>;
};
