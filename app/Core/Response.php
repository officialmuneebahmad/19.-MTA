<?php
/**
 * Multan Tech Accessories — Response Abstraction
 */

declare(strict_types=1);

namespace App\Core;

class Response
{
    private int $statusCode = 200;
    private array $headers = [];
    private string $content = '';
    private ?string $downloadPath = null;
    private bool $deleteDownloadAfterSend = false;

    public function status(int $code): self
    {
        $this->statusCode = $code;
        return $this;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getHeader(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    public function header(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function json(mixed $data, int $status = 200): self
    {
        $this->statusCode = $status;
        $this->header('Content-Type', 'application/json; charset=UTF-8');
        if (!isset($this->headers['Cache-Control'])) {
            $this->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, post-check=0, pre-check=0');
            $this->header('Pragma', 'no-cache');
            $this->header('Expires', '0');
        }
        $this->content = (string)json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return $this;
    }

    public function redirect(string $url, int $status = 302): self
    {
        $this->statusCode = $status;
        $this->header('Location', $url);
        return $this;
    }

    public function html(string $html, int $status = 200): self
    {
        $this->statusCode = $status;
        $this->header('Content-Type', 'text/html; charset=UTF-8');
        $this->content = $html;
        return $this;
    }

    public function body(string $content): self
    {
        $this->content = $content;
        return $this;
    }

    /** Stream a private file download without loading the complete file into memory. */
    public function fileDownload(string $path, string $filename, bool $deleteAfterSend = false): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException('Download file is unavailable.');
        }
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($filename)) ?: 'download.bin';
        $this->downloadPath = $path;
        $this->deleteDownloadAfterSend = $deleteAfterSend;
        $this->header('Content-Type', 'application/zip');
        $this->header('Content-Length', (string)filesize($path));
        $this->header('Content-Disposition', 'attachment; filename="' . $safeName . '"');
        $this->header('Cache-Control', 'private, no-store, max-age=0');
        $this->header('Pragma', 'no-cache');
        $this->header('X-Content-Type-Options', 'nosniff');
        return $this;
    }

    public function getBody(): string
    {
        return $this->content;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->statusCode);
            foreach ($this->headers as $name => $value) {
                header("{$name}: {$value}");
            }
        }
        if ($this->downloadPath !== null) {
            try {
                readfile($this->downloadPath);
            } finally {
                if ($this->deleteDownloadAfterSend && is_file($this->downloadPath)) {
                    @unlink($this->downloadPath);
                }
            }
            return;
        }
        echo $this->content;
    }
}
