<?php

use App\Mcp\Servers\ArgoosServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp', ArgoosServer::class)
    ->middleware(['throttle:60,1', 'auth.mcp']);
