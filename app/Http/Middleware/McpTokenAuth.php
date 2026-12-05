<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Server\Registrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request into the MCP server when it carries either:
 *  - an OAuth access token issued by this app (claude.ai connectors sign in with an athlete's own account; Claude then
 *    works on that athlete's data only), or
 *  - the static MCP_TOKEN (Bearer header for Claude Code / API clients, or the legacy secret URL), which acts as the
 *    first account, the original athlete.
 *
 * Anything else gets a 401; laravel/mcp's AddWwwAuthenticateHeader then points the client
 * at /.well-known/oauth-protected-resource so it can start the sign-in flow.
 */
class McpTokenAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->hasStaticToken($request) && ($owner = User::owner())) {
            Auth::setUser($owner);

            return $next($request);
        }

        if ($request->bearerToken()) {
            $user = Auth::guard('api')->user();

            if ($user && $user->tokenCan(Registrar::OAUTH_SCOPE)) {
                Auth::setUser($user);

                return $next($request);
            }
        }

        return response()->json(['jsonrpc' => '2.0', 'error' => ['code' => -32001, 'message' => 'Unauthorized: sign in to PT Coach.']], 401);
    }

    private function hasStaticToken(Request $request): bool
    {
        $expected = (string) config('pt.mcp_token');
        $given = (string) ($request->route('token') ?? $request->bearerToken() ?? '');

        return strlen($expected) >= 24 && hash_equals($expected, $given);
    }
}
