import React from 'react';
import { Mark, summarise } from '../../lib/register';

interface RegisterStripProps {
  marks: Mark[];
  /** `sm` for table rows, `md` for cards, `lg` for hero moments. */
  size?: 'sm' | 'md' | 'lg';
  /** Show "11 present · 1 late · 2 absent" under the strip. */
  showSummary?: boolean;
  className?: string;
}

const CELL = {
  sm: 'w-2 h-3.5 rounded-[2px]',
  md: 'w-3 h-5 rounded-[3px]',
  lg: 'w-4 h-7 rounded-[4px]',
};

const GAP = { sm: 'gap-[3px]', md: 'gap-1', lg: 'gap-1.5' };

/**
 * The signature element: one cell per class session, read left to right like a
 * paper attendance register.
 *
 * Shape carries meaning as well as colour, so it survives colour blindness and
 * greyscale printing (HIG accessibility.md: don't rely on colour alone):
 *   present  = solid cell
 *   late     = lower half filled
 *   absent   = hollow crimson outline
 *   upcoming = faint dashed outline
 */
export const RegisterStrip: React.FC<RegisterStripProps> = ({
  marks,
  size = 'md',
  showSummary = false,
  className = '',
}) => {
  const s = summarise(marks);
  const label = `${s.present} present, ${s.late} late, ${s.absent} absent${
    s.upcoming ? `, ${s.upcoming} still to come` : ''
  }`;

  return (
    <div className={className}>
      <div role="img" aria-label={label} title={label} className={`flex items-end ${GAP[size]}`}>
        {marks.map((m, i) => (
          <RegisterCell key={i} mark={m} className={CELL[size]} />
        ))}
      </div>
      {showSummary && (
        <div className="t-caption text-ink-2 mt-2 tabular-nums">
          {s.present} present · {s.late} late · {s.absent} absent
          {s.upcoming > 0 && <span className="text-ink-3"> · {s.upcoming} to come</span>}
        </div>
      )}
    </div>
  );
};

export const RegisterCell: React.FC<{ mark: Mark; className?: string }> = ({ mark, className = '' }) => {
  switch (mark) {
    case 'present':
      return <span className={`block bg-ink ${className}`} />;
    case 'late':
      return (
        <span
          className={`block border border-late ${className}`}
          style={{ background: 'linear-gradient(to top, var(--late) 50%, transparent 50%)' }}
        />
      );
    case 'absent':
      return <span className={`block border-[1.5px] border-attention bg-attention-tint ${className}`} />;
    default:
      return <span className={`block border border-dashed border-line-strong ${className}`} />;
  }
};

/** Key for the strip. Place once per page, near the first strip. */
export const RegisterLegend: React.FC<{ className?: string }> = ({ className = '' }) => (
  <div className={`flex flex-wrap items-center gap-x-4 gap-y-1 t-caption text-ink-2 ${className}`}>
    {(['present', 'late', 'absent', 'upcoming'] as Mark[]).map((m) => (
      <span key={m} className="inline-flex items-center gap-1.5">
        <RegisterCell mark={m} className="w-2.5 h-4 rounded-[2px]" />
        {m === 'upcoming' ? 'To come' : m[0].toUpperCase() + m.slice(1)}
      </span>
    ))}
  </div>
);
