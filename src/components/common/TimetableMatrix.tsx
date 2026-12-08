import React, { useState } from 'react';
import { Badge } from './Badge';
import { Card } from './Card';
import { TimetableSlot } from '../../types';
import { Button } from 'antd';
import { LockFilled, UnlockOutlined } from '@ant-design/icons';

const FIRST_HOUR = 8;
const LAST_HOUR = 20;
const HOURS = Array.from({ length: LAST_HOUR - FIRST_HOUR }, (_, index) => FIRST_HOUR + index);

const ALL_DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

interface PlacedSlot {
  slot: TimetableSlot;
  startCol: number; // Hour at the start of the block
  endCol: number;   // Exclusive end hour
  span: number;
}

function parseSlotHours(slot: TimetableSlot): PlacedSlot {
  const [sh, sm] = (slot.start_time || '08:00').split(':').map(Number);
  const [eh, em] = (slot.end_time || '10:00').split(':').map(Number);
  const startFloat = (Number.isNaN(sh) ? 8 : sh) + (Number.isNaN(sm) ? 0 : sm) / 60;
  const endFloat = (Number.isNaN(eh) ? startFloat + 2 : eh) + (Number.isNaN(em) ? 0 : em) / 60;
  const rawDuration = Math.max(1, endFloat - startFloat);
  const span = Math.max(1, Math.round(rawDuration));
  const startCol = Math.max(FIRST_HOUR, Math.min(LAST_HOUR - 1, Math.floor(startFloat)));
  const clampedSpan = Math.max(1, Math.min(LAST_HOUR - startCol, span));
  return {
    slot,
    startCol,
    endCol: startCol + clampedSpan,
    span: clampedSpan,
  };
}

/**
 * Packs a day's slots into non-overlapping horizontal tracks so that even if
 * multiple programmes have classes at the same time on the same day, the HTML
 * `<table>` renders multiple sub-rows (`rowSpan` on the Day header cell) with
 * zero column misalignment.
 */
function buildDayTracks(daySlots: TimetableSlot[]): PlacedSlot[][] {
  const sorted = daySlots
    .map(parseSlotHours)
    .sort((a, b) => a.startCol - b.startCol || b.span - a.span);

  const tracks: PlacedSlot[][] = [];

  for (const item of sorted) {
    let placed = false;
    for (const track of tracks) {
      const last = track[track.length - 1];
      if (last.endCol <= item.startCol) {
        track.push(item);
        placed = true;
        break;
      }
    }
    if (!placed) {
      tracks.push([item]);
    }
  }

  return tracks.length > 0 ? tracks : [[]];
}

function formatTime(value: string): string {
  const [hour, minute = '00'] = value.split(':');
  const hours = Number(hour);
  return `${hours % 12 || 12}:${minute} ${hours >= 12 ? 'PM' : 'AM'}`;
}

function formatHour(hour: number): string {
  return formatTime(`${hour}:00`);
}

function classTypeCode(type: string): string {
  const value = type.toLowerCase();
  if (value.includes('lecture')) return 'L';
  if (value.includes('tutorial')) return 'T';
  if (value.includes('practical') || value.includes('lab')) return 'P';
  return type.trim().charAt(0).toUpperCase();
}

function statusVariant(status: string): 'danger' | 'warning' | 'success' | 'neutral' {
  if (status.toLowerCase() === 'cancelled') return 'danger';
  if (status.toLowerCase() === 'replacement') return 'warning';
  return status === 'Active Today' || status.toLowerCase() === 'completed' ? 'success' : 'neutral';
}

