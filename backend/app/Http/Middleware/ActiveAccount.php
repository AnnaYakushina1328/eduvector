<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class ActiveAccount {
    public function handle(Request $request, Closure $next) {
        abort_if($request->user()?->blocked_at !== null,403,'Учётная запись заблокирована.');
        return $next($request);
    }
}
