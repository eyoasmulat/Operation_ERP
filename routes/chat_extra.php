<?php

use App\Http\Controllers\Chat\ChatController;
use App\Http\Controllers\Chat\ChatGroupController;
use App\Http\Controllers\Chat\ChatSearchController;
use Illuminate\Support\Facades\Route;

/*
| Group conversations, channels, search, mute, restore, and message edit/delete.
| Loaded by ChatServiceProvider so routes/chat.php and routes/web.php stay untouched.
*/
Route::middleware(['web', 'auth'])->prefix('chat')->name('chat.')->group(function (): void {
    Route::get('search', [ChatSearchController::class, 'index'])->name('search');

    Route::post('groups', [ChatGroupController::class, 'store'])->name('groups.store');
    Route::get('groups/{conversation}', [ChatGroupController::class, 'show'])
        ->whereNumber('conversation')->name('groups.show');
    Route::put('groups/{conversation}', [ChatGroupController::class, 'rename'])
        ->whereNumber('conversation')->name('groups.rename');
    Route::post('groups/{conversation}/archive', [ChatGroupController::class, 'archive'])
        ->whereNumber('conversation')->name('groups.archive');
    Route::post('groups/{conversation}/restore', [ChatGroupController::class, 'restore'])
        ->whereNumber('conversation')->name('groups.restore');
    Route::post('{conversation}/archive', [ChatGroupController::class, 'archive'])
        ->whereNumber('conversation')->name('archive');
    Route::post('{conversation}/restore', [ChatGroupController::class, 'restore'])
        ->whereNumber('conversation')->name('restore');
    Route::post('groups/{conversation}/members', [ChatGroupController::class, 'addMembers'])
        ->whereNumber('conversation')->name('groups.members.add');
    Route::delete('groups/{conversation}/members/{user}', [ChatGroupController::class, 'removeMember'])
        ->whereNumber('conversation')->whereNumber('user')->name('groups.members.remove');

    Route::get('channels/options', [ChatGroupController::class, 'channelOptions'])->name('channels.options');
    Route::post('channels', [ChatGroupController::class, 'storeChannel'])->name('channels.store');

    Route::post('{conversation}/mute', [ChatController::class, 'mute'])
        ->whereNumber('conversation')->name('mute');
    Route::delete('{conversation}/mute', [ChatController::class, 'unmute'])
        ->whereNumber('conversation')->name('unmute');

    Route::put('{conversation}/messages/{message}', [ChatController::class, 'updateMessage'])
        ->whereNumber('conversation')->whereNumber('message')->scopeBindings()->name('messages.update');
    Route::delete('{conversation}/messages/{message}', [ChatController::class, 'destroyMessage'])
        ->whereNumber('conversation')->whereNumber('message')->scopeBindings()->name('messages.destroy');
});
