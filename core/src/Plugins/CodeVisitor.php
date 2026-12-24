<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/** Percorre o PHP de um plugin e anota o que não deveria estar lá. Os nomes já chegam resolvidos. */
final class CodeVisitor extends NodeVisitorAbstract
{
    /** Motivo => funções. O motivo é o código do achado, com texto e correção próprios. */
    private const CALLS = [
        'call_shell' => ['exec', 'shell_exec', 'system', 'passthru', 'popen', 'proc_open', 'pcntl_exec', 'pcntl_fork', 'dl'],
        'call_eval' => ['create_function', 'assert'],
        'call_end' => ['posix_kill', 'pcntl_alarm'],
        'call_output' => ['header', 'headers_sent', 'header_remove', 'setcookie', 'setrawcookie', 'http_response_code', 'ob_start', 'ob_end_clean', 'ob_end_flush', 'ob_get_clean', 'flush', 'fastcgi_finish_request', 'litespeed_finish_request', 'readfile', 'fpassthru',
            'session_start', 'session_id', 'session_destroy', 'session_regenerate_id'],
        'call_database' => ['mysqli_connect', 'mysqli_init', 'mysqli_query', 'mysqli_real_connect'],
        'call_network' => ['curl_init', 'curl_multi_init', 'fsockopen', 'pfsockopen', 'stream_socket_client', 'stream_socket_server', 'socket_create', 'ftp_connect', 'gethostbyname', 'dns_get_record'],
        'call_mail' => ['mail', 'mb_send_mail', 'imap_open'],
        'call_files' => ['file_put_contents', 'unlink', 'rename', 'mkdir', 'rmdir', 'copy', 'chmod', 'chown', 'chgrp', 'touch', 'symlink', 'link', 'move_uploaded_file', 'tempnam', 'tmpfile', 'fwrite', 'fputs', 'ftruncate'],
        'call_state' => ['ini_set', 'ini_alter', 'set_time_limit', 'ignore_user_abort', 'error_reporting', 'set_error_handler', 'set_exception_handler', 'register_shutdown_function', 'spl_autoload_register', 'spl_autoload_unregister', 'date_default_timezone_set', 'setlocale',
            'mb_internal_encoding', 'putenv', 'chdir', 'opcache_reset', 'opcache_invalidate', 'opcache_compile_file', 'gc_disable', 'apache_setenv', 'stream_wrapper_register', 'stream_wrapper_unregister'],
    ];
    private const WARN = [
        'call_sleep' => ['sleep', 'usleep', 'time_nanosleep', 'time_sleep_until'],
        'call_unserialize' => ['unserialize'],
        'call_environment' => ['getenv', 'phpinfo', 'get_defined_constants', 'get_cfg_var', 'php_uname', 'opcache_get_status'],
        'call_echo' => ['var_dump', 'printf', 'vprintf', 'debug_print_backtrace'],
    ];
    private const CALLERS = ['call_user_func', 'call_user_func_array', 'forward_static_call', 'array_map', 'array_filter', 'array_walk', 'array_reduce', 'usort', 'uasort', 'uksort', 'preg_replace_callback', 'iterator_apply', 'is_callable'];
    private const SUPERGLOBALS = ['_GET', '_POST', '_REQUEST', '_COOKIE', '_SESSION', '_SERVER', '_ENV', '_FILES', 'GLOBALS'];
    private const FOREIGN = '#^(AgentPress(?!\\\\Plugin\\\\)|AgentPressVendor|Symfony|Doctrine|Twig|League|Psr|Nyholm|Opis|PhpParser|Mcp)\\\\#';
    private const NATIVE = ['pdo' => 'call_database', 'mysqli' => 'call_database', 'ffi' => 'call_shell', 'splfileobject' => 'call_files', 'spltempfileobject' => 'call_files', 'filesystemiterator' => 'call_files', 'directoryiterator' => 'call_files', 'recursivedirectoryiterator' => 'call_files', 'ziparchive' => 'call_files', 'phardata' => 'call_files', 'phar' => 'call_files', 'soapclient' => 'call_network'];

    public string $file = '';

    private readonly string $namespace;
    /** @var array<string, string> classe => arquivo */
    private array $classes = [];
    private bool $returns = false;
    /** @var array<string, true> um aviso por linha e motivo basta */
    private array $seen = [];
    private ?string $declared = null;

    public function __construct(string $slug, private readonly Findings $f)
    {
        $this->namespace = ActivePlugin::namespaceOf($slug);
    }

