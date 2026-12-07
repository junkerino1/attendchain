<?php

/** Author: LIM SHEREEN (2509846) | CLI-only isolated browser fixtures; never a production route. */

require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Models\ClassSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Attendance\AttendanceTestCase;

final class M2BrowserFixture extends AttendanceTestCase
{
    protected function configureDatabase(): void
    {
        $path = getenv('DB_DATABASE');
        if (! is_string($path) || strcasecmp((string) realpath(dirname($path)), (string) realpath(sys_get_temp_dir())) !== 0
            || ! preg_match('/^attendchain_m2_browser_[a-f0-9]+\.sqlite$/D', basename($path))
            || getenv('DB_CONNECTION') !== 'sqlite' || getenv('APP_ENV') !== 'testing') {
            throw new RuntimeException('Only an explicit temporary M2 browser SQLite fixture is allowed.');
        }
        $file = @fopen($path, 'xb');
        if ($file === false) {
            throw new RuntimeException('Refusing to overwrite an existing fixture file.');
        }
        fclose($file);
        config(['database.default' => 'm2_test', 'database.connections.m2_test' => [
            'driver' => 'sqlite', 'database' => $path, 'foreign_key_constraints' => true,
        ]]);
    }

    public function provision(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow();
        $now = CarbonImmutable::now('Asia/Kuala_Lumpur');
        DB::table('academic_terms')->where('id', $this->termId)->update([
            'start_date' => $now->subWeeks(3)->startOfWeek()->toDateString(), 'end_date' => $now->addWeeks(10)->toDateString(),
        ]);
        $this->tutor->forceFill(['email' => 'm2.tutor@example.test', 'name' => 'M2 isolated tutor'])->save();
        $this->student->forceFill(['email' => 'm2.student@example.test', 'name' => 'M2 isolated student'])->save();
        $this->session->update(['session_date' => $now->toDateString(), 'starts_at' => $now->subMinute()->format('Y-m-d H:i:s'),
            'ends_at' => $now->addMinutes(30)->format('Y-m-d H:i:s')]);
        $past = ClassSession::create(['timetable_slot_id' => $this->session->timetable_slot_id,
            'session_date' => $now->toDateString(), 'starts_at' => $now->subHours(2)->format('Y-m-d H:i:s'),
            'ends_at' => $now->subHour()->format('Y-m-d H:i:s'), 'status' => 'completed']);
        $pin = ClassSession::create(['timetable_slot_id' => $this->session->timetable_slot_id,
            'session_date' => $now->toDateString(), 'starts_at' => $now->subMinutes(2)->format('Y-m-d H:i:s'),
            'ends_at' => $now->addMinutes(35)->format('Y-m-d H:i:s'), 'status' => 'scheduled']);
        $second = $this->user('student');
        $second->forceFill(['email' => 'm2.student2@example.test', 'name' => 'M2 isolated second student'])->save();
        $secondId = $this->row('students', ['user_id' => $second->id, 'cohort_id' => $this->student->student->cohort_id, 'student_number' => 'M2S2']);
        $this->row('student_group', ['student_id' => $secondId, 'academic_group_id' => $this->groupId, 'academic_term_id' => $this->termId]);
        $admin = $this->user('admin');
        $admin->forceFill(['email' => 'm2.admin@example.test', 'name' => 'M2 isolated faculty admin'])->save();
        $this->row('admins', ['user_id' => $admin->id, 'faculty_id' => $this->facultyId, 'staff_number' => 'M2A']);
        $this->row('leave_requests', ['reference_code' => 'M2-BROWSER-LEAVE', 'student_id' => $secondId, 'academic_term_id' => $this->termId,
            'class_session_id' => $this->session->id, 'leave_type' => 'medical', 'start_date' => $now->toDateString(),
            'end_date' => $now->toDateString(), 'total_days' => 1, 'reason' => 'Isolated browser fixture only.', 'status' => 'approved']);
        DB::commit();
        $this->fixtureDatabaseReady = false;
        echo json_encode(['isolated' => true, 'database' => getenv('DB_DATABASE'), 'qr_session' => $this->session->id,
            'manual_session' => $past->id, 'pin_session' => $pin->id, 'qr_ends_at' => $this->session->getRawOriginal('ends_at')], JSON_PRETTY_PRINT).PHP_EOL;
    }
}

try {
    (new M2BrowserFixture('provision'))->provision();
} catch (Throwable) {
    fwrite(STDERR, 'Isolated browser fixture creation failed; no shared database operation was attempted.'.PHP_EOL);
    exit(1);
}
