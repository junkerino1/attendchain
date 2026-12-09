import { api, apiRequest } from './api';
import { readSession } from './session';
import type { UserRole } from '../types';

export interface Schema {
  $ref?: string;
  type?: string;
  format?: string;
  description?: string;
  enum?: Array<string | number>;
  required?: string[];
  nullable?: boolean;
  properties?: Record<string, Schema>;
  items?: Schema;
  minimum?: number;
  maximum?: number;
  maxLength?: number;
  multipleOf?: number;
}

interface Parameter {
  name: string;
  in: 'path' | 'query' | 'header';
  required?: boolean;
  schema: Schema;
  description?: string;
}

interface Operation {
  summary: string;
  description?: string;
  tags: string[];
  'x-portal-roles': UserRole[];
  parameters?: Parameter[];
  requestBody?: { content: Record<string, { schema: Schema }> };
}

interface Spec {
  paths: Record<string, Record<string, Operation>>;
  components: { schemas: Record<string, Schema> };
}

export interface Field {
  key: string;
  name: string;
  location: Parameter['in'] | 'body';
  schema: Schema;
  required: boolean;
}

export interface Action {
  id: string;
  slug: string;
  path: string;
  method: string;
  title: string;
  group: string;
  roles: UserRole[];
  fields: Field[];
  hasBody: boolean;
  directoryVisible: boolean;
}

// Internal plumbing, duplicate aliases, and developer-only endpoints stay connected
// behind dedicated screens or backend tooling without appearing in the user directory.
const HIDDEN_DIRECTORY_OPERATIONS = new Set([
  'POST /audit-logs',
  'GET /audit-logs/stats',
  'GET /audit-logs/verify-chain',
  'GET /users/role',
  'POST /users/login-audit',
  'POST /users/me/token',
  'DELETE /users/me/token',
  'GET /users/parent-links/verify',
  'GET /leaves/options',
  'GET /leaves/analytics-trends',
  'GET /replacements/options',
  'GET /analytics/filters',
  'GET /analytics/overview',
  'GET /analytics/policies/effective',
  'GET /teacher/eligibility',
  'POST /teacher/eligibility',
]);

// Technical tracking, cryptographic, and system-internal fields are never shown to normal users.
const HIDDEN_FIELD_NAMES = new Set([
  'request_id',
  'timestamp',
  'strict_conflict_check',
  'anchor_on_blockchain',
  'generate_ai_summary',
  'metadata',
  'per_page',
  'actor_user_id',
]);

// Friendly user-facing group names without system architecture terms.
const GROUP_LABELS: Record<string, string> = {
  'Timetable & Scheduling': 'Timetable & Scheduling',
  'Course Staffing & Venues': 'Courses, Staffing & Venues',
  'Academic Analytics': 'Attendance Reports',
  'Alert Policies': 'Alert Policies',
  'Parent Monitoring Portal': 'Parent Access',
  'Notification Management': 'Notifications',
  'Leave Applications': 'Leave Applications',
  'Leave Quotas & Policies': 'Leave Quotas',
  'Class Replacements': 'Class Replacements',
  'Blockchain Audit & AI Logging': 'Activity & Compliance',
  'User Management & Parent Linking': 'Accounts & Parent Access',
};

// User-friendly titles for operations whose technical summaries mention internal terms.
const FRIENDLY_TITLES: Record<string, string> = {
  'PUT /venue': 'Edit venue',
  'GET /users/me': 'My account',
  'GET /audit-logs': 'Browse activity records',
  'GET /audit-logs/export': 'Export activity records',
  'GET /audit-logs/{log}': 'View activity record',
  'POST /audit-logs/{log}/verify': 'Verify activity record',
  'POST /audit-logs/{log}/anchor': 'Save verification proof',
  'POST /audit-logs/{log}/summarize': 'Refresh activity summary',
  'GET /users': 'Browse accounts',
  'POST /users': 'Create account',
  'GET /users/{user}': 'View account details',
  'PATCH /users/{user}': 'Update account profile',
  'PATCH /users/{user}/status': 'Update account status',
  'GET /users/parent-links': 'View parent access links',
  'POST /users/parent-links/invitations': 'Create parent invitation',
  'DELETE /users/parent-links/invitations/{invitation}': 'Revoke parent invitation',
  'POST /users/parent-links/accept': 'Link student account',
  'DELETE /users/parent-links/{student}': 'Remove parent access',
  'GET /analytics/low-attendance': 'Students below attendance threshold',
  'GET /analytics/turn-up-rates': 'Class attendance rates',
  'GET /analytics/leave-replacement-trends': 'Leave and replacement trends',
  'GET /analytics/export': 'Export attendance report',
  'POST /analytics/low-attendance/notify': 'Send attendance notices',
  'GET /analytics/policies': 'View alert policies',
  'PUT /analytics/policies': 'Update alert policy',
  'POST /notifications/dispatch': 'Send notification',
  'POST /notifications/{notification}/retry': 'Resend notification',
};

