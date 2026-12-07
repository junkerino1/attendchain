import React, { useState, useEffect } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { StatCard } from '../../components/common/StatCard';
import { Card } from '../../components/common/Card';
import { api } from '../../services/api';
import { INITIAL_ANALYTICS } from '../../data/mockData';
import { AnalyticsSummary } from '../../types';
import { useTheme } from '../../context/ThemeContext';
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Title,
  Tooltip,
  Legend,
} from 'chart.js';
import { Line } from 'react-chartjs-2';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Title, Tooltip, Legend);

export const TutorAnalyticsPage: React.FC = () => {
  const [analytics, setAnalytics] = useState<AnalyticsSummary>({ ...INITIAL_ANALYTICS, source: 'loading' });
  const { isDark } = useTheme();

  useEffect(() => {
    api.getAnalytics().then((a) => {
      if (a && a.monthly_trend) setAnalytics(a);
    });
  }, []);

  const inkColor = isDark ? '#f2f2f3' : '#17181c';
  const lateColor = isDark ? '#edb04a' : '#8f5600';
  const tickColor = isDark ? '#a7a9b1' : '#555862';
  const gridColor = isDark ? 'rgba(242, 242, 243, 0.08)' : 'rgba(23, 24, 28, 0.08)';

  const chartData = {
    labels: analytics.monthly_trend.labels,
    datasets: [
      {
        label: 'Turn-up (%)',
        data: analytics.monthly_trend.turn_up,
        borderColor: inkColor,
        pointBackgroundColor: inkColor,
        backgroundColor: 'transparent',
        tension: 0.3,
        borderWidth: 2,
        pointRadius: 3,
      },
      {
        label: 'Late (%)',
        data: analytics.monthly_trend.late,
        borderColor: lateColor,
        pointBackgroundColor: lateColor,
        backgroundColor: 'transparent',
        borderDash: [4, 4],
        tension: 0.3,
        borderWidth: 1.5,
        pointRadius: 2,
      },
    ],
  };

  const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: {
        position: 'top' as const,
        labels: { color: tickColor, font: { size: 12 } },
      },
      tooltip: {
        backgroundColor: isDark ? '#1f2024' : '#17181c',
        titleColor: '#f2f2f3',
        bodyColor: '#f2f2f3',
        borderColor: isDark ? 'rgba(242, 242, 243, 0.2)' : 'rgba(23, 24, 28, 0.2)',
        borderWidth: 1,
      },
    },
    scales: {
      y: {
        min: 0,
        max: 100,
        ticks: { color: tickColor, font: { size: 12, family: "'IBM Plex Mono', monospace" } },
        grid: { color: gridColor },
      },
      x: {
        ticks: { color: tickColor, font: { size: 12, family: "'IBM Plex Sans Variable', sans-serif" } },
        grid: { color: gridColor },
      },
    },
  };

  return (
    <AppLayout heading="Analytics">
      <Page
        title="Analytics"
        description="Attendance for your assigned classes."

      >
        {analytics.source === 'demo' && <Card title="Demo data" subtitle="Sample attendance data is shown." children={null} />}
        {['loading', 'unavailable', 'empty'].includes(analytics.source ?? '') ? <Card title={analytics.source === 'loading' ? 'Loading analytics' : analytics.source === 'empty' ? 'No attendance data' : 'Analytics unavailable'} subtitle="Attendance results will appear when records are available." children={null} /> : <>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <StatCard
            label="Module turn-up rate"
            value={`${analytics.overall_turn_up_rate}%`}
            hint="Assigned classes"
           />

          <StatCard label="Students below threshold" value={analytics.barred_risk_students} to="/tutor/analytics/at-risk" />
        </div>

        <Card title={analytics.source === 'demo' ? 'Sample attendance trend' : 'Attendance by class'} subtitle={analytics.source === 'demo' ? 'Sample data' : 'Turn-up and late rates for each class'}>
          <div className="h-72 w-full">
            <Line data={chartData} options={chartOptions} />
          </div>
        </Card>
        </>}
      </Page>
    </AppLayout>
  );
};
