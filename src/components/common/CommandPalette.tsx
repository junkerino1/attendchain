import React, { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { Empty, Input, Modal, Tag } from 'antd';
import type { TagProps } from 'antd';
import { SearchOutlined } from '@ant-design/icons';
import { useRole } from '../../context/RoleContext';
import { canAccessPath } from '../../config/navigation';

interface CommandPaletteProps {
  isOpen: boolean;
  onClose: () => void;
}

interface CommandItem {
  id: string;
  title: string;
  category: string;
  url?: string;
  roleLabel: string;
}

const COMMANDS: CommandItem[] = [
  // Admin
  { id: 'adm-home', title: 'Faculty overview', category: 'Admin', url: '/admin', roleLabel: 'Admin' },
  { id: 'adm-risk', title: 'Debarment risk cohort (<80%)', category: 'Admin', url: '/admin/risk', roleLabel: 'Admin' },
  { id: 'adm-leaves', title: 'Student leave approvals', category: 'Approvals', url: '/admin/approvals', roleLabel: 'Admin' },
  { id: 'adm-reps', title: 'Replacement class approvals', category: 'Approvals', url: '/admin/approvals/replacements', roleLabel: 'Admin' },
  { id: 'adm-programme-new', title: 'Create programme', category: 'Academic', url: '/admin/programmes/new', roleLabel: 'Admin' },
  { id: 'adm-programmes', title: 'Programme directory', category: 'Academic', url: '/admin/programmes', roleLabel: 'Admin' },
  { id: 'adm-courses', title: 'Academic courses', category: 'Courses', url: '/admin/courses', roleLabel: 'Admin' },
  { id: 'adm-tutors', title: 'Tutor course eligibility', category: 'Courses', url: '/admin/tutors', roleLabel: 'Admin' },
  { id: 'adm-course-new', title: 'Create new course & class', category: 'Courses', url: '/admin/courses/new', roleLabel: 'Admin' },
  { id: 'adm-venues', title: 'Laboratory & venue allocations', category: 'Courses', url: '/admin/venues', roleLabel: 'Admin' },
  { id: 'adm-tt', title: 'Faculty timetable grid', category: 'Timetable', url: '/admin/timetable', roleLabel: 'Admin' },
  { id: 'adm-tt-new', title: 'Schedule manual timetable slot', category: 'Timetable', url: '/admin/timetable/new', roleLabel: 'Admin' },
  { id: 'adm-att-s', title: 'Student attendance', category: 'Attendance', url: '/admin/attendance', roleLabel: 'Admin' },
  { id: 'adm-att-c', title: 'Class attendance', category: 'Attendance', url: '/admin/attendance/classes', roleLabel: 'Admin' },
  { id: 'adm-att-t', title: 'Tutor attendance', category: 'Attendance', url: '/admin/attendance/tutors', roleLabel: 'Admin' },
  { id: 'adm-ledger', title: 'Activity log', category: 'Records', url: '/admin/ledger', roleLabel: 'Admin' },

  // Tutor
  { id: 'tut-home', title: 'Tutor overview', category: 'Tutor', url: '/tutor', roleLabel: 'Tutor' },
  { id: 'tut-qr', title: 'Classroom check-in QR code', category: 'Class session', url: '/tutor/session', roleLabel: 'Tutor' },
  { id: 'tut-roster', title: 'Live class attendance roster', category: 'Class session', url: '/tutor/session/roster', roleLabel: 'Tutor' },
  { id: 'tut-tt', title: 'Teaching schedule', category: 'Tutor', url: '/tutor/timetable', roleLabel: 'Tutor' },
  { id: 'tut-rep', title: 'Replacement class requests', category: 'Tutor', url: '/tutor/replacements', roleLabel: 'Tutor' },
  { id: 'tut-rep-new', title: 'Propose replacement class', category: 'Tutor', url: '/tutor/replacements/new', roleLabel: 'Tutor' },
  { id: 'tut-pref', title: 'Teaching availability preferences', category: 'Tutor', url: '/tutor/preferences', roleLabel: 'Tutor' },
  { id: 'tut-ana', title: 'Tutor attendance trend', category: 'Analytics', url: '/tutor/analytics', roleLabel: 'Tutor' },
  { id: 'tut-risk', title: 'Tutor students at risk', category: 'Analytics', url: '/tutor/analytics/at-risk', roleLabel: 'Tutor' },

  // Student
  { id: 'stu-home', title: 'Student overview', category: 'Student', url: '/student', roleLabel: 'Student' },
  { id: 'stu-ci', title: 'Check in to class', category: 'Student', url: '/student/check-in', roleLabel: 'Student' },
  { id: 'stu-att', title: 'Attendance by subject', category: 'Student', url: '/student/attendance', roleLabel: 'Student' },
  { id: 'stu-trend', title: 'Personal attendance trend', category: 'Student', url: '/student/attendance/trends', roleLabel: 'Student' },
  { id: 'stu-rec', title: 'Attendance receipts', category: 'Student', url: '/student/attendance/receipts', roleLabel: 'Student' },
  { id: 'stu-tt', title: 'My weekly timetable', category: 'Student', url: '/student/timetable', roleLabel: 'Student' },
  { id: 'stu-lv', title: 'Leave history & quota', category: 'Student', url: '/student/leave', roleLabel: 'Student' },
  { id: 'stu-lv-new', title: 'Apply for leave', category: 'Student', url: '/student/leave/new', roleLabel: 'Student' },
  { id: 'stu-par', title: 'Parent access status', category: 'Student', url: '/student/parent', roleLabel: 'Student' },
  { id: 'stu-par-inv', title: 'Invite parent or guardian', category: 'Student', url: '/student/parent/invite', roleLabel: 'Student' },

  // Parent
  { id: 'par-home', title: 'Parent overview', category: 'Parent', url: '/parent', roleLabel: 'Parent' },
  { id: 'par-att', title: 'Child subject attendance', category: 'Parent', url: '/parent/attendance', roleLabel: 'Parent' },
  { id: 'par-tt', title: 'Child timetable', category: 'Parent', url: '/parent/timetable', roleLabel: 'Parent' },
  { id: 'par-al', title: 'Parent alerts & notices', category: 'Parent', url: '/parent/alerts', roleLabel: 'Parent' },
  { id: 'par-link', title: 'Link student', category: 'Parent', url: '/parent/link', roleLabel: 'Parent' },
  { id: 'stu-msg', title: 'Contact tutor', category: 'Student', url: '/student/contact', roleLabel: 'Student' },
  { id: 'tut-msg', title: 'Student messages', category: 'Tutor', url: '/tutor/messages', roleLabel: 'Tutor' },

  // Shared
  { id: 'ana-tr', title: 'Semester turn-up trajectory', category: 'Analytics', url: '/analytics', roleLabel: 'All' },
  { id: 'ana-dp', title: 'Department turn-up breakdown', category: 'Analytics', url: '/analytics/departments', roleLabel: 'All' },
  { id: 'ana-tb', title: 'Attendance by time of day', category: 'Analytics', url: '/analytics/time-bands', roleLabel: 'All' },
  { id: 'ana-wl', title: 'Faculty debarment watchlist', category: 'Analytics', url: '/analytics/watchlist', roleLabel: 'All' },
  { id: 'notifs', title: 'Notifications inbox', category: 'Communication', url: '/notifications', roleLabel: 'All' },
  { id: 'actions', title: 'All actions', category: 'Directory', url: '/services', roleLabel: 'All' },
];

const ROLE_TAG_COLORS: Record<string, TagProps['color']> = {
  Admin: 'blue',
  Tutor: 'cyan',
  Student: 'green',
  Parent: 'gold',
  All: 'default',
};

export const CommandPalette: React.FC<CommandPaletteProps> = ({ isOpen, onClose }) => {
  const [search, setSearch] = useState('');
  const navigate = useNavigate();
  const { currentRole } = useRole();

  useEffect(() => {
    const handleKeyDown = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        if (isOpen) {
          onClose();
        } else {
          window.dispatchEvent(new CustomEvent('open-palette'));
        }
      }
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [isOpen, onClose]);

  const handleClose = () => {
    setSearch('');
    onClose();
  };

  const q = search.trim().toLowerCase();
  const filtered = COMMANDS.filter(
    (c) =>
      c.url &&
      canAccessPath(c.url, currentRole) &&
      (!q ||
        c.title.toLowerCase().includes(q) ||
        c.category.toLowerCase().includes(q) ||
        c.roleLabel.toLowerCase().includes(q))
  );

  const handleSelect = (cmd: CommandItem) => {
    handleClose();
    if (cmd.url && canAccessPath(cmd.url, currentRole)) {
      navigate(cmd.url);
    }
  };

  return (
    <Modal
      open={isOpen}
      onCancel={handleClose}
      footer={null}
      closable={false}
      width={560}
      destroyOnHidden
      aria-label="Go to page"
      style={{ top: 72, maxWidth: 'calc(100vw - 24px)' }}
      styles={{
        container: {
          padding: 0,
          borderRadius: 12,
          overflow: 'hidden',
          backgroundColor: 'var(--surface)',
          border: '1px solid var(--line)',
          boxShadow: '0 20px 50px rgba(0, 0, 0, 0.18)',
        },
        body: {
          padding: 0,
        },
      }}
    >
      <div className="flex items-center px-3 sm:px-4 min-h-14 sm:min-h-12 border-b border-line gap-2">
        <Input
          prefix={<SearchOutlined className="text-ink-3 text-[15px]" />}
          allowClear
          autoFocus
          variant="borderless"
          size="large"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder="Search pages…"
          aria-label="Search pages"
          className="flex-1 text-[16px] sm:text-[14px]"
          classNames={{
            input: 'text-[16px] sm:text-[14px] text-ink placeholder:text-ink-3 bg-transparent',
          }}
        />
        <button
          type="button"
          onClick={handleClose}
          className="sm:hidden min-h-10 px-2.5 rounded-[6px] text-[14px] font-medium text-ink-2 hover:bg-fill cursor-pointer shrink-0"
        >
          Cancel
        </button>
        <kbd className="hidden sm:inline font-mono text-[12px] text-ink-3 px-1.5 py-0.5 rounded bg-fill shrink-0">
          Esc
        </kbd>
      </div>

      <div className="max-h-[60vh] sm:max-h-80 overflow-y-auto p-2">
        {filtered.length === 0 ? (
          <div className="py-6">
            <Empty
              image={Empty.PRESENTED_IMAGE_SIMPLE}
              description={
                <span className="t-callout text-ink-2">No pages match “{search}”.</span>
              }
            />
          </div>
        ) : (
          filtered.map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => handleSelect(item)}
              className="w-full min-h-12 flex items-center justify-between px-3 py-2.5 rounded-[6px] text-left hover:bg-fill active:bg-fill-strong transition-colors cursor-pointer"
            >
              <div className="min-w-0">
                <div className="t-body font-medium text-ink truncate">{item.title}</div>
                <div className="t-caption text-ink-3">{item.category}</div>
              </div>
              <Tag
                variant="filled"
                color={ROLE_TAG_COLORS[item.roleLabel] ?? 'default'}
                className="shrink-0 ml-3 font-medium"
                style={{ marginInlineEnd: 0, fontSize: 12 }}
              >
                {item.roleLabel}
              </Tag>
            </button>
          ))
        )}
      </div>
    </Modal>
  );
};