    public function enterNode(Node $n): ?int
    {
        $line = $n->getStartLine();
        if ($n instanceof Stmt\Namespace_) {
            $name = $n->name?->toString() ?? '';
            if ($name !== $this->namespace && !str_starts_with($name, $this->namespace . '\\')) {
                $this->once('namespace', $line, ['found' => $name === '' ? '-' : $name, 'expected' => $this->namespace]);
            }
        } elseif ($n instanceof Stmt\ClassLike && $n->namespacedName !== null) {
            $this->declares($n->namespacedName->toString(), $line);
        } elseif ($n instanceof Stmt\Function_) {
            $this->once('loose_function', $line, ['name' => $n->name->toString()]);
        } elseif ($n instanceof Stmt\Return_ && $this->file === 'plugin.php') {
            $this->returns = true;
        } elseif ($n instanceof Expr\FuncCall && $n->name instanceof Name) {
            $this->call(strtolower($n->name->getLast()), $n, $line);
        } elseif ($n instanceof Expr\FuncCall && !$n->name instanceof Expr\Variable && !$n->name instanceof Expr\Closure && !$n->name instanceof Expr\ArrowFunction && !$n->name instanceof Expr\PropertyFetch && !$n->name instanceof Expr\ArrayDimFetch) {
            // ('ex' . 'ec')('ls'): ninguém escreve assim sem querer esconder o nome.
            $this->once('call_hidden', $line);
        } elseif ($n instanceof Expr\Eval_) {
            $this->once('call_eval', $line, ['name' => 'eval']);
        } elseif ($n instanceof Expr\ShellExec) {
            $this->once('call_shell', $line, ['name' => '`…`']);
        } elseif ($n instanceof Expr\Exit_) {
            $this->once('call_end', $line, ['name' => $n->getAttribute('kind') === Expr\Exit_::KIND_DIE ? 'die' : 'exit']);
        } elseif ($n instanceof Stmt\Echo_ || $n instanceof Expr\Print_ || $n instanceof Stmt\InlineHTML) {
            $this->once('call_echo', $line, ['name' => $n instanceof Expr\Print_ ? 'print' : 'echo'], true);
        } elseif ($n instanceof Expr\Include_) {
            $this->include($n, $line);
        } elseif ($n instanceof Expr\Variable && is_string($n->name) && in_array($n->name, self::SUPERGLOBALS, true)) {
            $this->once('superglobal', $line, ['name' => $n->name]);
        } elseif ($n instanceof Name\FullyQualified || ($n instanceof Name && $n->isFullyQualified())) {
            $this->reference($n->toString(), $line);
        } elseif ($n instanceof Expr\MethodCall) {
            $this->query($n, $line);
        } elseif ($n instanceof Stmt\While_ || $n instanceof Stmt\Do_ || $n instanceof Stmt\For_) {
            $this->loop($n, $line);
        }

        return null;
    }

    public function finish(): void
    {
        if ($this->file === 'plugin.php' && !$this->returns) {
            $this->f->error('no_return', 'plugin.php');
        }
        if (str_starts_with($this->file, 'src/')) {
            $expected = $this->namespace . '\\' . str_replace('/', '\\', substr($this->file, 4, -4));
            if (($this->classes[strtolower($expected)] ?? '') !== $this->file) {
                $this->f->error('class_place', $this->file, 0, ['expected' => $expected, 'found' => $this->declared ?? '-']);
            }
        }
        $this->declared = null;
        $this->seen = [];
    }

    private function declares(string $class, int $line): void
    {
        $this->declared ??= $class;
        $k = strtolower($class);
        if (isset($this->classes[$k])) {
            $this->f->error('duplicate_class', $this->file, $line, ['name' => $class, 'other' => $this->classes[$k]]);
        }
        $this->classes[$k] ??= $this->file;
    }

    private function call(string $name, Expr\FuncCall $n, int $line): void
    {
        foreach (self::CALLS as $why => $names) {
            if (in_array($name, $names, true)) {
                $this->once($why, $line, ['name' => $name]);

                return;
            }
        }
        foreach (self::WARN as $why => $names) {
            if (in_array($name, $names, true)) {
                $this->once($why, $line, ['name' => $name], true);

                return;
            }
        }
        $this->callback($n, $line);
        $first = $n->args[0] ?? null;
        $first = $first instanceof Node\Arg ? $first->value : null;
        if (in_array($name, ['file_get_contents', 'fopen', 'file', 'get_headers', 'simplexml_load_file'], true) && $first instanceof Scalar\String_ && preg_match('#^(https?|ftp|php|data|phar|expect):#i', $first->value) === 1) {
            $this->once('call_network', $line, ['name' => $name]);
        }
        $mode = $n->args[1] ?? null;
        if ($name === 'fopen' && $mode instanceof Node\Arg && !($mode->value instanceof Scalar\String_ && preg_match('/^r[bt]?$/D', $mode->value->value) === 1)) {
            $this->once('call_files', $line, ['name' => 'fopen']);
        }
    }

