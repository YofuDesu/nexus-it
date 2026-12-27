<?php

use App\Http\Controllers\AccountApprovalController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AssetCustodyController;
use App\Http\Controllers\AssetHistoryController;
use App\Http\Controllers\AssetLifecycleController;
use App\Http\Controllers\AssetTicketController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\KnowledgeArticleController;
use App\Http\Controllers\KnowledgeCategoryController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TicketCommentController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketNoteController;
use App\Http\Controllers\UpdateTicketPriorityController;
use App\Http\Controllers\TicketActivityController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'online',
        'service' => 'Nexus IT API',
    ]);
});

Route::post('/auth/register', [AuthController::class, 'register'])
    ->middleware('throttle:5,1');

Route::get('/auth/me', [AuthController::class, 'me'])
    ->middleware('auth:sanctum');

Route::middleware('auth:sanctum')->group(function () {
    Route::prefix('account-approvals')->middleware('role:administrator')->group(function () {
        Route::get('/', [AccountApprovalController::class, 'index']);
        Route::post('/{id}', [AccountApprovalController::class, 'decide'])->whereNumber('id');
    });

    Route::middleware('role:administrator')->controller(ReportController::class)->group(function () {
        Route::get('/activity-logs', 'activity');
        Route::get('/reports/{report}', 'index')->whereIn('report', ['tickets', 'assets', 'maintenance']);
        Route::get('/reports/{report}/export', 'export')
            ->whereIn('report', ['activity', 'tickets', 'assets', 'maintenance'])
            ->middleware('throttle:10,1,report-download');
    });

    Route::prefix('dashboard')->group(function () {
        Route::get('/summary', [DashboardController::class, 'summary']);
        Route::get('/trends', [DashboardController::class, 'trends']);
        Route::get('/workload', [DashboardController::class, 'workload']);
    });

    Route::prefix('notifications')->group(function () {
        Route::get('/', [InboxController::class, 'index']);
        Route::get('/unread-count', [InboxController::class, 'unreadCount']);
        Route::patch('/read-all', [InboxController::class, 'readAll']);
        Route::patch('/{notification}/read', [InboxController::class, 'read'])
            ->whereNumber('notification');
    });

    Route::prefix('knowledge-base')->group(function () {
        Route::get('/categories', [KnowledgeCategoryController::class, 'index']);
        Route::post('/categories', [KnowledgeCategoryController::class, 'store']);
        Route::patch('/categories/{category}', [KnowledgeCategoryController::class, 'update'])
            ->whereNumber('category');

        Route::get('/articles', [KnowledgeArticleController::class, 'index']);
        Route::post('/articles', [KnowledgeArticleController::class, 'store']);
        Route::get('/articles/{article}', [KnowledgeArticleController::class, 'show'])
            ->whereNumber('article');
        Route::patch('/articles/{article}', [KnowledgeArticleController::class, 'update'])
            ->whereNumber('article');
        Route::patch('/articles/{article}/status', [KnowledgeArticleController::class, 'transition'])
            ->whereNumber('article');
    });

    Route::get('/assets', [AssetController::class, 'index']);
    Route::get('/assets/summary', [AssetController::class, 'summary']);
    Route::get('/assets/options', [AssetController::class, 'options']);
    Route::post('/assets', [AssetController::class, 'store']);
    Route::get('/assets/{asset}', [AssetController::class, 'show'])->whereNumber('asset');
    Route::patch('/assets/{asset}', [AssetController::class, 'update'])->whereNumber('asset');

    Route::get('/assets/{asset}/custody', [AssetCustodyController::class, 'show'])
        ->whereNumber('asset');
    Route::get('/assets/{asset}/recipients', [AssetCustodyController::class, 'recipients'])
        ->whereNumber('asset');
    Route::post('/assets/{asset}/{operation}', [AssetCustodyController::class, 'store'])
        ->whereNumber('asset')
        ->whereIn('operation', ['assignments', 'returns', 'handovers', 'transfers']);

    Route::get('/maintenance', [AssetLifecycleController::class, 'index']);
    Route::prefix('assets/{asset}')->where(['asset' => '[0-9]+'])
        ->controller(AssetLifecycleController::class)->group(function () {
            Route::get('/lifecycle', 'show');
            Route::post('/maintenance', 'start');
            Route::patch('/maintenance/{record}', 'update')->whereNumber('record');
            Route::post('/maintenance/{record}/completion', 'complete')->whereNumber('record');
            Route::post('/retirement', 'retire');
            Route::post('/shared-deployments', 'deploy');
            Route::post('/shared-withdrawals', 'withdraw');
        });

    Route::get('/tickets/{ticket}/asset-options', [AssetTicketController::class, 'options'])->whereNumber('ticket');
    Route::get('/tickets/{ticket}/assets', [AssetTicketController::class, 'assets'])->whereNumber('ticket');
    Route::post('/tickets/{ticket}/assets', [AssetTicketController::class, 'store'])->whereNumber('ticket');
    Route::delete('/tickets/{ticket}/assets/{asset}', [AssetTicketController::class, 'destroy'])
        ->whereNumber('ticket')->whereNumber('asset');
    Route::get('/assets/{asset}/tickets', [AssetTicketController::class, 'tickets'])->whereNumber('asset');
    Route::get('/assets/{asset}/activities', [AssetHistoryController::class, 'activities'])->whereNumber('asset');
    Route::get('/assets/{asset}/assignments', [AssetHistoryController::class, 'assignments'])->whereNumber('asset');
    Route::get('/assets/{asset}/transfers', [AssetHistoryController::class, 'transfers'])->whereNumber('asset');

    Route::get('/ticket-categories', \App\Http\Controllers\TicketCategoryOptionsController::class);

    Route::get('/tickets/{ticket}/management-options', \App\Http\Controllers\TicketManagementOptionsController::class)
        ->whereNumber('ticket');

    Route::get('/tickets', [TicketController::class, 'index']);

    Route::post('/tickets', [TicketController::class, 'store']);

    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])
        ->whereNumber('ticket')
        ->can('view', 'ticket');

    Route::patch('/tickets/{ticket}/assignment', [TicketController::class, 'assign'])
        ->whereNumber('ticket');

    Route::patch('/tickets/{ticket}/status', [TicketController::class, 'updateStatus'])
        ->whereNumber('ticket');

    Route::patch('/tickets/{ticket}/priority', UpdateTicketPriorityController::class)
        ->whereNumber('ticket');

    Route::get('/tickets/{ticket}/comments', [TicketCommentController::class, 'index'])
        ->whereNumber('ticket')
        ->can('view', 'ticket');

    Route::post('/tickets/{ticket}/comments', [TicketCommentController::class, 'store'])
        ->whereNumber('ticket');

    Route::get('/tickets/{ticket}/notes', [TicketNoteController::class, 'index'])
        ->whereNumber('ticket')
        ->can('viewInternalNotes', 'ticket');

    Route::post('/tickets/{ticket}/notes', [TicketNoteController::class, 'store'])
        ->whereNumber('ticket')
        ->can('createInternalNote', 'ticket');
    
    Route::get(
        '/tickets/{ticket}/activities',
        [TicketActivityController::class, 'index']
    )->whereNumber('ticket');

});