const SlotDetails: React.FC<{ slot: TimetableSlot; lockControl?: React.ReactNode }> = ({ slot, lockControl }) => (
  <div className="relative space-y-1.5 text-[13px] leading-[1.45] text-ink [overflow-wrap:anywhere]">
    {lockControl && <span className="absolute -right-2 -top-2" data-timetable-control>{lockControl}</span>}
    <div data-slot-title className={`text-[14px] font-semibold ${lockControl ? 'pr-10 md:pr-5' : ''} ${slot.status.toLowerCase() === 'cancelled' ? 'line-through' : ''}`} title={slot.course_name}>
      {slot.course_code} ({classTypeCode(slot.type)})
    </div>
    <div className="font-medium">{slot.venue}</div>
    <div>{slot.tutor}</div>
    <div className="text-[12px] tabular-nums text-ink-2">
      <span className="inline-block whitespace-nowrap">{formatTime(slot.start_time)}</span>
      {' - '}
      <span className="inline-block whitespace-nowrap">{formatTime(slot.end_time)}</span>
    </div>
    {['cancelled', 'replacement', 'completed'].includes(slot.status.toLowerCase()) && (
      <div><Badge variant={statusVariant(slot.status)} size="sm">{slot.status}</Badge></div>
    )}
    {slot.cancellation_reason && <div className="text-[12px] text-ink-2">{slot.cancellation_reason}</div>}
  </div>
);

/** Class types have their own palette; attendance status keeps its semantic colors. */
function slotTone(slot: TimetableSlot): string {
  if (slot.status.toLowerCase() === 'cancelled') return 'timetable-slot-cancelled';
  if (slot.status === 'Active Today') return 'timetable-slot-active';
  const type = slot.type.toLowerCase();
  if (type.includes('replacement') || slot.status.toLowerCase().includes('replacement')) return 'timetable-slot-replacement';
  if (type.includes('lecture')) return 'timetable-slot-lecture';
  if (type.includes('tutorial')) return 'timetable-slot-tutorial';
  if (type.includes('practical') || type.includes('lab')) return 'timetable-slot-practical';
  return 'timetable-slot-other';
}

interface TimetableMatrixProps {
  slots: TimetableSlot[];
  days?: string[];
  dayLabels?: Record<string, string>;
  showTutor?: boolean;
  showStatus?: boolean;
  onToggleSlotLock?: (slot: TimetableSlot) => void;
  lockingSlotIds?: ReadonlySet<number>;
}

