<?php

declare(strict_types=1);

namespace AgentPress\Installer;

use AgentPress\Backup\Restore;
use AgentPress\Backup\RestoreError;
use AgentPress\Http\Headers;
use AgentPress\Http\Https;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Log\FileLogger;
use AgentPress\Log\Redactor;
use AgentPress\Security\Passwords;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\Users\Sessions;
use AgentPress\View\TwigFactory;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Instalador. O estado fica em um arquivo temporário, cifrado,
 * amarrado ao navegador que começou. Existir config.php encerra o instalador para sempre.
 */
final class Installer
{
    public const STEPS = ['idioma', 'servidor', 'banco', 'site', 'conta', 'privacidade'];

    /** @var array<string, mixed> */
    private array $state = [];

    private string $browser = '';

    private string $owner = '';

    private Request $request;

    private Translator $t;

    public function __construct(private readonly Paths $paths)
    {
        $this->t = new Translator($paths->root . '/core/lang');
        $this->request = new Request();
    }

    public function handle(Request $request): Response
    {
        $this->request = $request;
        $probe = Probe::respond($this->probeToken(), sys_get_temp_dir());
        if ($probe !== null) {
            return new Response($probe, 200, ['Content-Type' => 'application/json']);
        }
        $response = $this->route();
        Headers::apply($request, $response, 'panel');

        return $response->prepare($request);
    }

    private function route(): Response
    {
        $path = trim(rawurldecode($this->request->getPathInfo()), '/');
        if (!str_starts_with($path, 'instalar')) {
            return $this->request->isMethodSafe() ? new RedirectResponse($this->base() . '/instalar') : new Response('', 503);
        }
        $this->load();
        $this->t->setLocale(Data::str($this->state, 'locale', str_starts_with(strtolower((string) $this->request->headers->get('Accept-Language', 'pt')), 'pt') ? 'pt-BR' : 'en'));
        if (!$this->owns()) {
            return $this->page('ocupado.twig', 'idioma', [], 423);
        }
        $step = explode('/', $path)[1] ?? '';
        // Desvio depois do banco: em vez de um site novo, um que veio de uma cópia de segurança.
        $restoring = $step === 'restaurar' && Data::map($this->state, 'db') !== [];
        if ($restoring) {
            $step = 'site';
        }
        if (!in_array($step, self::STEPS, true)) {
            $step = Data::str($this->state, 'step', 'idioma');

            return new RedirectResponse($this->base() . '/instalar/' . $step);
        }
        $post = $this->request->isMethod('POST');
        if (!self::canSave() && ($post || $step !== 'idioma')) {
            // Sem poder guardar as respostas nenhum passo avança. A verificação do servidor vem já, para dizer o que falta.
            if ($this->post('locale') !== '') {
                $this->t->setLocale($this->post('locale'));
            }

            return $this->server($post);
        }
        $allowed = array_search(Data::str($this->state, 'step', 'idioma'), self::STEPS, true);
        if (array_search($step, self::STEPS, true) > $allowed) {
            return new RedirectResponse($this->base() . '/instalar/' . Data::str($this->state, 'step', 'idioma'));
        }
        if ($post && (!Headers::panelRequestAllowed($this->request) || !hash_equals($this->csrf(), $this->post('_csrf')))) {
            if ($restoring && (int) $this->request->headers->get('Content-Length') > 0 && $this->request->request->count() === 0) {
                // O PHP descarta o formulário inteiro quando passa do limite dele.
                return $this->copies('install.restore.error.too_big', 413);
            }

            return $this->page('ocupado.twig', 'idioma', [], 419);
        }
        if ($restoring) {
            return $this->restore($post);
        }

        return match ($step) {
            'idioma' => $this->language($post),
            'servidor' => $this->server($post),
            'banco' => $this->database($post),
            'site' => $this->site($post),
            'conta' => $this->account($post),
            default => $this->privacy($post),
        };
    }

    private function language(bool $post): Response
    {
        if ($post) {
            $this->state['locale'] = Translator::normalize($this->post('locale'));

            return $this->next('servidor');
        }

        return $this->page('idioma.twig', 'idioma', ['locale' => $this->t->locale()]);
    }

    private function server(bool $post): Response
    {
        $r = $this->probe();
        $checks = $this->explain($r);
        $blocked = array_filter($checks, static fn (array $c): bool => $c['kind'] === 'falha') !== [];
        if ($post && !$blocked) {
            $this->state['probe'] = array_map(static fn (array $i): mixed => $i['valor'] ?? null, $r);
            $this->state['data'] = $this->dataDir($r);

            return $this->next('banco');
        }

        return $this->page('servidor.twig', 'servidor', ['checagens' => $checks, 'bloqueado' => $blocked], $post ? 422 : 200);
    }

