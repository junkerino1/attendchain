import { useNavigate } from 'react-router-dom';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import React, { useEffect, useState } from 'react';
import { useParams, useSearchParams } from 'react-router-dom';
import { PlusOutlined, ReloadOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Button } from 'antd';
import { Card } from '../../components/common/Card';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { ProgrammeDetails } from '../../components/common/ProgrammeDetails';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import type { Programme } from '../../services/programmes';

export const ProgrammeDetailsPage: React.FC = () => {
  const { programmeCode = '' } = useParams<{ programmeCode: string }>();
  const [params] = useSearchParams();
  const initialLevel = params.has('year') && params.has('semester')
    ? { year: Number(params.get('year')), semester: Number(params.get('semester')), term: params.get('term') ?? '' } : undefined;
  const navigate = useNavigate();
  const { user } = useAuth();
  const [programme, setProgramme] = useState<Programme | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [refresh, setRefresh] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError(null);
    setProgramme(null);
    api.getProgrammes(controller.signal)
      .then((result) => {
        if (controller.signal.aborted) return;
        const selected = result.find((item) => item.code.toUpperCase() === programmeCode.toUpperCase());
        if (!selected) throw new Error('This programme was not found in your faculty.');
        setProgramme(selected);
      })
      .catch((err) => {
        if (!controller.signal.aborted) setError(err instanceof TypeError ? 'Could not connect to the programme service. Please try again.' :
          err instanceof Error ? err.message : 'Could not load programme details. Please try again.');
      })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => { controller.abort(); };
  }, [programmeCode, user?.email, user?.faculty, refresh]);

  return (
    <AppLayout heading="Programme details">
      <AcademicSurface>
      <Page title={programme?.name ?? programmeCode}
        back={{ to: '/admin/programmes', label: 'Programme' }} width="wide"
        actions={<><Button disabled={loading} onClick={() => setRefresh((value) => value + 1)}>
          <ReloadOutlined spin={loading} />Refresh
        </Button>
          {programme && <Button type="primary" onClick={() => navigate(`/admin/programmes/${encodeURIComponent(programme.code)}/academic-level/new`)}>
            <PlusOutlined />Add academic level
          </Button>}
        </>}>
        <div aria-live="polite" aria-busy={loading}>
          {loading ? <LoadingIndicator label="Loading programme details" /> : error ? (
            <Card><p className="t-body text-ink-2" role="alert">{error}</p></Card>
          ) : programme && <ProgrammeDetails key={`${programme.id}-${initialLevel?.year}-${initialLevel?.semester}-${initialLevel?.term}`} programme={programme} initialLevel={initialLevel} />}
        </div>
      </Page>
      </AcademicSurface>
    </AppLayout>
  );
};
