import React, { useEffect, useState } from 'react';
import { Button as AntButton, Card as AntCard, ConfigProvider, Tag, Typography } from 'antd';
import { MoonOutlined, SunOutlined } from '@ant-design/icons';
import { useTheme } from '../../context/ThemeContext';
import { getAntdTheme } from '../../theme/antdTheme';
import { Wordmark } from './BrandMark';

/**
 * Hand-drawn fountain-pen architectural line-art background (following threerocks/hand-drawn-styles).
 * Uses multiply blend in light mode and inverted screen blend in dark mode so only the pure ink lines
 * sit seamlessly on the warm paper / dark carbon canvas.
 */
export const HandDrawnCampusBackground: React.FC = () => (
  <div className="absolute inset-0 overflow-hidden pointer-events-none select-none z-0" aria-hidden>
    {/* Hand-drawn University Building Line-Art Illustration */}
    <img
      src="/university-sketch.jpg"
      alt=""
      className="w-full h-full object-cover object-center mix-blend-multiply opacity-[0.42] dark:invert dark:mix-blend-screen dark:opacity-[0.28] transition-opacity duration-300"
    />

    {/* Subtle radial & edge veil so foreground welcome text and card remain crisp */}
    <div
      className="absolute inset-0"
      style={{
        background:
          'radial-gradient(circle at 28% 50%, color-mix(in srgb, var(--canvas) 55%, transparent) 0%, transparent 55%)',
      }}
    />
    <div className="absolute inset-x-0 top-0 h-20 bg-gradient-to-b from-canvas/80 to-transparent" />
    <div className="absolute inset-x-0 bottom-0 h-20 bg-gradient-to-t from-canvas/85 to-transparent" />
  </div>
);

interface SafeThemeResult {
  hasProvider: boolean;
  isDark: boolean;
  toggleDarkMode: () => void;
}

/** Reads ThemeContext when available and falls back to DOM/localStorage inside ErrorBoundary boundaries. */
const useSafeTheme = (): SafeThemeResult => {
  const [fallbackDark, setFallbackDark] = useState<boolean>(() => {
    if (typeof document === 'undefined') return false;
    if (document.documentElement.classList.contains('dark')) return true;
    try {
      return localStorage.getItem('theme') === 'dark';
    } catch {
      return false;
    }
  });

  let themeCtx: { isDark: boolean; toggleDarkMode: () => void } | null = null;
  try {
    themeCtx = useTheme();
  } catch {
    themeCtx = null;
  }

  const toggleFallback = () => {
    setFallbackDark((prev) => {
      const next = !prev;
      if (typeof document !== 'undefined') {
        document.documentElement.classList.toggle('dark', next);
      }
      try {
        localStorage.setItem('theme', next ? 'dark' : 'light');
      } catch {
        // Ignore storage access errors
      }
      return next;
    });
  };

  return {
    hasProvider: themeCtx !== null,
    isDark: themeCtx ? themeCtx.isDark : fallbackDark,
    toggleDarkMode: themeCtx ? themeCtx.toggleDarkMode : toggleFallback,
  };
};

export interface HandDrawnCampusShellProps {
  children: React.ReactNode;
  eyebrow?: string;
  statusTag?: React.ReactNode;
  title: string;
  subtitle: string;
  pageTitle: string;
  leftExtra?: React.ReactNode;
}

/**
 * Full-viewport editorial split layout over the hand-drawn TAR UMT campus illustration.
 * Shared across error pages and fallback boundaries while matching the login surface tokens.
 */
