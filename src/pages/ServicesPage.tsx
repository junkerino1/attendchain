import React, { useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { Alert } from 'antd';
import { DownOutlined, RightOutlined, SearchOutlined } from '@ant-design/icons';
import { AppLayout } from '../components/layout/AppLayout';
import { Page } from '../components/layout/Page';
import { Card } from '../components/common/Card';
import { Button } from '../components/common/Button';
import { TextArea, TextField, SelectField } from '../components/common/Field';
import { EmptyState } from '../components/common/Primitives';
import { LoadingIndicator } from '../components/common/LoadingIndicator';
import { useAuth } from '../context/AuthContext';
import {
  actionUrl,
  executeAction,
  fieldLabel,
  loadActions,
  type Action,
  type Field,
} from '../services/portalOperations';

const display = (value: unknown) =>
  value === null ? '—' : typeof value === 'boolean' ? (value ? 'Yes' : 'No') : String(value);
const isObject = (v: unknown): v is Record<string, unknown> => typeof v === 'object' && v !== null;
const isMonoKey = (key: string) =>
  /(^|_)(id|code|number|date|time|at|pct|percentage|rate|count|total|limit|days)$/i.test(key);

function Result({ value, depth = 0, keyName = '' }: { value: unknown; depth?: number; keyName?: string }) {
  if (!isObject(value)) {
    const mono = typeof value === 'number' || isMonoKey(keyName);
    return (
      <span className={`whitespace-pre-wrap break-words ${mono ? 'font-mono text-[13px] tabular-nums' : ''}`}>
        {display(value)}
      </span>
    );
  }
  if (Array.isArray(value)) {
    if (!value.length) return <span className="t-callout text-ink-3">No records found.</span>;
    return (
      <ul className="divide-y divide-line">
        {value.map((item, i) => (
          <li key={i} className="py-2">
            {isObject(item) ? (
              <details>
                <summary className="cursor-pointer font-medium text-ink py-1 hover:text-ink-2">
                  {String(
                    item.name ??
                      item.subject ??
                      item.reference_code ??
                      item.code ??
                      item.offering_code ??
                      item.action ??
                      item.student_number ??
                      'Record ' + (item.id ?? i + 1)
                  )}
                </summary>
                <div className="pt-1 pl-3 border-l border-line">
                  <Result value={item} depth={depth + 1} />
                </div>
              </details>
            ) : (
              display(item)
            )}
          </li>
        ))}
      </ul>
    );
  }
  const entries = Object.entries(value);
  if (!entries.length) return <span className="t-callout text-ink-3">No details available.</span>;
  return (
    <dl className="divide-y divide-line">
      {entries.map(([key, item]) => (
        <div key={key} className="grid gap-1 sm:grid-cols-[minmax(9rem,1fr)_3fr] py-2">
          <dt className="t-callout text-ink-2">{fieldLabel(key)}</dt>
          <dd className="min-w-0 [overflow-wrap:anywhere] text-ink">
            {isObject(item) && depth > 1 ? (
              <details>
                <summary className="cursor-pointer t-callout font-medium text-ink-2 hover:text-ink">
                  Show details
                </summary>
                <div className="pt-1 pl-3 border-l border-line">
                  <Result value={item} depth={depth + 1} keyName={key} />
                </div>
              </details>
            ) : (
              <Result value={item} depth={depth + 1} keyName={key} />
            )}
          </dd>
        </div>
      ))}
    </dl>
  );
}

function Input({ field, value, set, scopedFaculty = false }: { field: Field; value?: string | File; set: (v: string | File) => void; scopedFaculty?: boolean }) {
  const { user } = useAuth();
  const { schema } = field;
  const label = fieldLabel(field.name) + (field.required ? ' *' : '');
  const text = typeof value === 'string' ? value : '';
  const props = {
    label,
    value: text,
    onChange: (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>) => set(e.target.value),
  };
  if (schema.format === 'binary') {
    return (
      <TextField
        label={label}
        type="file"
        hint={schema.description}
        className="h-auto py-1.5 file:mr-3 file:rounded-md file:border-0 file:bg-fill file:px-3 file:py-1 file:text-[13px] file:font-medium file:text-ink hover:file:bg-fill-strong"
        onChange={(e) => set(e.target.files?.[0] ?? '')}
      />
    );
  }
  const choices = schema.enum ?? (schema.type === 'boolean' ? ['true', 'false'] : undefined);
  if (choices) {
    return (
      <SelectField {...props} hint={schema.description}>
        <option value="">Select an option</option>
        {choices.map((choice) => (
          <option key={choice} value={choice}>
            {choice === 'true' ? 'Yes' : choice === 'false' ? 'No' : String(choice)}
          </option>
        ))}
      </SelectField>
    );
  }
  if (schema.type === 'array') {
    return (
      <TextArea
        {...props}
        hint={['Separate multiple entries with commas or new lines.', schema.description].filter(Boolean).join(' ')}
      />
    );
  }
  const numeric = schema.type === 'number' || schema.type === 'integer';
  return (
    <TextField
      {...props}
      value={scopedFaculty && field.name === 'faculty_code' ? user?.faculty ?? '' : text}
      readOnly={scopedFaculty && field.name === 'faculty_code'}
      type={numeric ? 'number' : ['email', 'date'].includes(schema.format ?? '') ? schema.format : 'text'}
      required={field.required && !schema.nullable}
      min={schema.minimum}
      max={schema.maximum}
      maxLength={schema.maxLength}
      step={numeric ? schema.multipleOf ?? (schema.type === 'integer' ? 1 : 'any') : undefined}
      hint={schema.description}
      className={numeric ? 'font-mono tabular-nums' : ''}
    />
  );
}

type Values = Record<string, string | File>;

function ActionForm({ action, initial, auto }: { action: Action; initial: Values; auto?: boolean }) {
  const { user } = useAuth();
  const [values, setValues] = useState<Values>(() => ({
    ...Object.fromEntries(
      action.fields
        .filter((f) => f.required && f.schema.enum?.length === 1)
        .map((f) => [f.key, String(f.schema.enum![0])])
    ),
    ...initial,
    ...(user?.faculty && ['POST /course', 'POST /programme', 'POST /tutor'].includes(action.id) ? { 'body:faculty_code': user.faculty } : {}),
  }));
  const [result, setResult] = useState<Awaited<ReturnType<typeof executeAction>>>();
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const pending = useRef<AbortController | null>(null);

  async function submit() {
    if (pending.current) return;
    const request = new AbortController();
    pending.current = request;
    setBusy(true);
    setError('');
    setResult(undefined);
    try {
      const next = await executeAction(action, values, request.signal);
      if (!request.signal.aborted) setResult(next);
    } catch (e) {
      if (!request.signal.aborted) setError(e instanceof Error ? e.message : 'Unable to complete this request.');
    } finally {
      if (!request.signal.aborted) {
        pending.current = null;
        setBusy(false);
      }
    }
  }

  useEffect(() => {
    if (auto && action.method === 'GET') void submit();
    return () => {
      pending.current?.abort();
      pending.current = null;
    };
  }, []);

  const input = (field: Field) => (
    <Input
      key={field.key}
      field={field}
      scopedFaculty={['POST /course', 'POST /programme', 'POST /tutor'].includes(action.id)}
      value={values[field.key]}
      set={(v) => setValues((previous) => ({ ...previous, [field.key]: v }))}
    />
  );
  const optional = action.fields.filter((f) => f.location === 'query' && !f.required);
  const visible = action.fields.filter((f) => !optional.includes(f));

  return (
    <>
      <Card>
        <form
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            void submit();
          }}
        >
          {visible.map(input)}
          {optional.length > 0 && (
            <details className="rounded-[var(--radius-control)] border border-line px-4 py-2">
              <summary className="cursor-pointer t-callout font-medium text-ink py-1">
                Filter options
              </summary>
              <div className="space-y-4 pt-3 pb-2">{optional.map(input)}</div>
            </details>
          )}
          <div className="pt-1 flex items-center gap-3">
            <Button
              type="submit"
              size="md"
              variant={action.method === 'DELETE' ? 'danger' : 'primary'}
              disabled={busy}
              className="w-full sm:w-auto"
            >
              {busy ? 'Working…' : action.method === 'GET' ? 'View results' : action.title}
            </Button>
          </div>
          {error && (
            <Alert
              type="error"
              showIcon
              role="alert"
              title={error}
              className="!rounded-lg"
            />
          )}
        </form>
      </Card>
      {result && (
        <Card title={result.message}>
          <div aria-live="polite" className="t-callout text-ink">
            {result.data !== undefined ? (
              <Result value={result.data} />
            ) : (
              <span className="t-callout text-ink-2">The action completed with no additional details.</span>
            )}
          </div>
        </Card>
      )}
    </>
  );
}

