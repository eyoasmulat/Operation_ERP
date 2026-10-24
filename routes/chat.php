<?php

use App\Http\Controllers\Chat\ChatAttachmentController;
use App\Http\Controllers\Chat\ChatController;
use App\Http\Controllers\Chat\ChatPageController;
use App\Http\Controllers\Chat\RecordLinkSearchController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('chat')->name('chat.')->group(function (): void {
    Route::get('/', [ChatPageController::class, 'index'])->name('index');
    Route::get('people', [ChatPageController::class, 'people'])->name('people');
    Route::get('records', [RecordLinkSearchController::class, 'index'])->name('records');
    Route::get('conversations', [ChatController::class, 'conversations'])->name('conversations');
    Route::post('direct/{user}', [ChatController::class, 'openDirect'])->name('direct');
    Route::get('{conversation}/messages', [ChatController::class, 'messages'])->name('messages');
    Route::get('{conversation}/members', [ChatController::class, 'members'])->name('members');
    Route::post('{conversation}/messages', [ChatController::class, 'send'])->name('send');
    Route::post('{conversation}/read', [ChatController::class, 'markRead'])->name('read');
    Route::get('{conversation}/attachments/{attachment}', [ChatAttachmentController::class, 'download'])
        ->whereNumber('attachment')
        ->name('attachment');
});
