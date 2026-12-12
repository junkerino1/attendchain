import { formatTermCode } from '../config/academic';
import { useLayoutEffect, useRef, useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Button } from '../components/common/Button';
import { Card } from '../components/common/Card';
import { LoadingIndicator, LoadingOverlay } from '../components/common/LoadingIndicator';
import { SelectField, TextArea } from '../components/common/Field';
import { AppLayout } from '../components/layout/AppLayout';
import { Page } from '../components/layout/Page';
import { useAttendanceQuery } from '../hooks/useAttendanceQuery';
import { tutorContact, type ContactClass, type ContactConversation } from '../services/tutorContact';

type ContactRole = 'student' | 'tutor';
type Send = (draft: { body: string; client_message_id: string }) => Promise<void>;
const dateTime = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Kuala_Lumpur' });
const classLabel = (item: ContactClass) => `${item.course_code} · ${item.course_name} · ${item.class_code} · ${formatTermCode(item.term_code)}`;

function MessageForm({ onSend, reply = false }: { onSend: Send; reply?: boolean }) {
  const [body, setBody] = useState('');
  const [error, setError] = useState('');
  const [sending, setSending] = useState(false);
  const pendingId = useRef<string | null>(null);

  async function submit(event: FormEvent) {
    event.preventDefault();
    if (!body.trim() || sending) return;
    pendingId.current ??= crypto.randomUUID();
    setSending(true);
    setError('');
    try {
      await onSend({ body: body.trim(), client_message_id: pendingId.current });
      pendingId.current = null;
      setBody('');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Unable to send the message.');
    } finally {
      setSending(false);
    }
  }

  return <form onSubmit={submit} className="space-y-3">
    <TextArea label={reply ? 'Reply' : 'Message'} value={body} maxLength={2000} required disabled={sending} error={error}
      onChange={event => { pendingId.current = null; setBody(event.target.value); }} />
    <Button type="submit" loading={sending} disabled={!body.trim() || sending}>{sending ? 'Sending…' : reply ? 'Send reply' : 'Send message'}</Button>
  </form>;
}

function NewConversation({ onCreated }: { onCreated: (id: number) => void }) {
  const [selectedClass, setClass] = useState(0);
  const options = useAttendanceQuery('student-contact-classes', tutorContact.classes);
  const classes = options.error ? [] : options.data?.classes ?? [];
  const course = classes.find(item => item.class_id === selectedClass) ?? classes[0];

  return <Card title="New message">
    <div className="space-y-4">
      {options.loading && <LoadingIndicator compact label="Loading assigned tutors…" />}
      {options.error && <p role="alert">{options.error}</p>}
      {!options.loading && !options.error && !course && <p>No assigned tutors are available for your classes.</p>}
      {course && <>
        <SelectField label="Course and tutor" value={course.class_id} onChange={event => setClass(Number(event.target.value))}>
          {classes.map(item => <option key={item.class_id} value={item.class_id}>{classLabel(item)} · {item.tutor_name}</option>)}
        </SelectField>
        <MessageForm key={course.class_id} onSend={async draft => {
          const result = await tutorContact.start(course.class_id, draft);
          onCreated(result.conversation_id);
        }} />
      </>}
    </div>
  </Card>;
}

