<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Credential-free SQL submission export. */

namespace App\Services\Attendance;

use Illuminate\Support\Facades\DB;

class AttendanceSampleSqlExporter
{
    /** Read-only export, restricted to generated immutable windows; never dumps academic/user rows. */
    public function sql(): string
    {
        $mysql = DB::getDriverName() === 'mysql';
        $zone = $mysql ? DB::selectOne('SELECT @@session.time_zone zone')->zone : null;
        try {
            if ($mysql) {
                DB::statement("SET time_zone = '+00:00'");
            }

            return $this->build();
        } finally {
            if ($mysql) {
                DB::statement('SET time_zone = ?', [$zone]);
            }
        }
    }

    private function build(): string
    {
        $windows = DB::table('attendance_windows')->where('close_reason', 'like', AttendanceSampleDataService::GENERATOR.':%')->orderBy('id')->get();
        $ids = $windows->pluck('id')->all();
        $records = DB::table('attendance_records')->whereIn('attendance_window_id', $ids)->orderBy('id')->get();
        $changes = DB::table('attendance_record_changes')->whereIn('attendance_window_id', $ids)->orderBy('id')->get();
        $sql = "-- Author: LIM SHEREEN (2509846) | M2 demonstration dataset submission export\n"
            ."-- Actual generated records only; no users, names, emails, credentials or active QR/PIN data.\n"
            ."-- Requires the same existing M1/M3/M7 numeric foreign-key dependencies and an EMPTY M2 schema.\n"
            ."-- NOT a runtime synchronisation script. DO NOT replay into the already populated shared database.\n"
            ."-- Apply module2_schema.sql only to a fresh approved schema first. Imports fail on duplicate IDs.\n"
            ."-- No DELETE, DROP, TRUNCATE, REPLACE, UPDATE, FK disabling or IGNORE is used.\n"
            ."SET @m2_previous_time_zone = @@session.time_zone;\nSET time_zone = '+00:00';\nSTART TRANSACTION;\n";
        foreach (['attendance_windows' => $windows, 'attendance_records' => $records, 'attendance_record_changes' => $changes] as $table => $rows) {
            foreach ($rows as $row) {
                $values = (array) $row;
                if ($table === 'attendance_windows') {
                    abort_if($values['pin_hash'] !== null || $values['pin_ciphertext'] !== null, 409, 'Cannot export active credentials.');
                }
                if ($table === 'attendance_records') {
                    $snapshot = json_decode($values['academic_snapshot'], true, flags: JSON_THROW_ON_ERROR);
                    abort_unless(AttendanceSampleDataService::provenance($snapshot) !== null, 409);
                }
                if ($table === 'attendance_record_changes') {
                    // Subsequent real actions could include personal free-text reasons; never export them.
                    if (! str_starts_with($values['event_type'], 'attendance.demo.')) {
                        continue;
                    }
                }
                $columns = implode(',', array_map(fn ($key) => '`'.$key.'`', array_keys($values)));
                $literals = implode(',', array_map(fn ($value) => $value === null ? 'NULL' : "CONVERT(X'".bin2hex((string) $value)."' USING utf8mb4)", $values));
                $sql .= "INSERT INTO `{$table}` ({$columns}) VALUES ({$literals});\n";
            }
        }

        return $sql."COMMIT;\nSET time_zone = @m2_previous_time_zone;\n";
    }
}
