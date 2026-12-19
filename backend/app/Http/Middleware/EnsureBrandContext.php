<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBrandContext
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->brand_id) {
            return response()->json([
                'message' => 'A valid brand context is required.',
            ], 403);
        }

        $brand = $user->brand;

        if (! $brand) {
            return response()->json([
                'message' => 'A valid brand context is required.',
            ], 403);
        }

        $this->tenantContext->set($user, $brand);

        return $next($request);
    }
}
