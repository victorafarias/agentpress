<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

/** A resposta de uma rota do plugin. */
final readonly class Response
{
    /** @param array<string, string> $headers */
    private function __construct(public int $status, public string $body, public array $headers, public ?string $title = null)
    {
    }

    public static function page(string $title, string $html, int $status = 200): self
    {
        return new self($status, $html, [], $title);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self($status, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ['Content-Type' => 'application/json']);
    }

    public static function text(string $text, int $status = 200, string $type = 'text/plain'): self
    {
        return new self($status, $text, ['Content-Type' => $type . '; charset=utf-8']);
    }

    public static function redirect(string $to): self
    {
        return new self(303, '', ['Location' => $to]);
    }

    public static function download(string $content, string $name, string $type = 'application/octet-stream'): self
    {
        return new self(200, $content, ['Content-Type' => $type, 'Content-Disposition' => 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) . '"']);
    }

    /** @param array<string, string> $errors campo => mensagem */
    public static function form(Request $request, bool $ok, string $message, array $errors = [], string $redirect = ''): self
    {
        if ($request->wantsJson()) {
            return self::json(array_filter(['ok' => $ok, 'mensagem' => $message, 'erros' => $errors, 'para' => $redirect], static fn (mixed $v): bool => $v !== [] && $v !== ''), $ok ? 200 : 422);
        }
        if ($ok && $redirect !== '') {
            return self::redirect($redirect);
        }
        $list = '';
        foreach ($errors as $e) {
            $list .= '<li>' . htmlspecialchars($e) . '</li>';
        }

        return self::page($message, $list === '' ? '' : '<ul>' . $list . '</ul>', $ok ? 200 : 422);
    }

    public function header(string $name, string $value): self
    {
        return new self($this->status, $this->body, [$name => $value] + $this->headers, $this->title);
    }
}
