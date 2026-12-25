<?php

namespace App\Http\Controllers;

use App\Enums\MaintenanceKind;
use App\Http\Requests\AssetLifecycleRequest;
use App\Http\Resources\MaintenanceResource;
use App\Models\Asset;
use App\Models\MaintenanceRecord;
use App\Services\AssetLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AssetLifecycleController extends Controller
{
    public function __construct(private readonly AssetLifecycle $service) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('listMaintenance', Asset::class);
        $filters = $request->validate([
            'state' => ['sometimes', 'in:open,completed'],
            'kind' => ['sometimes', 'string', Rule::enum(MaintenanceKind::class)],
            'asset_id' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ]);

        $query = MaintenanceRecord::with(['asset:id,asset_tag', 'technician:id,name']);
        if ($request->user()->role->slug === 'technician') {
            $query->where('technician_id', $request->user()->id)->whereNull('completed_at');
        }
        if (isset($filters['state'])) {
            $filters['state'] === 'completed'
                ? $query->whereNotNull('completed_at')
                : $query->whereNull('completed_at');
        }
        foreach (['asset_id', 'kind'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $page = $query->orderByDesc('started_at')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'data' => MaintenanceResource::collection($page->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Request $request, Asset $asset): JsonResponse
    {
        $state = $this->service->snapshot($request->user(), $asset);
        if ($state['maintenance']) {
            $state['maintenance'] = new MaintenanceResource($state['maintenance']);
        }

        return response()->json(['data' => $state]);
    }

    public function start(AssetLifecycleRequest $request, Asset $asset): JsonResponse
    {
        return $this->write($request, $asset, 'start', null, 201);
    }

    public function update(AssetLifecycleRequest $request, Asset $asset, string $record): JsonResponse
    {
        return $this->write($request, $asset, 'update', (int) $record);
    }

    public function complete(AssetLifecycleRequest $request, Asset $asset, string $record): JsonResponse
    {
        return $this->write($request, $asset, 'complete', (int) $record);
    }

    public function retire(AssetLifecycleRequest $request, Asset $asset): JsonResponse
    {
        return $this->write($request, $asset, 'retire');
    }

    public function deploy(AssetLifecycleRequest $request, Asset $asset): JsonResponse
    {
        return $this->write($request, $asset, 'deploy');
    }

    public function withdraw(AssetLifecycleRequest $request, Asset $asset): JsonResponse
    {
        return $this->write($request, $asset, 'withdraw');
    }

    private function write(
        AssetLifecycleRequest $request,
        Asset $asset,
        string $action,
        ?int $record = null,
        int $status = 200
    ): JsonResponse {
        $state = $this->service->apply($request->user(), $asset, $action, $request->validated(), $record);

        return response()->json(['data' => $state], $status);
    }
}
