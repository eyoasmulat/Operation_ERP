<?php

use App\Http\Controllers\Chat\ChatGroupController;
use App\Http\Controllers\Chat\ChatSearchController;
use Illuminate\Support\Facades\Route;

/*
| Group conversations and chat search. Loaded by ChatServiceProvider, so routes/chat.php and
| routes/web.php stay untouched. Same prefix and name scope as routes/chat.php.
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
    Route::post('{conversation}/archive', [ChatGroupController::class, 'archive'])
        ->whereNumber('conversation')->name('archive');
    Route::post('groups/{conversation}/members', [ChatGroupController::class, 'addMembers'])
        ->whereNumber('conversation')->name('groups.members.add');
    Route::delete('groups/{conversation}/members/{user}', [ChatGroupController::class, 'removeMember'])
        ->whereNumber('conversation')->whereNumber('user')->name('groups.members.remove');
});
