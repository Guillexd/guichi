<?php

namespace App\Http\Middleware;

use App\Events\RestaurantUpdated;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NotifyRestaurant
{
    public function handle(Request $request, Closure $next, string ...$sections): Response
    {
        $response = $next($request);
        if ($response->isSuccessful()) {
            $response->headers->set('X-Guichi-Sections', implode(',', $sections));
            rescue(function () use ($sections): void {
                broadcast(new RestaurantUpdated($sections))->toOthers();
            });
        }

        return $response;
    }
}
