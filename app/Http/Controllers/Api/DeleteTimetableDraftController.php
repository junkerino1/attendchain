<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\Timetable;
use App\Services\TimetableAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class DeleteTimetableDraftController extends Controller
{
    /** Authorize and audit a request to delete a timetable draft. */
    public function __invoke(Request $request, string $draft): JsonResponse
    {
        $details = ['draft_id' => $draft];
        $audit = TimetableAudit::start('api', operation: 'delete_draft', details: $details);
        $token = config('timetable.api_token');
        // Require a configured token because this endpoint permanently removes rows.
        if (! is_string($token) || $token === '' || ! hash_equals($token, $request->bearerToken() ?? '')) {
            $audit->write('unauthorized', $details);

            return response()->json(['message' => 'Unauthorized.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        try {
            [$code, $status, $message, $deletedSlots] = $this->deleteDraft($draft);
        } catch (Throwable $exception) {
            $audit->write('failed', $details + ['exception_type' => $exception::class]);

            throw $exception;
        }
        $audit->write($status, $details + ['deleted_slots' => $deletedSlots, 'message' => $message]);

        return response()->json([
            'status' => $status,
            'message' => $message,
            'draft_id' => $draft,
            'deleted_slots' => $deletedSlots,
        ], $code);
    }

    /** Delete an eligible draft and its weekly slots in one transaction. */
    private function deleteDraft(string $id): array
    {
        $termId = Timetable::whereKey($id)->value('academic_term_id');
        if ($termId === null) {
            return [404, 'not_found', 'Timetable not found.', 0];
        }

        return DB::transaction(function () use ($id, $termId): array {
            // Use the same term lock as generation, then re-read the draft under lock.
            AcademicTerm::whereKey($termId)->lockForUpdate()->first();
            $draft = Timetable::whereKey($id)->where('academic_term_id', $termId)->lockForUpdate()->first();
            if ($draft === null) {
                return [404, 'not_found', 'Timetable not found.', 0];
            }
            if ($draft->status !== 'draft') {
                return [409, 'not_a_draft', 'Only drafts can be deleted.', 0];
            }
            // Dated sessions may be linked to attendance, so refuse to remove their slots.
            if ($draft->timetableSlots()->whereHas('classSessions')->exists()) {
                return [409, 'has_sessions', 'This draft has dated sessions and cannot be deleted.', 0];
            }

            $deletedSlots = $draft->timetableSlots()->delete();
            $draft->delete();

            return [200, 'success', 'Draft deleted.', $deletedSlots];
        });
    }
}
