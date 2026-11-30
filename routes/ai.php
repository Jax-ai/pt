<?php

use App\Http\Middleware\McpTokenAuth;
use App\Mcp\Servers\TrainerServer;
use Laravel\Mcp\Facades\Mcp;

// Claude Code / API clients: Authorization: Bearer <MCP_TOKEN>
Mcp::web('/mcp', TrainerServer::class)->middleware(McpTokenAuth::class);

// claude.ai custom connectors (no custom headers): secret URL https://pt.jacquespienaar.com/mcp/<MCP_TOKEN>
Mcp::web('/mcp/{token}', TrainerServer::class)->middleware(McpTokenAuth::class);

// Local stdio (php artisan mcp:start trainer) for development.
Mcp::local('trainer', TrainerServer::class);