// Opaque human-friendly task slugs so API paths and HTTP methods never appear in the browser URL.
const TASK_SLUGS: Record<string, string> = {
  'GET /users/me': 'my-account',
  'PUT /venue': 'update-venue',
  'POST /venue': 'create-venue',
  'POST /venue/unavailabilities': 'schedule-venue-closure',
  'POST /course': 'create-course',
  'POST /timetables/generate': 'generate-timetable',
  'POST /timetables/status': 'manage-timetables',
  'GET /audit-logs/export': 'export-activity-records',
  'GET /analytics/low-attendance': 'student-attendance-risks',
  'GET /analytics/turn-up-rates': 'class-attendance-rates',
};

const toSlug = (text: string) =>
  text
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');

const specUrl = () => new URL(api.getBaseUrl().replace(/\/api$/, '') + '/swagger/swagger.json', window.location.origin).href;

export const fieldLabel = (name: string) => {
  const words = name
    .split('.')
    .pop()!
    .replace(/([a-z])([A-Z])/g, '$1 $2')
    .replace(/_/g, ' ')
    .replace(/\bid\b/gi, 'ID');
  return words.charAt(0).toUpperCase() + words.slice(1);
};

export const actionUrl = (idOrSlug: string) => {
  const slug = TASK_SLUGS[idOrSlug] ?? toSlug(idOrSlug);
  return '/services?' + new URLSearchParams({ task: slug });
};

/** Strips technical/system keys from displayed records so only operational data is shown. */
const HIDDEN_RESULT_KEYS = new Set([
  'payload_hash',
  'previous_hash',
  'blockchain_tx_hash',
  'blockchain_provider',
  'blockchain_block_index',
  'ai_provider',
  'ai_summary_status',
  'active_blockchain_driver',
  'active_blockchain_provider',
  'active_ai_driver',
  'active_ai_provider',
  'request_id',
  'ip',
  'ip_addr',
  'user_agent',
  'code_hash',
  'data_status',
  'source',
  'canonical_role',
  'actor_role',
  'is_usable',
  'meta',
  'links',
  'first_page_url',
  'last_page_url',
  'next_page_url',
  'prev_page_url',
  'path',
  'per_page',
  'last_page',
  'current_page',
  'from',
  'to',
  'password',
  'api_token',
]);

export function sanitizeResultData(value: unknown): unknown {
  if (Array.isArray(value)) return value.map(sanitizeResultData);
  if (typeof value !== 'object' || value === null) return value;
  const cleaned: Record<string, unknown> = {};
  for (const [key, item] of Object.entries(value as Record<string, unknown>)) {
    if (HIDDEN_RESULT_KEYS.has(key)) continue;
    cleaned[key] = sanitizeResultData(item);
  }
  return cleaned;
}

const sanitizeHint = (description?: string): string | undefined => {
  if (!description) return undefined;
  if (/\b(api|endpoint|token|jwt|sha-?256|hmac|header|ifa|json|module\s*\d|laravel|database|sql|blockchain|driver)\b/i.test(description)) {
    return undefined;
  }
  return description;
};

