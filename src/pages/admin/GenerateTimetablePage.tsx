import { formatTermCode } from '../../config/academic';
import React, { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Alert, Button, Card, Form, Modal, Result, Select, Tag, Typography } from 'antd';
import { CalendarOutlined, CheckCircleOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import {
  prepareDraftInput,
  type ConfirmOfferingsResult,
  type TimetableDraftResult,
} from '../../services/timetableOptions';

export const GenerateTimetablePage: React.FC = () => {
  const navigate = useNavigate();
  const { user } = useAuth();
  const [terms, setTerms] = useState<string[]>([]);
  const [levels, setLevels] = useState<string[]>([]);
  const [term, setTerm] = useState('');
  const [level, setLevel] = useState('');
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [confirming, setConfirming] = useState(false);
  const [confirmError, setConfirmError] = useState('');
  const [confirmedTerm, setConfirmedTerm] = useState<string | null>(null);
  const [offeringResult, setOfferingResult] = useState<ConfirmOfferingsResult | null>(null);
  const [error, setError] = useState('');
  const [retry, setRetry] = useState(0);
  const [saving, setSaving] = useState(false);
  const [result, setResult] = useState<TimetableDraftResult | null>(null);
  const confirmation = useRef<AbortController | null>(null);
  const generation = useRef<AbortController | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setLoadError('');
    setResult(null);
    setError('');
    setLevel('');
    setConfirmError('');
    setConfirmedTerm(null);
    setOfferingResult(null);
    Promise.all([
      api.getTermCodes(controller.signal),
      api.getAcademicLevels(controller.signal),
      api.catalogue.currentTerm(controller.signal),
    ])
      .then(([termCodes, academicLevels, currentTerm]) => {
        if (controller.signal.aborted) return;
        setTerms(termCodes);
        setLevels(academicLevels);
        setTerm(termCodes.includes(currentTerm) ? currentTerm : termCodes[0] ?? '');
      })
      .catch((err) => {
        if (!controller.signal.aborted) {
          setLoadError(err instanceof Error ? err.message : 'Could not load timetable options.');
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => {
      controller.abort();
      confirmation.current?.abort();
      generation.current?.abort();
    };
  }, [user?.email, user?.faculty, retry]);

  const offeringsConfirmed = Boolean(term && confirmedTerm === term);

  const confirmOffering = async () => {
    if (confirming || saving || !term) return;
    confirmation.current?.abort();
    const controller = new AbortController();
    confirmation.current = controller;
    setConfirming(true);
    setConfirmError('');
    setConfirmedTerm(null);
    setOfferingResult(null);
    setError('');
    setResult(null);
    try {
      const confirmed = await api.confirmOfferings(term, controller.signal);
      if (!controller.signal.aborted) {
        setConfirmedTerm(term);
        setOfferingResult(confirmed);
      }
    } catch (err) {
      if (!controller.signal.aborted) {
        setConfirmError(err instanceof Error ? err.message : 'Could not confirm course offerings.');
      }
    } finally {
      if (!controller.signal.aborted) setConfirming(false);
    }
  };

  const generate = async () => {
    if (saving || confirming || !offeringsConfirmed) return;
    setError('');
    setResult(null);
    const controller = new AbortController();
    generation.current = controller;
    try {
      const input = prepareDraftInput(term, level, terms, levels);
      setSaving(true);
      const draft = await api.generateTimetableDraft(input, controller.signal);
      if (!controller.signal.aborted) setResult(draft);
    } catch (err) {
      if (!controller.signal.aborted) {
        setError(err instanceof Error ? err.message : 'Could not generate the draft.');
      }
    } finally {
      if (!controller.signal.aborted) setSaving(false);
    }
  };

  return (
    <AppLayout heading="Generate timetable">
      <AcademicSurface>
        <Page title="Generate timetable draft" back={{ to: '/admin/timetable', label: 'Timetable' }}>
          {loading ? (
            <LoadingIndicator label="Loading timetable options" />
          ) : loadError ? (
            <Alert
              type="error"
              showIcon
              title="Could not load options"
              description={loadError}
              action={<Button loading={loading} onClick={() => setRetry((value) => value + 1)}>Try again</Button>}
            />
          ) : (
            <Card
              className="course-directory-card"
              title={
                <span>
                  <CalendarOutlined className="mr-2 text-brand" />
                  Draft settings
                </span>
              }
            >
              <Form layout="vertical" onFinish={generate} requiredMark={false}>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-x-6">
                  <Form.Item label={<label htmlFor="draft-term">Term</label>}>
                    <Select
                      id="draft-term"
                      aria-label="Term"
                      showSearch
                      optionFilterProp="label"
                      size="large"
                      value={term || undefined}
                      disabled={saving || confirming || !terms.length}
                      placeholder="Select a term"
                      onChange={(value) => {
                        confirmation.current?.abort();
                        setTerm(value);
                        setConfirmedTerm(null);
                        setOfferingResult(null);
                        setConfirmError('');
                        setError('');
                        setResult(null);
                      }}
                      options={terms.map((value) => ({ value, label: value }))}
                    />
                  </Form.Item>
                  <Form.Item label={<label htmlFor="draft-level">Academic level</label>}>
                    <Select
                      id="draft-level"
                      aria-label="Academic level"
                      showSearch
                      optionFilterProp="label"
                      size="large"
                      value={level}
                      disabled={saving || confirming}
                      onChange={(value) => {
                        setLevel(value);
                        setResult(null);
                      }}
                      options={[
                        { value: '', label: 'All academic levels' },
                        ...levels.map((value) => ({ value, label: value })),
                      ]}
                    />
                  </Form.Item>
                </div>

                {!terms.length && (
                  <Alert
                    type="info"
                    showIcon
                    title="No terms available"
                    description="Add an academic term before generating a draft."
                    className="!mb-5"
                  />
                )}

                {confirmError && (
                  <Alert
                    type="error"
                    showIcon
                    role="alert"
                    title="Could not confirm offerings"
                    description={confirmError}
                    className="!mb-5"
                  />
                )}

                {offeringsConfirmed && offeringResult && (
                  <Alert
                    type="success"
                    showIcon
                    icon={<CheckCircleOutlined />}
                    title={offeringResult.message}
                    description={
                      <div className="space-y-2">
                        <div>
                          Term <span className="font-mono">{formatTermCode(offeringResult.term)}</span> ·{' '}
                          <span className="tabular-nums">{offeringResult.created_count}</span> created ·{' '}
                          <span className="tabular-nums">{offeringResult.offerings.length}</span>{' '}
                          {offeringResult.offerings.length === 1 ? 'offering' : 'offerings'} ready
                        </div>
                        {offeringResult.offerings.length > 0 && (
                          <div className="flex flex-wrap gap-1.5">
                            {offeringResult.offerings.map((offering) => (
                              <Tag key={offering.offering_code} color="blue" className="font-mono" style={{ margin: 0 }}>
                                {offering.offering_code} ({offering.classes.length}{' '}
                                {offering.classes.length === 1 ? 'class' : 'classes'})
                              </Tag>
                            ))}
                          </div>
                        )}
                      </div>
                    }
                    className="!mb-5"
                  />
                )}

                <div className="flex flex-wrap items-center justify-between gap-4 border-t border-line pt-5">
                  <Typography.Text type="secondary">
                    {offeringsConfirmed
                      ? 'Offerings confirmed. The generated timetable is saved as a draft.'
                      : 'Confirm offerings for the selected term before generating a draft.'}
                  </Typography.Text>
                  <div className="flex flex-wrap items-center gap-2">
                    <Button
                      size="large"
                      type={offeringsConfirmed ? 'default' : 'primary'}
                      loading={confirming}
                      disabled={!term || confirming || saving}
                      onClick={confirmOffering}
                    >
                      Confirm offering
                    </Button>
                    <Button
                      type="primary"
                      htmlType="submit"
                      size="large"
                      loading={saving}
                      disabled={!term || !offeringsConfirmed || confirming}
                    >
                      Generate draft
                    </Button>
                  </div>
                </div>
              </Form>
            </Card>
          )}
          {saving && <LoadingIndicator compact label="Generating timetable draft…" />}
          {error && <Alert type="error" showIcon title="Draft could not be generated" description={error} />}
          <Modal
            open={Boolean(result)}
            onCancel={() => setResult(null)}
            footer={null}
            centered
          >
            {result && (
              <Result
                status="success"
                title={`Draft version ${result.version} generated`}
                subTitle={`Term ${term}${level ? ` · ${level}` : ''}`}
                extra={[
                  <Button key="close" onClick={() => setResult(null)}>
                    Close
                  </Button>,
                  <Button
                    key="view"
                    type="primary"
                    onClick={() => navigate(`/admin/timetable/${result.draft_id}`)}
                  >
                    View draft timetable
                  </Button>,
                ]}
              />
            )}
          </Modal>
        </Page>
      </AcademicSurface>
    </AppLayout>
  );
};
