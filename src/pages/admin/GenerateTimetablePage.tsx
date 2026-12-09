import React, { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Alert, Button, Card, Form, Result, Select, Typography } from 'antd';
import { CalendarOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import { prepareDraftInput, type TimetableDraftResult } from '../../services/timetableOptions';

export const GenerateTimetablePage: React.FC = () => {
  const navigate = useNavigate();
  const { user } = useAuth();
  const [terms, setTerms] = useState<string[]>([]);
  const [levels, setLevels] = useState<string[]>([]);
  const [term, setTerm] = useState('');
  const [level, setLevel] = useState('');
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [error, setError] = useState('');
  const [retry, setRetry] = useState(0);
  const [saving, setSaving] = useState(false);
  const [result, setResult] = useState<TimetableDraftResult | null>(null);
  const generation = useRef<AbortController | null>(null);
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true); setLoadError(''); setResult(null); setError(''); setLevel('');
    Promise.all([api.getTermCodes(controller.signal), api.getAcademicLevels(controller.signal), api.catalogue.currentTerm(controller.signal)])
      .then(([termCodes, academicLevels, currentTerm]) => {
        if (controller.signal.aborted) return;
        setTerms(termCodes); setLevels(academicLevels);
        setTerm(termCodes.includes(currentTerm) ? currentTerm : termCodes[0] ?? '');
      })
      .catch((err) => { if (!controller.signal.aborted) setLoadError(err instanceof Error ? err.message : 'Could not load timetable options.'); })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => { controller.abort(); generation.current?.abort(); };
  }, [user?.email, user?.faculty, retry]);
  const generate = async () => {
    if (saving) return;
    setError(''); setResult(null);
    const controller = new AbortController();
    generation.current = controller;
    try {
      const input = prepareDraftInput(term, level, terms, levels);
      setSaving(true);
      const draft = await api.generateTimetableDraft(input, controller.signal);
      if (!controller.signal.aborted) setResult(draft);
    } catch (err) {
      if (!controller.signal.aborted) setError(err instanceof Error ? err.message : 'Could not generate the draft.');
    } finally { if (!controller.signal.aborted) setSaving(false); }
  };
  return <AppLayout heading="Generate timetable"><AcademicSurface>
    <Page title="Generate timetable draft" back={{ to: '/admin/timetable', label: 'Timetable' }}>
      {loading ? <LoadingIndicator label="Loading timetable options" /> : loadError ? (
        <Alert type="error" showIcon title="Could not load options" description={loadError}
          action={<Button onClick={() => setRetry((value) => value + 1)}>Try again</Button>} />
      ) : <Card className="course-directory-card" title={<span><CalendarOutlined className="mr-2 text-brand" />Draft settings</span>}>
        <Form layout="vertical" onFinish={generate} requiredMark={false}>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-x-6">
            <Form.Item label={<label htmlFor="draft-term">Term</label>}>
              <Select id="draft-term" aria-label="Term" showSearch optionFilterProp="label" size="large" value={term || undefined}
                disabled={saving || !terms.length} placeholder="Select a term" onChange={(value) => { setTerm(value); setResult(null); }}
                options={terms.map((value) => ({ value, label: value }))} />
            </Form.Item>
            <Form.Item label={<label htmlFor="draft-level">Academic level</label>}>
              <Select id="draft-level" aria-label="Academic level" showSearch optionFilterProp="label" size="large" value={level}
                disabled={saving} onChange={(value) => { setLevel(value); setResult(null); }}
                options={[{ value: '', label: 'All academic levels' }, ...levels.map((value) => ({ value, label: value }))]} />
            </Form.Item>
          </div>
          {!terms.length && <Alert type="info" showIcon title="No terms available" description="Add an academic term before generating a draft." className="!mb-5" />}
          <div className="flex flex-wrap items-center justify-between gap-4 border-t border-line pt-5">
            <Typography.Text type="secondary">The generated timetable is saved as a draft.</Typography.Text>
            <Button type="primary" htmlType="submit" size="large" loading={saving} disabled={!term}>Generate draft</Button>
          </div>
        </Form>
      </Card>}
      {saving && <LoadingIndicator label="Generating timetable draft" />}
      {error && <Alert type="error" showIcon title="Draft could not be generated" description={error} />}
      {result && <Card className="course-directory-card"><Result status="success" title={`Draft version ${result.version} generated`}
        subTitle={`Term ${term}${level ? ` · ${level}` : ''}`}
        extra={<Button type="primary" onClick={() => navigate(`/admin/timetable/${result.draft_id}`)}>View draft timetable</Button>} /></Card>}
    </Page>
  </AcademicSurface></AppLayout>;
};