    private function database(bool $post): Response
    {
        $f = Data::map($this->state, 'db') + ['host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => '', 'prefix' => 'ap_'];
        $error = null;
        $params = [];
        $proof = null;
        if ($post) {
            $host = trim($this->post('host'));
            $port = (int) $this->post('port');
            if (preg_match('/^(.+):(\d+)$/D', $host, $m) === 1) {
                [$host, $port] = [$m[1], (int) $m[2]];
            }
            $f = ['host' => $host, 'port' => $port > 0 ? $port : 3306, 'name' => trim($this->post('name')), 'user' => trim($this->post('user')), 'prefix' => strtolower(trim($this->post('prefix')))];
            $pass = $this->post('password');
            Redactor::register($pass);
            [$error, $params] = DatabaseCheck::run($f, $pass);
            if ($error === null && !in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)) {
                $proof = $this->proofFile();
                if (!hash_equals($this->proof(), strtoupper(trim($this->post('proof'))))) {
                    $error = $this->post('proof') === '' ? 'install.db.proof_needed' : 'install.db.proof_wrong';
                    $params = ['file' => $proof];
                }
            }
            if ($error === null) {
                $this->state['db'] = $f;
                $this->state['db_password'] = $pass;

                return $this->next('site');
            }
        }

        return $this->page('banco.twig', 'banco', ['f' => $f, 'erro' => $error, 'params' => $params, 'prova' => $proof], $error === null ? 200 : 422);
    }

    private function site(bool $post): Response
    {
        $f = Data::map($this->state, 'site') + ['name' => '', 'locale' => $this->t->locale(), 'timezone' => 'America/Sao_Paulo', 'starter' => 'serra'];
        $error = null;
        if ($post) {
            $f = ['name' => mb_substr(trim($this->post('name')), 0, 120), 'locale' => Translator::normalize($this->post('locale')), 'timezone' => $this->post('timezone'), 'starter' => $this->post('starter')];
            $error = $f['name'] === '' ? 'install.site.name_required' : (in_array($f['timezone'], \DateTimeZone::listIdentifiers(), true) ? null : 'install.site.timezone_invalid');
            if ($error === null) {
                $this->state['site'] = $f;

                return $this->next('conta');
            }
        }

        return $this->page('site.twig', 'site', ['f' => $f, 'erro' => $error, 'fusos' => \DateTimeZone::listIdentifiers(), 'modelos' => ['serra', 'litoral', 'neutro']], $error === null ? 200 : 422);
    }

    private function account(bool $post): Response
    {
        $f = Data::map($this->state, 'account') + ['name' => '', 'email' => ''];
        $error = null;
        if ($post) {
            $email = Text::email($this->post('email'));
            $f = ['name' => mb_substr(trim($this->post('name')), 0, 120), 'email' => $email ?? $this->post('email')];
            $error = $f['name'] === '' ? 'install.account.name_required' : ($email === null ? 'install.account.email_invalid'
                : ($this->post('password') !== $this->post('password2') ? 'password.mismatch' : Passwords::problem($this->post('password'), $email)));
            if ($error === null) {
                $this->state['account'] = $f;
                // Só o hash fica no estado; a senha em texto nunca é gravada.
                $this->state['password_hash'] = Passwords::hash($this->post('password'));

                return $this->next('privacidade');
            }
        }

        return $this->page('conta.twig', 'conta', ['f' => $f, 'erro' => $error], $error === null ? 200 : 422);
    }

    private function privacy(bool $post): Response
    {
        $f = ['controller' => Data::str($this->state, 'site.name'), 'contact' => Data::str($this->state, 'account.email'), 'consent' => true];
        $error = null;
        $params = [];
        if ($post) {
            $f = ['controller' => mb_substr(trim($this->post('controller')), 0, 190), 'contact' => mb_substr(trim($this->post('contact')), 0, 190), 'consent' => $this->post('consent') === '1'];
            if ($f['controller'] === '' || $f['contact'] === '') {
                $error = 'install.privacy.required';
            } else {
                try {
                    return $this->finish($f);
                } catch (\Throwable $e) {
                    (new FileLogger($this->paths))->error('Instalação falhou', ['exception' => $e]);
                    $error = 'install.failed';
                    $params = ['cause' => mb_substr(Redactor::text($e->getMessage()), 0, 300)];
                }
            }
        }

        return $this->page('privacidade.twig', 'privacidade', ['f' => $f, 'erro' => $error, 'params' => $params], $error === null ? 200 : 422);
    }

