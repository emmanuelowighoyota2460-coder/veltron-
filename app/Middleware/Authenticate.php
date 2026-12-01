<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class Authenticate
{
    public function handle(Request $request, callable $next): Response
    {
        if (!Auth::check()) {
            if ($request->wantsJson()) {
                return Response::json(['error' => 'unauthenticated', 'message' => 'Please sign in to continue.'], 401);
            }
            Session::flash('info', 'Please sign in to continue.');
            Session::set('_intended', $request->path());
            return Response::redirect(url('/login'));
        }
        return $next($request);
    }
}
