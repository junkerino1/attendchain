import React from 'react';

/**
 * Product mark: three register cells (present, late, absent), the same
 * vocabulary as the RegisterStrip used throughout the app.
 */
export const BrandMark: React.FC<{ className?: string }> = ({ className = '' }) => (
  <span className={`inline-flex items-end gap-[3px] ${className}`} aria-hidden>
    <span className="block w-[7px] h-[18px] rounded-[2px] bg-ink" />
    <span
      className="block w-[7px] h-[18px] rounded-[2px] border border-late"
      style={{ background: 'linear-gradient(to top, var(--late) 50%, transparent 50%)' }}
    />
    <span className="block w-[7px] h-[18px] rounded-[2px] border-[1.5px] border-attention" />
  </span>
);

export const Wordmark: React.FC<{ className?: string }> = ({ className = '' }) => (
  <span className={`inline-flex items-center gap-2.5 ${className}`}>
    <BrandMark />
    <span className="leading-none">
      <span className="block text-[15px] font-semibold tracking-[-0.01em] text-ink">TAR UMT</span>
      <span className="block text-[12px] text-ink-2 mt-0.5">Attendance</span>
    </span>
  </span>
);
