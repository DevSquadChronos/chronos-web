<?php

declare(strict_types = 1);

use App\Http\Middleware\EnsureMcpOrganizationToken;
use App\Mcp\Servers\ChronosServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Stancl\Tenancy\Middleware\InitializeTenancyByPath;

Route::middleware([
    'api',
    'auth:sanctum',
    'throttle:mcp',
    InitializeTenancyByPath::class,
    EnsureMcpOrganizationToken::class,
])->group(function (): void {
    Mcp::web('mcp/{organization}', ChronosServer::class)->name('mcp.chronos');
});
