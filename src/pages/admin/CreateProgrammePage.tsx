import React from 'react';
import { useNavigate } from 'react-router-dom';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { Card } from '../../components/common/Card';
import { AddProgrammeForm } from '../../components/common/AddProgrammeForm';
import { useToast } from '../../context/ToastContext';

export const CreateProgrammePage: React.FC = () => {
  const { showToast } = useToast();
  const navigate = useNavigate();

  return (
    <AppLayout heading="New programme">
      <AcademicSurface>
        <Page
          title="New programme"
          back={{ to: '/admin/programmes', label: 'Programme' }}
          width="narrow"
        >
          <Card title="Programme details">
            <AddProgrammeForm
              onCreated={(createdCode, message) => {
                showToast(message, 'success');
                navigate(`/admin/programmes/${encodeURIComponent(createdCode)}`);
              }}
              onCancel={() => navigate('/admin/programmes')}
            />
          </Card>
        </Page>
      </AcademicSurface>
    </AppLayout>
  );
};
