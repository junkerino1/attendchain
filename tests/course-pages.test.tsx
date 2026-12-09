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
  createCourse: vi.fn(),
  isExternalBackendEnabled: vi.fn(),
}));

vi.mock('../src/services/api', () => ({
  api: {
    getCourseTutorAssignments: mocks.getCourseTutorAssignments,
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
