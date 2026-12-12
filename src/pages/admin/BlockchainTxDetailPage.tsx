import React, { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { Alert, Skeleton } from 'antd';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { Code, EmptyState, KeyValueList } from '../../components/common/Primitives';
import { api } from '../../services/api';
import { BlockchainAuditLog } from '../../types';
import { useToast } from '../../context/ToastContext';

export const BlockchainTxDetailPage: React.FC = () => {
  const { id } = useParams<{ id: string }>();
  const [tx, setTx] = useState<BlockchainAuditLog | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [verifying, setVerifying] = useState(false);
  const [verification, setVerification] = useState<{ status: string; merkle_root: string; block_confirmations: number } | null>(null);
  const { showToast } = useToast();

  useEffect(() => {
    let active = true;
    setLoading(true);
    setError(null);
    api
      .getBlockchainLogs()
      .then((logs) => {
        if (!active) return;
        const found = logs.find((l) => l.id === id) || logs[0] || null;
        setTx(found);
      })
      .catch((err) => {
        if (!active) return;
        setError(err instanceof Error ? err.message : 'Unable to load transaction record.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, [id]);

  const handleVerify = async () => {
    if (!tx) return;
    setVerifying(true);
    try {
      const res = await api.verifyHash(tx.tx_hash);
      setVerification(res);
      showToast(`Verified ${tx.id} against Polygon PoS.`);
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Unable to verify Merkle proof.', 'error');
    } finally {
      setVerifying(false);
    }
  };

  if (loading) {
    return (
      <AppLayout heading="Audit Ledger">
        <Page title={id ? `Record ${id}` : 'Audit record'} back={{ to: '/admin/ledger', label: 'Audit ledger' }}>
          <Card>
            <Skeleton active paragraph={{ rows: 4 }} />
          </Card>
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <Card>
              <Skeleton active paragraph={{ rows: 6 }} />
            </Card>
            <Card>
              <Skeleton active paragraph={{ rows: 6 }} />
            </Card>
          </div>
        </Page>
      </AppLayout>
    );
  }

  if (error) {
    return (
      <AppLayout heading="Audit Ledger">
        <Page title="Audit record" back={{ to: '/admin/ledger', label: 'Audit ledger' }}>
          <Alert type="error" showIcon role="alert" title="Unable to load transaction" description={error} className="!rounded-xl" />
        </Page>
      </AppLayout>
    );
  }

  if (!tx) {
    return (
      <AppLayout heading="Audit Ledger">
        <Page title="Transaction not found" back={{ to: '/admin/ledger', label: 'Audit ledger' }}>
          <Card>
            <EmptyState title="Record not found" message="Return to the audit ledger to select a transaction." />
          </Card>
        </Page>
      </AppLayout>
    );
  }

  return (
    <AppLayout heading={`Audit · ${tx.id}`}>
      <Page
        title={`Record ${tx.id}`}
        description={`${tx.action_type} recorded by ${tx.actor_name} on ${tx.timestamp}.`}
        back={{ to: '/admin/ledger', label: 'Audit ledger' }}
        actions={
          <Button variant="primary" size="sm" onClick={handleVerify} loading={verifying}>
            {verifying ? 'Verifying…' : 'Verify Merkle proof'}
          </Button>
        }
      >
        <Card
          title="Plain-language summary"
          actions={<Badge variant="success">{tx.immutable_status}</Badge>}
        >
          <p className="t-body text-ink leading-relaxed">{tx.ai_summary}</p>
          {verification && (
            <div className="mt-4 pt-3 border-t border-line flex flex-wrap items-center justify-between gap-2 t-callout">
              <span className="text-ink-2">
                Merkle root: <Code className="text-ink">{verification.merkle_root}</Code>
              </span>
              <Badge variant="success">
                {verification.status} · {verification.block_confirmations} confirmations
              </Badge>
            </div>
          )}
        </Card>

        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <Card title="Cryptographic header" subtitle="Polygon PoS transaction parameters">
            <KeyValueList
              items={[
                { label: 'Record ID', value: <Code>{tx.id}</Code> },
                { label: 'Network', value: tx.blockchain_network },
                { label: 'Block height', value: <Code>#{tx.block_number.toLocaleString()}</Code> },
                {
                  label: 'Student',
                  value: (
                    <span>
                      {tx.target_student_name} (<Code>{tx.target_student_id}</Code>)
                    </span>
                  ),
                },
                {
                  label: 'Module & group',
                  value: (
                    <Code>
                      {tx.course_code} · {tx.class_group}
                    </Code>
                  ),
                },
                { label: 'SES receipt', value: <Code>{tx.ses_receipt_id}</Code> },
              ]}
            />
            <div className="mt-4 pt-3 border-t border-line space-y-2">
              <div>
                <div className="t-caption text-ink-2">Transaction hash</div>
                <Code className="break-all text-ink">{tx.tx_hash}</Code>
              </div>
              <div>
                <div className="t-caption text-ink-2">SHA-256 state digest</div>
                <Code className="break-all text-ink-2">{tx.sha256_hash}</Code>
              </div>
            </div>
          </Card>

          <Card title="State transition diff" subtitle="Payload committed to the ledger">
            <pre className="p-4 rounded-[var(--radius-control)] bg-surface-2 border border-line font-mono text-[12px] text-ink overflow-x-auto leading-relaxed">
              {JSON.stringify(tx.raw_diff, null, 2)}
            </pre>
          </Card>
        </div>
      </Page>
    </AppLayout>
  );
};
