import React, { useState } from 'react';
import { Button, Modal } from 'antd';
import { AddProgrammeForm } from './AddProgrammeForm';
import { useAuth } from '../../context/AuthContext';

export const AddProgrammeModal: React.FC<{
  onClose: () => void;
  onCreated: (code: string, message: string) => void;
}> = ({ onClose, onCreated }) => {
  const { user } = useAuth();
  const [saving, setSaving] = useState(false);

  return (
    <Modal
      open
      width={720}
      title="Add programme"
      closable={!saving}
      keyboard={!saving}
      mask={{ closable: !saving }}
      onCancel={() => {
        if (!saving) onClose();
      }}
      footer={
        <>
          <Button disabled={saving} onClick={onClose}>
            Cancel
          </Button>
          <Button
            type="primary"
            htmlType="submit"
            form="add-programme-modal-form"
            loading={saving}
            disabled={saving || !user?.faculty}
          >
            Create programme
          </Button>
        </>
      }
    >
      <div className="pt-2 max-h-[70vh] overflow-y-auto pr-1">
        <AddProgrammeForm
          formId="add-programme-modal-form"
          onCreated={onCreated}
          onCancel={onClose}
          onSavingChange={setSaving}
          showFooter={false}
        />
      </div>
    </Modal>
  );
};
