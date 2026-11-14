<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
    <link rel="icon" type="image/png" href="{{ asset('vendor/swagger-ui/favicon-32x32.png') }}" sizes="32x32">
    <link rel="icon" type="image/png" href="{{ asset('vendor/swagger-ui/favicon-16x16.png') }}" sizes="16x16">
    <link rel="stylesheet" href="{{ asset('vendor/swagger-ui/swagger-ui.css') }}">
    <style>
        html {
            box-sizing: border-box;
            overflow-y: scroll;
        }
        *, *::before, *::after {
            box-sizing: inherit;
        }
        body {
            margin: 0;
            background: #fafafa;
        }
        .attendchain-token-bar {
            background: #1b2230;
            color: #e5e7eb;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 12px;
            padding: 8px 20px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            border-bottom: 1px solid #2d3748;
        }
        .attendchain-token-bar strong {
            color: #93c5fd;
            margin-right: 4px;
        }
        .token-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #273244;
            border: 1px solid #3b4b63;
            border-radius: 4px;
            padding: 3px 8px;
            color: #f8fafc;
            cursor: pointer;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 11px;
        }
        .token-chip:hover {
            background: #334155;
            border-color: #60a5fa;
        }
        .token-chip span.role {
            color: #94a3b8;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
    </style>
</head>
<body>
    @if (! empty($demoTokens))
        <div class="attendchain-token-bar" role="region" aria-label="Demo Bearer Tokens">
            <strong>Quick Copy Bearer Tokens (click Authorize &rarr; paste token without 'Bearer '):</strong>
            @foreach ($demoTokens as $token => $email)
                <button
                    type="button"
                    class="token-chip"
                    data-token="{{ $token }}"
                    title="Click to copy {{ $token }}"
                    onclick="copyToken(this)"
                >
                    <span>{{ $token }}</span>
                    <span class="role">({{ $email }})</span>
                </button>
            @endforeach
        </div>
    @endif

    <div id="swagger-ui"></div>

    <script src="{{ asset('vendor/swagger-ui/swagger-ui-bundle.js') }}"></script>
    <script src="{{ asset('vendor/swagger-ui/swagger-ui-standalone-preset.js') }}"></script>
    <script>
        function copyToken(button) {
            var token = button.getAttribute('data-token');
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(token);
            } else {
                var helper = document.createElement('textarea');
                helper.value = token;
                document.body.appendChild(helper);
                helper.select();
                document.execCommand('copy');
                document.body.removeChild(helper);
            }
            var original = button.querySelector('span').textContent;
            button.querySelector('span').textContent = 'Copied!';
            setTimeout(function () {
                button.querySelector('span').textContent = original;
            }, 1200);
        }

        window.onload = function () {
            window.ui = SwaggerUIBundle({
                url: @json($specUrl, JSON_UNESCAPED_SLASHES),
                dom_id: '#swagger-ui',
                deepLinking: true,
                presets: [
                    SwaggerUIBundle.presets.apis,
                    SwaggerUIStandalonePreset
                ],
                plugins: [
                    SwaggerUIBundle.plugins.DownloadUrl
                ],
                layout: 'StandaloneLayout',
                docExpansion: @json($ui['doc_expansion'] ?? 'none'),
                displayRequestDuration: @json((bool) ($ui['display_request_duration'] ?? true)),
                tagsSorter: @json($ui['tags_sorter'] ?? 'alpha'),
                operationsSorter: @json($ui['operations_sorter'] ?? 'method'),
                persistAuthorization: @json((bool) ($ui['persist_authorization'] ?? true)),
                filter: @json((bool) ($ui['filter'] ?? true))
            });
        };
    </script>
</body>
</html>
