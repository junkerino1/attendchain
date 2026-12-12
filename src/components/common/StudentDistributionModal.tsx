import React, { useEffect, useRef, useState } from 'react';
import { Alert, Button, Collapse, Empty, Input, InputNumber, Modal, Table, Tag } from 'antd';
import { CheckCircleOutlined } from '@ant-design/icons';
import { api } from '../../services/api';
import { HttpError } from '../../services/httpError';
import { studentNumbers, type DistributionResult } from '../../services/studentEnrolment';

export const StudentDistributionModal: React.FC<{
  academicLevel: string;
  currentTerm: string;
  onClose: () => void;
  onSaved: (result: DistributionResult) => void;
  onViewGroup: (id: number, term: string) => void;
}> = ({ academicLevel, currentTerm, onClose, onSaved, onViewGroup }) => {
  const [text, setText] = useState('');
  const [capacity, setCapacity] = useState<number | null>(15);
  const [saving, setSaving] = useState(false);
  const pending = useRef(false);
  const [error, setError] = useState<unknown>(null);
  const [result, setResult] = useState<DistributionResult | null>(null);
  const [retryAt, setRetryAt] = useState(0);
  const [now, setNow] = useState(Date.now());

  const numbers = studentNumbers(text);
  const unique = new Set(numbers).size;
  const seconds = Math.max(0, Math.ceil((retryAt - now) / 1000));

  useEffect(() => {
    if (!retryAt || retryAt <= Date.now()) return;
    const timer = setInterval(() => {
      setNow(Date.now());
      if (Date.now() >= retryAt) clearInterval(timer);
    }, 1000);
    return () => clearInterval(timer);
  }, [retryAt]);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (pending.current || result || Date.now() < retryAt) return;
    pending.current = true;
    setSaving(true);
    setError(null);
    try {
      const value = await api.catalogue.distributeStudents(
        { academic_level: academicLevel, max_students_per_group: capacity ?? 0, student_numbers: numbers },
        currentTerm,
      );
      setResult(value);
      onSaved(value);
    } catch (value) {
      setError(value);
      if (value instanceof HttpError && value.status === 429) {
        setRetryAt(value.retryAt);
        setNow(Date.now());
      }
    } finally {
      pending.current = false;
      setSaving(false);
    }
  };

  const groupName = (id: number) =>
    result?.groups.find((group) => group.id === id)?.academic_group ?? `Group #${id}`;
  const canSubmit =
    numbers.length > 0 &&
    numbers.length <= 5000 &&
    capacity != null &&
    Number.isInteger(capacity) &&
    capacity >= 1 &&
    capacity <= 500;

  return (
    <Modal
      open
      width={640}
      title={
        result ? (
          'Enrolment complete'
        ) : (
          <div className="flex flex-wrap items-center gap-2">
            <span>Enrol students for:</span>
            <Tag variant="outlined" color="blue" className="font-mono !m-0">
              {academicLevel}
            </Tag>
          </div>
        )
      }
      closable={!saving}
      keyboard={!saving}
      mask={{ closable: !saving }}
      onCancel={() => {
        if (!pending.current) onClose();
      }}
      footer={
        result ? (
          <Button type="primary" onClick={onClose}>
            Done
          </Button>
        ) : (
          <>
            <Button disabled={saving} onClick={onClose}>
              Cancel
            </Button>
            <Button
              type="primary"
              htmlType="submit"
              form="distribute-students-form"
              loading={saving}
              disabled={saving || seconds > 0 || !canSubmit}
            >
              {seconds > 0 ? `Try again in ${seconds}s` : 'Enrol & distribute'}
            </Button>
          </>
        )
      }
    >
      {result ? (
        <div className="space-y-4" aria-live="polite">
          <Alert
            type="success"
            showIcon
            icon={<CheckCircleOutlined />}
            title={`${result.students_added} students added`}
            description={`${result.total_students} students in this level’s allocation`}
          />
          <div className="flex flex-wrap gap-2">
            <Tag variant="outlined">{result.groups_created} groups created</Tag>
            <Tag variant="outlined">{result.groups_reused} groups reused</Tag>
            <Tag variant="outlined">{result.duplicates_skipped} duplicate entries skipped</Tag>
            <Tag variant="outlined">{result.already_enrolled_skipped} already enrolled</Tag>
          </div>
          <Table
            rowKey="id"
            size="small"
            pagination={false}
            dataSource={result.groups}
            columns={[
              { title: 'Group', dataIndex: 'academic_group' },
              { title: 'Students', dataIndex: 'student_count', align: 'right' },
              {
                title: 'Action',
                align: 'right',
                render: (_, group) => (
                  <Button size="small" onClick={() => onViewGroup(group.id, result.term)}>
                    View students
                  </Button>
                ),
              },
            ]}
          />
          {result.moved_students.length > 0 && (
            <Collapse
              items={[
                {
                  key: 'moves',
                  label: `${result.moved_students.length} existing students moved between groups`,
                  children: (
                    <ul className="space-y-2">
                      {result.moved_students.map((student) => (
                        <li key={student.student_number}>
                          {student.student_number}: {groupName(student.from_group_id)} → {groupName(student.to_group_id)}
                        </li>
                      ))}
                    </ul>
                  ),
                },
              ]}
            />
          )}
        </div>
      ) : (
        <form id="distribute-students-form" onSubmit={submit} className="space-y-5 pt-2">
          <div>
            <label htmlFor="students-capacity" className="block text-[13px] font-medium mb-2">
              Max student per group
            </label>
            <InputNumber
              id="students-capacity"
              aria-label="Max student per group"
              min={1}
              max={500}
              precision={0}
              size="large"
              className="!w-full sm:!w-52"
              value={capacity}
              onChange={setCapacity}
              disabled={saving}
            />
          </div>
          <div>
            <label htmlFor="student-numbers" className="block text-[13px] font-medium mb-2">
              Student ID
            </label>
            <Input.TextArea
              id="student-numbers"
              aria-label="Student ID"
              autoSize={{ minRows: 6, maxRows: 12 }}
              value={text}
              onChange={(event) => setText(event.target.value)}
              disabled={saving}
              placeholder="Paste student IDs, one per line or separated by commas"
            />
            <p className="mt-2 text-[12px] text-ink-2" aria-live="polite">
              {unique} unique student {unique === 1 ? 'ID' : 'IDs'}
              {numbers.length > unique ? ` · ${numbers.length - unique} duplicate entries` : ''}
              {numbers.length > 5000 ? ' · Limit: 5,000 entries per request' : ''}
            </p>
          </div>
          {Boolean(error) && (
            <Alert
              type="error"
              showIcon
              role="alert"
              title={error instanceof Error ? error.message : 'Could not enrol students.'}
              description={
                error instanceof HttpError && Object.keys(error.fields).length ? (
                  <ul>
                    {Object.values(error.fields)
                      .flat()
                      .map((message, index) => (
                        <li key={index}>{message}</li>
                      ))}
                  </ul>
                ) : undefined
              }
            />
          )}
          {!numbers.length && text.trim() && (
            <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="Enter at least one student ID." />
          )}
        </form>
      )}
    </Modal>
  );
};
