<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Venue;
use App\Services\TimetableAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class VenueController extends Controller
{
    /** Validate the venue details and create a venue with a unique code. */
    public function store(Request $request): JsonResponse
    {
        return $this->run($request, 'create_venue', function () use ($request): array {
            $data = $this->venueData($request, 'unique:venues,code');

            return ['venue' => Venue::create($data)];
        }, 201);
    }

    /** Find a venue by code and update its editable details. */
    public function update(Request $request): JsonResponse
    {
        return $this->run($request, 'update_venue', function () use ($request): array {
            $data = $this->venueData($request, 'exists:venues,code');
            // The code identifies the venue. Only its attributes are editable here.
            $venue = Venue::where('code', $data['code'])->firstOrFail();
            unset($data['code']);
            $venue->update($data);

            return ['venue' => $venue];
        });
    }

    /** Record a dated closure for the venue identified by its code. */
    public function storeUnavailability(Request $request): JsonResponse
    {
        return $this->run($request, 'create_venue_unavailability', function () use ($request): array {
            $data = $request->validate([
                'code' => ['required', 'string', 'max:30', 'exists:venues,code'],
                'start_at' => ['required', 'date_format:Y-m-d H:i:s'],
                'end_at' => ['required', 'date_format:Y-m-d H:i:s', 'after:start_at'],
                'reason' => ['nullable', 'string', 'max:255'],
            ]);
            $venue = Venue::where('code', $data['code'])->firstOrFail();
            // API field names map to the existing dated closure columns.
            $closure = $venue->venueUnavailabilities()->create([
                'starts_at' => $data['start_at'],
                'ends_at' => $data['end_at'],
                'reason' => $data['reason'] ?? null,
            ]);

            return ['unavailability' => [
                'id' => $closure->id,
                'code' => $venue->code,
                'start_at' => $data['start_at'],
                'end_at' => $data['end_at'],
                'reason' => $closure->reason,
            ]];
        }, 201);
    }

    /** Validate venue attributes and apply the caller’s rule for the code. */
    private function venueData(Request $request, string $codeRule): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30', $codeRule],
            'venue_type' => ['required', 'in:hall,classroom,lab'],
            'capacity' => ['required', 'integer', 'between:1,4294967295'],
            'access_type' => ['required', 'in:all'],
        ]);
    }

    /** Authorize the request, audit its outcome, and return the venue API response. */
    private function run(Request $request, string $operation, callable $action, int $status = 200): JsonResponse
    {
        $audit = TimetableAudit::start('api', operation: $operation);
        $token = config('timetable.api_token');
        if (! is_string($token) || $token === '' || ! hash_equals($token, $request->bearerToken() ?? '')) {
            $audit->write('unauthorized');

            return response()->json(['message' => 'Unauthorized.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        try {
            $data = $action();
        } catch (ValidationException $exception) {
            $audit->write('invalid_input', ['fields' => array_keys($exception->errors())]);

            return response()->json(['status' => 'invalid_input', 'errors' => $exception->errors()], 422);
        } catch (Throwable $exception) {
            $audit->write('failed', ['exception_type' => $exception::class]);

            throw $exception;
        }

        $audit->write('success', ['code' => $data['venue']->code ?? $data['unavailability']['code']]);

        return response()->json(['status' => 'success'] + $data, $status);
    }
}
