<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Features removed from the Jabalia portal (docs/adr/0002): the Noor
 * assistant and its AI drafting/vision endpoints. The routes stay declared
 * so shared EduBridge contract checks still parse, but every call answers
 * 404 before any controller, provider or stored data is touched.
 */
class JabaliaDisabledFeature
{
    public function handle(Request $request, Closure $next, string $feature = '')
    {
        if (in_array($feature, (array) config('jabalia.disabled_features', []), true)) {
            return response()->json(['error' => 'هذه الخدمة غير متاحة في بوابة المدرسة', 'code' => 'FEATURE_DISABLED'], 404);
        }

        return $next($request);
    }
}