    /** O nome de uma função proibida passado como texto para outra função chamar: array_map('exec', $x). */
    private function callback(Expr\FuncCall $n, int $line): void
    {
        foreach ($n->args as $a) {
            $v = $a instanceof Node\Arg ? $a->value : null;
            $f = $v instanceof Scalar\String_ ? strtolower(ltrim($v->value, '\\')) : '';
            if ($f !== '' && in_array($f, [...self::CALLS['call_shell'], ...self::CALLS['call_eval']], true) && in_array(strtolower($n->name instanceof Name ? $n->name->getLast() : ''), self::CALLERS, true)) {
                $this->once('call_shell', $line, ['name' => $f]);
            }
        }
    }

    private function reference(string $name, int $line): void
    {
        if (preg_match(self::FOREIGN, $name) === 1) {
            $this->once('foreign_class', $line, ['name' => $name]);
        }
        $why = self::NATIVE[strtolower($name)] ?? null;
        if ($why !== null) {
            $this->once($why, $line, ['name' => $name]);
        }
    }

    /** Só arquivos do próprio plugin, com caminho fixo a partir de __DIR__. */
    private function include(Expr\Include_ $n, int $line): void
    {
        $e = $n->expr;
        if (!($e instanceof Expr\BinaryOp\Concat && $e->left instanceof Scalar\MagicConst\Dir && $e->right instanceof Scalar\String_ && !str_contains($e->right->value, '..'))) {
            $this->once('include', $line);
        }
    }

    /** Variável dentro do texto do SQL é a porta da injeção. */
    private function query(Expr\MethodCall $n, int $line): void
    {
        if (!$n->name instanceof Node\Identifier || !in_array($n->name->toString(), ['rows', 'row', 'value', 'int', 'exec'], true) || !$n->var instanceof Expr\PropertyFetch || !$n->var->name instanceof Node\Identifier || $n->var->name->toString() !== 'db') {
            return;
        }
        $a = $n->args[0] ?? null;
        $sql = $a instanceof Node\Arg ? $a->value : null;
        if ($sql !== null && (new NodeFinder())->findFirst([$sql], static fn (Node $x): bool => $x instanceof Expr\Variable || $x instanceof Expr\PropertyFetch || $x instanceof Expr\MethodCall) !== null && !$sql instanceof Expr\Variable) {
            $this->once('sql_concat', $line, [], true);
        }
    }

    private function loop(Stmt\While_|Stmt\Do_|Stmt\For_ $n, int $line): void
    {
        $endless = $n instanceof Stmt\For_ ? $n->cond === [] : ($n->cond instanceof Expr\ConstFetch && strtolower($n->cond->name->toString()) === 'true') || ($n->cond instanceof Scalar\Int_ && $n->cond->value !== 0);
        if ($endless && !self::leaves($n->stmts, 1)) {
            $this->once('endless_loop', $line);
        }
    }

    /** @param array<Node> $nodes */
    private static function leaves(array $nodes, int $depth): bool
    {
        $found = false;
        $t = new \PhpParser\NodeTraverser();
        $t->addVisitor(new class($depth, $found) extends NodeVisitorAbstract {
            public function __construct(private int $depth, private bool &$found)
            {
            }

            public function enterNode(Node $n): ?int
            {
                if ($n instanceof Node\FunctionLike || $n instanceof Stmt\ClassLike) {
                    return NodeVisitor::DONT_TRAVERSE_CHILDREN;
                }
                if ($n instanceof Stmt\Return_ || $n instanceof Expr\Throw_ || $n instanceof Expr\Exit_ || $n instanceof Expr\YieldFrom || $n instanceof Expr\Yield_ || $n instanceof Stmt\Goto_) {
                    $this->found = true;
                } elseif ($n instanceof Stmt\Break_ && ($n->num instanceof Scalar\Int_ ? $n->num->value : 1) >= $this->depth) {
                    $this->found = true;
                } elseif ($n instanceof Stmt\For_ || $n instanceof Stmt\Foreach_ || $n instanceof Stmt\While_ || $n instanceof Stmt\Do_ || $n instanceof Stmt\Switch_) {
                    ++$this->depth;
                }

                return null;
            }

            public function leaveNode(Node $n): ?int
            {
                if ($n instanceof Stmt\For_ || $n instanceof Stmt\Foreach_ || $n instanceof Stmt\While_ || $n instanceof Stmt\Do_ || $n instanceof Stmt\Switch_) {
                    --$this->depth;
                }

                return null;
            }
        });
        $t->traverse($nodes);

        return $found;
    }

    /** @param array<string, string|int> $params */
    private function once(string $code, int $line, array $params = [], bool $warning = false): void
    {
        $k = $code . ':' . $line;
        if (!isset($this->seen[$k])) {
            $this->seen[$k] = true;
            $warning ? $this->f->warning($code, $this->file, $line, $params) : $this->f->error($code, $this->file, $line, $params);
        }
    }
}
