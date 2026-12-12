import { formatTermCode } from '../../config/academic';
import React, { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { TextField, SelectField } from '../../components/common/Field';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { useToast } from '../../context/ToastContext';
import { api } from '../../services/api';
import type { ProgrammeLevel } from '../../services/programmes';

export const CreateAcademicLevelPage: React.FC = () => {
  const { programmeCode = '' } = useParams(); const navigate = useNavigate(); const { showToast } = useToast();
  const backTo = `/admin/programmes/${encodeURIComponent(programmeCode)}`;
  const [levels, setLevels] = useState<ProgrammeLevel[]>([]); const [terms, setTerms] = useState<string[]>([]);
  const [form, setForm] = useState({ level: '', term: '', intake_code: '', group_count: '5' });
  const [loading, setLoading] = useState(true); const [saving, setSaving] = useState(false); const [error, setError] = useState('');
  useEffect(() => {
    const controller = new AbortController();
    Promise.all([api.getProgramme(programmeCode, controller.signal), api.getTermCodes(controller.signal), api.catalogue.currentTerm(controller.signal)])
      .then(([programme, codes, current]) => { if (!controller.signal.aborted) {
        const values = programme.academic_levels ?? [];
        setLevels(values); setTerms(codes); setForm((previous) => ({ ...previous, level: values[0]?.academic_level ?? '', term: codes.includes(current) ? current : codes[0] ?? '' }));
      } }).catch((value) => { if (!controller.signal.aborted) setError(value instanceof Error ? value.message : 'Could not load academic levels.'); })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [programmeCode]);
  const submit = async (event: React.FormEvent) => {
    event.preventDefault(); if (saving || !form.level || !form.term) return;
    setSaving(true); setError('');
    try { await api.catalogue.createGroups({ academic_level: form.level, term: form.term, intake_code: form.intake_code.trim(), group_count: Number(form.group_count) }); showToast('Academic groups prepared.'); navigate(backTo); }
    catch (value) { setError(value instanceof Error ? value.message : 'Could not prepare groups.'); }
    finally { setSaving(false); }
  };
  return <AppLayout heading="Academic groups"><Page title="Prepare academic groups" back={{ to: backTo, label: programmeCode }}>
    {loading ? <LoadingIndicator label="Loading academic levels" /> : <form onSubmit={submit} className="space-y-5"><Card title="Academic structure"><div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <SelectField label="Academic level" value={form.level} disabled={saving} onChange={(event) => setForm({ ...form, level: event.target.value })}>{levels.map((level) => <option key={level.academic_level} value={level.academic_level}>{level.academic_level}</option>)}</SelectField>
      <SelectField label="Term" value={form.term} disabled={saving} onChange={(event) => setForm({ ...form, term: event.target.value })}>{terms.map((term) => <option key={term} value={term}>{formatTermCode(term)}</option>)}</SelectField>
      <TextField label="Intake code" value={form.intake_code} required disabled={saving} onChange={(event) => setForm({ ...form, intake_code: event.target.value })} />
      <TextField label="Teaching groups" type="number" min={1} step={1} required value={form.group_count} disabled={saving} onChange={(event) => setForm({ ...form, group_count: event.target.value })} />
    </div></Card>{error && <p role="alert" className="text-attention">{error}</p>}<div className="flex justify-end gap-2"><Button variant="ghost" disabled={saving} onClick={() => navigate(backTo)}>Cancel</Button><Button type="submit" loading={saving} disabled={!form.level || !form.term}>{saving ? 'Saving…' : 'Prepare groups'}</Button></div></form>}
  </Page></AppLayout>;
};
