<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\ClassSession;
use App\Models\ClassSessionRequest;
use App\Services\ClassReplacementService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClassReplacementController extends Controller
{
    /** Declare one or more holiday dates and cancel their future lessons atomically. */
    public function holidays(Request $request, ClassReplacementService $service): JsonResponse
    {
        $input = $request->validate([
            'term' => ['required', 'string', 'exists:academic_terms,code'],
            'dates' => ['required', 'array', 'list', 'min:1', 'max:31'],
            'dates.*' => ['required', 'date_format:Y-m-d', 'distinct'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return response()->json(['message' => 'Holiday dates declared.'] +
            $service->holidays($input['term'], $input['dates'], $input['reason'], $request->user()));
    }

    /** Show outstanding cancelled lessons and any pending replacement request for each. */
    public function needed(Request $request): JsonResponse
    {
        $input = $request->validate([
            'tutor' => ['sometimes', 'required', 'string', 'max:30', 'exists:tutors,staff_number'],
            'term' => ['sometimes', 'required', 'string', 'exists:academic_terms,code'],
        ]);
        $query = ClassSession::where('status', 'cancelled')->where('requires_replacement', true)
            ->whereDoesntHave('replacement')
            ->whereHas('timetableSlot.timetable', fn ($q) => $q->where('status', 'published'))
            ->with(ClassReplacementService::SESSION_RELATIONS)
            ->with(['changeRequests' => fn ($q) => $q->where('status', 'pending')]);
        $this->scopeToTutor($query, $request, $input['tutor'] ?? null, 'timetableSlot.class');
        if (isset($input['term'])) {
            $query->whereHas('timetableSlot.timetable.academicTerm', fn ($q) => $q->where('code', $input['term']));
        }
        $page = $query->orderBy('starts_at')->paginate(50);

        return response()->json([
            'message' => 'Classes requiring replacement retrieved.',
            'sessions' => $page->getCollection()->map(fn ($session) => [
                'class_session_id' => $session->id,
                'class_code' => $session->timetableSlot->class->class_code,
                'course_code' => $session->timetableSlot->class->courseOffering->course->code,
                'tutor' => $session->timetableSlot->class->tutor->staff_number,
                'starts_at' => $session->starts_at->format('Y-m-d H:i:s'),
                'reason' => $session->cancellation_reason,
                'pending_request_id' => $session->changeRequests->first()?->id,
            ]),
            'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
        ]);
    }

    /** Candidate search is read-only and reserves no tutor, group or venue. */
    public function candidates(Request $request, int $session, ClassReplacementService $service): JsonResponse
    {
        $input = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        abort_if(CarbonImmutable::parse($input['from'])->diffInDays(CarbonImmutable::parse($input['to'])) > 30,
            422, 'Search at most 31 dates per request.');
        $original = $service->session($session, $request->user());
        $class = $original->timetableSlot->class;

        return response()->json([
            'message' => 'Replacement candidates retrieved.',
            'class_session_id' => $original->id,
            'course_code' => $class->courseOffering->course->code,
            'tutor' => $class->tutor->staff_number,
        ] + $service->candidates($original, $input['from'], $input['to']));
    }

    /** Submit a proposed date and venue; only admin approval creates the lesson. */
    public function replacement(Request $request, ClassReplacementService $service): JsonResponse
    {
        $input = $request->validate([
            'class_session_id' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required', 'date_format:Y-m-d H:i:s'],
            'venue_code' => ['required', 'string', 'max:30', 'exists:venues,code'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $result = $service->request($input['class_session_id'], $request->user(), $input['reason'], $input['starts_at'], $input['venue_code']);

        return response()->json(['message' => 'Replacement request submitted for approval.', 'request' => $result], 201);
    }

    /** The original lesson remains scheduled until an administrator approves cancellation. */
    public function cancellation(Request $request, ClassReplacementService $service): JsonResponse
    {
        abort_unless($request->user()->role === UserRole::Tutor, 403, 'Only tutors can submit cancellation requests.');
        $input = $request->validate([
            'class_session_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $result = $service->request($input['class_session_id'], $request->user(), $input['reason']);

        return response()->json(['message' => 'Cancellation request submitted for approval.', 'request' => $result], 201);
    }

    /** Review either request type. Approval revalidates against current bookings. */
    public function decision(Request $request, ClassReplacementService $service): JsonResponse
    {
        $input = $request->validate([
            'id' => ['required', 'integer', 'min:1', 'exists:class_session_requests,id'],
            'decision' => ['required', 'in:approved,rejected'],
            'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1000'],
        ]);
        $result = $service->decide($input['id'], $input['decision'], $input['reason'] ?? null, $request->user());

        return response()->json(['message' => 'Request '.$result->status.'.', 'request' => $result]);
    }

    /** Provide a review queue for admins and a personal request history for tutors. */
    public function requests(Request $request): JsonResponse
    {
        $input = $request->validate([
            'status' => ['sometimes', 'in:pending,approved,rejected'],
            'type' => ['sometimes', 'in:cancellation,replacement'],
            'tutor' => ['sometimes', 'required', 'string', 'max:30', 'exists:tutors,staff_number'],
        ]);
        $query = ClassSessionRequest::query();
        $this->scopeToTutor($query, $request, $input['tutor'] ?? null, 'classSession.timetableSlot.class');
        foreach (['status', 'type'] as $field) {
            if (isset($input[$field])) $query->where($field, $input[$field]);
        }
        $page = $query->latest('id')->paginate(50);

        return response()->json(['message' => 'Session requests retrieved.', 'requests' => $page->items(),
            'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]);
    }

    /** Never trust a tutor filter to widen the authenticated tutor's own scope. */
    private function scopeToTutor($query, Request $request, ?string $staffNumber, string $relation): void
    {
        if ($request->user()->role === UserRole::Tutor) {
            $tutor = $request->user()->tutor;
            abort_unless($tutor && ($staffNumber === null || $staffNumber === $tutor->staff_number),
                403, 'Tutors may only view their own sessions and requests.');
            $query->whereHas($relation, fn ($q) => $q->where('tutor_id', $tutor->id));
        } elseif ($staffNumber !== null) {
            $query->whereHas($relation.'.tutor', fn ($q) => $q->where('staff_number', $staffNumber));
        }
    }
}