let catalog: Promise<Action[]> | undefined;
export function loadActions(): Promise<Action[]> {
  catalog ??= fetch(specUrl(), { headers: { Accept: 'application/json' } })
    .then(async (response) => {
      if (!response.ok || response.status === 204) throw new Error('Unable to load available actions right now.');
      const spec: Spec = await response.json();
      const resolve = (schema: Schema): Schema =>
        schema.$ref ? spec.components.schemas[schema.$ref.split('/').pop()!] : schema;
      const actions: Action[] = [];
      const usedSlugs = new Set<string>();

      for (const [fullPath, methods] of Object.entries(spec.paths)) {
        if (!fullPath.startsWith('/api/') || fullPath.startsWith('/api/auth/')) continue;
        const path = fullPath.slice(4);
        for (const [method, operation] of Object.entries(methods)) {
          const upper = method.toUpperCase();
          const id = `${upper} ${path}`;
          const title = FRIENDLY_TITLES[id] ?? operation.summary;
          const rawGroup = operation.tags[0].replace(/^\d+\.\s*/, '');
          const group = GROUP_LABELS[rawGroup] ?? rawGroup;

          const fields: Field[] = (operation.parameters ?? [])
            .filter((p) => p.in !== 'header' && !HIDDEN_FIELD_NAMES.has(p.name))
            .map((p) => {
              const resolved = resolve(p.schema);
              return {
                key: p.in + ':' + p.name,
                name: p.name,
                location: p.in,
                required: !!p.required,
                schema: { ...resolved, description: sanitizeHint(p.description ?? resolved.description) },
              };
            });

          const content = operation.requestBody?.content;
          const body = content?.['application/json'] ?? content?.['multipart/form-data'];
          function addProperties(schema: Schema, prefix = '') {
            for (const [name, raw] of Object.entries(schema.properties ?? {})) {
              if (HIDDEN_FIELD_NAMES.has(name)) continue;
              const prop = resolve(raw);
              const key = prefix + name;
              if (prop.type === 'object' && prop.properties) {
                addProperties(prop, key + '.');
              } else if (prop.type !== 'object') {
                fields.push({
                  key: 'body:' + key,
                  name: key,
                  location: 'body',
                  schema: { ...prop, description: sanitizeHint(prop.description) },
                  required: schema.required?.includes(name) ?? false,
                });
              }
            }
          }
          if (body) addProperties(resolve(body.schema));
          const catalogueBodies: Record<string, Record<string, Schema>> = {
            'POST /course': { code: { type: 'string' }, name: { type: 'string' }, faculty_code: { type: 'string' }, lecture_hours: { type: 'number', minimum: 0, maximum: 4, multipleOf: 0.5 }, tutorial_hours: { type: 'number', minimum: 0, maximum: 4, multipleOf: 0.5 }, practical_hours: { type: 'number', minimum: 0, maximum: 4, multipleOf: 0.5 } },
            'POST /programme': { code: { type: 'string' }, name: { type: 'string' }, faculty_code: { type: 'string' }, years: { type: 'integer', minimum: 1, maximum: 10 }, semesters_per_year: { type: 'integer', minimum: 1, maximum: 10 } },
            'POST /tutor': { staff_number: { type: 'string' }, faculty_code: { type: 'string' }, name: { type: 'string' }, user_id: { type: 'integer', minimum: 1 } },
            'POST /course/offering': { code: { type: 'string' }, term: { type: 'string' }, academic_level: { type: 'array', items: { type: 'string' } }, offering_code: { type: 'string' } },
            'POST /course/assign': { offering_code: { type: 'string' }, lecturer: { type: 'string', nullable: true }, tutors: { type: 'array', items: { type: 'string' } } },
            'POST /class/assign': { class_id: { type: 'integer', minimum: 1 }, tutor_number: { type: 'string' } },
          };
          if (catalogueBodies[id]) {
            fields.splice(0, fields.length, ...Object.entries(catalogueBodies[id]).map(([name, schema]) => ({ key: 'body:' + name, name, location: 'body' as const, schema, required: !['years', 'semesters_per_year', 'offering_code', 'name', 'user_id'].includes(name) || name === 'name' && id !== 'POST /tutor' || name === 'offering_code' && id === 'POST /course/assign' })));
          }

          let slug = TASK_SLUGS[id] ?? toSlug(title);
          if (usedSlugs.has(slug)) {
            let suffix = 2;
            while (usedSlugs.has(`${slug}-${suffix}`)) suffix++;
            slug = `${slug}-${suffix}`;
          }
          usedSlugs.add(slug);

          actions.push({
            id,
            slug,
            path,
            method: upper,
            title,
            group,
            roles: operation['x-portal-roles'] ?? [],
            fields,
            hasBody: !!body,
            directoryVisible: !HIDDEN_DIRECTORY_OPERATIONS.has(id),
          });
        }
      }
      return actions;
    })
    .catch((error) => {
      catalog = undefined;
      throw error;
    });
  return catalog;
}

