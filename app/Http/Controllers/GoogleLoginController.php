<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\ParentLinkInvitation;
use App\Models\User;
use App\Services\ApiJwt;
use App\Services\GoogleIdentity;
use App\Services\Notifications\NotificationDispatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class GoogleLoginController extends Controller
{
    /** Exchange a Google Identity Services credential for an AttendChain bearer token. */
    public function __invoke(
        Request $request,
        GoogleIdentity $google,
        ApiJwt $jwt,
        NotificationDispatchService $notifications
    ): JsonResponse {
        // A separate frontend submits JSON and receives a token in the response body.
        abort_unless($request->isJson(), 415, 'Send the Google credential as JSON.');
        $input = $request->validate(['credential' => ['required', 'string', 'max:8192']]);
        $claims = $google->verify($input['credential']);
        $email = strtolower($claims->email);
        $domain = substr(strrchr($email, '@'), 1);

        [$user, $token] = DB::transaction(function () use ($claims, $email, $domain, $jwt): array {
            // Stable Google identity wins; pre-provisioned emails or actively invited parents can link on first login.
            $user = User::where('google_sub', $claims->sub)->lockForUpdate()->first()
                ?? User::whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();

            if ($user === null && Schema::hasTable('parent_link_invitations')) {
                $hasActiveParentInvite = ParentLinkInvitation::query()
                    ->activePending()
                    ->whereRaw('LOWER(parent_email) = ?', [$email])
                    ->lockForUpdate()
                    ->exists();

                if ($hasActiveParentInvite) {
                    $rawName = is_string($claims->name ?? null) ? trim(strip_tags($claims->name)) : '';
                    $fallbackName = ucfirst((string) (strstr($email, '@', true) ?: 'Parent'));
                    $resolvedName = mb_strlen($rawName) >= 2 ? mb_substr($rawName, 0, 255) : $fallbackName;

                    $user = User::query()->create([
                        'name' => $resolvedName,
                        'email' => $email,
                    ]);
                    $user->forceFill([
                        'role' => UserRole::Parent,
                        'status' => UserStatus::Active,
                        'email_verified_at' => now(),
                    ])->save();
                }
            }

            abort_unless($user && $user->getRawOriginal('status') === UserStatus::Active->value
                && UserRole::tryFrom((string) $user->getRawOriginal('role')) !== null
                && ($user->google_sub === null || $user->google_sub === $claims->sub),
                403, 'This Google account is not provisioned for AttendChain.');

            $hosted = $claims->hd ?? null;
            $allowed = match ($user->role) {
                UserRole::Student => $domain === 'student.tarc.edu.my' && $hosted === config('services.google.student_hosted_domain'),
                UserRole::Tutor, UserRole::Admin => $domain === 'tarc.edu.my' && $hosted === config('services.google.staff_hosted_domain'),
                // Any pre-provisioned parent email verified by Google (Gmail, Yahoo, Outlook, custom domains, etc.) is allowed.
                UserRole::Parent => true,
                default => false,
            };
            abort_unless($allowed, 403, 'This Google account does not meet the sign-in requirements.');
            $token = $jwt->issue($user);
            $user->forceFill(['google_sub' => $claims->sub, 'last_login_at' => now()])->save();

            return [$user, $token];
        });

        // Module 5 (Chaw Chun Jia): Dispatch post-commit login security alert (fail-soft so auth never blocks).
        if (Schema::hasTable('notifications')) {
            try {
                $notifications->dispatchLoginAlert(
                    user: $user,
                    ipAddress: (string) ($request->ip() ?? '127.0.0.1'),
                    userAgent: $request->userAgent(),
                );
            } catch (Throwable $exception) {
                Log::warning('Module 5 login alert dispatch skipped after Google sign-in', [
                    'user_id' => $user->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return response()->json([
            'message' => 'Signed in successfully.',
            'access_token' => $token,
            'token' => $token, // Compatibility with the existing React client.
            'token_type' => 'Bearer',
            'expires_in' => ApiJwt::TTL_SECONDS,
            'user' => $user->portalIdentity(),
        ])->header('Cache-Control', 'no-store');
    }
}
