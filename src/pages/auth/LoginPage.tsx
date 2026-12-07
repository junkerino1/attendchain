import React, { useEffect, useRef, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import {
  Alert,
  Button as AntButton,
  Card as AntCard,
  Divider,
  Tag,
  Typography,
} from 'antd';
import { MoonOutlined, SunOutlined } from '@ant-design/icons';
import { ArrowUpRight } from 'lucide-react';
import { useAuth } from '../../context/AuthContext';
import { useTheme } from '../../context/ThemeContext';
import { ROLE_HOME } from '../../config/navigation';
import { Button } from '../../components/common/Button';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { TextField } from '../../components/common/Field';
import { Wordmark } from '../../components/common/BrandMark';
import type { UserRole } from '../../types';

declare global {
  interface Window {
    google?: {
      accounts: {
        id: {
          initialize: (config: {
            client_id: string;
            callback: (response: { credential: string }) => void;
            ux_mode?: 'popup' | 'redirect';
          }) => void;
          prompt: () => void;
          renderButton: (parent: HTMLElement, options: Record<string, unknown>) => void;
        };
      };
    };
  }
}

const DEMO_ACCOUNTS = [
  { role: 'student', label: 'Student', name: 'Lim Jia Wei', email: 'student.wei@tarc.edu.my' },
  { role: 'tutor', label: 'Tutor', name: 'Ong Wei Ming', email: 'tutor.ong@tarc.edu.my' },
  { role: 'admin', label: 'Faculty admin', name: 'Dr. Siti', email: 'admin@tarc.edu.my' },
  { role: 'parent', label: 'Parent / Guardian', name: 'Lim Kok Seng', email: 'parent.lim@tarc.edu.my' },
] satisfies { role: UserRole; label: string; name: string; email: string }[];

export const LoginPage: React.FC = () => {
  const { user, isGoogleConfigured, completeGoogleSignIn, signInAsDemo } = useAuth();
  const { isDark, toggleDarkMode } = useTheme();
  const navigate = useNavigate();
  const location = useLocation();
  const googleSlotRef = useRef<HTMLDivElement>(null);

  const [busy, setBusy] = useState(false);
  const [showEmailSignIn, setShowEmailSignIn] = useState(false);
  const [localEmail, setLocalEmail] = useState('');
  const signingIn = useRef(false);
  const [notice, setNotice] = useState<string | null>(null);

  const redirectTarget = (location.state as { from?: string } | null)?.from;

  useEffect(() => {
    document.title = 'Welcome · TAR UMT Academic Portal';
    try {
      sessionStorage.removeItem('tarumt_signed_out');
    } catch {
      // Ignore storage access errors
    }
  }, []);

  useEffect(() => {
    if (user) {
      navigate(redirectTarget || ROLE_HOME[user.role], { replace: true });
    }
  }, [user, navigate, redirectTarget]);

  // Load Google Identity Services when VITE_GOOGLE_CLIENT_ID is present.
  useEffect(() => {
    const clientId = import.meta.env.VITE_GOOGLE_CLIENT_ID;
    if (!clientId) return;

    const existing = document.querySelector<HTMLScriptElement>('script[data-gsi="1"]');
    const initGsi = () => {
      if (!window.google?.accounts?.id) return;
      window.google.accounts.id.initialize({
        client_id: clientId,
        callback: async ({ credential }) => {
          setBusy(true);
          setNotice(null);
          try {
            const signedIn = await completeGoogleSignIn(credential);
            navigate(redirectTarget || ROLE_HOME[signedIn.role], { replace: true });
          } catch (err) {
            setNotice(err instanceof Error ? err.message : 'Could not complete Google sign-in.');
          } finally {
            setBusy(false);
          }
        },
      });
      if (googleSlotRef.current) {
        const availableWidth = Math.floor(googleSlotRef.current.clientWidth || 320);
        const buttonWidth = Math.max(220, Math.min(360, availableWidth));
        googleSlotRef.current.innerHTML = '';
        window.google.accounts.id.renderButton(googleSlotRef.current, {
          theme: isDark ? 'filled_black' : 'outline',
          size: 'large',
          width: buttonWidth,
          text: 'continue_with',
        });
      }
    };

    if (existing) {
      initGsi();
      return;
    }

    const script = document.createElement('script');
    script.src = 'https://accounts.google.com/gsi/client';
    script.async = true;
    script.defer = true;
    script.dataset.gsi = '1';
    script.onload = initGsi;
    document.head.appendChild(script);
  }, [isGoogleConfigured, isDark, completeGoogleSignIn, navigate, redirectTarget]);

  const handleGoogleClick = () => {
    setNotice(null);
    if (isGoogleConfigured && window.google?.accounts?.id) {
      window.google.accounts.id.prompt();
      return;
    }
    setNotice(
      'Google sign-in is currently unavailable. Please contact your administrator.'
    );
  };

  const handleDemoEnter = async (email: string) => {
    if (signingIn.current) return;
    signingIn.current = true;
    setBusy(true);
    setNotice(null);
    try {
      await signInAsDemo(email);
    } catch (err) {
      setNotice(err instanceof Error ? err.message : 'Unable to sign in. Please try again.');
    } finally {
      signingIn.current = false;
      setBusy(false);
    }
  };

  return (
    <div className="relative min-h-screen overflow-x-clip bg-canvas text-ink flex flex-col justify-between px-4 py-4 sm:px-8 lg:px-12 sm:py-6 pb-[calc(1rem+env(safe-area-inset-bottom))]">
      {/* Hand-drawn fountain-pen architectural line art background */}
      <HandDrawnCampusBackground />
      {busy && <LoadingIndicator label="Signing in" fullScreen />}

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

      {/* Main workspace: Full-width left-aligned on desktop, single thumb-friendly flow on mobile */}
      <main className="relative z-10 w-full my-auto py-6 sm:py-8">
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-12 items-start lg:items-center">
          {/* Left Column: Welcome Headline & Subtitle */}
          <section className="lg:col-span-6 xl:col-span-7 space-y-3 text-left">
            <Tag color="blue" className="w-fit !m-0 !px-2.5 !py-0.5 !text-[12px] !font-medium !rounded-md">
              TAR UMT · Academic Attendance Portal
            </Tag>

            <Typography.Title
              level={1}
              className="!m-0 !text-ink !text-[28px] sm:!text-[38px] lg:!text-[42px] !font-semibold !tracking-tight !leading-[1.12]"
            >
              Welcome to TAR UMT Academic Portal
            </Typography.Title>

            <Typography.Paragraph className="!m-0 !text-ink-2 max-w-xl !text-[14px] sm:!text-[15px] !leading-relaxed">
              A unified attendance and academic analytics platform for students, faculty, and guardians across all faculties.
            </Typography.Paragraph>
          </section>

          {/* Right Column: Sign-in Card */}
          <section className="lg:col-span-6 xl:col-span-5 w-full">
            <AntCard
              variant="outlined"
              className="w-full !bg-surface/95 dark:!bg-surface/95 backdrop-blur-xl !rounded-xl !border-line-strong shadow-[0_20px_50px_rgba(0,0,0,0.08),0_1px_2px_rgba(0,0,0,0.04)] dark:shadow-[0_24px_60px_rgba(0,0,0,0.75)] animate-rise"
              classNames={{ body: '!p-5 sm:!p-7' }}
            >
              <div>
                <Typography.Title level={4} className="!m-0 !text-ink !text-[18px] !font-semibold">
                  Sign in to the portal
                </Typography.Title>
                <Typography.Paragraph type="secondary" className="!mt-1.5 !mb-0 !text-ink-2 !text-[13px] !leading-normal">
                  Use your institutional Google Workspace account (
                  <span className="font-mono text-[12px] text-ink">@tarc.edu.my</span> or{' '}
                  <span className="font-mono text-[12px] text-ink">@student.tarc.edu.my</span>) or a linked guardian account.
                </Typography.Paragraph>
              </div>

              <div className="mt-5">
                {isGoogleConfigured ? (
                  <div ref={googleSlotRef} className="min-h-11 flex justify-center" />
                ) : (
                  <AntButton
                    type="default"
                    block
                    size="large"
                    disabled={busy}
                    onClick={handleGoogleClick}
                    className="!h-11 !px-4 !rounded-lg !bg-surface hover:!bg-fill-strong !border-line-strong !inline-flex !items-center !justify-center !gap-2.5 !text-[14px] !font-medium !text-ink !shadow-xs"
                  >
                    <GoogleMark />
                    <span>Continue with Google</span>
                  </AntButton>
                )}

                {notice && (
                  <Alert
                    type="info"
                    showIcon
                    role="status"
                    title={notice}
                    className="mt-3 !rounded-lg !text-[13px]"
                  />
                )}
              </div>

              {import.meta.env.DEV && (
                <div className="mt-5" aria-busy={busy}>
                  <Divider className="!my-4 !border-line" />
                  <button
                    type="button"
                    onClick={() => setShowEmailSignIn((open) => !open)}
                    aria-expanded={showEmailSignIn}
                    className="w-full min-h-10 sm:min-h-0 flex items-center justify-between py-1.5 t-callout font-medium text-ink-2 hover:text-ink transition-colors cursor-pointer"
                  >
                    <span>Sign in with email</span>
                    <ArrowUpRight
                      className={`w-3.5 h-3.5 text-ink-3 transition-transform ${showEmailSignIn ? 'rotate-90' : ''}`}
                      aria-hidden
                    />
                  </button>

                  {showEmailSignIn && (
                    <div className="mt-3 space-y-4">
                      <form
                        className="space-y-2.5"
                        onSubmit={(e) => {
                          e.preventDefault();
                          void handleDemoEnter(localEmail.trim());
                        }}
                      >
                        <TextField
                          label="University email"
                          type="email"
                          value={localEmail}
                          required
                          onChange={(e) => setLocalEmail(e.target.value)}
                          placeholder="name@tarc.edu.my"
                        />
                        <Button type="submit" variant="primary" size="md" className="w-full" disabled={busy}>
                          Sign in
                        </Button>
                      </form>

                      <div className="pt-3 border-t border-line space-y-2">
                        <p className="t-caption text-ink-3">Quick accounts</p>
                        <div className="grid grid-cols-1 min-[360px]:grid-cols-2 gap-2">
                          {DEMO_ACCOUNTS.map((account) => (
                            <Button
                              key={account.role}
                              variant="outline"
                              size="sm"
                              disabled={busy}
                              onClick={() => void handleDemoEnter(account.email)}
                              aria-label={`Sign in as ${account.label}: ${account.name}`}
                              className="justify-between text-left"
                            >
                              <span className="truncate">{account.label}</span>
                              <ArrowUpRight className="w-3 h-3 text-ink-3 shrink-0" aria-hidden />
                            </Button>
                          ))}
                        </div>
                      </div>
                    </div>
                  )}
                </div>
              )}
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
};

/**
 * Hand-drawn fountain-pen architectural line-art background (following threerocks/hand-drawn-styles).
 * Uses multiply blend in light mode and inverted screen blend in dark mode so only the pure ink lines
 * sit seamlessly on the warm paper / dark carbon canvas.
 */
const HandDrawnCampusBackground: React.FC = () => (
  <div className="absolute inset-0 overflow-hidden pointer-events-none select-none z-0" aria-hidden>
    {/* Hand-drawn University Building Line-Art Illustration */}
    <img
      src="/university-sketch.jpg"
      alt=""
      className="w-full h-full object-cover object-center mix-blend-multiply opacity-[0.42] dark:invert dark:mix-blend-screen dark:opacity-[0.28] transition-opacity duration-300"
    />

    {/* Subtle radial & edge veil so foreground welcome text and sign-in card remain crisp */}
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

/** Unaltered four-colour Google "G" mark. */
const GoogleMark: React.FC = () => (
  <svg className="w-[18px] h-[18px] shrink-0" viewBox="0 0 48 48" aria-hidden>
    <path
      fill="#EA4335"
      d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"
    />
    <path
      fill="#4285F4"
      d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"
    />
    <path
      fill="#FBBC05"
      d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"
    />
    <path
      fill="#34A853"
      d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"
    />
  </svg>
);
