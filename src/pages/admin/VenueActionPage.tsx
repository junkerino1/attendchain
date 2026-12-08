import React, { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { Alert, Button } from 'antd';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { ServicesPage } from '../ServicesPage';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import type { VenueRecord } from '../../services/venues';

export const VenueActionPage: React.FC<{ closure?: boolean }> = ({ closure = false }) => {
  const { venueId } = useParams();
  const { user } = useAuth();
  const [venue, setVenue] = useState<VenueRecord | null>(null);
  const [error, setError] = useState('');
  const [retry, setRetry] = useState(0);
  useEffect(() => {
    const controller = new AbortController();
    setVenue(null); setError('');
    api.getVenueList(controller.signal).then((items) => {
      if (controller.signal.aborted) return;
      const selected = items.find((item) => String(item.id) === venueId);
      if (!selected) throw new Error('This venue could not be found.');
      setVenue(selected);
    }).catch((err) => { if (!controller.signal.aborted) setError(err instanceof Error ? err.message : 'Could not load the venue.'); });
    return () => controller.abort();
  }, [venueId, user?.email, retry]);
  const back = { to: '/admin/venues', label: 'Venues' };
  if (!venue) return <AppLayout heading="Venues"><Page title={closure ? 'Closure' : 'Edit venue'} back={back}>
    {error ? <Alert type="error" showIcon title={error} action={<Button onClick={() => setRetry((value) => value + 1)}>Retry</Button>} /> : <LoadingIndicator label="Loading venue" />}
  </Page></AppLayout>;
  const initial: Record<string, string> = {
    'body:id': String(venue.id), 'body:venue_id': String(venue.id),
    'path:id': String(venue.id), 'path:venue_id': String(venue.id),
    'body:code': venue.code, 'body:venue_code': venue.code,
    ...(!closure ? { 'body:venue_type': venue.venue_type, 'body:capacity': String(venue.capacity), 'body:access_type': venue.access_type } : {}),
  };
  return <ServicesPage operation={closure ? 'POST /venue/unavailabilities' : 'PUT /venue'}
    title={`${closure ? 'Closure' : 'Edit venue'} · ${venue.code}`} initial={initial} back={back} />;
};
