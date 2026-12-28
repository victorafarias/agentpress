<?php

declare(strict_types=1);

namespace AgentPress\Tests;

use AgentPress\Database\Db;
use AgentPress\Kernel\Kernel;
use AgentPress\Support\Data;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Navegador mínimo: guarda cookies, segue redirecionamentos e devolve o token do formulário da última página. */
final class Browser
{
    /** @var array<string, string> */
    public array $cookies = [];

    public Response $last;

    public string $url = '/';

    public string $ip = '203.0.113.7';

    public string $base = 'https://casa.example';

    public string $agent = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0';

    /** Erro inesperado derruba o teste com a causa, a menos que seja isso que o teste procura. */
    public bool $expectError = false;

    /** @var (\Closure(\Psr\Container\ContainerInterface): void)|null troca um serviço antes de cada requisição, como a rede por uma falsa */
    public ?\Closure $prepare = null;

    /** @var array<string, \Symfony\Component\HttpFoundation\File\UploadedFile> arquivos do próximo envio */
    public array $files = [];

    public function __construct(private readonly Site $site)
    {
        $this->last = new Response();
    }

    /** @param array<string, string> $headers */
    public function get(string $path, array $headers = [], bool $follow = true): self
    {
        return $this->send('GET', $path, [], $headers, $follow);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public function post(string $path, array $data = [], array $headers = [], bool $follow = true): self
    {
        return $this->send('POST', $path, $data + ['_csrf' => $this->csrf()], $headers, $follow);
    }

    /** @param array<string, string> $headers */
    public function json(string $path, mixed $body, array $headers = []): self
    {
        return $this->send('POST', $path, [], $headers + ['Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream', 'Sec-Fetch-Dest' => 'empty', 'Sec-Fetch-Mode' => 'cors'], false, json_encode($body, JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public function send(string $method, string $path, array $data = [], array $headers = [], bool $follow = true, string $body = ''): self
    {
        $headers += ['Sec-Fetch-Dest' => 'document', 'Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-Site' => 'same-origin', 'Referer' => $this->base . $this->url, 'User-Agent' => $this->agent, 'Accept-Language' => 'pt-BR'];
        for ($i = 0; $i < 8; ++$i) {
            $server = ['REMOTE_ADDR' => $this->ip];
            foreach ($headers as $k => $v) {
                $server[($k === 'Content-Type' ? '' : 'HTTP_') . strtoupper(str_replace('-', '_', $k))] = $v;
            }
            $r = Request::create(str_starts_with($path, 'http') ? $path : $this->base . $path, $method, $data, $this->cookies, $this->files, $server, $body);
            $this->files = [];
            // Cada requisição tem o próprio núcleo, como no servidor.
            $kernel = new Kernel($this->site->paths);
            if ($this->prepare !== null) {
                ($this->prepare)($kernel->container());
            }
            $this->last = $kernel->handle($r);
            // No servidor, a conexão com o banco acaba junto com a requisição. Aqui ela esperaria a coleta de lixo do PHP, e várias suítes lado a lado passariam do limite do banco.
            $c = $kernel->container();
            // Com erro, o banco pode ser justamente o que falta.
            if ($this->last->getStatusCode() < 500 && $c instanceof \Symfony\Component\DependencyInjection\Container && $c->initialized(Db::class)) {
                Kernel::service($c, Db::class)->conn()->close();
            }
            $this->url = $path;
            if ($this->last->getStatusCode() === 500 && !$this->expectError) {
                $logs = glob($this->site->paths->storage('logs') . '/*.log') ?: [];
                $lines = $logs === [] ? [] : file((string) end($logs));
                throw new \RuntimeException($method . ' ' . $path . ': ' . mb_substr($lines === [] || $lines === false ? '?' : (string) end($lines), 0, 700));
            }
            foreach ($this->last->headers->getCookies() as $c) {
                if ($c->isCleared() || $c->getValue() === null || $c->getValue() === '') {
                    unset($this->cookies[$c->getName()]);
                } else {
                    $this->cookies[$c->getName()] = $c->getValue();
                }
            }
            $to = $this->last->headers->get('Location');
            if (!$follow || $to === null || !str_starts_with(str_starts_with($to, '/') ? $this->base . $to : $to, $this->base)) {
                break;
            }
            $folder = rtrim((string) parse_url($this->base, PHP_URL_PATH), '/');
            $to = str_starts_with($to, $this->base) ? substr($to, strlen($this->base)) : ($folder !== '' && str_starts_with($to, $folder . '/') ? substr($to, strlen($folder)) : $to);
            [$method, $data, $body, $path] = ['GET', [], '', $to];
        }

        return $this;
    }

    public function login(string $email = 'rita@example.com', string $password = Site::PASSWORD): self
    {
        return $this->get('/painel/entrar')->post('/painel/entrar', ['email' => $email, 'password' => $password]);
    }

    public function status(): int
    {
        return $this->last->getStatusCode();
    }

    public function body(): string
    {
        return (string) $this->last->getContent();
    }

    public function text(): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) preg_replace(['#<(script|style)\b.*?</\1>#s', '/<[^>]*>/'], ' ', $this->body()), ENT_QUOTES)));
    }

    public function csrf(): string
    {
        return preg_match('/name="_csrf" value="([^"]+)"/', $this->body(), $m) === 1 ? html_entity_decode($m[1]) : '';
    }

    public function header(string $name): string
    {
        return (string) $this->last->headers->get($name);
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return \AgentPress\Support\Json::map($this->body());
    }

    /**
     * Os campos de um formulário da última página, como o navegador os enviaria sem ninguém mexer.
     *
     * @return array<string, mixed>
     */
    public function form(string $action): array
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8">' . $this->body());
        $x = new \DOMXPath($doc);
        $form = $x->query("//form[@method='post' and @action='$action']");
        $form = $form === false ? null : $form->item(0);
        if (!$form instanceof \DOMElement) {
            throw new \RuntimeException("Sem formulário para $action em $this->url: " . $this->text());
        }
        $pairs = [];
        foreach ($x->query('.//input|.//select|.//textarea', $form) ?: [] as $f) {
            if (!$f instanceof \DOMElement) {
                continue;
            }
            $name = $f->getAttribute('name');
            $type = $f->getAttribute('type');
            if ($name === '' || $type === 'file' || (in_array($type, ['checkbox', 'radio'], true) && !$f->hasAttribute('checked'))) {
                continue;
            }
            $value = $f->getAttribute('value');
            if ($f->nodeName === 'textarea') {
                $value = $f->textContent;
            } elseif ($f->nodeName === 'select') {
                $o = $x->query('.//option[@selected]', $f)?->item(0) ?? $x->query('.//option', $f)?->item(0);
                $value = $o instanceof \DOMElement ? $o->getAttribute('value') : '';
            }
            $pairs[] = rawurlencode($name) . '=' . rawurlencode($value);
        }
        parse_str(implode('&', $pairs), $out);

        return Data::toMap($out);
    }
}
