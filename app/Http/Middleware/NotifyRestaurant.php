<?php

namespace App\Http\Middleware;

use App\Events\RestaurantUpdated;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NotifyRestaurant
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->isMethodSafe() && $response->isSuccessful()) {
            rescue(function (): void {
                broadcast(new RestaurantUpdated)->toOthers();
            });
        }

        return $response;
    }
}
