<?php

use App\Http\Middleware\McpTokenAuth;
use App\Mcp\Servers\TrainerServer;
use Laravel\Mcp\Facades\Mcp;

// OAuth discovery + dynamic client registration (/.well-known/*, /oauth/register).
// claude.ai connectors add https://pt.jacquespienaar.com/mcp and each athlete signs in with their own PT account.
Mcp::oauthRoutes();

// claude.ai connectors: OAuth access token. Claude Code / API clients: Authorization: Bearer <MCP_TOKEN>.
Mcp::web('/mcp', TrainerServer::class)->middleware(McpTokenAuth::class);

// Legacy secret URL https://pt.jacquespienaar.com/mcp/<MCP_TOKEN> (no sign-in). Remove once the OAuth connector is in use.
Mcp::web('/mcp/{token}', TrainerServer::class)->middleware(McpTokenAuth::class);

// Local stdio (php artisan mcp:start trainer) for development.
Mcp::local('trainer', TrainerServer::class);
