import React, { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Plus } from 'lucide-react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { TextField } from '../../components/common/Field';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import { api } from '../../services/api';

export const CreateProgrammePage: React.FC = () => {
  const { user } = useAuth();
  const { showToast } = useToast();
  const navigate = useNavigate();
  const [form, setForm] = useState({ code: '', name: '' });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (saving) return;
    setSaving(true);
    setError(null);
    try {
      const message = await api.createProgramme({ code: form.code, name: form.name, faculty_code: user?.faculty ?? '' });
      showToast(message, 'success');
      navigate(`/admin/programmes/${encodeURIComponent(form.code.trim().toUpperCase())}`);
    } catch (err) {
      setError(err instanceof TypeError ? 'Could not connect to create the programme. Please try again.' :
        err instanceof Error ? err.message : 'Could not create the programme. Please try again.');
    } finally { setSaving(false); }
  };

  return (
    <AppLayout heading="New programme">
      <Page title="New programme" description="Create the programme, then add its academic levels."
        back={saving ? undefined : { to: '/admin/programmes', label: 'Programme' }} width="narrow">
        {saving ? <LoadingIndicator label="Creating programme" /> : (
          <form onSubmit={submit} className="space-y-5">
            <Card title="Programme details">
              <div className="space-y-4">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <TextField label="Programme code" placeholder="RSD" value={form.code} required pattern="[A-Za-z][A-Za-z0-9]*"
                    onChange={(event) => { setError(null); setForm((current) => ({ ...current, code: event.target.value.toUpperCase() })); }} className="font-mono" />
                  <TextField label="Faculty code" value={user?.faculty ?? ''} required readOnly className="font-mono" hint="From your admin account" />
                </div>
                <TextField label="Programme name" placeholder="Degree in Software System Development" value={form.name} required
                  onChange={(event) => { setError(null); setForm((current) => ({ ...current, name: event.target.value })); }} />
              </div>
            </Card>
            {error && <p className="t-callout text-attention" role="alert">{error}</p>}
            <div className="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 border-t border-line pt-5 [&>*]:w-full sm:[&>*]:w-auto">
              <Button variant="ghost" onClick={() => navigate('/admin/programmes')}>Cancel</Button>
              <Button type="submit" disabled={!user?.faculty}><Plus className="h-4 w-4" aria-hidden />Create programme</Button>
            </div>
          </form>
        )}
      </Page>
    </AppLayout>
  );
};
