import React from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';

export const StudentParentInvitePage: React.FC = () => (
  <AppLayout heading="Invite Parent">
    <Page title="Parent access" description="Invite a parent or guardian to view your attendance.">
      <Card title="Invitations unavailable" subtitle="Parent invitations and pairing codes are not available yet.">
        <p className="t-body text-ink-2">Please contact your faculty for help with parent access.</p>
      </Card>
    </Page>
  </AppLayout>
);
