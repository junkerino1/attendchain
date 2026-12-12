<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$tutor = App\Models\User::where('email', 'tutor.ong@tarc.edu.my')->sole();
$session = App\Models\ClassSession::findOrFail(1131);
$window = App\Models\AttendanceWindow::where('class_session_id', 1131)->firstOrFail();
echo json_encode(['window_state' => $window->state->value, 'finalized' => $window->finalized_at,
    'rows' => $window->records()->get()->map(fn ($r) => ['id' => $r->id, 'student_id' => $r->student_id, 'outcome' => $r->outcome?->value]),
    'leave_http' => config('attendance.leave_http_enabled'), 'logging' => config('logging.default')], JSON_PRETTY_PRINT).PHP_EOL;
$response = Illuminate\Support\Facades\Http::acceptJson()->withToken(app(App\Services\ApiJwt::class)->issue($tutor))->timeout(45)
    ->post('http://127.0.0.1:8000/api/attendance/sessions/1131/close', ['reason' => 'Tutor requested closure of this attendance test session.']);
echo json_encode(['http_status' => $response->status(), 'body' => $response->json()], JSON_PRETTY_PRINT);
