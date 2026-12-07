import { useEffect, useState } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { Modal } from '../../components/common/Modal';
import { Code, EmptyState } from '../../components/common/Primitives';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { apiRequest } from '../../services/api';

interface Links {
  student_id: number;
  linked_parents: Array<{ parent_user_id: number; name: string; email: string }>;
  invitations: Array<{
    id: number;
    parent_email?: string;
    masked_code: string;
    status: string;
    expires_at: string;
    is_usable: boolean;
  }>;
}

const inviteTone = (status: string): 'success' | 'warning' | 'neutral' => {
  switch (status.toLowerCase()) {
    case 'accepted':
      return 'success';
    case 'pending':
      return 'warning';
    default:
      return 'neutral';
  }
};

export function LinkedParentsPage() {
  const [links, setLinks] = useState<Links>();
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [revision, setRevision] = useState(0);
  const [pending, setPending] = useState<{ title: string; detail: string; path: string }>();

  useEffect(() => {
    const controller = new AbortController();
    setError('');
    setLinks(undefined);
    apiRequest('/users/parent-links', { signal: controller.signal })
      .then((r) => r.json())
      .then((r) => {
        if (!controller.signal.aborted) setLinks(r.data);
      })
      .catch((e) => {
        if (!controller.signal.aborted) setError(e instanceof Error ? e.message : 'Unable to load parent access.');
      });
    return () => controller.abort();
  }, [revision]);

  async function revoke() {
    if (!pending || busy) return;
    setBusy(true);
    setError('');
    try {
      await apiRequest('/users/parent-links/' + pending.path, { method: 'DELETE' });
      setPending(undefined);
      setRevision((n) => n + 1);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Unable to revoke access.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <AppLayout heading="Parent access">
      <Page
        title="Parent access"
        width="narrow"
        actions={
          <Button size="sm" href="/student/parent/invite">
            Invite parent
          </Button>
        }
      >
        {error && (
          <Card>
            <p role="alert" className="t-body text-attention mb-3">
              {error}
            </p>
            <Button variant="secondary" size="sm" onClick={() => setRevision((n) => n + 1)}>
              Reload
            </Button>
          </Card>
        )}

        {!links && !error && <LoadingIndicator label="Loading parent access" />}

        {links && (
          <>
            <Card title="Linked parents" padding="p-0">
              {links.linked_parents.length ? (
                <div className="divide-y divide-line">
                  {links.linked_parents.map((p) => (
                    <div key={p.parent_user_id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                      <div className="min-w-0">
                        <div className="t-body font-medium text-ink">{p.name}</div>
                        <p className="t-caption text-ink-2 truncate">{p.email}</p>
                      </div>
                      <Button
                        variant="secondary"
                        size="sm"
                        onClick={() =>
                          setPending({
                            title: `Revoke access for ${p.name}?`,
                            detail: `${p.name} (${p.email}) will immediately lose access to your attendance summaries and notifications. You can invite them again later.`,
                            path: `${links.student_id}?parent_user_id=${p.parent_user_id}`,
                          })
                        }
                      >
                        Revoke access
                      </Button>
                    </div>
                  ))}
                </div>
              ) : (
                <EmptyState
                  title="No parent linked yet"
                  message="Generate a single-use invitation code to let a parent or guardian monitor your attendance."
                  action={
                    <Button size="sm" href="/student/parent/invite">
                      Invite parent
                    </Button>
                  }
                />
              )}
            </Card>

            <Card title="Invitations" padding="p-0">
              {links.invitations.length ? (
                <div className="divide-y divide-line">
                  {links.invitations.map((i) => (
                    <div key={i.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                      <div className="min-w-0 space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                          <Code className="font-medium text-ink">{i.masked_code}</Code>
                          <Badge variant={inviteTone(i.status)} size="sm">
                            {i.status}
                          </Badge>
                        </div>
                        <p className="t-caption text-ink-2">
                          {i.parent_email ? `Restricted to ${i.parent_email} · ` : ''}
                          Expires <span className="font-mono tabular-nums">{new Date(i.expires_at).toLocaleString()}</span>
                        </p>
                      </div>
                      {i.is_usable && (
                        <Button
                          variant="secondary"
                          size="sm"
                          onClick={() =>
                            setPending({
                              title: `Revoke invitation ${i.masked_code}?`,
                              detail: 'This single-use invitation code will immediately become invalid and cannot be redeemed.',
                              path: `invitations/${i.id}`,
                            })
                          }
                        >
                          Revoke invitation
                        </Button>
                      )}
                    </div>
                  ))}
                </div>
              ) : (
                <EmptyState
                  title="No invitations yet"
                  message="Created parent-linking invitations and their expiry times will appear here."
                />
              )}
            </Card>
          </>
        )}
      </Page>

      <Modal
        isOpen={Boolean(pending)}
        onClose={() => !busy && setPending(undefined)}
        title={pending?.title}
      >
        <p className="t-body text-ink-2 mb-6">{pending?.detail}</p>
        <div className="pt-3 border-t border-line flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 [&>*]:w-full sm:[&>*]:w-auto">
          <Button variant="secondary" disabled={busy} onClick={() => setPending(undefined)}>
            Cancel
          </Button>
          <Button variant="danger" disabled={busy} onClick={() => void revoke()}>
            {busy ? 'Revoking…' : 'Confirm revocation'}
          </Button>
        </div>
      </Modal>
    </AppLayout>
  );
}
