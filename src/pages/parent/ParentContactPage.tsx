import React from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';

export const ParentContactPage: React.FC = () => (
  <AppLayout heading="Contact Tutor">
    <Page title="Contact tutor" description="Contact options" width="narrow">
      <Card title="Messaging unavailable" subtitle="Direct messaging is not available yet. Please contact the faculty through its usual communication channels.">
        <Button variant="secondary" href="/parent">Back to overview</Button>
      </Card>
    </Page>
  </AppLayout>
);