    /** @param array{controller: string, contact: string, consent: bool} $privacy */
    private function finish(array $privacy): Response
    {
        $db = Data::map($this->state, 'db');
        $paths = $this->newPaths();
        $values = Setup::config($this->baseUrl(), $db, Data::str($this->state, 'db_password'));
        [$c, $user] = Setup::run($paths, $values, [
            'locale' => $this->t->locale(), 'site' => Data::map($this->state, 'site'), 'account' => Data::map($this->state, 'account'),
            'password_hash' => Data::str($this->state, 'password_hash'), 'privacy' => $privacy, 'probe' => Data::map($this->state, 'probe'),
        ]);
        $this->activate($paths, $values);
        $next = $this->base() . '/painel/agentes/novo?instalacao=1';
        $r = new RedirectResponse($next, 303);
        Kernel::service($c, Sessions::class)->open('panel', $user->id, [], $this->request, $r);

        return $r;
    }

    private function newPaths(): Paths
    {
        return new Paths($this->paths->root, $this->paths->public, Data::str($this->state, 'data'));
    }

    /**
     * Último passo: a partir daqui o instalador não existe mais.
     *
     * @param array<string, mixed> $values
     */
    private function activate(Paths $paths, #[\SensitiveParameter] array $values): void
    {
        $dir = $paths->data;
        $pointer = $this->paths->public . '/' . Paths::POINTER;
        // Quem restaura no mesmo lugar já tem o arquivo, às vezes com um caminho escrito à mão.
        if (getenv('AGENTPRESS_DATA') === false && (!is_file($pointer) || Paths::detect($this->paths->root, $this->paths->public)->data !== $dir)) {
            $rel = str_starts_with($dir, $this->paths->public . '/') ? substr($dir, strlen($this->paths->public) + 1) : '../' . basename($dir);
            if (file_put_contents($pointer, "<?php\n// Pasta de dados deste site. Não apague.\nreturn " . var_export($rel, true) . ";\n", LOCK_EX) === false) {
                throw new \RuntimeException('Não foi possível gravar ' . Paths::POINTER);
            }
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($pointer, true);
            }
        }
        Config::write($paths->config(), ['dono' => Paths::owner($this->paths->public)] + $values);
        @unlink($this->stateFile());
        foreach ([dirname($this->paths->public), $this->paths->public] as $d) {
            @unlink($d . '/agentpress-codigo.php');
        }
    }

    // --- Restauração de uma cópia de segurança ---

    private function restore(bool $post): Response
    {
        $paths = $this->newPaths();
        $recovery = new Recovery($paths);
        $chosen = Data::map($this->state, 'restore');
        if ($post) {
            $upload = $this->request->files->get('arquivo');
            if ($upload instanceof UploadedFile) {
                if (!$upload->isValid()) {
                    return $this->copies('install.restore.error.too_big', 422);
                }
                Setup::folders($paths->data);
                $file = $upload->move($paths->data, 'copia-recebida.tar')->getPathname();
                try {
                    (new Restore($paths, $file))->info();
                } catch (RestoreError $e) {
                    // Sem isto a lista só diria que não há cópias, e a pessoa não saberia que enviou o arquivo errado.
                    @unlink($file);

                    return $this->copies('install.restore.error.' . $e->why, 422, $e->params);
                }

                return new RedirectResponse($this->base() . '/instalar/restaurar', 303);
            }
            $copy = $recovery->found()[$this->post('copia')] ?? null;
            if ($copy === null || $copy['info'] === null) {
                return $this->copies('install.restore.error.unreadable', 422);
            }
            $this->state['restore'] = ['file' => $copy['file'], 'info' => $copy['info']];
            $this->save();

            return new RedirectResponse($this->base() . '/instalar/restaurar', 303);
        }
        if ($chosen === []) {
            return $this->copies();
        }
        @set_time_limit(180);
        $file = Data::str($chosen, 'file');
        $info = Recovery::info(Data::map($chosen, 'info'));
        Redactor::register($info['key']);
        $values = Recovery::config($this->baseUrl(), Data::map($this->state, 'db'), Data::str($this->state, 'db_password'), $info);
        try {
            $done = $recovery->step($file, $values, 8);
            if ($done === 100) {
                $recovery->finish($file, $values, $info, Data::map($this->state, 'probe'));
                $this->activate($paths, $values);

                return new RedirectResponse($this->base() . '/painel/entrar?ok=restored', 303);
            }
        } catch (RestoreError $e) {
            (new Restore($paths, $file))->clean();
            unset($this->state['restore']);
            $this->save();

            return $this->copies('install.restore.error.' . $e->why, 422, $e->params);
        } catch (\Throwable $e) {
            (new FileLogger($this->paths))->error('Restauração falhou', ['exception' => $e]);

            // A escolha continua guardada: abrir de novo este endereço segue de onde parou.
            return $this->page('restaurando.twig', 'restaurar', ['nome' => $info['name'], 'feito' => 0, 'erro' => 'install.restore.stopped', 'params' => ['cause' => mb_substr(Redactor::text($e->getMessage()), 0, 300)]], 500);
        }
        $r = $this->page('restaurando.twig', 'restaurar', ['nome' => $info['name'], 'feito' => $done]);
        $r->headers->set('Refresh', '1');

        return $r;
    }

