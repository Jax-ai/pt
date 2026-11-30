<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protects the MCP endpoint. Accepts the token as "Authorization: Bearer <token>" (Claude Code, API) or as the last
 * path segment of /mcp/{token} (claude.ai custom connectors, which can't send custom headers).
 */
class McpTokenAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('pt.mcp_token');
        $given = (string) ($request->route('token') ?? $request->bearerToken() ?? '');

        if ($expected === '' || strlen($expected) < 24 || ! hash_equals($expected, $given)) {
            return response()->json(['jsonrpc' => '2.0', 'error' => ['code' => -32001, 'message' => 'Unauthorized: missing or invalid MCP token.']], 401);
        }

        return $next($request);
    }
}
