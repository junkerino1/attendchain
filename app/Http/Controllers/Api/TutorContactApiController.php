<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TeachingClass;
use App\Models\TutorContactConversation;
use App\Models\TutorContactMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TutorContactApiController extends Controller
{
    public function options(Request $request): JsonResponse
    {
        $request->validate(['student_id' => ['prohibited']]);
        $student = $request->user()->student()->firstOrFail();
        $classes = $this->contactableClasses(TeachingClass::query(), $student->id)
            ->with(['tutor.user', 'courseOffering.course', 'courseOffering.academicTerm'])->get();

        return response()->json(['classes' => $classes->map(fn (TeachingClass $class) => $this->classDetails($class))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $page = $this->availableConversations($request->user())
            ->with(['student.user', 'teachingClass.tutor.user', 'teachingClass.courseOffering.course', 'teachingClass.courseOffering.academicTerm'])
            ->latest('updated_at')->orderByDesc('id')->simplePaginate(20);

        return response()->json([
            'conversations' => $page->getCollection()->map(fn (TutorContactConversation $conversation) => [
                'id' => $conversation->id,
                'student_name' => $conversation->student->name,
                'updated_at' => $conversation->updated_at->toIso8601String(),
                ...$this->classDetails($conversation->teachingClass),
            ]),
            'has_more' => $page->hasMorePages(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $conversation): JsonResponse
    {
        $input = $request->validate(['before' => ['sometimes', 'integer', 'min:1']]);
        $thread = $this->availableConversations($request->user())->findOrFail($conversation);
        $messages = $thread->messages()
            ->when(isset($input['before']), fn ($query) => $query->where('id', '<', $input['before']))
            ->latest('id')->limit(31)->get();

        return response()->json([
            'messages' => $messages->take(30)->reverse()->values()->map(fn (TutorContactMessage $message) => $this->messageDetails($thread, $message)),
            'before' => $messages->count() > 30 ? $messages[29]->id : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate($this->messageRules() + [
            'student_id' => ['prohibited'],
            'class_id' => ['required', 'integer', 'min:1'],
        ]);

        return DB::transaction(function () use ($request, $input): JsonResponse {
            $sender = $request->user();
            $student = $sender->student()->firstOrFail();
            $class = $this->contactableClasses(TeachingClass::query(), $student->id)->with('tutor')->findOrFail($input['class_id']);
            $thread = TutorContactConversation::firstOrCreate([
                'student_user_id' => $sender->id,
                'tutor_user_id' => $class->tutor->user_id,
                'student_id' => $student->id,
                'teaching_class_id' => $class->id,
            ]);

            return $this->saveMessage($thread, $sender, $input);
        });
    }

    public function reply(Request $request, int $conversation): JsonResponse
    {
        $input = $request->validate($this->messageRules());

        return DB::transaction(function () use ($request, $conversation, $input): JsonResponse {
            $user = $request->user();
            $thread = $this->availableConversations($user)->lockForUpdate()->findOrFail($conversation);

            return $this->saveMessage($thread, $user, $input);
        });
    }

    private function availableConversations(User $user): Builder
    {
        $participant = $user->getRawOriginal('role') === 'student' ? 'student_user_id' : 'tutor_user_id';

        return TutorContactConversation::query()->where($participant, $user->id)
            ->whereHas('student.user', fn (Builder $query) => $query->where('role', 'student')->where('status', 'active')
                ->whereColumn('users.id', 'student_tutor_conversations.student_user_id'))
            ->whereHas('teachingClass', fn (Builder $query) => $this->contactableClasses($query));
    }

    private function contactableClasses(Builder $classes, ?int $studentId = null): Builder
    {
        return $classes->whereHas('tutor.user', function (Builder $query) use ($studentId): void {
            $query->where('role', 'tutor')->where('status', 'active');
            if ($studentId === null) {
                $query->whereColumn('users.id', 'student_tutor_conversations.tutor_user_id');
            }
        })->whereExists(function (QueryBuilder $query) use ($studentId): void {
            $query->selectRaw('1')->from('class_groups')
                ->join('student_group', 'student_group.academic_group_id', '=', 'class_groups.academic_group_id')
                ->join('course_offerings', 'course_offerings.id', '=', 'classes.course_offering_id')
                ->whereColumn('class_groups.class_id', 'classes.id')
                ->whereColumn('student_group.academic_term_id', 'course_offerings.academic_term_id');
            if ($studentId === null) {
                $query->whereColumn('student_group.student_id', 'student_tutor_conversations.student_id');
            } else {
                $query->where('student_group.student_id', $studentId);
            }
        });
    }

    private function messageRules(): array
    {
        return ['body' => ['required', 'string', 'max:2000'], 'client_message_id' => ['required', 'uuid']];
    }

    private function saveMessage(TutorContactConversation $thread, User $sender, array $input): JsonResponse
    {
        $message = $thread->messages()->firstOrCreate([
            'sender_user_id' => $sender->id,
            'client_message_id' => $input['client_message_id'],
        ], ['body' => $input['body']]);
        if ($message->wasRecentlyCreated) {
            $thread->touch();
        }

        return response()->json([
            'conversation_id' => $thread->id,
            'message_record' => $this->messageDetails($thread, $message),
        ], $message->wasRecentlyCreated ? 201 : 200)->header('Cache-Control', 'private, no-store');
    }

    private function messageDetails(TutorContactConversation $thread, TutorContactMessage $message): array
    {
        return [
            'id' => $message->id,
            'sender_role' => (int) $message->sender_user_id === (int) $thread->student_user_id ? 'student' : 'tutor',
            'body' => $message->body,
            'created_at' => $message->created_at->toIso8601String(),
        ];
    }

    private function classDetails(TeachingClass $class): array
    {
        return [
            'class_id' => $class->id,
            'class_code' => $class->class_code,
            'course_code' => $class->courseOffering->course->code,
            'course_name' => $class->courseOffering->course->name,
            'term_code' => $class->courseOffering->academicTerm->code,
            'tutor_name' => $class->tutor->name,
        ];
    }
}