    /** @param array<string, string> $params */
    private function copies(?string $error = null, int $status = 200, array $params = []): Response
    {
        return $this->page('restaurar.twig', 'restaurar', ['copias' => (new Recovery($this->newPaths()))->found(), 'pasta' => basename(dirname($this->paths->public)), 'limite' => UploadedFile::getMaxFilesize(), 'erro' => $error, 'params' => $params], $status);
    }

    // --- Verificação do servidor ---

    /** @return array<string, array<string, mixed>> */
    private function probe(): array
    {
        return (new Probe($this->paths->public, $this->baseUrl() . '/instalar/sonda', $this->baseUrl(), $this->probeToken(), sys_get_temp_dir()))->run();
    }

    /**
     * Traduz a medição em ok, atenção (segue) ou falha (impede), com a correção.
     *
     * @param array<string, array<string, mixed>> $r
     *
     * @return list<array{name: string, kind: string, fix: string|null, params: array<string, string>}>
     */
    private function explain(array $r): array
    {
        $needed = ['php', 'extensoes', 'https', 'escrita_publica', 'enderecos'];
        $outside = ($r['escrita_fora']['ok'] ?? null) === true;
        if (!$outside) {
            $needed[] = 'vazamento';
        }
        $out = [];
        foreach (['php', 'extensoes', 'https', 'escrita_publica', 'escrita_fora', 'chamada_a_si', 'enderecos', 'vazamento', 'autorizacao', 'bem_conhecidos', 'texto_com_codigo', 'apos_resposta', 'limites', 'argon2id'] as $k) {
            $ok = $r[$k]['ok'] ?? null;
            $kind = $ok === true ? 'ok' : ($ok === false && in_array($k, $needed, true) ? 'falha' : 'atencao');
            if ($k === 'vazamento' && $ok === null && !$outside) {
                // Sem conseguir testar, não há garantia de que a configuração fica protegida.
                $kind = 'falha';
            }
            $missing = $r[$k]['faltam'] ?? [];
            $out[] = [
                'name' => 'probe.' . $k, 'kind' => $kind, 'fix' => $kind === 'ok' ? null : ($ok === null ? 'probe.not_measured' : 'probe.' . $k . '.fix'),
                'params' => ['value' => Data::toStr($r[$k]['valor'] ?? ''), 'missing' => is_array($missing) ? implode(', ', array_filter($missing, is_string(...))) : ''],
            ];
        }

        return $out;
    }

    /** @param array<string, array<string, mixed>> $r */
    private function dataDir(array $r): string
    {
        $env = getenv('AGENTPRESS_DATA');
        if (is_string($env) && $env !== '') {
            return $env;
        }
        if (is_file($this->paths->public . '/' . Paths::POINTER) && is_dir($this->paths->data)) {
            // Restauração no mesmo lugar: os dados continuam onde estavam.
            return $this->paths->data;
        }
        // Sem gravar acima, fica dentro da pasta pública, mas fora de agentpress/, que é trocada inteira a cada atualização.
        $dir = ($r['escrita_fora']['ok'] ?? null) === true ? $this->paths->data : $this->paths->public . '/agentpress-dados';

        // O instalador só abre em um site sem configuração. Se há uma ali, é de outro.
        return is_file($dir . '/config.php') ? Paths::ownName($dir, $this->paths->public) : $dir;
    }

    // --- Prova de posse: só quem tem acesso aos arquivos lê o código ---

    private function proof(): string
    {
        $p = Data::str($this->state, 'proof');
        if ($p === '') {
            $p = strtoupper(bin2hex(random_bytes(4)));
            $this->state['proof'] = $p;
            $this->save();
        }

        return $p;
    }