export const TimetableMatrix: React.FC<TimetableMatrixProps> = ({
  slots,
  days = ALL_DAYS,
  dayLabels = {},
  showTutor = true,
  showStatus = false,
  onToggleSlotLock,
  lockingSlotIds,
}) => {
  const slotLock = (slot: TimetableSlot) => onToggleSlotLock && slot.slot_id != null ? (
    <Button type="text" size="small" className="!h-10 !w-10 md:!h-6 md:!w-6 !p-0 !text-[12px]"
      style={{ color: slot.is_locked ? 'var(--brand)' : 'var(--ink-3)' }}
      icon={slot.is_locked ? <LockFilled /> : <UnlockOutlined />}
      aria-label={`${slot.is_locked ? 'Unlock' : 'Lock'} ${slot.class_code ?? slot.group}`}
      title={slot.is_locked ? 'Unlock slot' : 'Lock slot'} aria-pressed={Boolean(slot.is_locked)}
      loading={lockingSlotIds?.has(slot.slot_id)} disabled={lockingSlotIds?.has(slot.slot_id)}
      onClick={() => onToggleSlotLock(slot)} />
  ) : undefined;
  const [viewMode, setViewMode] = useState<'grid' | 'list'>('grid');
  const [mobileDay, setMobileDay] = useState<string>(() => {
    const todayName = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][new Date().getDay()];
    if (days.includes(todayName) && slots.some((s) => s.day === todayName)) return todayName;
    return days.find((d) => slots.some((s) => s.day === d)) ?? days[0] ?? 'All';
  });

  const displayStatus = showStatus && slots.some((slot) => slot.status && slot.status.toLowerCase() !== 'scheduled');
  const mobileDays = mobileDay === 'All' ? days : days.filter((d) => d === mobileDay);

  return (
    <Card padding="p-0" className="timetable-typography">
      {/* Timetable Control & Legend Header */}
      <div className="px-4 sm:px-5 py-3.5 border-b border-line bg-surface-2/60 flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-4 text-[13px] text-ink-2">
          <div className="flex flex-wrap items-center gap-3" aria-label="Class type colors">
            {['Lecture', 'Tutorial', 'Practical'].map((type) => (
              <span key={type} className={`inline-flex items-center gap-1.5 timetable-slot-${type.toLowerCase()}`}>
                <span className="h-2 w-2 rounded-full bg-[var(--slot-accent)]" aria-hidden />
                {type}
              </span>
            ))}
          </div>
        </div>

        <div className="hidden md:block">
          <div className="segmented-bar" role="tablist" aria-label="Timetable format">
            <button
              type="button"
              role="tab"
              aria-selected={viewMode === 'grid'}
              onClick={() => setViewMode('grid')}
              className={`segmented-item ${viewMode === 'grid' ? 'segmented-item-active' : ''}`}
            >
              Timetable Grid
            </button>
            <button
              type="button"
              role="tab"
              aria-selected={viewMode === 'list'}
              onClick={() => setViewMode('list')}
              className={`segmented-item ${viewMode === 'list' ? 'segmented-item-active' : ''}`}
            >
              Tabular List
            </button>
          </div>
        </div>
      </div>

      {/* Mobile day picker + focused agenda cards */}
      <div className="md:hidden">
        <div className="px-3.5 py-2.5 border-b border-line">
          <div
            className="grid w-full gap-0.5 p-1 rounded-[11px] bg-surface-2 border border-line"
            style={{ gridTemplateColumns: `repeat(${days.length + 1}, minmax(0, 1fr))` }}
            role="tablist"
            aria-label="Day filter"
          >
            {days.map((day) => (
              <button
                key={day}
                type="button"
                role="tab"
                aria-selected={mobileDay === day}
                onClick={() => setMobileDay(day)}
                className={`segmented-item !min-h-11 !px-1 !text-[12px] w-full ${mobileDay === day ? 'segmented-item-active' : ''}`}
              >
                {day.slice(0, 3)}
              </button>
            ))}
            <button
              type="button"
              role="tab"
              aria-selected={mobileDay === 'All'}
              onClick={() => setMobileDay('All')}
              className={`segmented-item !min-h-11 !px-1 !text-[12px] w-full ${mobileDay === 'All' ? 'segmented-item-active' : ''}`}
            >
              All
            </button>
          </div>
        </div>
        <div className="divide-y divide-line">
          {mobileDays.map((day) => {
            const daySlots = slots
              .filter((slot) => slot.day === day)
              .sort((a, b) => a.start_time.localeCompare(b.start_time));
            return (
              <section key={day} className="p-4 space-y-2.5">
                <div className="flex items-center justify-between">
                  <h3 className="t-callout font-semibold text-ink">{day}{dayLabels[day] && <span className="block text-[12px] font-normal text-ink-2">{dayLabels[day]}</span>}</h3>
                  <span className="t-caption text-ink-3 tabular-nums">
                    {daySlots.length} {daySlots.length === 1 ? 'class' : 'classes'}
                  </span>
                </div>
                {daySlots.map((slot) => (
                  <div
                    key={slot.id}
                    className={`timetable-slot ${slotTone(slot)} rounded-lg border p-3.5 space-y-1 text-[13px] [overflow-wrap:anywhere]`}
                  >
                    <SlotDetails slot={slot} lockControl={slotLock(slot)} />
                  </div>
                ))}
                {daySlots.length === 0 && <p className="text-[13px] text-ink-3">No classes scheduled.</p>}
              </section>
            );
          })}
        </div>
      </div>

      {/* Keep the complete grid available for printing from list and mobile views. */}
        <div data-timetable-print-grid className={viewMode === 'grid' ? 'min-w-0' : 'hidden'} aria-hidden={viewMode !== 'grid'} role="region" aria-label="Weekly timetable">
          <table className="hidden md:table w-full border-collapse table-fixed text-left [overflow-wrap:anywhere]">
            <colgroup>
              <col style={{ width: '8%' }} />
              {HOURS.map((hour) => <col key={hour} />)}
            </colgroup>
            <thead>
              <tr className="bg-surface-2">
                <th
                  scope="col"
                  className="sticky left-0 z-10 bg-surface-2 px-2 py-3 border-b border-r border-line-strong text-[13px] font-semibold text-ink uppercase tracking-wider"
                >
                  Day
                </th>
                {HOURS.map((h) => (
                  <th
                    key={h}
                    scope="col"
                    className="px-1 py-3 border-b border-r last:border-r-0 border-line text-center tabular-nums"
                  >
                    <div className="text-[12px] font-semibold text-ink leading-tight">{formatHour(h)}</div>
                    <div className="text-[12px] text-ink-3 leading-tight mt-1">{formatHour(h + 1)}</div>
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {days.map((dayName) => {
                const daySlots = slots.filter((s) => s.day === dayName);
                const tracks = buildDayTracks(daySlots);

                return tracks.map((track, trackIdx) => {
                  const cells: React.ReactNode[] = [];
                  let col = FIRST_HOUR;

                  while (col < LAST_HOUR) {
                    const found = track.find((p) => p.startCol === col);
                    if (found) {
                      const { slot, span } = found;
                      cells.push(
                        <td
                          key={`${dayName}-${trackIdx}-${col}`}
                          colSpan={span}
                          className={`timetable-slot ${slotTone(slot)} border-b border-r last:border-r-0 border-line p-0 align-top transition-colors duration-150`}
                        >
                          <div
                            className="min-w-0 min-h-[120px] px-2.5 py-3"
                          >
                            <SlotDetails slot={slot} lockControl={slotLock(slot)} />
                          </div>
                        </td>
                      );
                      col += span;
                    } else {
                      cells.push(
                        <td
                          key={`${dayName}-${trackIdx}-${col}`}
                          className="border-b border-r last:border-r-0 border-line bg-canvas/35 h-28"
                        />
                      );
                      col += 1;
                    }
                  }

                  return (
                    <tr key={`${dayName}-track-${trackIdx}`}>
                      {trackIdx === 0 && (
                        <th
                          scope="row"
                          rowSpan={tracks.length}
                          className="sticky left-0 z-10 bg-surface-2 px-2 py-3 border-b border-r border-line-strong align-middle text-left"
                        >
                          <div className="font-semibold text-[13px] text-ink [overflow-wrap:anywhere]">{dayName}</div>
                          {dayLabels[dayName] && <div className="text-[12px] font-normal text-ink-2">{dayLabels[dayName]}</div>}

                        </th>
                      )}
                      {cells}
                    </tr>
                  );
                });
              })}
            </tbody>
          </table>

        </div>
      {viewMode === 'list' && (
        <div className="hidden md:block min-w-0" role="region" aria-label="Timetable list">
          <table className="w-full table-fixed border-collapse text-[13px] [overflow-wrap:anywhere]">
            <thead>
              <tr className="bg-surface-2">
                <th className="px-2 py-3 border-b border-r border-line text-left text-[13px] font-semibold text-ink-2 uppercase tracking-wider">
                  Day
                </th>
                <th className="px-2 py-3 border-b border-r border-line text-left text-[13px] font-semibold text-ink-2 uppercase tracking-wider">
                  Time
                </th>
                <th className="px-2 py-3 border-b border-r border-line text-left text-[13px] font-semibold text-ink-2 uppercase tracking-wider">
                  Module
                </th>
                <th className="px-2 py-3 border-b border-r border-line text-left text-[13px] font-semibold text-ink-2 uppercase tracking-wider">
                  Type
                </th>
                <th className="px-2 py-3 border-b border-r border-line text-left text-[13px] font-semibold text-ink-2 uppercase tracking-wider">
                  Group
                </th>
                {showTutor && (
                  <th className="px-2 py-3 border-b border-r border-line text-left text-[13px] font-semibold text-ink-2 uppercase tracking-wider">
                    Tutor
                  </th>
                )}
                <th className="px-2 py-3 border-b border-r last:border-r-0 border-line text-left text-[13px] font-semibold text-ink-2 uppercase tracking-wider">
                  Venue
                </th>
                {displayStatus && (
                  <th className="px-2 py-3 border-b border-line text-right text-[13px] font-semibold text-ink-2 uppercase tracking-wider">
                    Status
                  </th>
                )}
              </tr>
            </thead>
            <tbody>
              {days.map((dayName) => {
                const daySlots = slots
                  .filter((s) => s.day === dayName)
                  .sort((a, b) => a.start_time.localeCompare(b.start_time));

                if (daySlots.length === 0) {
                  const emptyColSpan = 5 + (showTutor ? 1 : 0) + (displayStatus ? 1 : 0);
                  return (
                    <tr key={dayName} className="hover:bg-fill/40">
                      <th
                        scope="row"
                        className="px-2 py-3 border-b border-r border-line bg-surface-2/50 font-semibold text-ink text-left"
                      >
                        {dayName}
                        {dayLabels[dayName] && <span className="block text-[12px] font-normal text-ink-2">{dayLabels[dayName]}</span>}
                      </th>
                      <td colSpan={emptyColSpan} className="px-2 py-3 border-b border-line text-[13px] text-ink-3 italic">
                        No classes
                      </td>
                    </tr>
                  );
                }

                return daySlots.map((slot, idx) => (
                  <tr key={slot.id} className={`timetable-slot ${slotTone(slot)}`}>
                    {idx === 0 && (
                      <th
                        scope="row"
                        rowSpan={daySlots.length}
                        className="px-2 py-3 border-b border-r border-line bg-surface-2/50 font-semibold text-ink text-left align-middle"
                      >
                        {dayName}
                        {dayLabels[dayName] && <span className="block text-[12px] font-normal text-ink-2">{dayLabels[dayName]}</span>}
                      </th>
                    )}
                    <td className="px-2 py-3 border-b border-r border-line text-[13px] tabular-nums text-ink">
                      {formatTime(slot.start_time)} - {formatTime(slot.end_time)}
                    </td>
                    <td className="px-2 py-3 border-b border-r border-line">
                      <span className="font-semibold text-ink">{slot.course_code}</span>
                      <span className="text-ink-2 ml-2">{slot.course_name}</span>
                    </td>
                    <td className="px-2 py-3 border-b border-r border-line">
                      <Badge
                        variant={
                          slot.type.toLowerCase().includes('replacement')
                            ? 'warning'
                            : slot.status === 'Active Today'
                            ? 'success'
                            : 'neutral'
                        }
                        size="sm"
                      >
                        {slot.type}
                      </Badge>
                    </td>
                    <td className="px-2 py-3 border-b border-r border-line">
                      <span className="text-ink-2">{slot.group}</span>
                    </td>
                    {showTutor && (
                      <td className="px-2 py-3 border-b border-r border-line text-ink-2">{slot.tutor}</td>
                    )}
                    <td className="px-2 py-3 border-b border-r last:border-r-0 border-line">
                      <span className="font-semibold text-ink">{slot.venue}</span>
                    </td>
                    {displayStatus && (
                      <td className="px-2 py-3 border-b border-line text-right">
                        {slot.status.toLowerCase() !== 'scheduled' && (
                          <Badge variant={statusVariant(slot.status)} size="sm">
                            {slot.status}
                          </Badge>
                        )}
                      </td>
                    )}
                  </tr>
                ));
              })}
            </tbody>
          </table>
        </div>
      )}
    </Card>
  );
};
