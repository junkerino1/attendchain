import React, { useEffect, useState } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { Code, EmptyState } from '../../components/common/Primitives';
import { api } from '../../services/api';
import { CriticalStudent } from '../../types';
import { useToast } from '../../context/ToastContext';

export const TutorAtRiskPage: React.FC = () => {
  const [students, setStudents] = useState<CriticalStudent[]>([]);
  const [dataSource, setDataSource] = useState('loading');
  const { showToast } = useToast();
  const live = api.isExternalBackendEnabled();

  useEffect(() => {
    api.getAnalytics().then((a) => {
      setDataSource(a.source ?? 'unavailable');
      setStudents(a.critical_low_attendance_students);
    });
  }, []);

  return (
    <AppLayout heading="Students at Risk">
      <Page
        title="Analytics"
        description="Students in your supervised groups flagged for low attendance or repeated late arrivals."

      >
        {dataSource === 'demo' && <Card title="Demo data" subtitle="Sample students are shown." children={null} />}
        <Card padding="p-0">
          {students.length === 0 ? (
            <EmptyState
              title={dataSource === 'loading' ? 'Loading attendance' : dataSource === 'unavailable' ? 'Analytics unavailable' : dataSource === 'empty' ? 'No attendance data' : 'No students at risk'}
              message={dataSource === 'empty' ? 'Attendance records are needed to assess risk.' : dataSource === 'unavailable' ? 'Check the connection and try again.' : 'No at-risk students were returned.'}
            />
          ) : (
            <>
              <div className="md:hidden divide-y divide-line">
                {students.map((st) => (
                  <div key={`${st.id}-${st.course}`} className="p-4 space-y-2.5">
                    <div className="flex items-start justify-between gap-3">
                      <div className="min-w-0">
                        <div className="font-medium text-ink">{st.name}</div>
                        <div className="t-caption text-ink-2">
                          <Code className="text-[12px]">{st.id}</Code> · <Code className="text-[12px]">{st.course}</Code>
                        </div>
                      </div>
                      <Badge variant="danger">{st.attendance}%</Badge>
                    </div>

                    <div className="t-caption text-ink-2 tabular-nums">{st.absent_count} missed</div>
                    {!live && (
                      <Button
                        variant="secondary"
                        size="sm"
                        className="w-full"
                        onClick={() => showToast(`Counseling invitation sent to ${st.name}.`)}
                      >
                        Invite to consultation
                      </Button>
                    )}
                  </div>
                ))}
              </div>

              <div className="hidden md:block overflow-x-auto">
              <table className="data-table">
                <thead>
                  <tr>
                    <th>Student</th>
                    <th>Module</th>

                    <th>Absences</th>
                    <th className={live ? 'text-right' : undefined}>Rate</th>
                    {!live && <th className="text-right">Action</th>}
                  </tr>
                </thead>
                <tbody>
                  {students.map((st) => (
                    <tr key={`${st.id}-${st.course}`}>
                      <td>
                        <div className="font-medium text-ink">{st.name}</div>
                        <Code className="text-ink-2">{st.id}</Code>
                      </td>
                      <td>
                        <Code className="text-ink">{st.course}</Code>
                      </td>

                      <td className="tabular-nums text-ink-2">{st.absent_count} missed</td>
                      <td className={live ? 'text-right' : undefined}>
                        <Badge variant="danger">{st.attendance}%</Badge>
                      </td>
                      {!live && (
                        <td className="text-right">
                          <Button
                            variant="secondary"
                            size="sm"
                            onClick={() => showToast(`Counseling invitation sent to ${st.name}.`)}
                          >
                            Invite to consultation
                          </Button>
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            </>
          )}
        </Card>
      </Page>
    </AppLayout>
  );
};
