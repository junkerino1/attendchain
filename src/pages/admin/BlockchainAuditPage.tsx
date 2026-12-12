import React, { useState, useEffect } from 'react';
import { Link } from 'react-router-dom';
import { Alert, Spin } from 'antd';
import { ReloadOutlined, RightOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { Code, EmptyState, shortHash } from '../../components/common/Primitives';
import { api } from '../../services/api';
import { BlockchainAuditLog } from '../../types';

export const BlockchainAuditPage: React.FC = () => {
  const [logs, setLogs] = useState<BlockchainAuditLog[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [refresh, setRefresh] = useState(0);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setError(null);
    api
      .getBlockchainLogs()
      .then((result) => {
        if (active) setLogs(result);
      })
      .catch((err) => {
        if (active) setError(err instanceof Error ? err.message : 'Unable to load audit ledger.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, [refresh]);

  return (
    <AppLayout heading="Audit Ledger">
      <Page
        title="Audit ledger"
        description="Cryptographic attendance check-ins, manual tutor overrides, and leave approvals anchored to Polygon PoS."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="outline" size="sm" loading={loading} onClick={() => setRefresh((n) => n + 1)}>
              {!loading && <ReloadOutlined aria-hidden />}
              <span>Refresh</span>
            </Button>
            <Badge variant="success">Block #18,920,412</Badge>
          </div>
        }
      >
        {error && (
          <Alert
            type="error"
            showIcon
            role="alert"
            title="Unable to load audit ledger"
            description={error}
            action={
              <Button variant="outline" size="sm" loading={loading} onClick={() => setRefresh((n) => n + 1)}>
                Retry
              </Button>
            }
            className="!rounded-xl"
          />
        )}

        <Card
          title="Recorded transactions"
          subtitle="Select any record to inspect its state transition diff and verify its Merkle proof."
          padding="p-0"
        >
          {loading && logs.length === 0 ? (
            <LoadingIndicator compact label="Loading audit ledger…" />
          ) : logs.length === 0 ? (
            <EmptyState
              title="No audit transactions"
              message="Recorded attendance check-ins, tutor overrides, and leave approvals will appear here."
            />
          ) : (
            <Spin spinning={loading} description="Refreshing audit ledger…">
            <div className="overflow-x-auto">
              <table className="data-table">
                <thead className="bg-surface-2/70">
                  <tr>
                    <th>Timestamp</th>
                    <th>Actor & action</th>
                    <th>Student & module</th>
                    <th>Transaction hash</th>
                    <th className="text-right">Status</th>
                  </tr>
                </thead>
                <tbody>
                  {logs.map((log) => (
                    <tr key={log.id}>
                      <td className="font-mono text-[13px] tabular-nums text-ink-2 whitespace-nowrap">
                        {log.timestamp}
                      </td>
                      <td className="whitespace-nowrap">
                        <div className="font-medium text-ink">{log.actor_name}</div>
                        <Code className="text-ink-2">{log.action_type}</Code>
                      </td>
                      <td className="whitespace-nowrap">
                        <div className="text-ink">{log.target_student_name}</div>
                        <div className="t-caption text-ink-3">
                          <Code>{log.course_code}</Code> · <Code>{log.target_student_id}</Code>
                        </div>
                      </td>
                      <td className="whitespace-nowrap">
                        <Code className="text-ink-2">{shortHash(log.tx_hash, 10, 8)}</Code>
                      </td>
                      <td className="text-right whitespace-nowrap">
                        <Link
                          to={`/admin/ledger/${log.id}`}
                          className="inline-flex items-center gap-1 t-callout font-medium text-ink hover:underline"
                        >
                          <span>Inspect</span>
                          <RightOutlined className="text-[12px] text-ink-3" aria-hidden />
                        </Link>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            </Spin>
          )}
        </Card>
      </Page>
    </AppLayout>
  );
};