interface Props {
  operation?: string;
  title?: string;
  description?: string;
  initial?: Values;
  auto?: boolean;
  back?: { to: string; label: string } | null;
  width?: 'default' | 'narrow' | 'wide';
  related?: Array<[string, string]>;
}

export function ServicesPage({ operation, title, description, initial = {}, auto, back, width, related = [] }: Props) {
  const { user } = useAuth();
  const [params] = useSearchParams();
  const selectedParam = operation ?? params.get('task') ?? params.get('action');
  const [actions, setActions] = useState<Action[]>();
  const [error, setError] = useState('');
  const [attempt, setAttempt] = useState(0);
  const [search, setSearch] = useState('');
  const [expandedGroup, setExpandedGroup] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    setError('');
    loadActions()
      .then((list) => {
        if (active) setActions(list);
      })
      .catch(() => {
        if (active) setError('Unable to load available actions right now. Please try again.');
      });
    return () => {
      active = false;
    };
  }, [attempt]);

  const allowed = actions?.filter((a) => user && a.roles.includes(user.role)) ?? [];
  const action = allowed.find((a) => a.id === selectedParam || a.slug === selectedParam);
  const directoryItems = allowed.filter((a) => a.directoryVisible);
  const heading = title ?? action?.title ?? 'Actions';
  const query = search.trim().toLowerCase();
  const filtered = directoryItems.filter((a) => `${a.title} ${a.group}`.toLowerCase().includes(query));
  const groups = Array.from(new Set(filtered.map((a) => a.group)));

  // Preserve Page SubNav on top-level/tabbed routes; only show Back when opened from /services.
  const resolvedBack =
    back === null
      ? undefined
      : back ?? (!operation && selectedParam ? { to: '/services', label: 'All actions' } : undefined);
  const resolvedWidth = width ?? (selectedParam ? 'narrow' : 'default');

  return (
    <AppLayout heading={heading}>
      <Page title={heading} description={description} width={resolvedWidth} back={resolvedBack}>
        {related.length > 0 && (
          <nav aria-label="Related actions" className="flex flex-wrap gap-2">
            {related.map(([label, to]) => (
              <Button key={to} size="sm" href={to} variant="secondary">
                {label}
              </Button>
            ))}
          </nav>
        )}
        {error ? (
          <Alert
            type="error"
            showIcon
            role="alert"
            title="Unable to load available actions"
            description={error}
            action={
              <Button variant="outline" size="sm" onClick={() => setAttempt((n) => n + 1)}>
                Try again
              </Button>
            }
            className="!rounded-xl"
          />
        ) : !actions ? (
          <LoadingIndicator label="Loading" />
        ) : selectedParam ? (
          action ? (
            <ActionForm
              key={JSON.stringify([action.id, user?.id, initial])}
              action={action}
              initial={initial}
              auto={auto}
            />
          ) : (
            <Alert
              type="warning"
              showIcon
              title="Action unavailable"
              description="This action is not available for your account."
              className="!rounded-xl"
            />
          )
        ) : (
          <>
            <div className="w-full">
              <TextField
                label="Search actions"
                type="search"
                placeholder="Type what you need to do…"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                leadingIcon={<SearchOutlined />}
              />
            </div>

            {groups.length === 0 ? (
              <Card padding="p-0">
                <EmptyState
                  title="No matching actions"
                  message="Try a different keyword or browse a category."
                  action={
                    <Button variant="secondary" size="sm" onClick={() => setSearch('')}>
                      Clear search
                    </Button>
                  }
                />
              </Card>
            ) : (
              <Card padding="p-0">
                <div className="divide-y divide-line">
                  {groups.map((group) => {
                    const groupItems = filtered.filter((a) => a.group === group);
                    const isOpen = Boolean(query) || expandedGroup === group;
                    return (
                      <section key={group}>
                        <button
                          type="button"
                          onClick={() => setExpandedGroup(isOpen && !query ? null : group)}
                          aria-expanded={isOpen}
                          className="w-full min-h-11 flex items-center justify-between gap-4 px-4 sm:px-5 py-3.5 sm:py-4 text-left hover:bg-fill transition-colors cursor-pointer"
                        >
                          <span className="t-headline text-ink">{group}</span>
                          <span className="inline-flex items-center gap-2 t-caption text-ink-3 tabular-nums">
                            <span>{groupItems.length}</span>
                            <DownOutlined
                              className={`text-[12px] transition-transform ${isOpen ? 'rotate-180' : ''}`}
                              aria-hidden
                            />
                          </span>
                        </button>
                        {isOpen && (
                          <ul className="divide-y divide-line border-t border-line bg-surface-2/60">
                            {groupItems.map((a) => (
                              <li key={a.id}>
                                <Link
                                  className="min-h-11 flex items-center justify-between gap-4 px-4 sm:px-5 py-3 hover:bg-fill transition-colors"
                                  to={actionUrl(a.slug)}
                                >
                                  <span className="t-body text-ink truncate">{a.title}</span>
                                  <RightOutlined className="text-[12px] text-ink-3 shrink-0" aria-hidden />
                                </Link>
                              </li>
                            ))}
                          </ul>
                        )}
                      </section>
                    );
                  })}
                </div>
              </Card>
            )}
          </>
        )}
      </Page>
    </AppLayout>
  );
}
