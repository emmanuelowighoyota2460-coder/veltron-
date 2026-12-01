<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

final class StaffOnly
{
    public function handle(Request $request, callable $next): Response
    {
        if (!Auth::isStaff()) {
            throw new HttpException(Auth::check() ? 403 : 401, 'Administrator access is required.');
        }
        return $next($request);
    }
}
