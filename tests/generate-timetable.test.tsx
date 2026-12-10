// @vitest-environment jsdom
import React from 'react';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { GenerateTimetablePage } from '../src/pages/admin/GenerateTimetablePage';
import { parseConfirmOfferings } from '../src/services/timetableOptions';

const mocks = vi.hoisted(() => ({
  getTermCodes: vi.fn(),
  getAcademicLevels: vi.fn(),
  currentTerm: vi.fn(),
  confirmOfferings: vi.fn(),
  generateTimetableDraft: vi.fn(),
}));

vi.mock('../src/services/api', () => ({
  api: {
    getTermCodes: mocks.getTermCodes,
    getAcademicLevels: mocks.getAcademicLevels,
    confirmOfferings: mocks.confirmOfferings,
    generateTimetableDraft: mocks.generateTimetableDraft,
    catalogue: { currentTerm: mocks.currentTerm },
  },
}));
vi.mock('../src/context/AuthContext', () => ({
  useAuth: () => ({ user: { email: 'admin@example.test', role: 'admin', faculty: 'FOCS' } }),
}));
vi.mock('../src/components/layout/AppLayout', () => ({
  AppLayout: ({ children }: React.PropsWithChildren) => <>{children}</>,
}));
vi.mock('../src/components/layout/Page', () => ({
  Page: ({ children, title }: React.PropsWithChildren<{ title: string }>) => (
    <>
      <h1>{title}</h1>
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
vi.mock('antd', async (original) => ({
  ...(await original<typeof import('antd')>()),
  Select: ({
    id,
    value,
    onChange,
    options = [],
    disabled,
    'aria-label': label,
  }: {
    id?: string;
    value?: string;
    onChange: (value: string) => void;
    options?: { value: string; label: string }[];
    disabled?: boolean;
    'aria-label'?: string;
  }) => (
    <select
      id={id}
      aria-label={label}
      value={value ?? ''}
      disabled={disabled}
      onChange={(event) => onChange(event.target.value)}
    >
      {options.map((option) => (
        <option key={option.value} value={option.value}>
          {option.label}
        </option>
      ))}
    </select>
  ),
}));

const samplePayload = {
  status: 201,
  success: true,
  message: 'Course offerings created successfully.',
  data: {
    term: '202701',
    created_count: 2,
    offerings: [
      {
        offering_code: '202701-BMCS2053',
        term: '202701',
        academic_level: ['RIS3S2', 'RSD3S2'],
        staff_assigned: true,
        classes: [
          {
            class_id: 101,
            class_code: 'BMCS2053-L01',
            class_type: 'lecture',
            hours: 2,
            sessions_per_week: 1,
            tutor_number: '8787',
            tutor_name: 'Tutor 8787',
            academic_group_ids: [1, 2, 3],
          },
        ],
      },
      {
        offering_code: '202701-BMCS2063',
        term: '202701',
        academic_level: ['RSD3S2'],
        staff_assigned: true,
        classes: [
          {
            class_id: 104,
            class_code: 'BMCS2063-L01',
            class_type: 'lecture',
            hours: 2,
            sessions_per_week: 1,
            tutor_number: '8787',
            tutor_name: 'Tutor 8787',
            academic_group_ids: [1, 2],
          },
        ],
      },
    ],
  },
  meta: { timestamp: '2026-12-10T02:37:00Z' },
};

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
  vi.stubGlobal(
    'ResizeObserver',
    class {
      observe() {}
      unobserve() {}
      disconnect() {}
    },
  );
  mocks.getTermCodes.mockResolvedValue(['202701', '202702']);
  mocks.getAcademicLevels.mockResolvedValue(['RIS3S2', 'RSD3S2']);
  mocks.currentTerm.mockResolvedValue('202701');
  mocks.confirmOfferings.mockResolvedValue(parseConfirmOfferings(samplePayload));
  mocks.generateTimetableDraft.mockResolvedValue({ draft_id: 42, version: 3 });
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

function renderPage() {
  return render(
    <MemoryRouter initialEntries={['/admin/timetable/new']}>
      <Routes>
        <Route path="/admin/timetable/new" element={<GenerateTimetablePage />} />
        <Route path="/admin/timetable/:timetableId" element={<p>Timetable detail view</p>} />
      </Routes>
    </MemoryRouter>,
  );
}

describe('GenerateTimetablePage Confirm offering gate', () => {
  it('parses POST /api/offerings response payload', () => {
    const parsed = parseConfirmOfferings(samplePayload);
    expect(parsed.term).toBe('202701');
    expect(parsed.created_count).toBe(2);
    expect(parsed.message).toBe('Course offerings created successfully.');
    expect(parsed.offerings).toHaveLength(2);
    expect(parsed.offerings[0].classes[0].class_code).toBe('BMCS2053-L01');
  });

  it('keeps Generate draft disabled until Confirm offering succeeds and resets on term change', async () => {
    renderPage();
    const generateBtn = (await screen.findByRole('button', { name: 'Generate draft' })) as HTMLButtonElement;
    const confirmBtn = screen.getByRole('button', { name: 'Confirm offering' }) as HTMLButtonElement;

    expect(confirmBtn.disabled).toBe(false);
    expect(generateBtn.disabled).toBe(true);

    // Failed confirmation keeps Generate draft disabled
    mocks.confirmOfferings.mockRejectedValueOnce(new Error('Missing staff assignment.'));
    fireEvent.click(confirmBtn);
    await screen.findByText('Missing staff assignment.');
    expect(generateBtn.disabled).toBe(true);
    expect(mocks.generateTimetableDraft).not.toHaveBeenCalled();

    // Successful confirmation unlocks Generate draft
    fireEvent.click(confirmBtn);
    await waitFor(() => expect(mocks.confirmOfferings).toHaveBeenLastCalledWith('202701', expect.any(AbortSignal)));
    await screen.findByText('Course offerings created successfully.');
    expect(screen.getByText(/202701-BMCS2053/)).toBeTruthy();
    expect(generateBtn.disabled).toBe(false);

    // Changing term requires re-confirming
    fireEvent.change(screen.getByLabelText('Term'), { target: { value: '202702' } });
    expect(generateBtn.disabled).toBe(true);

    // Confirm for 202702 then generate
    fireEvent.click(confirmBtn);
    await waitFor(() => expect(mocks.confirmOfferings).toHaveBeenLastCalledWith('202702', expect.any(AbortSignal)));
    await waitFor(() => expect(generateBtn.disabled).toBe(false));

    fireEvent.click(generateBtn);
    await waitFor(() =>
      expect(mocks.generateTimetableDraft).toHaveBeenCalledWith({ term_code: '202702' }, expect.any(AbortSignal)),
    );
    const modal = await screen.findByRole('dialog');
    expect(within(modal).getByText('Draft version 3 generated')).toBeTruthy();
    expect(within(modal).getByRole('button', { name: 'View draft timetable' })).toBeTruthy();
  });
});
