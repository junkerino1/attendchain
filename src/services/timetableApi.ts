import { parseLinkedStudentTimetables, parsePersonalTimetables, parseTimetableDetail, parseTimetableVersions, type TimetableState } from './timetable';

type Transport = (path: string, options?: RequestInit) => Promise<Response>;
export type TimetableViewRequest = { view?: 'weekly'; week?: never } | { view: 'calendar'; week: number };
function personalQuery(term: string, week: number) {
  if (!term.trim() || term.length > 30) throw new Error('Select a valid term.');
  if (!Number.isSafeInteger(week) || week < 1) throw new Error('Select a valid teaching week.');
  return new URLSearchParams({ term: term.trim(), week: String(week) });
}

export function createTimetableApi(request: Transport) {
  return {
    async setTimetableSlotLock(slotId: number, locked: boolean, signal?: AbortSignal) {
      if (!Number.isSafeInteger(slotId) || slotId < 1) throw new Error('Select a valid timetable slot.');
      const response = await request(`/timetable-slots/${locked ? 'lock' : 'unlock'}`, {
        method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ slot_id: slotId }), signal,
      });
      const result = await response.json();
      if (result?.success !== true) throw new Error(result?.message || 'Could not update the slot lock.');
    },
    async getTimetableVersions(filters: { term?: string; state?: TimetableState } = {}, signal?: AbortSignal) {
      const query = new URLSearchParams();
      if (filters.term) query.set('term', filters.term);
      if (filters.state) query.set('state', filters.state);
      return parseTimetableVersions(await (await request(`/timetables${query.size ? `?${query}` : ''}`, { signal })).json());
    },
    async getTimetableVersion(id: number, options: TimetableViewRequest = {}, signal?: AbortSignal) {
      if (!Number.isSafeInteger(id) || id < 1) throw new Error('Select a valid timetable version.');
      const query = new URLSearchParams();
      if (options.view) query.set('view', options.view);
      if (options.view === 'calendar') {
        if (!Number.isSafeInteger(options.week) || options.week < 1) throw new Error('Select a valid teaching week.');
        query.set('week', String(options.week));
      } else if (options.week != null) throw new Error('Weeks apply only to calendar views.');
      return parseTimetableDetail(await (await request(`/timetables/${id}${query.size ? '?' + query : ''}`, { signal })).json());
    },
    async getPersonalTimetables(role: 'student' | 'tutor', term: string, week: number, signal?: AbortSignal) {
      return parsePersonalTimetables(await (await request(`/${role}/timetable?${personalQuery(term, week)}`, { signal })).json());
    },
    async getLinkedStudentTimetables(studentId: number, term: string, week: number, signal?: AbortSignal) {
      if (!Number.isSafeInteger(studentId) || studentId < 1) throw new Error('Select a linked student.');
      const response = await request(`/parent/students/${studentId}/timetable?${personalQuery(term, week)}`, { signal });
      return parseLinkedStudentTimetables(await response.json());
    },
    async updateTimetableState(id: number, state: TimetableState) {
      if (!Number.isSafeInteger(id) || id < 1 || !['draft', 'active', 'archived'].includes(state)) throw new Error('Select a valid timetable and status.');
      const response = await request('/timetables/status', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ timetable_id: id, state }) });
      const result = await response.json();
      if (result?.success !== true) throw new Error(result?.message || 'Could not change the timetable status.');
    },
  };
}
