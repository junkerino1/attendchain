import React from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import { Status } from '../../src/components/attendance/AttendanceCommon';

vi.mock('../../src/components/common/Badge', () => ({ Badge: ({ children, variant }: React.PropsWithChildren<{ variant: string }>) => <span data-variant={variant}>{children}</span> }));
afterEach(cleanup);

it('uses a neutral badge for excused attendance', () => {
  render(<Status value="excused" />);
  expect(screen.getByText('Excused').getAttribute('data-variant')).toBe('neutral');
});

it('shows no required verification as neutral rather than verified green', () => {
  render(<Status value="not_required" />);
  expect(screen.getByText('Not required').getAttribute('data-variant')).toBe('neutral');
});

it('preserves present and absent status meanings', () => {
  render(<><Status value="present" /><Status value="absent" /></>);
  expect(screen.getByText('Present').getAttribute('data-variant')).toBe('success');
  expect(screen.getByText('Absent').getAttribute('data-variant')).toBe('danger');
});