export const HandDrawnCampusShell: React.FC<HandDrawnCampusShellProps> = ({
  children,
  eyebrow,
  statusTag,
  title,
  subtitle,
  pageTitle,
  leftExtra,
}) => {
  const { hasProvider, isDark, toggleDarkMode } = useSafeTheme();

  useEffect(() => {
    document.title = pageTitle;
  }, [pageTitle]);

  const shellContent = (
    <div className="relative min-h-screen overflow-x-clip bg-canvas text-ink flex flex-col justify-between px-4 py-4 sm:px-8 lg:px-12 sm:py-6 pb-[calc(1rem+env(safe-area-inset-bottom))]">
      <HandDrawnCampusBackground />

      {/* Top institutional bar */}
      <header className="relative z-10 w-full flex items-center justify-between gap-3 shrink-0">
        <Wordmark />
        <div className="flex items-center gap-2.5 sm:gap-3">
          <Tag className="hidden sm:inline-flex items-center font-mono !text-[12px] !m-0 !px-2.5 !py-0.5 !rounded-md !bg-surface/85 dark:!bg-surface/75 backdrop-blur-md !border-line !text-ink-2">
            TAR UMT · Academic Year 2026/2027
          </Tag>
          <AntButton
            type="default"
            onClick={toggleDarkMode}
            aria-label={isDark ? 'Switch to light appearance' : 'Switch to dark appearance'}
            icon={isDark ? <SunOutlined /> : <MoonOutlined />}
            className="!min-h-10 sm:!min-h-0 sm:!h-8 !px-3.5 !rounded-full !bg-surface/90 dark:!bg-surface/80 backdrop-blur-md !border-line-strong !text-ink-2 hover:!text-ink !shadow-xs"
          >
            {isDark ? 'Light' : 'Dark'}
          </AntButton>
        </div>
      </header>

      {/* Main 12-column editorial workspace */}
      <main className="relative z-10 w-full my-auto py-6 sm:py-8">
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-12 items-start lg:items-center">
          {/* Left Column: Status Tag, Display Numeral / Extra, Headline & Subtitle */}
          <section className="lg:col-span-6 xl:col-span-7 space-y-3 text-left">
            {statusTag ??
              (eyebrow ? (
                <Tag
                  variant="outlined"
                  className="w-fit !m-0 !px-2.5 !py-0.5 !text-[12px] !font-medium !rounded-md !bg-surface/85 dark:!bg-surface/75 backdrop-blur-md !border-line-strong !text-ink-2"
                >
                  {eyebrow}
                </Tag>
              ) : null)}

            {leftExtra}

            <Typography.Title
              level={1}
              className="!m-0 !text-ink !text-[28px] sm:!text-[38px] lg:!text-[42px] !font-semibold !tracking-tight !leading-[1.12]"
            >
              {title}
            </Typography.Title>

            <Typography.Paragraph className="!m-0 !text-ink-2 max-w-xl !text-[14px] sm:!text-[15px] !leading-relaxed">
              {subtitle}
            </Typography.Paragraph>
          </section>

          {/* Right Column: Glassmorphic Ant Design Card */}
          <section className="lg:col-span-6 xl:col-span-5 w-full">
            <AntCard
              variant="outlined"
              className="w-full !bg-surface/95 dark:!bg-surface/95 backdrop-blur-xl !rounded-xl !border-line-strong shadow-[0_20px_50px_rgba(0,0,0,0.08),0_1px_2px_rgba(0,0,0,0.04)] dark:shadow-[0_24px_60px_rgba(0,0,0,0.75)] animate-rise"
              classNames={{ body: '!p-5 sm:!p-7' }}
            >
              {children}
            </AntCard>
          </section>
        </div>
      </main>

      {/* Quiet institutional footer */}
      <footer className="relative z-10 w-full flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2 t-caption text-ink-3 shrink-0 text-[12px]">
        <span>Tunku Abdul Rahman University of Management and Technology · Kuala Lumpur Main Campus</span>
        <span>Academic Attendance Portal</span>
      </footer>
    </div>
  );

  if (!hasProvider) {
    return <ConfigProvider theme={getAntdTheme(isDark)}>{shellContent}</ConfigProvider>;
  }

  return shellContent;
};
