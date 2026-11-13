<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VenueApiTest extends TestCase
{
    public function test_venue_and_dated_closure_endpoints(): void
    {
        $audit = tempnam(sys_get_temp_dir(), 'venue-audit-');
        try {
            config([
                'database.default' => 'venue_test',
                'database.connections.venue_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
                'timetable.api_token' => 'venue-test-token',
                'timetable.audit_path' => $audit,
            ]);
            $this->artisan('migrate')->assertSuccessful();
            $this->assertFalse(Schema::hasColumn('venues', 'faculty_id'));
            $venue = ['code' => 'A201', 'venue_type' => 'classroom', 'capacity' => 40, 'access_type' => 'all'];
            $this->postJson('/api/venue', $venue)->assertUnauthorized();
            $this->withToken('venue-test-token')->postJson('/api/venue', $venue)->assertCreated();
            $this->postJson('/api/venue', $venue)->assertUnprocessable();
            $this->putJson('/api/venue', array_replace($venue, ['capacity' => 50]))->assertOk()->assertJsonPath('venue.capacity', 50);
            $this->putJson('/api/venue', array_replace($venue, ['access_type' => 'faculty_only']))->assertUnprocessable();
            $closure = ['code' => 'A201', 'start_at' => '2027-02-01 08:00:00', 'end_at' => '2027-02-01 10:00:00', 'reason' => 'Maintenance'];
            $this->postJson('/api/venue/unavailabilities', $closure)->assertCreated()->assertJsonPath('unavailability.code', 'A201');
            $this->postJson('/api/venue/unavailabilities', array_replace($closure, ['end_at' => $closure['start_at']]))->assertUnprocessable();
            $this->assertDatabaseHas('venue_unavailabilities', ['starts_at' => $closure['start_at'], 'ends_at' => $closure['end_at']]);
        } finally {
            unlink($audit);
        }
    }
}
