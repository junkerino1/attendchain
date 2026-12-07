<?php

/** Author: LIM SHEREEN (2509846) | Database-serialised credential resolution and cross-endpoint PIN limits. */

namespace App\Services\Attendance;

use App\Exceptions\AttendanceCheckInFailure;
use App\Exceptions\AttendancePinUnavailable;
use App\Models\AttendanceWindow;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AttendanceCheckInGuard
{
    private int $pinDepth = 0;

    public function available(): bool
    {
        return Schema::hasTable('attendance_check_in_guards');
    }

    /** Before the additive migration, legacy operations retain their old locking; central resolution fails closed. */
    public function credentials(callable $callback, bool $required = false): mixed
    {
        if (! $this->available()) {
            if ($required) {
                throw new AttendancePinUnavailable;
            }

            return $callback();
        }

        return DB::transaction(function () use ($callback) {
            $mutex = DB::table('attendance_check_in_guards')->where('guard_key', 'credentials')->lockForUpdate()->first();
            if (! $mutex) {
                DB::table('attendance_check_in_guards')->insertOrIgnore(['guard_key' => 'credentials', 'failures' => 0]);
                DB::table('attendance_check_in_guards')->where('guard_key', 'credentials')->lockForUpdate()->first();
            }

            return $callback();
        }, 3);
    }

    /** Bounded best-effort collision reduction under the credential mutex; never a global uniqueness claim. */
    public function newPin(): string
    {
        $active = AttendanceWindow::where('state', 'open')->whereNull('suspended_at')
            ->where('scheduled_ends_at', '>', CarbonImmutable::now('UTC'))->orderBy('id')->limit(128)->get();
        for ($i = 0; $i < 8; $i++) {
            $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            if (! $active->contains(fn ($w) => $w->pin_ciphertext !== null && hash_equals((string) $w->pin_ciphertext, $pin))) {
                return $pin;
            }
        }
        abort(503, 'Attendance PIN allocation is temporarily unavailable.');
    }

    public function pin(User $actor, callable $callback, bool $required = false): mixed
    {
        if ($this->pinDepth > 0) {
            return $callback();
        }
        $result = $this->credentials(function () use ($actor, $callback) {
            if (! $this->available()) {
                return $callback();
            }
            $bucket = intdiv(CarbonImmutable::now('UTC')->getTimestamp(), 60);
            $key = 'student:'.$actor->id.':'.$bucket;
            DB::table('attendance_check_in_guards')->insertOrIgnore(['guard_key' => $key, 'minute_bucket' => $bucket, 'failures' => 0]);
            $row = DB::table('attendance_check_in_guards')->where('guard_key', $key)->lockForUpdate()->first();
            if ($row->failures >= 5) {
                return ['failure' => new AttendanceCheckInFailure('RATE_LIMIT_EXCEEDED', null, 60 - (CarbonImmutable::now('UTC')->getTimestamp() % 60))];
            }
            $this->pinDepth++;
            try {
                return $callback();
            } catch (HttpExceptionInterface $e) {
                if (in_array($e->getStatusCode(), [422, 409], true)) {
                    DB::table('attendance_check_in_guards')->where('guard_key', $key)->increment('failures');
                }

                // Commit security counters and any legitimate suspension evidence before returning the HTTP error.
                return $e instanceof AttendanceCheckInFailure ? ['failure' => $e] : ['guard_error' => $e->getStatusCode(), 'message' => $e->getMessage()];
            } finally {
                $this->pinDepth--;
            }
        }, $required);
        if (is_array($result) && isset($result['failure'])) {
            throw $result['failure'];
        }
        if (is_array($result) && isset($result['guard_error'])) {
            abort($result['guard_error'], $result['message']);
        }

        return $result;
    }
}
