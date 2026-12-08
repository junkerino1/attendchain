import React from 'react';
import { LeftOutlined, RightOutlined } from '@ant-design/icons';
import { Button } from 'antd';

interface WeekNavigatorProps {
  weeks: number[];
  value: string;
  onChange: (week: string) => void;
  disabled?: boolean;
}

export const WeekNavigator: React.FC<WeekNavigatorProps> = ({ weeks, value, onChange, disabled = false }) => {
  const index = weeks.indexOf(Number(value));
  const move = (offset: number) => {
    const next = weeks[index + offset];
    if (!disabled && index >= 0 && next !== undefined) onChange(String(next));
  };

  return (
    <nav aria-label="Week navigation" className="timetable-typography flex items-center justify-start gap-2">
      <Button type="text" className="!h-11 !w-11 !p-0" aria-label="Previous week"
        disabled={disabled || index <= 0} onClick={() => move(-1)}>
        <LeftOutlined aria-hidden />
      </Button>
      <h2 className="text-[16px] font-semibold text-ink tabular-nums min-w-20 text-center">Week {value}</h2>
      <Button type="text" className="!h-11 !w-11 !p-0" aria-label="Next week"
        disabled={disabled || index < 0 || index >= weeks.length - 1} onClick={() => move(1)}>
        <RightOutlined aria-hidden />
      </Button>
    </nav>
  );
};
