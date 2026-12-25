<?php

namespace App\Http\Controllers;

use App\Enums\AssetStatus;
use App\Http\Requests\IndexAssetRequest;
use App\Http\Requests\SaveAssetRequest;
use App\Http\Resources\AssetResource;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Location;
use App\Queries\AssetInventory;
use App\Services\AssetInventoryWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AssetController extends Controller
{
    private const RELATIONS = ['category:id,name,slug', 'location:id,name,code'];

    public function index(IndexAssetRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $page = AssetInventory::filtered($request->user(), $filters)
            ->with(self::RELATIONS)
            ->paginate($filters['per_page'] ?? 10);

        return response()->json([
            'data' => AssetResource::collection($page->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function summary(IndexAssetRequest $request): JsonResponse
    {
        // Count the entire visible inventory independently of the current page.
        $counts = AssetInventory::visibleTo($request->user())
            ->toBase()
            ->selectRaw('status, COUNT(*) AS quantity')
            ->groupBy('status')
            ->pluck('quantity', 'status');

        $statuses = [];
        foreach (AssetStatus::cases() as $status) {
            $statuses[$status->value] = (int) $counts->get($status->value, 0);
        }

        return response()->json(['data' => [
            'total' => array_sum($statuses),
            'statuses' => $statuses,
        ]]);
    }

    public function options(): JsonResponse
    {
        Gate::authorize('create', Asset::class);

        return response()->json(['data' => [
            'categories' => AssetCategory::where('is_active', true)
                ->orderBy('name')->get(['id', 'name', 'slug']),
            'locations' => Location::where('is_active', true)
                ->orderBy('site')->orderBy('name')->get(['id', 'code', 'name', 'site']),
        ]]);
    }

    public function show(Asset $asset): AssetResource
    {
        Gate::authorize('view', $asset);

        return new AssetResource($asset->load(self::RELATIONS));
    }

    public function store(SaveAssetRequest $request, AssetInventoryWriter $writer): JsonResponse
    {
        $asset = $writer->save($request->user(), $request->validated());

        return response()->json([
            'message' => 'Asset registered successfully.',
            'data' => new AssetResource($asset->load(self::RELATIONS)),
        ], 201);
    }

    public function update(SaveAssetRequest $request, Asset $asset, AssetInventoryWriter $writer): JsonResponse
    {
        $asset = $writer->save($request->user(), $request->validated(), $asset);

        return response()->json([
            'message' => 'Asset details saved.',
            'data' => new AssetResource($asset->load(self::RELATIONS)),
        ]);
    }
}
