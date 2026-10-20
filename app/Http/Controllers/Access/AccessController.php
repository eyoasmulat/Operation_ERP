<?php

namespace App\Http\Controllers\Access;

use App\Http\Controllers\Controller;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Throwable;


abstract class AccessController extends Controller
{
    
    protected function failure(Throwable $e): RedirectResponse
    {
        if ($e instanceof DomainException || $e instanceof InvalidArgumentException) {
            return back()->withErrors(['access' => $e->getMessage()]);
        }

        throw $e;
    }

    
    protected function toCarbon(?string $value): ?CarbonInterface
    {
        return $value === null || $value === ''
            ? null
            : Carbon::parse($value)->setTimezone((string) config('app.timezone'));
    }
}
