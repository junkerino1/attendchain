// @vitest-environment jsdom
import React from 'react';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { CourseDetailsPage } from '../src/pages/admin/CourseDetailsPage';
import { CreateCoursePage } from '../src/pages/admin/CreateCoursePage';
import { ToastProvider } from '../src/context/ToastContext';

const mocks = vi.hoisted(() => ({
  getCourseTutorAssignments: vi.fn(),
  getAttendanceRecords: vi.fn(),
  createCourse: vi.fn(),
  isExternalBackendEnabled: vi.fn(),
}));

vi.mock('../src/services/api', () => ({
  api: {
    getCourseTutorAssignments: mocks.getCourseTutorAssignments,
    attendance: { records: mocks.getAttendanceRecords },
    isExternalBackendEnabled: mocks.isExternalBackendEnabled,
    catalogue: { createCourse: mocks.createCourse },
  },
}));
vi.mock('../src/context/AuthContext', () => ({
  useAuth: () => ({ user: { email: 'admin@example.test', role: 'admin', faculty: 'FOCS' } }),
}));
vi.mock('../src/components/layout/AppLayout', () => ({
  AppLayout: ({ children }: React.PropsWithChildren) => <>{children}</>,
}));
vi.mock('../src/components/layout/Page', () => ({
  Page: ({ children, title, actions }: React.PropsWithChildren<{ title: string; actions?: React.ReactNode }>) => (
    <>
      <h1>{title}</h1>
      {actions}
      {children}
    </>
  ),
}));
vi.mock('../src/components/common/AcademicSurface', () => ({
  AcademicSurface: ({ children }: React.PropsWithChildren) => <>{children}</>,
}));
vi.mock('../src/components/common/LoadingIndicator', () => ({
  LoadingIndicator: ({ label }: { label: string }) => <div role="status">{label}</div>,
}));

