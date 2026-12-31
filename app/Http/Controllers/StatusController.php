<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class StatusController
{
    private function snapshot(): array
    {
        return [
            'status' => 'ok',
            'version' => config('app.version'),
            'build' => config('app.build'),
            'built_at' => config('app.built_at'),
        ];
    }

    public function page(): Response
    {
        return response()->view('status', $this->snapshot())->header('Cache-Control', 'no-store');
    }

    public function json(): JsonResponse
    {
        return response()->json($this->snapshot())->header('Cache-Control', 'no-store');
    }
}
