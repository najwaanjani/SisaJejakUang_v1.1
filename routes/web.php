<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DatabaseExportController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\MasterCategoryController;
use App\Http\Controllers\Admin\PageController as AdminPageController;
use App\Http\Controllers\Admin\UserAuditController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\User\AccountController;
use App\Http\Controllers\User\BookShareController;
use App\Http\Controllers\User\BudgetController;
use App\Http\Controllers\User\CustomCategoryController;
use App\Http\Controllers\User\DashboardController as UserDashboardController;
use App\Http\Controllers\User\IncomeController;
use App\Http\Controllers\User\NotificationController;
use App\Http\Controllers\User\SettingsController;
use App\Http\Controllers\User\TierController;
use App\Http\Controllers\User\TransactionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('landing');
})->name('landing');

Route::middleware('guest')->group(function () {
    Route::get('/app', [AuthController::class, 'showApp'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
    Route::post('/register', [AuthController::class, 'register'])->name('register.attempt');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::put('/settings/account', [AuthController::class, 'updateAccount'])->name('settings.account.update');
    Route::delete('/settings/account', [AuthController::class, 'deleteAccount'])->name('settings.account.destroy');

    // Mode Pengguna (admin juga dapat mengakses untuk fitur Dual-Mode)
    Route::get('/dashboard', [UserDashboardController::class, 'index'])->name('user.dashboard');

    Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::post('/accounts', [AccountController::class, 'store'])->name('accounts.store');
    Route::put('/accounts/{buku}', [AccountController::class, 'update'])->whereNumber('buku')->name('accounts.update');
    Route::delete('/accounts/{buku}', [AccountController::class, 'destroy'])->whereNumber('buku')->name('accounts.destroy');

    Route::post('/incomes/batch', [IncomeController::class, 'batchStore'])->name('incomes.batch_store');

    Route::post('/accounts/{buku}/share/invite', [BookShareController::class, 'invite'])
        ->whereNumber('buku')
        ->name('accounts.share.invite');
    Route::delete('/accounts/{buku}/share/members/{memberUserId}', [BookShareController::class, 'removeMember'])
        ->whereNumber(['buku', 'memberUserId'])
        ->name('accounts.share.members.remove');
    Route::delete('/accounts/{buku}/share/invitations/{invitationId}', [BookShareController::class, 'revokeInvitation'])
        ->whereNumber(['buku', 'invitationId'])
        ->name('accounts.share.invitations.revoke');

    Route::get('/invitations/{token}', [BookShareController::class, 'showInvitation'])->name('invitations.show');
    Route::post('/invitations/{token}/accept', [BookShareController::class, 'accept'])->name('invitations.accept');
    Route::post('/invitations/{token}/decline', [BookShareController::class, 'decline'])->name('invitations.decline');

    Route::post('/budgets', [BudgetController::class, 'store'])->name('budgets.store');
    Route::put('/budgets/{anggaran}', [BudgetController::class, 'update'])->whereNumber('anggaran')->name('budgets.update');
    Route::delete('/budgets/{anggaran}', [BudgetController::class, 'destroy'])->whereNumber('anggaran')->name('budgets.destroy');

    Route::post('/tiers', [TierController::class, 'store'])->name('tiers.store');
    Route::put('/tiers/{tingkat}', [TierController::class, 'update'])->whereNumber('tingkat')->name('tiers.update');
    Route::delete('/tiers/{tingkat}', [TierController::class, 'destroy'])->whereNumber('tingkat')->name('tiers.destroy');

    Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::post('/transactions', [TransactionController::class, 'store'])->name('transactions.store');
    Route::put('/transactions/{transaksi}', [TransactionController::class, 'update'])->whereNumber('transaksi')->name('transactions.update');
    Route::delete('/transactions/{transaksi}', [TransactionController::class, 'destroy'])->whereNumber('transaksi')->name('transactions.destroy');
    Route::get('/transactions/search', [TransactionController::class, 'search'])->name('transactions.search');
    Route::get('/transactions/score-recap', [TransactionController::class, 'scoreRecap'])->name('transactions.score_recap');
    Route::get('/transactions/ledger-preview', [TransactionController::class, 'ledgerPreview'])->name('transactions.ledger_preview');
    Route::get('/transactions/export-excel', [TransactionController::class, 'exportExcel'])->name('transactions.export_excel');
    Route::get('/transactions/export-csv', [TransactionController::class, 'exportCsv'])->name('transactions.export_csv');
    Route::get('/transactions/{transaksi}/receipt', [TransactionController::class, 'receipt'])->whereNumber('transaksi')->name('transactions.receipt');

    Route::post('/categories', [CustomCategoryController::class, 'store'])->name('categories.store');
    Route::delete('/categories/{kategori}', [CustomCategoryController::class, 'destroy'])->whereNumber('kategori')->name('categories.destroy');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])->whereNumber('id')->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read_all');
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy'])->whereNumber('id')->name('notifications.destroy');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');

    // Chat Pengguna <-> Admin (JSON Polling + CSRF Laravel)
    Route::get('/chat/conversations', [ChatController::class, 'conversations'])
        ->middleware('admin')
        ->name('chat.conversations');
    Route::get('/chat/history', [ChatController::class, 'history'])->name('chat.history');
    Route::get('/chat/unread', [ChatController::class, 'unread'])->name('chat.unread');
    Route::post('/chat/send', [ChatController::class, 'send'])->name('chat.send');
    Route::post('/chat/mark-read', [ChatController::class, 'markRead'])->name('chat.mark_read');
});

Route::prefix('admin')
    ->middleware(['auth', 'admin'])
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/chats', [ChatController::class, 'adminIndex'])->name('chats');

        Route::get('/users', [UserAuditController::class, 'index'])->name('users.index');
        Route::get('/users/{user}/summary', [UserAuditController::class, 'summary'])->whereNumber('user')->name('users.summary');
        Route::post('/users/{user}/promote', [UserAuditController::class, 'promote'])
            ->whereNumber('user')
            ->middleware('super_admin')
            ->name('users.promote');

        Route::get('/categories', [MasterCategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [MasterCategoryController::class, 'store'])->name('categories.store');
        Route::delete('/categories/{kategori}', [MasterCategoryController::class, 'destroy'])->whereNumber('kategori')->name('categories.destroy');

        Route::get('/logs', [LogController::class, 'index'])->name('logs.index');
        Route::get('/export-sql', [DatabaseExportController::class, 'download'])->name('export_sql');
        Route::get('/guide', [AdminPageController::class, 'guide'])->name('guide');
        Route::get('/settings', [AdminPageController::class, 'settings'])->name('settings');
    });
