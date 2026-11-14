<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: API Documentation (OpenAPI / Swagger UI)
 * Description: Serves the interactive Swagger UI page (/swagger) and OpenAPI 3.0.3 JSON spec (/swagger/v1/swagger.json).
 */

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Documentation\AttendChainOpenApiBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SwaggerController extends Controller
{
    public function __construct(
        private readonly AttendChainOpenApiBuilder $specBuilder
    ) {
    }

    /** Render the interactive Swagger UI documentation page. */
    public function ui(): View
    {
        return view('swagger.index', [
            'title' => (string) config('swagger.title', 'AttendChain API Documentation'),
            'specUrl' => (string) config('swagger.json_path', '/swagger/v1/swagger.json'),
            'ui' => (array) config('swagger.ui', []),
            'demoTokens' => (array) config('attendchain.demo_auth.api_tokens', []),
        ]);
    }

    /** Return the OpenAPI 3.0.3 JSON specification matching all registered API routes. */
    public function spec(Request $request): JsonResponse
    {
        $serverUrl = $request->getSchemeAndHttpHost() ?: (string) config('app.url', 'http://127.0.0.1:8000');

        return response()->json(
            $this->specBuilder->build($serverUrl),
            200,
            [],
            JSON_UNESCAPED_SLASHES
        );
    }
}
