import React, { useEffect, useState } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Code } from '../../components/common/Primitives';
import { api } from '../../services/api';
import { Venue } from '../../types';

export const VenuesPage: React.FC = () => {
  const [venues, setVenues] = useState<Venue[]>([]);

  useEffect(() => {
    api.getVenues().then(setVenues);
  }, []);

  return (
    <AppLayout heading="Venues">
      <Page
        title="Courses"
        description="Cyber Block laboratories and lecture halls available for timetable allocation."
      >
        <Card padding="p-0">
          <div className="overflow-x-auto">
            <table className="data-table">
              <thead>
                <tr>
                  <th>Venue code</th>
                  <th>Facility name</th>
                  <th>Type</th>
                  <th>Capacity</th>
                  <th className="text-right">Status</th>
                </tr>
              </thead>
              <tbody>
                {venues.map((v) => (
                  <tr key={v.id}>
                    <td>
                      <Code className="font-medium text-ink">{v.id}</Code>
                    </td>
                    <td className="text-ink font-medium">{v.name}</td>
                    <td className="text-ink-2">{v.type}</td>
                    <td className="tabular-nums text-ink-2">{v.capacity} seats</td>
                    <td className="text-right">
                      <Badge variant="success">{v.status}</Badge>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>
      </Page>
    </AppLayout>
  );
};