beforeEach(() => {
  vi.resetAllMocks();
  vi.stubGlobal(
    'matchMedia',
    vi.fn().mockImplementation((query) => ({
      matches: false,
      media: query,
      onchange: null,
      addListener: vi.fn(),
      removeListener: vi.fn(),
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
      dispatchEvent: vi.fn(),
    })),
  );
  vi.stubGlobal('ResizeObserver', class {
    observe() {}
    unobserve() {}
    disconnect() {}
  });
  mocks.isExternalBackendEnabled.mockReturnValue(true);
  mocks.getAttendanceRecords.mockResolvedValue({
    records: [],
    pagination: { total: 0, per_page: 100, current_page: 1, last_page: 1 },
  });
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('CourseDetailsPage & CreateCoursePage', () => {
  it('renders Teaching staff, Assign staff button, dashes, and Class attendance table when offerings are empty', async () => {
    mocks.getCourseTutorAssignments.mockResolvedValue({
      course: { code: 'BMIT3173', name: 'INTEGRATIVE PROGRAMMING' },
      term: '202701',
      offerings: [],
    });
    render(
      <ToastProvider>
        <MemoryRouter initialEntries={['/admin/courses/BMIT3173']}>
          <Routes>
            <Route path="/admin/courses/:courseCode" element={<CourseDetailsPage />} />
          </Routes>
        </MemoryRouter>
      </ToastProvider>,
    );

    await screen.findByText('Teaching staff');
    const assignBtn = screen.getByRole('button', { name: 'Assign staff' }) as HTMLButtonElement;
    expect(assignBtn.disabled).toBe(true);
    expect(screen.getByLabelText('No lecturer assigned').textContent).toBe('—');
    expect(screen.getByLabelText('No tutors assigned').textContent).toBe('—');
    expect(screen.getByText('Class attendance')).toBeTruthy();
  });

  it('still renders Teaching staff and Assign staff button when course assignments request fails', async () => {
    mocks.getCourseTutorAssignments.mockRejectedValue(new Error('No offering found for this term.'));
    render(
      <ToastProvider>
        <MemoryRouter initialEntries={['/admin/courses/BMIT3173']}>
          <Routes>
            <Route path="/admin/courses/:courseCode" element={<CourseDetailsPage />} />
          </Routes>
        </MemoryRouter>
      </ToastProvider>,
    );

    await screen.findByText('No offering found for this term.');
    expect(screen.getByText('Teaching staff')).toBeTruthy();
    expect((screen.getByRole('button', { name: 'Assign staff' }) as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getByText('Class attendance')).toBeTruthy();
  });

  it('computes real class attendance rates from /attendance/records and removes demo data badge', async () => {
    mocks.getCourseTutorAssignments.mockResolvedValue({
      course: { code: 'COURSE101', name: 'Example Course' },
      term: '202612',
      offerings: [
        {
          offering_code: 'COURSE101-202612',
          lecturers: [{ tutor_number: 'T001', name: 'Dr. Lim' }],
          tutors: [{ tutor_number: 'T002', name: 'Ms. Tan' }],
          classes: [
            {
              class_id: 10,
              class_code: 'T1',
              class_type: 'tutorial',
              tutor_number: 'T002',
              tutor_name: 'Ms. Tan',
              academic_groups: ['RSW2S1G1'],
            },
            {
              class_id: 11,
              class_code: 'L1',
              class_type: 'lecture',
              tutor_number: 'T001',
              tutor_name: 'Dr. Lim',
              academic_groups: ['RSW2S1G1'],
            },
            {
              class_id: 12,
              class_code: 'P1',
              class_type: 'practical',
              tutor_number: 'T002',
              tutor_name: 'Ms. Tan',
              academic_groups: ['RSW2S1G1'],
            },
          ],
        },
      ],
    });
    mocks.getAttendanceRecords
      .mockResolvedValueOnce({
        records: [
          {
            student_id: 1,
            session_id: 101,
            course_code: 'COURSE101',
            course_name: 'Example Course',
            class_code: 'T1',
            class_type: 'tutorial',
            session_date: '2026-12-06',
            attendance_status: 'present',
            verification_status: 'verified',
            checked_in_at: '2026-12-06T02:03:00+00:00',
          },
          {
            student_id: 2,
            session_id: 101,
            course_code: 'COURSE101',
            course_name: 'Example Course',
            class_code: 'T1',
            class_type: 'tutorial',
            session_date: '2026-12-06',
            attendance_status: 'late',
            verification_status: 'pending',
            checked_in_at: '2026-12-06T02:20:00+00:00',
          },
          {
            student_id: 3,
            session_id: 102,
            course_code: 'OTHER999',
            course_name: 'Other Course',
            class_code: 'T1',
            class_type: 'tutorial',
            session_date: '2026-12-06',
            attendance_status: 'absent',
            verification_status: 'verified',
            checked_in_at: null,
          },
        ],
        pagination: { total: 4, per_page: 100, current_page: 1, last_page: 2 },
      })
      .mockResolvedValueOnce({
        records: [
          {
            student_id: 4,
            session_id: 103,
            course_code: 'COURSE101',
            course_name: 'Example Course',
            class_code: 'L1',
            class_type: 'lecture',
            session_date: '2026-12-07',
            attendance_status: 'absent',
            verification_status: 'verified',
            checked_in_at: null,
          },
          {
            student_id: 5,
            session_id: 103,
            course_code: 'COURSE101',
            course_name: 'Example Course',
            class_code: 'L1',
            class_type: 'lecture',
            session_date: '2026-12-07',
            attendance_status: 'present',
            verification_status: 'verified',
            checked_in_at: '2026-12-07T02:01:00+00:00',
          },
        ],
        pagination: { total: 4, per_page: 100, current_page: 2, last_page: 2 },
      });

    render(
      <ToastProvider>
        <MemoryRouter initialEntries={['/admin/courses/COURSE101']}>
          <Routes>
            <Route path="/admin/courses/:courseCode" element={<CourseDetailsPage />} />
          </Routes>
        </MemoryRouter>
      </ToastProvider>,
    );

    await screen.findByText('Class attendance');
    expect(screen.queryByText('Demo data')).toBeNull();
    expect(mocks.getAttendanceRecords).toHaveBeenNthCalledWith(
      1,
      { page: 1, per_page: 100 },
      expect.any(AbortSignal),
    );
    expect(mocks.getAttendanceRecords).toHaveBeenNthCalledWith(
      2,
      { page: 2, per_page: 100 },
      expect.any(AbortSignal),
    );
    expect(screen.getAllByText('100.0%').length).toBeGreaterThan(0);
    expect(screen.getAllByText('2/2').length).toBeGreaterThan(0);
    expect(screen.getAllByText('50.0%').length).toBeGreaterThan(0);
    expect(screen.getAllByText('1/2').length).toBeGreaterThan(0);
    expect(screen.getByText('4 records')).toBeTruthy();
  });

  it('shows a warning and dashes when /attendance/records fails without hiding classes', async () => {
    mocks.getCourseTutorAssignments.mockResolvedValue({
      course: { code: 'COURSE101', name: 'Example Course' },
      term: '202612',
      offerings: [
        {
          offering_code: 'COURSE101-202612',
          lecturers: [],
          tutors: [{ tutor_number: 'T002', name: 'Ms. Tan' }],
          classes: [
            {
              class_id: 10,
              class_code: 'T1',
              class_type: 'tutorial',
              tutor_number: 'T002',
              tutor_name: 'Ms. Tan',
              academic_groups: ['RSW2S1G1'],
            },
          ],
        },
      ],
    });
    mocks.getAttendanceRecords.mockRejectedValue(new Error('Attendance records service unavailable.'));

    render(
      <ToastProvider>
        <MemoryRouter initialEntries={['/admin/courses/COURSE101']}>
          <Routes>
            <Route path="/admin/courses/:courseCode" element={<CourseDetailsPage />} />
          </Routes>
        </MemoryRouter>
      </ToastProvider>,
    );

    await screen.findByText('Could not load class attendance');
    expect(screen.getByText('Attendance records service unavailable.')).toBeTruthy();
    expect(screen.getAllByText('T1').length).toBeGreaterThan(0);
  });

  it('creates a course in live mode even when the backend returns 204 (null)', async () => {
    mocks.createCourse.mockResolvedValue(null);
    render(
      <ToastProvider>
        <MemoryRouter initialEntries={['/admin/courses/new']}>
          <Routes>
            <Route path="/admin/courses/new" element={<CreateCoursePage />} />
            <Route path="/admin/courses" element={<p>Courses directory</p>} />
          </Routes>
        </MemoryRouter>
      </ToastProvider>,
    );

    fireEvent.change(screen.getByLabelText('Course code'), { target: { value: 'bmit3173' } });
    fireEvent.change(screen.getByLabelText('Course name'), { target: { value: 'Integrative Programming' } });
    fireEvent.click(screen.getByRole('button', { name: 'Create course' }));

    await waitFor(() =>
      expect(mocks.createCourse).toHaveBeenCalledWith({
        code: 'BMIT3173',
        name: 'Integrative Programming',
        faculty_code: 'FOCS',
        lecture_hours: 2,
        tutorial_hours: 1,
        practical_hours: 2,
      }),
    );
    await screen.findByText('Courses directory');
  });
});