function fieldValue(field: Field, raw: string | File | undefined): unknown {
  if (raw instanceof File) return raw;
  const value = raw?.trim() ?? '';
  const schema = field.schema;
  if (!value) {
    if (!field.required) return undefined;
    if (schema.nullable) return null;
    if (schema.type === 'array') return [];
    throw new Error('Enter ' + fieldLabel(field.name).toLowerCase() + '.');
  }
  if (schema.type === 'array') {
    return value
      .split(/[\n,]/)
      .map((v) => v.trim())
      .filter(Boolean)
      .map((v) => fieldValue({ ...field, schema: schema.items ?? { type: 'string' } }, v));
  }
  if (schema.type === 'boolean') return value === 'true';
  if (schema.type === 'integer' || schema.type === 'number') {
    const numeric = Number(value);
    if (!Number.isFinite(numeric) || (schema.type === 'integer' && !Number.isInteger(numeric))) {
      throw new Error('Enter a valid number for ' + fieldLabel(field.name).toLowerCase() + '.');
    }
    return numeric;
  }
  return value;
}

export async function executeAction(action: Action, values: Record<string, string | File>, signal: AbortSignal) {
  let path = action.path;
  const query = new URLSearchParams();
  const headers = new Headers();
  const body: Record<string, unknown> = {};
  const form = new FormData();
  let upload = false;

  for (const field of action.fields) {
    const value = fieldValue(field, values[field.key]);
    if (value === undefined) continue;
    if (field.location === 'path') {
      if (['.', '..'].includes(String(value))) throw new Error('Invalid record identifier.');
      path = path.replace('{' + field.name + '}', encodeURIComponent(String(value)));
    } else if (field.location === 'query') {
      query.set(field.name, String(value));
    } else {
      const parts = field.name.split('.');
      let parent = body;
      for (const part of parts.slice(0, -1)) parent = (parent[part] ??= {}) as Record<string, unknown>;
      parent[parts[parts.length - 1]] = value;
      if (value instanceof File) {
        upload = true;
        form.set(field.name, value);
      } else if (value !== null) {
        form.set(field.name, String(value));
      }
    }
  }

  if (action.hasBody && !upload) headers.set('Content-Type', 'application/json');
  if (['POST /course', 'POST /programme', 'POST /tutor'].includes(action.id)) {
    const faculty = readSession()?.faculty;
    if (!faculty) throw new Error('Your admin faculty is missing. Sign in again.');
    body.faculty_code = faculty;
  }
  if (action.id === 'POST /course') {
    const hours = [body.lecture_hours, body.tutorial_hours, body.practical_hours];
    if (hours.some((value) => typeof value !== 'number' || value < 0 || value > 4 || !Number.isInteger(value * 2)) || !hours.some((value) => Number(value) > 0)) throw new Error('Use hours from 0–4 in half-hour steps, with at least one positive duration.');
  }
  const response = await apiRequest(path + (query.size ? '?' + query : ''), {
    method: action.method,
    headers,
    signal,
    body: action.hasBody ? (upload ? form : JSON.stringify(body)) : undefined,
  });

  if (response.status === 204) return { message: 'Completed.' };
  if (
    response.headers.get('Content-Type')?.includes('json') &&
    !response.headers.get('Content-Disposition')?.includes('attachment')
  ) {
    const json = (await response.json()) as Record<string, unknown>;
    let data: unknown = json.data;
    if (data === undefined) {
      const rest = Object.fromEntries(
        Object.entries(json).filter(
          ([k]) => !['status', 'success', 'message', 'desc', 'title', 'meta', 'timestamp', 'ip_addr'].includes(k)
        )
      );
      if (Object.keys(rest).length > 0) data = rest;
    }
    const rawMsg = String(json.desc ?? json.message ?? 'Completed.');
    const safeMsg = /\b(blockchain|hash-?chain|envelope|module\s*\d|laravel|endpoint|api|provider)\b/i.test(rawMsg)
      ? 'Completed.'
      : rawMsg;
    return { message: safeMsg, data: data !== undefined ? sanitizeResultData(data) : undefined };
  }

  const blob = await response.blob();
  const name = response.headers.get('Content-Disposition')?.match(/filename="?([^";]+)"?/i)?.[1] ?? 'report.csv';
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = name;
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
  return { message: 'Downloaded ' + name + '.' };
}
