<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\{DashboardController, ProposalController, PublicProposalController, LibraryController, CustomerController, ProductController, SettingsController, TeamController, AssetController};

Route::middleware(['guest', 'private.response', 'throttle:20,1'])->group(function () {
    Route::get('/einladung/{token}', [TeamController::class, 'showInvitation'])->name('invitation.show');
    Route::post('/einladung/{token}', [TeamController::class, 'acceptInvitation'])->name('invitation.accept');
});
Route::prefix('/p/{token}')->middleware('private.response')->name('public.')->group(function () {
    Route::middleware('throttle:proposal-activity')->group(function () {
        Route::get('/', [PublicProposalController::class, 'show'])->name('show');
        Route::post('/auswahl', [PublicProposalController::class, 'select'])->name('select');
        Route::post('/ereignisse', [PublicProposalController::class, 'event'])->name('event');
    });
    Route::middleware('throttle:proposal-media')->group(function () {
        Route::get('/menulogo', [PublicProposalController::class, 'menuLogo'])->name('menu-logo');
        Route::get('/bilder/{asset}', [PublicProposalController::class, 'asset'])->name('asset');
    });
    Route::post('/annehmen', [PublicProposalController::class, 'accept'])->middleware('throttle:proposal-accept')->name('accept');
    Route::post('/ablehnen', [PublicProposalController::class, 'decline'])->middleware('throttle:proposal-decline')->name('decline');
    Route::get('/pdf', [PublicProposalController::class, 'pdf'])->middleware('throttle:proposal-pdf')->name('pdf');
});
Route::middleware(['auth', 'active', 'private.response'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::resource('angebote', ProposalController::class)->parameters(['angebote' => 'proposal'])->names('proposals');
    Route::patch('/angebote/{proposal}/vertragswert', [ProposalController::class, 'updateContractValue'])->name('proposals.contract-value');
    Route::post('/angebote/{proposal}/veroeffentlichen', [ProposalController::class, 'publish'])->name('proposals.publish');
    Route::post('/angebote/{proposal}/empfaenger', [ProposalController::class, 'recipient'])->name('proposals.recipient');
    Route::delete('/angebote/{proposal}/empfaenger/{recipient}', [ProposalController::class, 'revoke'])->name('proposals.revoke');
    Route::post('/angebote/{proposal}/senden', [ProposalController::class, 'send'])->middleware('throttle:20,1')->name('proposals.send');
    Route::post('/angebote/{proposal}/duplizieren', [ProposalController::class, 'duplicate'])->name('proposals.duplicate');
    Route::post('/angebote/{proposal}/archivieren', [ProposalController::class, 'archive'])->name('proposals.archive');
    Route::get('/angebote/{proposal}/vorschau', [ProposalController::class, 'preview'])->name('proposals.preview');
    Route::post('/angebote/{proposal}/vorschau/auswahl', [ProposalController::class, 'previewPrice'])->name('proposals.preview-price');
    Route::get('/angebote/{proposal}/pdf', [ProposalController::class, 'pdf'])->name('proposals.pdf');
    Route::resource('kunden', CustomerController::class)->parameters(['kunden' => 'customer'])->names('customers')->except('show');
    Route::resource('leistungen', ProductController::class)->parameters(['leistungen' => 'product'])->names('products')->except('show');
    Route::get('/vorlagen', [LibraryController::class, 'index'])->name('templates.index');
    Route::post('/vorlagen', [LibraryController::class, 'store'])->name('templates.store');
    Route::get('/vorlagen/{template}/bearbeiten', [LibraryController::class, 'edit'])->name('templates.edit');
    Route::get('/vorlagen/{template}/vorschau', [LibraryController::class, 'preview'])->name('templates.preview');
    Route::post('/vorlagen/{template}/vorschau/auswahl', [LibraryController::class, 'previewPrice'])->name('templates.preview-price');
    Route::put('/vorlagen/{template}', [LibraryController::class, 'update'])->name('templates.update');
    Route::patch('/vorlagen/{template}/name', [LibraryController::class, 'rename'])->name('templates.rename');
    Route::delete('/vorlagen/{template}', [LibraryController::class, 'destroy'])->name('templates.destroy');
    Route::post('/vorlagen/{template}/duplizieren', [LibraryController::class, 'duplicate'])->name('templates.duplicate');
    Route::post('/bausteine', [LibraryController::class, 'snippet'])->name('snippets.store');
    Route::delete('/bausteine/{snippet}', [LibraryController::class, 'deleteSnippet'])->name('snippets.destroy');
    Route::post('/bilder', [AssetController::class, 'store'])->name('assets.store');
    Route::get('/bilder/menulogo', [AssetController::class, 'menuLogo'])->name('assets.menu-logo');
    Route::get('/bilder/{asset}', [AssetController::class, 'show'])->name('assets.show');
    Route::get('/profil', [TeamController::class, 'profile'])->name('profile.edit');
    Route::put('/profil', [TeamController::class, 'saveProfile'])->name('profile.update');
    Route::middleware('admin')->group(function () {
        Route::get('/einstellungen', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/einstellungen', [SettingsController::class, 'update'])->name('settings.update');
        Route::get('/team', [TeamController::class, 'index'])->name('team.index');
        Route::post('/team/einladen', [TeamController::class, 'invite'])->name('team.invite');
        Route::put('/team/{user}', [TeamController::class, 'update'])->name('team.update');
        Route::delete('/team/einladungen/{invitation}', [TeamController::class, 'revoke'])->name('team.revoke');
    });
});
