<?php

declare(strict_types=1);

namespace App\Http;

final class Response
{
    public function __construct(
        private readonly string $content = '',
        private readonly int $status = 200,
        private readonly array $headers = [],
    ) {}

    public static function redirect(
        string $location,
        int $status = 302,
    ): self {
        $scriptName = str_replace(
            '\\',
            '/',
            (string) ($_SERVER['SCRIPT_NAME'] ?? ''),
        );

        $basePath = rtrim(dirname($scriptName), '/');

        if ($basePath === '.' || $basePath === '/') {
            $basePath = '';
        }

        if (
            $basePath !== ''
            && str_starts_with($location, '/')
            && ! str_starts_with($location, '//')
            && $location !== $basePath
            && ! str_starts_with($location, $basePath . '/')
            && ! str_starts_with($location, $basePath . '?')
            && ! str_starts_with($location, $basePath . '#')
        ) {
            $location = $basePath . $location;
        }

        return new self(
            status: $status,
            headers: [
                'Location' => $location,
            ],
        );
    }

    public function send(): void
    {
        http_response_code($this->status);

        $defaultHeaders = [
            'Content-Security-Policy' => "default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; script-src 'self'; style-src 'self' https://fonts.googleapis.com https://cdnjs.cloudflare.com; font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com data:; img-src 'self' data:; connect-src 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];

        if (
            (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        ) {
            $defaultHeaders['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach (array_merge($defaultHeaders, $this->headers) as $name => $value) {
            header(sprintf('%s: %s', $name, $value));
        }

        echo $this->content;
    }
}
