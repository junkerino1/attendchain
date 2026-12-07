import React, { useState, useEffect } from 'react';
import { Plus } from 'lucide-react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Button } from '../../components/common/Button';
import { PopUpSelect } from '../../components/common/PopUpSelect';
import { TimetableMatrix } from '../../components/common/TimetableMatrix';
import { api } from '../../services/api';
import { TimetableSlot } from '../../types';

const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

export const TimetablePage: React.FC = () => {
  const [slots, setSlots] = useState<TimetableSlot[]>([]);
  const [selectedDay, setSelectedDay] = useState<string>('All');
  const [selectedProgramme, setSelectedProgramme] = useState<string>('All');

  useEffect(() => {
    api.getTimetable().then(setSlots);
  }, []);

  const filteredSlots = slots.filter((slot) => {
    if (selectedDay !== 'All' && slot.day !== selectedDay) return false;
    if (selectedProgramme !== 'All' && !slot.group.includes(selectedProgramme)) return false;
    return true;
  });

  const visibleDays = selectedDay === 'All' ? DAYS : [selectedDay];

  return (
    <AppLayout heading="Timetable">
      <Page
        title="Timetable"
        description="Weekly teaching schedule across FOCS lecture halls and laboratories."
        width="wide"
        actions={
          <Button variant="primary" size="sm" href="/admin/timetable/new">
            <Plus className="w-4 h-4" aria-hidden />
            <span>Schedule slot</span>
          </Button>
        }
      >
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="segmented-bar overflow-x-auto max-w-full">
            {['All', ...DAYS].map((d) => (
              <button
                key={d}
                type="button"
                onClick={() => setSelectedDay(d)}
                className={`segmented-item ${selectedDay === d ? 'segmented-item-active' : ''}`}
              >
                {d === 'All' ? 'All days' : d.slice(0, 3)}
              </button>
            ))}
          </div>

          <PopUpSelect
            ariaLabel="Filter by programme"
            value={selectedProgramme}
            onChange={setSelectedProgramme}
            size="sm"
            align="right"
            className="w-full sm:w-60"
            options={[
              { value: 'All', label: 'All programmes' },
              { value: 'RSW', label: 'RSW · Software Engineering' },
              { value: 'RCS', label: 'RCS · Computer Science' },
              { value: 'RDS', label: 'RDS · Data Science' },
              { value: 'RIS', label: 'RIS · Information Security' },
            ]}
          />
        </div>

        <TimetableMatrix slots={filteredSlots} days={visibleDays} showTutor={true} showStatus={false} />
      </Page>
    </AppLayout>
  );
};
