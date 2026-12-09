<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Venue;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class VenueController extends Controller
{
    /** List venues with closure-based availability at a single consistent instant. */
    public function index(): JsonResponse
    {
        $now = now();
        // Load closures in one query, rather than querying separately for every venue.
        $venues = Venue::with(['venueUnavailabilities' => fn ($query) => $query->orderBy('starts_at')->orderBy('id')])
            ->orderBy('code')->get()->map(fn (Venue $venue) => $this->venueDetails($venue, $now));

        return response()->json(['message' => 'Venues retrieved successfully.',
            'as_of' => $now->toISOString(), 'venues' => $venues]);
    }

    /** Retrieve a single venue by its numeric ID with the same closure fields as the list. */
    public function show(Venue $venue): JsonResponse
    {
        $now = now();
        $venue->load(['venueUnavailabilities' => fn ($query) => $query->orderBy('starts_at')->orderBy('id')]);

        return response()->json(['message' => 'Venue retrieved successfully.',
            'as_of' => $now->toISOString(), 'venue' => $this->venueDetails($venue, $now)]);
    }

    /** Keep availability boundaries and closure serialization consistent in both read endpoints. */
    private function venueDetails(Venue $venue, CarbonInterface $now): array
    {
        $closures = $venue->venueUnavailabilities;
        // A closure includes its start, but the venue reopens exactly at its end.
        $unavailable = $closures->contains(fn ($closure) => $closure->starts_at->lte($now) && $closure->ends_at->gt($now));

        return [
            'id' => $venue->id,
            'code' => $venue->code,
            'venue_type' => $venue->venue_type,
            'capacity' => $venue->capacity,
            'access_type' => $venue->access_type,
            'latitude' => $venue->latitude,
            'longitude' => $venue->longitude,
            'geofence_radius_meters' => $venue->geofence_radius_meters,
            'availability_status' => $unavailable ? 'unavailable' : 'available',
            'unavailabilities' => $closures->map(fn ($closure) => [
                'id' => $closure->id,
                'start_at' => $closure->starts_at->toISOString(),
                'end_at' => $closure->ends_at->toISOString(),
                'reason' => $closure->reason,
                'status' => $closure->ends_at->lte($now) ? 'expired'
                    : ($closure->starts_at->gt($now) ? 'upcoming' : 'active'),
            ])->values(),
        ];
    }

    /** Validate the venue details and create a venue with a unique code. */
    public function store(Request $request): JsonResponse
    {
        return $this->run(function () use ($request): array {
            $data = $this->venueData($request, 'unique:venues,code');

            return ['venue' => Venue::create($data)];
        }, 201);
    }

    /** Find a venue by code and update its editable details. */
    public function update(Request $request): JsonResponse
    {
        return $this->run(function () use ($request): array {
            $data = $this->venueData($request, 'exists:venues,code');
            // The code identifies the venue. Only its attributes are editable here.
            $venue = Venue::where('code', $data['code'])->firstOrFail();
            unset($data['code']);
            $clearingLatOnly = array_key_exists('latitude', $data) && $data['latitude'] === null
                && ! array_key_exists('longitude', $data) && $venue->longitude !== null;
            $clearingLngOnly = array_key_exists('longitude', $data) && $data['longitude'] === null
                && ! array_key_exists('latitude', $data) && $venue->latitude !== null;
            if ($clearingLatOnly || $clearingLngOnly) {
                throw ValidationException::withMessages([
                    $clearingLatOnly ? 'longitude' : 'latitude' => ['Both latitude and longitude must be cleared together.'],
                ]);
            }
            $venue->update($data);

            return ['venue' => $venue];
        });
    }

    /** Record a dated closure for the venue identified by its code. */
    public function storeUnavailability(Request $request): JsonResponse
    {
        return $this->run(function () use ($request): array {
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
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'geofence_radius_meters' => ['nullable', 'integer', 'between:1,5000'],
        ]);
    }

    /** Execute the action and format its JSON response. */
    private function run(callable $action, int $status = 200): JsonResponse
    {
        // The API route middleware authenticates the account and checks the admin role.

        try {
            $data = $action();
        } catch (ValidationException $exception) {

            return response()->json(['status' => 'invalid_input', 'errors' => $exception->errors()], 422);
        }

        return response()->json(['status' => 'success'] + $data, $status);
    }
}
