<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\Timetable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class DeleteTimetableDraftController extends Controller
{
    /** Authorize and audit a request to delete a timetable draft. */
    public function delete(string $draft): JsonResponse
    {
        try {
            [$code, $status, $message, $deletedSlots] = $this->deleteDraft($draft);
        } catch (Throwable $exception) {
            throw $exception;
        }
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
