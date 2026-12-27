<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\ApprovalInbox;
use App\Services\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, ApprovalInbox $inbox): JsonResponse
    {
        $data = $request->validated();

        $role = Role::query()
            ->where('slug', 'requester')
            ->firstOrFail();

        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        $user->approval_status = 'pending';
        $user->role()->associate($role);
        DB::transaction(function () use ($user, $inbox) {
            $user->saveOrFail();
            $inbox->requested($user);
            AuditLog::record($user, 'auth', 'registered', $user->id);
        });

        return response()->json([
            'message' => 'Registration submitted for administrator approval.',
            'approval_status' => 'pending',
            'user' => $this->userData($user),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        // This callback runs only after the password has been verified.
        $blocked = null;
        $signedIn = Auth::guard('web')->attemptWhen(
            $request->validated(),
            function (User $user) use (&$blocked): bool {
                if ($user->approval_status === 'approved') {
                    return true;
                }

                $blocked = $user;

                return false;
            }
        );

        if ($blocked) {
            $message = $blocked->approval_status === 'pending'
                ? 'Your account is awaiting administrator approval.'
                : 'Your access request was declined. Contact the administrator.';

            return response()->json(['message' => $message], 403);
        }

        if (! $signedIn) {
            AuditLog::record(null, 'auth', 'login_failed');

            return response()->json([
                'message' => 'Invalid email or password.',
            ], 401);
        }

        $request->session()->regenerate();

        $user = Auth::guard('web')->user();
        AuditLog::record($user, 'auth', 'login', $user->id);

        return response()->json([
            'message' => 'Login successful.',
            'user' => $this->userData($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->userData($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $actor = Auth::guard('web')->user();
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        AuditLog::record($actor, 'auth', 'logout', $actor->id);

        return response()->json([
            'message' => 'Logout successful.',
        ]);
    }
    
    private function userData(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->slug,
        ];
    }
}
