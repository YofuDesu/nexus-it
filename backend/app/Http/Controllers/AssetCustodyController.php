<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssetCustodyRequest;
use App\Models\Asset;
use App\Models\User;
use App\Services\AssetCustody;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AssetCustodyController extends Controller
{
    public function show(Asset $asset, AssetCustody $service): JsonResponse
    {
        Gate::authorize('manageCustody', $asset);

        return response()->json(['data' => $service->snapshot($asset)]);
    }

    public function recipients(Request $request, Asset $asset): JsonResponse
    {
        Gate::authorize('manageCustody', $asset);
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:100'],
            'role' => ['sometimes', 'in:administrator,technician,requester'],
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
        ]);

        $users = User::query()->where('approval_status', 'approved')->with('role:id,slug')
            ->whereHas('role', fn ($query) => $query->whereIn('slug', isset($filters['role'])
                ? [$filters['role']]
                : ['administrator', 'technician', 'requester']));

        if (isset($filters['search'])) {
            $users->whereRaw('LOCATE(?, name) > 0', [$filters['search']]);
        }

        $page = $users->orderBy('name')->orderBy('id')->paginate(20, ['id', 'name', 'role_id']);

        return response()->json([
            'data' => $page->getCollection()->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->role->slug,
            ]),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'per_page' => $page->perPage(),
            ],
        ]);
    }

    public function store(
        AssetCustodyRequest $request,
        Asset $asset,
        string $operation,
        AssetCustody $service
    ): JsonResponse {
        $result = $service->apply($request->user(), $asset, $operation, $request->validated());

        return response()->json(['data' => $result]);
    }
}
