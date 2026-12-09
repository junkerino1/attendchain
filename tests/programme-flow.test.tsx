// @vitest-environment jsdom
import React from 'react';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ProgrammePage } from '../src/pages/admin/ProgrammePage';
import { ProgrammeDetailsPage } from '../src/pages/admin/ProgrammeDetailsPage';
import { AcademicLevelStudentsPage } from '../src/pages/admin/AcademicLevelStudentsPage';
import { StudentDistributionModal } from '../src/components/common/StudentDistributionModal';
import { ToastProvider } from '../src/context/ToastContext';
import { parseProgramme, parseProgrammes } from '../src/services/programmes';
import { HttpError } from '../src/services/httpError';
const mocks = vi.hoisted(() => ({ getProgrammes: vi.fn(), getProgramme: vi.fn(), createProgramme: vi.fn(), getFacultyCourses: vi.fn(), getTermCodes: vi.fn(), currentTerm: vi.fn(), groupStudents: vi.fn(), distributeStudents: vi.fn() }));
vi.mock('../src/services/api', () => ({ api: { getProgrammes: mocks.getProgrammes, getProgramme: mocks.getProgramme, createProgramme: mocks.createProgramme, getFacultyCourses: mocks.getFacultyCourses, getTermCodes: mocks.getTermCodes, catalogue: { currentTerm: mocks.currentTerm, groupStudents: mocks.groupStudents, distributeStudents: mocks.distributeStudents } } }));
vi.mock('../src/context/AuthContext', () => ({ useAuth: () => ({ user: { email: 'admin@example.test', role: 'admin', faculty: 'FOCS' } }) }));
vi.mock('../src/components/layout/AppLayout', () => ({ AppLayout: ({ children }: React.PropsWithChildren) => <>{children}</> }));
vi.mock('../src/components/layout/Page', () => ({ Page: ({ children, title, actions }: React.PropsWithChildren<{ title: string; actions?: React.ReactNode }>) => <><h1>{title}</h1>{actions}{children}</> }));
vi.mock('../src/components/common/AcademicSurface', () => ({ AcademicSurface: ({ children }: React.PropsWithChildren) => <>{children}</> }));
vi.mock('../src/components/common/LoadingIndicator', () => ({ LoadingIndicator: ({ label }: { label: string }) => <div role="status">{label}</div> }));
vi.mock('antd', async (original) => ({
  ...await original<typeof import('antd')>(),
  Menu: ({ items, onClick, selectedKeys, 'aria-label': label }: { items: { key: string; label: React.ReactNode }[]; onClick: (value: { key: string }) => void; selectedKeys: string[]; 'aria-label': string }) => <nav aria-label={label}>{items.map((item) => <button key={item.key} aria-pressed={selectedKeys.includes(item.key)} onClick={() => onClick({ key: item.key })}>{item.label}</button>)}</nav>,
  Select: ({ id, value, onChange, options = [], disabled, 'aria-label': label }: { id?: string; value?: string | number; onChange: (value: any) => void; options?: { value: string | number; label: string }[]; disabled?: boolean; 'aria-label'?: string }) => <select id={id} aria-label={label} value={value ?? ''} disabled={disabled} onChange={(event) => onChange(options.find((option) => String(option.value) === event.target.value)?.value)}>{options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</select>,
}));
const group = { id: 11, academic_group: 'RSD2S3G1', cohort_id: 1, intake_code: '202605', group_number: 1, term: '202701', start_date: '2027-01-18', end_date: '2027-04-25', total_students: 1 };
const level = { id: 6, academic_level: 'RSD2S3', year: 2, semester: 3, courses: [], academic_groups: [group, { ...group, id: 12, academic_group: 'RSD2S3G2', group_number: 2, cohort_id: 2, intake_code: '202601' }, { ...group, id: 21, term: '202601', intake_code: '202501', total_students: 0 }], course_offerings: [] };
const programme = { id: 1, code: 'RSD', name: 'Degree in Software System Development', faculty: { code: 'FOCS', name: 'Computing' }, total_students: 2, total_groups: 2, cohorts: [], academic_levels: [{ ...level, id: 1, academic_level: 'RSD1S1', year: 1, semester: 1, academic_groups: [] }, level] };
const roster = (id: number) => ({ academic_group_id: id, academic_group: id === 12 ? 'RSD2S3G2' : 'RSD2S3G1', term: id === 21 ? '202601' : '202701', intake_code: id === 12 ? '202601' : '202605', total_students: id === 21 ? 0 : 1, students: id === 21 ? [] : [{ student_number: id === 11 ? 'S001' : 'S002', name: id === 11 ? null : 'Example Student' }] });
const result = { duplicates_skipped: 0, academic_level: 'RSD2S3', term: '202701', intake_code: '202605', max_students_per_group: 15, total_students: 20, students_added: 20, student_profiles_created: 20, already_enrolled_skipped: 0, groups_created: 2, groups_reused: 0, groups: [{ id: 11, academic_group: 'RSD2S3G1', student_count: 10, student_numbers: ['S001'] }, { id: 12, academic_group: 'RSD2S3G2', student_count: 10, student_numbers: ['S002'] }], moved_students: [] };
beforeEach(() => {
  vi.resetAllMocks();
  vi.stubGlobal('matchMedia', vi.fn().mockImplementation((query) => ({ matches: false, media: query, onchange: null, addListener: vi.fn(), removeListener: vi.fn(), addEventListener: vi.fn(), removeEventListener: vi.fn(), dispatchEvent: vi.fn() })));
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  mocks.getProgrammes.mockResolvedValue([programme]); mocks.getProgramme.mockResolvedValue(programme); mocks.createProgramme.mockResolvedValue('Programme created successfully.');
  mocks.getFacultyCourses.mockResolvedValue([
    { id: 1, code: 'BMCS2063', name: 'DATA STRUCTURES', total_students: null, lecturer: null, faculty: { id: 1, code: 'FOCS', name: 'Computing' } },
    { id: 2, code: 'BMSE2163', name: 'SOFTWARE TESTING', total_students: null, lecturer: null, faculty: { id: 1, code: 'FOCS', name: 'Computing' } },
    { id: 3, code: 'BMIT2013', name: 'WEB DEVELOPMENT', total_students: null, lecturer: null, faculty: { id: 1, code: 'FOCS', name: 'Computing' } },
  ]);
  mocks.getTermCodes.mockResolvedValue(['202601', '202701']); mocks.currentTerm.mockResolvedValue('202701');
  mocks.groupStudents.mockImplementation(async (id) => roster(id)); mocks.distributeStudents.mockResolvedValue(result);
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });
function renderFlow(path = '/admin/programmes/RSD/levels/RSD2S3?group=11') {
  return render(<ToastProvider><MemoryRouter initialEntries={[path]}><Routes>
    <Route path="/admin/programmes" element={<ProgrammePage />} />
    <Route path="/admin/programmes/:programmeCode" element={<ProgrammeDetailsPage />} />
    <Route path="/admin/programmes/:programmeCode/levels/:academicLevel" element={<AcademicLevelStudentsPage />} />
  </Routes></MemoryRouter></ToastProvider>);
}
describe('programme navigation and enrolment UI', () => {
  it('navigates programme → levels → selected group students without term or intake clutter', async () => {
    renderFlow('/admin/programmes');
    fireEvent.click(await screen.findByRole('button', { name: `View ${programme.name}` }));
    fireEvent.click(await screen.findByRole('button', { name: 'View groups for RSD2S3' }));
    await screen.findByRole('button', { name: /RSD2S3G1/ });
    expect(screen.queryByLabelText('Term')).toBeNull();
    expect(screen.queryByText(/Intake/)).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /RSD2S3G1/ }));
    await screen.findByText('S001'); expect(screen.getByLabelText('Account name not available')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: /RSD2S3G2/ }));
    await screen.findByText('S002'); expect(screen.queryByText('S001')).toBeNull();
    expect(mocks.groupStudents).toHaveBeenLastCalledWith(12, expect.any(AbortSignal));
  });
  it('ignores an earlier group response after switching groups', async () => {
    let resolve!: (value: ReturnType<typeof roster>) => void;
    mocks.groupStudents.mockImplementationOnce(() => new Promise((done) => { resolve = done; }));
    renderFlow(); await waitFor(() => expect(mocks.groupStudents).toHaveBeenCalledTimes(1));
    const signal = mocks.groupStudents.mock.calls[0][1];
    fireEvent.click(screen.getByRole('button', { name: /RSD2S3G2/ }));
    await screen.findByText('S002'); expect(signal.aborted).toBe(true);
    await act(async () => { resolve(roster(11)); });
    expect(screen.queryByText('S001')).toBeNull(); expect(screen.getByText('S002')).toBeTruthy();
  });
  it('submits the level allocation with the simplified modal and refreshes metadata and roster', async () => {
    renderFlow(); await screen.findByText('S001');
    fireEvent.click(screen.getByRole('button', { name: 'Enrol students' }));
    const dialog = await screen.findByRole('dialog', { name: /Enrol students for:\s*RSD2S3/ });
    expect(within(dialog).queryByText(/Current term/i)).toBeNull();
    expect(within(dialog).getByLabelText('Max student per group')).toBeTruthy();
    fireEvent.change(within(dialog).getByLabelText('Student ID'), { target: { value: 'S001\nS002' } });
    fireEvent.click(within(dialog).getByRole('button', { name: 'Enrol & distribute' }));
    await screen.findByText('20 students added');
    expect(mocks.distributeStudents).toHaveBeenCalledWith({ academic_level: 'RSD2S3', max_students_per_group: 15, student_numbers: ['S001', 'S002'] }, '202701');
    await waitFor(() => expect(mocks.getProgramme).toHaveBeenCalledTimes(2));
    await waitFor(() => expect(mocks.groupStudents.mock.calls.length).toBeGreaterThanOrEqual(2));
    expect(screen.queryByRole('button', { name: 'Enrol & distribute' })).toBeNull();
    const completed = screen.getByRole('dialog', { name: 'Enrolment complete' });
    fireEvent.click(within(completed).getAllByRole('button', { name: 'View students' })[1]);
    await screen.findByText('S002'); expect(screen.queryByRole('dialog')).toBeNull();
  });
  it('retains entered student IDs after a conflict and never reports success', async () => {
    mocks.distributeStudents.mockRejectedValue(new HttpError('This term has a published timetable.', 409)); const saved = vi.fn();
    render(<StudentDistributionModal academicLevel="RSD2S3" currentTerm="202701" onClose={vi.fn()} onSaved={saved} onViewGroup={vi.fn()} />);
    fireEvent.change(screen.getByLabelText('Student ID'), { target: { value: '0001\n0002' } });
    fireEvent.click(screen.getByRole('button', { name: 'Enrol & distribute' }));
    await screen.findByText('This term has a published timetable.');
    expect((screen.getByLabelText('Student ID') as HTMLTextAreaElement).value).toBe('0001\n0002');
    expect(saved).not.toHaveBeenCalled(); expect(mocks.distributeStudents).toHaveBeenCalledTimes(1);
  });
  it('provides enrolment from an empty academic level and uses no guessed group IDs', async () => {
    mocks.getProgramme.mockResolvedValue({ ...programme, academic_levels: [{ ...level, academic_groups: [] }] });
    renderFlow(); await screen.findByText('No academic groups found.');
    expect(mocks.groupStudents).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Enrol students to create groups' }));
    expect(await screen.findByRole('dialog', { name: /Enrol students for:\s*RSD2S3/ })).toBeTruthy();
  });
  it('displays programme catalogue cards and expands included courses per academic level', async () => {
    const levelWithCourses = {
      ...level,
      courses: [
        { code: 'BMIT3173', name: 'INTEGRATIVE PROGRAMMING', requirement_type: 'compulsory' },
        { code: 'BACS2023', name: 'OBJECT-ORIENTED PROGRAMMING', requirement_type: 'elective' },
      ],
    };
    const detailedProgramme = { ...programme, academic_levels: [{ ...level, id: 1, academic_level: 'RSD1S1', year: 1, semester: 1, academic_groups: [] }, levelWithCourses] };
    mocks.getProgrammes.mockResolvedValue([{ ...programme, cohorts: [], academic_levels: [] }]);
    mocks.getProgramme.mockResolvedValue(detailedProgramme);
    renderFlow('/admin/programmes');
    const card = await screen.findByRole('article', { name: 'RSD' });
    expect(within(card).getByText('FOCS')).toBeTruthy();
    expect(within(card).getByText('Degree in Software System Development')).toBeTruthy();
    fireEvent.click(within(card).getByRole('button', { name: `View ${programme.name}` }));

    const levelCard = await screen.findByRole('article', { name: 'RSD2S3' });
    expect(mocks.getProgramme).toHaveBeenCalledWith('RSD', expect.any(AbortSignal));
    const toggle = within(levelCard).getByRole('button', { name: /Included courses \(2\)/ });
    expect(toggle.getAttribute('aria-expanded')).toBe('false');
    expect(screen.queryByText('BMIT3173')).toBeNull();

    fireEvent.click(toggle);
    expect(toggle.getAttribute('aria-expanded')).toBe('true');
    const overlay = await screen.findByRole('region', { name: 'Included courses for RSD2S3' });
    expect(within(overlay).getByText('BMIT3173')).toBeTruthy();
    expect(within(overlay).getByText('Integrative Programming')).toBeTruthy();
    expect(within(overlay).getByText('BACS2023')).toBeTruthy();
    expect(within(overlay).getByText('Object-Oriented Programming')).toBeTruthy();
    expect(within(levelCard).queryByText('BMIT3173')).toBeNull();
  });
  it('parses and displays summary /programme responses with total_students and total_groups', async () => {
    const parsed = parseProgrammes({
      status: 200,
      success: true,
      message: 'Programmes retrieved successfully.',
      data: {
        programmes: [
          {
            id: 2,
            code: 'RIS',
            name: 'Degree In Information Security',
            faculty: { code: 'FOCS', name: 'Faculty of Computer Science' },
            total_students: 25,
            total_groups: 5,
          },
        ],
      },
    });
    mocks.getProgrammes.mockResolvedValue(parsed);
    renderFlow('/admin/programmes');
    const card = await screen.findByRole('article', { name: 'RIS' });
    expect(within(card).getByText('FOCS')).toBeTruthy();
    expect(within(card).getByText('25')).toBeTruthy();
    expect(within(card).getByText(/students enrolled/)).toBeTruthy();
    expect(within(card).getByText('5 groups')).toBeTruthy();
  });
  it('parses GET /programme/{code} detail response with levels, courses and groups', () => {
    const parsed = parseProgramme({
      status: 200,
      success: true,
      message: 'Programme retrieved successfully.',
      data: {
        programme: {
          id: 2,
          code: 'RIS',
          name: 'Degree In Information Security',
          faculty: { code: 'FOCS', name: 'Faculty of Computer Science' },
          total_students: 25,
          total_groups: 5,
          cohorts: [{ id: 2, intake_code: '202701', total_students: 25 }],
          academic_levels: [
            {
              id: 2,
              academic_level: 'RIS2S3',
              year: 2,
              semester: 3,
              courses: [{ code: 'BMCS2003', name: 'ARTIFICIAL INTELLIGENCE', requirement_type: 'compulsory' }],
              academic_groups: [
                {
                  id: 6,
                  academic_group: 'RIS2S3G1',
                  cohort_id: 2,
                  intake_code: '202701',
                  group_number: 1,
                  term: '202701',
                  start_date: '2027-01-18',
                  end_date: '2027-04-25',
                  total_students: 5,
                },
              ],
              course_offerings: [
                { offering_code: '202701-BMCS2003', course_code: 'BMCS2003', course_name: 'ARTIFICIAL INTELLIGENCE', term: '202701' },
              ],
            },
          ],
        },
      },
    });
    expect(parsed.code).toBe('RIS');
    expect(parsed.total_students).toBe(25);
    expect(parsed.total_groups).toBe(5);
    expect(parsed.academic_levels[0].academic_level).toBe('RIS2S3');
    expect(parsed.academic_levels[0].courses[0].code).toBe('BMCS2003');
    expect(parsed.academic_levels[0].academic_groups[0].academic_group).toBe('RIS2S3G1');
  });
  it('opens Add programme modal, prevents duplicate course picks across semesters, and submits academic_levels', async () => {
    renderFlow('/admin/programmes');
    fireEvent.click(await screen.findByRole('button', { name: 'Add programme' }));
    const dialog = await screen.findByRole('dialog', { name: 'Add programme' });

    fireEvent.change(within(dialog).getByLabelText('Programme code'), { target: { value: 'rsd' } });
    fireEvent.change(within(dialog).getByLabelText('Programme name'), { target: { value: 'Degree In Software System Development' } });

    await within(dialog).findByText('BMCS2063');
    const sem1Checkboxes = within(dialog).getAllByRole('checkbox');
    fireEvent.click(sem1Checkboxes[0]); // BMCS2063
    fireEvent.click(sem1Checkboxes[2]); // BMSE2163

    fireEvent.click(within(dialog).getByRole('button', { name: 'Add semester' }));
    const pickedTags = within(dialog).getAllByText('Picked in Y1S1');
    expect(pickedTags).toHaveLength(2);

    const allCheckboxes = within(dialog).getAllByRole('checkbox') as HTMLInputElement[];
    // First 3 belong to Sem 1 (BMCS2063, BMIT2013, BMSE2163), next 3 belong to Sem 2
    expect(allCheckboxes[3].disabled).toBe(true);  // BMCS2063 disabled in Sem 2
    expect(allCheckboxes[4].disabled).toBe(false); // BMIT2013 selectable in Sem 2
    expect(allCheckboxes[5].disabled).toBe(true);  // BMSE2163 disabled in Sem 2

    fireEvent.click(allCheckboxes[4]); // pick BMIT2013 in Sem 2
    fireEvent.click(within(dialog).getByRole('button', { name: 'Create programme' }));

    await waitFor(() => expect(mocks.createProgramme).toHaveBeenCalledWith({
      code: 'RSD',
      name: 'Degree In Software System Development',
      faculty_code: 'FOCS',
      academic_levels: [
        { year: 1, semester: 1, course_codes: ['BMCS2063', 'BMSE2163'] },
        { year: 1, semester: 2, course_codes: ['BMIT2013'] },
      ],
    }));
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
    await waitFor(() => expect(mocks.getProgrammes).toHaveBeenCalledTimes(2));
  });
});
