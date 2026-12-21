<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /**
     * Page size requested by the client (?per_page=), clamped to 1..100, default 20.
     */
    protected function perPage(\Illuminate\Http\Request $request): int
    {
        return min(max($request->integer('per_page', 20), 1), 100);
    }

    //
}
