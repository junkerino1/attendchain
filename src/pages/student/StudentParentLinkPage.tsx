import React from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';

export const StudentParentLinkPage: React.FC = () => (
  <AppLayout heading="Parent Access">
    <Page title="Parent access" description="Manage access to your attendance information.">
      <Card title="Link status unavailable" subtitle="Your parent or guardian's link status cannot be viewed here yet.">
        <p className="t-body text-ink-2">Please contact your faculty for help checking or changing parent access.</p>
      </Card>
    </Page>
  </AppLayout>
);
