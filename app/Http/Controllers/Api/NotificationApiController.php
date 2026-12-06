<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Notification Management (Exposed REST API)
 * Description: Exposes JSON endpoints for notification history, read-status toggling,
 *              inter-module alert dispatch, and AWS SES retry handling.
 */

namespace App\Http\Controllers\Api;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\DispatchNotificationRequest;
use App\Http\Requests\Notifications\NotificationIndexRequest;
use App\Http\Resources\NotificationResource;
use App\Models\NotificationRecord;
use App\Models\User;
use App\Services\Notifications\NotificationDispatchService;
use App\Support\StandardApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class NotificationApiController extends Controller
{
    public function __construct(
        private readonly NotificationDispatchService $dispatchService,
        private readonly UserAccessGatewayInterface $userAccessGateway
    ) {
    }

    public function index(NotificationIndexRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $role = $this->userAccessGateway->resolveRole($user);
        $scope = (string) ($validated['scope'] ?? 'mine');

        $query = NotificationRecord::query()
            ->with(['student:id,student_number,user_id', 'courseOffering.course:id,code,name'])
            ->ofEventType($validated['event_type'] ?? null)
            ->withStatus($validated['status'] ?? null)
            ->latest();

        if (! ($scope === 'all' && $role === 'faculty_admin')) {
            $query->forRecipient($user->id);
        }

        if (! empty($validated['unread_only'])) {
            $query->unread();
        }

        $perPage = (int) ($validated['per_page'] ?? 20);
        $paginated = $query->paginate($perPage);

        $unreadQuery = NotificationRecord::query()->unread();

        if (! ($scope === 'all' && $role === 'faculty_admin')) {
            $unreadQuery->forRecipient($user->id);
        }

        $unreadCount = $unreadQuery->count();

        return NotificationResource::collection($paginated)
            ->additional([
                'status' => 'ok',
                'unread_count' => $unreadCount,
            ])
            ->response()
            ->header('X-Request-Id', StandardApiResponse::resolveRequestId($request));
    }

    public function markRead(Request $request, NotificationRecord $notification): JsonResponse
    {
        Gate::authorize('markRead', $notification);

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json([
            'status' => 'ok',
            'data' => new NotificationResource($notification->fresh()),
        ], 200, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = NotificationRecord::query()
            ->forRecipient($request->user()->id)
            ->unread()
            ->update(['read_at' => now()]);

        return response()->json([
            'status' => 'ok',
            'data' => [
                'updated_count' => $updated,
            ],
        ], 200, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }

    public function dispatch(DispatchNotificationRequest $request): JsonResponse
    {
        $validated = $request->validated();
        abort_if($validated['event_type'] === NotificationRecord::EVENT_LOW_ATTENDANCE, 409, 'Use verified attendance analytics to send low-attendance alerts.');
        $recipient = User::query()->findOrFail((int) $validated['recipient_user_id']);

        $record = $this->dispatchService->dispatchToUser(
            recipient: $recipient,
            eventType: (string) $validated['event_type'],
            subject: (string) $validated['subject'],
            message: (string) $validated['message'],
            channel: (string) ($validated['channel'] ?? NotificationRecord::CHANNEL_BOTH),
            studentId: isset($validated['student_id']) ? (int) $validated['student_id'] : null,
            courseOfferingId: isset($validated['course_offering_id']) ? (int) $validated['course_offering_id'] : null,
            academicTermId: isset($validated['academic_term_id']) ? (int) $validated['academic_term_id'] : null,
            leaveRequestId: isset($validated['leave_request_id']) ? (int) $validated['leave_request_id'] : null,
            classReplacementRequestId: isset($validated['class_replacement_request_id']) ? (int) $validated['class_replacement_request_id'] : null,
            metadata: is_array($validated['metadata'] ?? null) ? $validated['metadata'] : [],
        );

        return response()->json([
            'status' => 'ok',
            'data' => new NotificationResource($record),
        ], 201, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }

    public function retry(Request $request, NotificationRecord $notification): JsonResponse
    {
        Gate::authorize('retry', $notification);
        abort_if($notification->event_type === NotificationRecord::EVENT_LOW_ATTENDANCE, 409, 'Re-evaluate verified attendance before sending a low-attendance alert.');

        $updated = $this->dispatchService->retryNotification($notification);

        return response()->json([
            'status' => 'ok',
            'data' => new NotificationResource($updated),
        ], 200, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }
}
