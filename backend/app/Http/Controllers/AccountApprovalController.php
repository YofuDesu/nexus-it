<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ApprovalInbox;
use App\Services\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AccountApprovalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
            'applicant' => ['sometimes', 'integer', 'min:1'],
        ]);

        $page = User::query()
            ->where('approval_status', 'pending')
            ->whereHas('role', fn ($role) => $role->where('slug', 'requester'))
            ->when($filters['applicant'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->orderBy('id')
            ->paginate(15, ['id', 'name', 'email', 'created_at']);

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function decide(Request $request, ApprovalInbox $inbox, int $id): JsonResponse
    {
        $status = $request->validate([
            'decision' => ['required', 'string', 'in:approved,rejected'],
        ])['decision'];

        DB::transaction(function () use ($request, $id, $status, $inbox) {
            $account = User::query()->lockForUpdate()->findOrFail($id);
            abort_unless($account->role?->slug === 'requester', 403);
            abort_unless($account->approval_status === 'pending', 409, 'Already reviewed. Refresh the list.');

            $account->approval_status = $status;
            $account->saveOrFail();
            $inbox->resolved($account);
            AuditLog::record($request->user(), 'auth', 'account_'.$status, $account->id);
        });

        return response()->json(['message' => "Account {$status}."]);
    }
}
