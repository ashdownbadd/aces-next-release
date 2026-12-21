<?php

declare(strict_types=1);

namespace App\Foundation;

use RuntimeException;
use App\Features\Authentication\Services\AuthService;

final class View
{
    /**
     * @var array<string, mixed>
     */
    private array $sharedData = [];

    public function __construct(
        private readonly string $viewsPath,
        private readonly CsrfToken $csrf,
        private readonly AuthService $auth,
    ) {}

    /**
     * Return the application installation prefix.
     */
    public function basePath(): string
    {
        $scriptName = str_replace(
            '\\',
            '/',
            (string) ($_SERVER['SCRIPT_NAME'] ?? ''),
        );

        $basePath = rtrim(dirname($scriptName), '/');

        if ($basePath === '.' || $basePath === '/') {
            return '';
        }

        return $basePath;
    }

    /**
     * Generate an internal application URL.
     */
    public function url(string $path): string
    {
        if (
            $path === ''
            || ! str_starts_with($path, '/')
            || str_starts_with($path, '//')
        ) {
            return $path;
        }

        $basePath = $this->basePath();

        if (
            $basePath === ''
            || $path === $basePath
            || str_starts_with($path, $basePath . '/')
            || str_starts_with($path, $basePath . '?')
            || str_starts_with($path, $basePath . '#')
        ) {
            return $path;
        }

        return $basePath . $path;
    }

    /**
     * Generate an asset URL respecting subdirectory deployments.
     */
    public function asset(string $path): string
    {
        return $this->url('/' . ltrim($path, '/'));
    }

    public function csrfField(): string
    {
        return sprintf(
            '<input type="hidden" name="_csrf" value="%s">',
            htmlspecialchars($this->csrf->token(), ENT_QUOTES, 'UTF-8'),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(
        string $view,
        array $data = [],
        ?string $layout = null,
    ): string {
        $this->sharedData = $data;

        $content = $this->renderFile($view, $data);

        if ($layout === null) {
            return $this->prefixInternalUrls($content);
        }

        $html = $this->renderFile(
            $layout,
            array_merge(
                $data,
                [
                    'content' => $content,
                ]
            )
        );

        return $this->prefixInternalUrls($html);
    }

    /**
     * Render a reusable partial.
     */
    public function partial(string $view): string
    {
        return $this->renderFile(
            $view,
            $this->sharedData,
        );
    }

    /**
     * Prefix root-relative internal URLs in rendered HTML.
     */
    private function prefixInternalUrls(string $html): string
    {
        $basePath = $this->basePath();

        if ($basePath === '') {
            return $html;
        }

        return preg_replace_callback(
            '~<[a-z][a-z0-9:-]*\b[^<>]*>~i',
            function (array $tagMatch) use ($basePath): string {
                $tag = $tagMatch[0];

                $rewritten = preg_replace_callback(
                    '~(\s)(href|src|action)(\s*=\s*)(["\x27])(/(?!/)[^"\x27]*)\4~i',
                    function (array $attributeMatch) use ($basePath): string {
                        $url = $attributeMatch[5];

                        if (
                            $url === $basePath
                            || str_starts_with($url, $basePath . '/')
                            || str_starts_with($url, $basePath . '?')
                            || str_starts_with($url, $basePath . '#')
                        ) {
                            return $attributeMatch[0];
                        }

                        return $attributeMatch[1]
                            . $attributeMatch[2]
                            . $attributeMatch[3]
                            . $attributeMatch[4]
                            . $basePath
                            . $url
                            . $attributeMatch[4];
                    },
                    $tag
                );

                return $rewritten ?? $tag;
            },
            $html
        ) ?? $html;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderFile(
        string $view,
        array $data,
    ): string {
        $file = sprintf(
            '%s/%s.php',
            rtrim($this->viewsPath, '/\\'),
            str_replace('.', '/', $view),
        );

        if (! file_exists($file)) {
            throw new RuntimeException(
                sprintf(
                    'View [%s] does not exist.',
                    $view,
                )
            );
        }

        $viewRenderer = $this;
        $authUser = $this->auth->user();

        extract($data, EXTR_SKIP);

        $view = $viewRenderer;

        ob_start();

        require $file;

        return (string) ob_get_clean();
    }
}
