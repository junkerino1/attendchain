import { apiRequest } from './api';

export interface ContactClass {
  class_id: number;
  class_code: string;
  course_code: string;
  course_name: string;
  term_code: string;
  tutor_name: string;
}

export interface ContactConversation extends ContactClass {
  id: number;
  student_name: string;
  updated_at: string;
}

export interface ContactMessage {
  id: number;
  sender_role: 'student' | 'tutor';
  body: string;
  created_at: string;
}

interface Draft {
  body: string;
  client_message_id: string;
}

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const response = await apiRequest(`/tutor-contact${path}`, { cache: 'no-store', ...init });
  const result = await response.json();
  if (result?.success !== true || result.data == null) {
    throw new Error('The messaging service returned an unexpected response.');
  }
  return result.data as T;
}

const send = (path: string, draft: Draft & { class_id?: number }) => request<{ conversation_id: number; message_record: ContactMessage }>(path, {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify(draft),
});

export const tutorContact = {
  classes: (signal: AbortSignal) => request<{ classes: ContactClass[] }>('/options', { signal }),
  conversations: (page: number, signal: AbortSignal) => request<{ conversations: ContactConversation[]; has_more: boolean }>(`/conversations?page=${page}`, { signal }),
  messages: (id: number, before: number | null, signal: AbortSignal) => request<{ messages: ContactMessage[]; before: number | null }>(
    `/conversations/${id}/messages${before ? `?before=${before}` : ''}`, { signal },
  ),
  start: (class_id: number, draft: Draft) => send('/conversations', { ...draft, class_id }),
  reply: (id: number, draft: Draft) => send(`/conversations/${id}/messages`, draft),
};
