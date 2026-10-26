<?php

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MyActivityController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $mine = fn () => AuditLog::query()->where('causer_type', $user->getMorphClass())->where('causer_id', $user->getKey());

        return Inertia::render('audit/my-activity', [
            'logins' => $mine()->whereIn('event', ['auth.login'])->latest('id')->limit(50)->get()->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'at' => $log->created_at?->toIso8601String(),
                'ip_address' => $log->ip_address,
                'user_agent' => $log->user_agent,
            ])->all(),
            'actions' => $mine()->whereNotIn('event', ['auth.login', 'auth.logout'])->latest('id')->limit(100)->get()->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'at' => $log->created_at?->toIso8601String(),
                'event' => $log->event,
                'description' => $log->description,
                'subject' => class_basename((string) $log->subject_type).($log->subject_id !== null ? ' #'.$log->subject_id : ''),
                'outcome' => $log->outcome ?? 'success',
                'ip_address' => $log->ip_address,
            ])->all(),
        ]);
    }
}