function Conversation({ id, role, summary, onReply }: { id: number; role: ContactRole; summary?: ContactConversation; onReply: () => void }) {
  const [before, setBefore] = useState<number | null>(null);
  const thread = useAttendanceQuery(`contact-thread:${id}:${before}`, signal => tutorContact.messages(id, before, signal), before ? 0 : 6000);
  const counterpart = role === 'student' ? summary?.tutor_name : summary?.student_name;
  const messageList = useRef<HTMLDivElement>(null);
  const followLatest = useRef(true);
  const latestMessage = thread.data?.messages.at(-1)?.id;

  useLayoutEffect(() => {
    const list = messageList.current;
    if (list && latestMessage !== undefined && (before || followLatest.current)) {
      list.scrollTop = before ? 0 : list.scrollHeight;
    }
  }, [before, latestMessage]);

  function openLatest() {
    followLatest.current = true;
    setBefore(null);
  }

  return <Card title={summary ? `${summary.student_name} · ${summary.course_code}` : 'Conversation'}
    subtitle={summary && `${classLabel(summary)} · ${counterpart}`}>
    <div className="min-w-0 space-y-4">
      {thread.error ? <p role="alert">{thread.error}</p> : <>
        {thread.loading && !thread.data && <LoadingIndicator compact label="Loading messages…" />}
        {thread.data?.before && <Button variant="secondary" disabled={thread.loading} onClick={() => setBefore(thread.data!.before)}>Older messages</Button>}
        {before && <Button variant="secondary" disabled={thread.loading} onClick={openLatest}>Latest messages</Button>}
        {thread.data && <LoadingOverlay spinning={thread.loading} label="Loading messages…"><div
          ref={messageList}
          role="region"
          aria-label="Message history"
          tabIndex={0}
          onScroll={(event) => {
            const list = event.currentTarget;
            followLatest.current = list.scrollHeight - list.scrollTop - list.clientHeight <= 40;
          }}
          className="max-h-[clamp(12rem,46dvh,34rem)] overflow-y-auto overscroll-contain [scrollbar-gutter:stable] pr-2 focus-visible:outline-2 focus-visible:outline-focus"
        >
          <ol aria-label="Conversation messages" className="space-y-3">
            {thread.data?.messages.map(message => <li key={message.id} className={`rounded-lg border border-line p-3 max-w-[90%] ${message.sender_role === role ? 'ml-auto bg-surface-2' : 'mr-auto bg-surface'}`}>
              <div className="flex flex-wrap gap-x-3 t-caption text-ink-2">
                <strong>{message.sender_role === role ? 'You' : counterpart || (message.sender_role === 'student' ? 'Student' : 'Tutor')}</strong>
                <time dateTime={message.created_at}>{dateTime.format(new Date(message.created_at))}</time>
              </div>
              <p className="mb-0 mt-1 whitespace-pre-wrap [overflow-wrap:anywhere]">{message.body}</p>
            </li>)}
          </ol>
        </div></LoadingOverlay>}
        {thread.data && <div className="border-t border-line pt-4"><MessageForm reply onSend={async draft => {
          await tutorContact.reply(id, draft);
          openLatest();
          thread.reload();
          onReply();
        }} /></div>}
      </>}
    </div>
  </Card>;
}

export function TutorContactPage({ role }: { role: ContactRole }) {
  const [params, setParams] = useSearchParams();
  const [page, setPage] = useState(1);
  const selected = Number(params.get('conversation'));
  const inbox = useAttendanceQuery(`contact-inbox:${role}:${page}`, signal => tutorContact.conversations(page, signal), 9000);
  const conversations = inbox.error ? [] : inbox.data?.conversations ?? [];
  const title = role === 'student' ? 'Contact tutor' : 'Student messages';

  function open(id: number) {
    setParams(id ? { conversation: String(id) } : {});
  }

  return <AppLayout heading={title}>
    <Page title={title} actions={role === 'student' && selected > 0 && <Button variant="secondary" onClick={() => open(0)}>New message</Button>}>
      <div className="grid items-start gap-4 lg:grid-cols-[minmax(16rem,1fr)_minmax(0,2fr)]">
        <Card title="Conversations" actions={<Button size="sm" variant="secondary" loading={inbox.loading} disabled={inbox.loading} onClick={inbox.reload}>Refresh</Button>}>
          {inbox.error && <p role="alert">{inbox.error}</p>}
          {inbox.loading && !inbox.data && <LoadingIndicator compact label="Loading conversations…" />}
          {!inbox.loading && !inbox.error && conversations.length === 0 && <p>No conversations yet.</p>}
          <LoadingOverlay spinning={inbox.loading && Boolean(inbox.data)} label="Loading conversations…">
            <ul className="space-y-2">
              {conversations.map(thread => <li key={thread.id}>
                <button type="button" aria-pressed={selected === thread.id} onClick={() => open(thread.id)}
                  className={`min-h-11 w-full rounded-lg border border-line p-3 text-left text-ink hover:bg-surface-2 ${selected === thread.id ? 'bg-surface-2' : ''}`}>
                  <span className="block font-medium">{thread.student_name} · {thread.course_code}</span>
                  <span className="t-caption text-ink-2">{role === 'student' ? thread.tutor_name : thread.course_name} · {thread.class_code}</span>
                </button>
              </li>)}
            </ul>
          </LoadingOverlay>
          {(page > 1 || inbox.data?.has_more) && <div className="mt-3 flex gap-2">
            <Button size="sm" variant="secondary" disabled={inbox.loading || page === 1} onClick={() => setPage(page - 1)}>Previous</Button>
            <Button size="sm" variant="secondary" disabled={inbox.loading || !inbox.data?.has_more} onClick={() => setPage(page + 1)}>Next</Button>
          </div>}
        </Card>
        {Number.isSafeInteger(selected) && selected > 0
          ? <Conversation key={selected} id={selected} role={role} summary={conversations.find(item => item.id === selected)} onReply={inbox.reload} />
          : role === 'student'
            ? <NewConversation onCreated={id => { setPage(1); open(id); inbox.reload(); }} />
            : <Card title="Conversation"><p>Choose a conversation to read and reply.</p></Card>}
      </div>
    </Page>
  </AppLayout>;
}