    private function proofFile(): string
    {
        $dir = is_writable(dirname($this->paths->public)) ? dirname($this->paths->public) : $this->paths->public;
        $name = 'agentpress-codigo.php';
        // PHP e não texto: aberto pelo navegador, não mostra nada.
        file_put_contents($dir . '/' . $name, '<?php exit; // Código do instalador / Installer code: ' . $this->proof() . "\n");

        return basename($dir) . '/' . $name;
    }

    // --- Estado ---

    private function stateFile(): string
    {
        return sys_get_temp_dir() . '/agentpress-instalador-' . substr(hash('sha256', $this->paths->public . '|' . $this->paths->data), 0, 16) . '.php';
    }

    private function load(): void
    {
        $c = $this->request->cookies->get('ap_instalador');
        $this->browser = is_string($c) && strlen($c) === 43 ? $c : Ids::secret();
        $f = $this->stateFile();
        if (is_file($f) && filemtime($f) > time() - 7200) {
            $outer = Json::map(substr((string) file_get_contents($f), strlen("<?php exit;?>\n")));
            $this->owner = Data::str($outer, 'owner');
            $sealed = (string) base64_decode(Data::str($outer, 'state'), true);
            if ($this->owns() && self::canSave() && strlen($sealed) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
                $this->state = Json::map(sodium_crypto_secretbox_open(substr($sealed, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($sealed, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->stateKey()));
            }
        }
    }

    /** O estado guarda a senha do banco, então é cifrado com o cookie de quem está instalando. */
    private function stateKey(): string
    {
        return hash('sha256', 'estado|' . $this->browser, true);
    }

    /** A cifra vem de uma extensão que a hospedagem pode não ter ligado. A sonda acusa a falta dela. */
    private static function canSave(): bool
    {
        return function_exists('sodium_crypto_secretbox');
    }

    private function save(): void
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $sealed = $nonce . sodium_crypto_secretbox(Json::encode($this->state), $nonce, $this->stateKey());
        file_put_contents($this->stateFile(), "<?php exit;?>\n" . Json::encode(['owner' => hash('sha256', $this->browser), 'state' => base64_encode($sealed)]), LOCK_EX);
        @chmod($this->stateFile(), 0o600);
    }

    /** Duas pessoas não instalam ao mesmo tempo: vale o navegador que passou do primeiro passo. */
    private function owns(): bool
    {
        return $this->owner === '' || hash_equals($this->owner, hash('sha256', $this->browser));
    }

    private function next(string $step): Response
    {
        $have = array_search(Data::str($this->state, 'step', 'idioma'), self::STEPS, true);
        if (array_search($step, self::STEPS, true) > $have) {
            $this->state['step'] = $step;
        }
        $this->save();
        $r = new RedirectResponse($this->base() . '/instalar/' . $step, 303);
        $this->cookie($r);

        return $r;
    }

    private function cookie(Response $r): void
    {
        $r->headers->setCookie(Cookie::create('ap_instalador', $this->browser, 0, '/', null, Https::secure($this->request), true, false, Cookie::SAMESITE_STRICT));
    }

    private function csrf(): string
    {
        return hash('sha256', 'csrf|' . $this->browser);
    }

    private function probeToken(): string
    {
        // Estável entre processos sem gravar nada antes de saber se a gravação funciona.
        return hash('sha256', 'sonda|' . $this->paths->root . '|' . @fileinode($this->paths->root . '/core/boot.php') . '|' . @filemtime($this->paths->root . '/core/boot.php') . '|' . php_uname('n') . gmdate('Ymd'));
    }

    private function post(string $k): string
    {
        $v = $this->request->request->all()[$k] ?? null;

        return is_string($v) ? $v : '';
    }

    private function base(): string
    {
        return $this->request->getBasePath();
    }

    private function baseUrl(): string
    {
        return (Https::secure($this->request) ? 'https' : 'http') . '://' . $this->request->getHttpHost() . $this->base();
    }

    /** @param array<string, mixed> $vars */
    private function page(string $template, string $step, array $vars, int $status = 200): Response
    {
        $cache = sys_get_temp_dir() . '/agentpress-twig-' . substr(hash('sha256', $this->paths->root), 0, 12);
        $twig = TwigFactory::create([$this->paths->root . '/installer/templates', $this->paths->root . '/panel/templates'], $cache, $this->t, $this->base(), $this->paths->public, $this->csrf(...), static fn (): string => 'UTC', true);
        $r = new Response($twig->render($template, $vars + ['passo' => $step, 'passos' => $step === 'restaurar' ? ['idioma', 'servidor', 'banco', 'restaurar'] : self::STEPS, 'site' => 'AgentPress']), $status, ['Content-Type' => 'text/html; charset=utf-8']);
        $this->cookie($r);

        return $r;
    }
}
