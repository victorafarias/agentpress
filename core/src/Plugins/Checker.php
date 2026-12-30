<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Database\Db;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Version;
use AgentPress\Mcp\Validator;
use AgentPress\Plugin\Registry;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Theme\ComponentCheck;
use AgentPress\Theme\Components;
use PhpParser\Error;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

/**
 * Leitura do código antes de ele rodar: sintaxe, manifesto, nomes e chamadas que não têm lugar em um plugin.
 * Ajuda quem erra; não segura quem quer burlar, porque PHP tem sempre outro jeito de fazer a mesma coisa.
 */
final readonly class Checker
{
    public const PATHS = '#^(plugin\.(json|php)|README\.md|src/([A-Z][A-Za-z0-9]*/)*[A-Z][A-Za-z0-9]*\.php|components/[a-z][a-z0-9-]{1,40}/(component\.json|template\.twig|style\.css)|migrations/\d{3}[a-z0-9_-]{0,60}\.sql|assets/([a-z0-9][a-z0-9_-]{0,40}/)?[a-z0-9][a-z0-9._-]{0,80}\.(js|css|json|svg|png|jpg|webp|woff2))$#D';
    public const MAX_FILES = 200;
    public const MAX_FILE = 1_000_000;
    public const MAX_TOTAL = 5_000_000;
    private const MAX_FINDINGS = 60;

    public function __construct(private ComponentCheck $components, private Translator $t, private Settings $settings, private Db $db)
    {
    }

    /**
     * @param array<string, string> $files caminho => conteúdo
     *
     * @return array{errors: list<array<string, mixed>>, warnings: list<array<string, mixed>>}
     */
    public function check(string $slug, array $files): array
    {
        $f = new Findings();
        $manifest = $this->manifest($slug, $files, $f);
        if (!isset($files['plugin.php'])) {
            $f->error('no_main', 'plugin.php');
        }
        $this->php($slug, $files, $f);
        $this->sql($files, Data::strings($manifest, 'tables'), $f);
        $this->componentFiles($slug, $files, $f);
        $this->scripts($files, $f);

        return ['errors' => $this->describe($f->errors), 'warnings' => $this->describe($f->warnings)];
    }

    /**
     * @param array<string, string> $files
     *
     * @return array<string, mixed>
     */
    private function manifest(string $slug, array $files, Findings $f): array
    {
        $raw = json_decode($files['plugin.json'] ?? '', true);
        if (!is_array($raw)) {
            $f->error('manifest_missing', 'plugin.json', 0, ['problem' => isset($files['plugin.json']) ? json_last_error_msg() : 'not found']);

            return [];
        }
        $m = Data::toMap($raw);
        foreach (Validator::errors($m, Manifest::schema()) as $e) {
            $f->error('manifest_field', 'plugin.json', self::lineOf($files['plugin.json'], explode('.', $e['field'])[0]), ['field' => $e['field'] === '' ? '(root)' : $e['field'], 'problem' => $e['problem']]);
        }
        $api = Data::str($m, 'api');
        if (preg_match('/^\d+\.\d+$/D', $api) === 1 && !Manifest::compatible($api)) {
            $f->error('api_version', 'plugin.json', self::lineOf($files['plugin.json'], 'api'), ['wanted' => $api, 'has' => Version::PLUGIN_API]);
        }
        $seen = [];
        foreach (Data::maps($m, 'settings') as $s) {
            $name = Data::str($s, 'name');
            if (isset($seen[$name]) || (Data::str($s, 'type') === 'choice' && Data::strings($s, 'options') === []) || (Data::str($s, 'type') === 'secret' && isset($s['default']))) {
                $f->error('manifest_field', 'plugin.json', self::lineOf($files['plugin.json'], $name), ['field' => 'settings.' . $name, 'problem' => isset($seen[$name]) ? 'repeated name' : (Data::str($s, 'type') === 'secret' ? 'a secret cannot have a default: this file is visible in the panel' : 'type choice needs "options"')]);
            }
            $seen[$name] = true;
        }
        foreach (Data::maps($m, 'scripts') as $s) {
            $file = Data::str($s, 'file');
            $on = Data::str($s, 'on', 'all');
            if (($file === '') === (Data::str($s, 'src') === '')) {
                $f->error('manifest_field', 'plugin.json', self::lineOf($files['plugin.json'], 'scripts'), ['field' => 'scripts', 'problem' => 'each script needs "file" or "src", not both']);
            } elseif ($file !== '' && !isset($files[$file])) {
                $f->error('file_missing', 'plugin.json', self::lineOf($files['plugin.json'], $file), ['name' => $file]);
            }
            if (str_starts_with($on, 'component:') && !isset($files['components/' . substr($on, 10) . '/component.json'])) {
                $f->error('file_missing', 'plugin.json', self::lineOf($files['plugin.json'], $on), ['name' => 'components/' . substr($on, 10) . '/component.json']);
            }
        }
        foreach (Data::maps($m, 'rehearse') as $r) {
            if (count(array_intersect_key($r, array_flip(['route', 'event', 'job', 'schedule', 'tool']))) !== 1) {
                $f->error('manifest_field', 'plugin.json', self::lineOf($files['plugin.json'], 'rehearse'), ['field' => 'rehearse', 'problem' => 'each item needs exactly one of: route, event, job, schedule, tool']);
            }
            // Um passo que enviasse um formulário do site gravaria uma mensagem de verdade.
            if (Data::str($r, 'route') !== '' && !Registry::allowed(explode('?', explode(' ', Data::str($r, 'route'))[1] ?? '')[0])) {
                $f->error('manifest_field', 'plugin.json', self::lineOf($files['plugin.json'], 'rehearse'), ['field' => 'rehearse', 'problem' => '"' . Data::str($r, 'route') . '" belongs to the system. Rehearse only routes of this plugin']);
            }
        }
        foreach (Data::strings($m, 'tables') as $t) {
            if (strlen(ActivePlugin::tablePrefix($slug, $this->db->prefix(), 'x') . $t . '_ibfk_10') > 64) {
                $f->error('manifest_field', 'plugin.json', self::lineOf($files['plugin.json'], $t), ['field' => 'tables', 'problem' => "\"$t\" is too long together with the plugin name"]);
            }
        }

        return $m;
    }

    /** @param array<string, string> $files */
    private function php(string $slug, array $files, Findings $f): void
    {
        $parser = (new ParserFactory())->createForHostVersion();
        $visitor = new CodeVisitor($slug, $f);
        foreach ($files as $name => $code) {
            if (!str_ends_with($name, '.php')) {
                continue;
            }
            try {
                $ast = $parser->parse($code) ?? [];
            } catch (Error $e) {
                $f->error('php_syntax', $name, max(0, $e->getStartLine()), ['problem' => $e->getRawMessage()]);
                continue;
            }
            try {
                $visitor->file = $name;
                (new NodeTraverser(new NameResolver(), $visitor))->traverse($ast);
            } catch (Error $e) {
                $f->error('php_syntax', $name, max(0, $e->getStartLine()), ['problem' => $e->getRawMessage()]);
            }
            $visitor->finish();
        }
    }

    /**
     * @param array<string, string> $files
     * @param list<string> $tables
     */
    private function sql(array $files, array $tables, Findings $f): void
    {
        $created = [];
        $numbers = [];
        foreach ($files as $name => $sql) {
            if (preg_match('#^migrations/(\d{3})#', $name, $m) !== 1) {
                continue;
            }
            if (isset($numbers[$m[1]])) {
                $f->error('migration_number', $name, 0, ['other' => $numbers[$m[1]]]);
            }
            $numbers[$m[1]] = $name;
            foreach (Tables::statements($sql) as [$line, $s]) {
                if (preg_match('/^(CREATE\s+TABLE|ALTER\s+TABLE|DROP\s+TABLE|CREATE\s+(UNIQUE\s+|FULLTEXT\s+)?INDEX|DROP\s+INDEX|INSERT\s+(IGNORE\s+)?INTO|UPDATE|DELETE\s+FROM)\b/i', $s) !== 1) {
                    $f->error('sql_statement', $name, $line, ['text' => mb_substr(explode("\n", $s)[0], 0, 80)]);
                    continue;
                }
                $foreign = MigrationSql::foreignTable($s, $this->db->prefix());
                if ($foreign !== null) {
                    $f->error('sql_table', $name, $line, ['table' => $foreign]);
                }
                preg_match_all('/\{([^}\s]+)\}/', $s, $all);
                foreach (array_unique($all[1]) as $t) {
                    if (!in_array($t, $tables, true)) {
                        $f->error('table_undeclared', $name, $line, ['table' => $t]);
                    }
                }
                if (preg_match('/\bCONSTRAINT\s+`?\w+`?\s+FOREIGN/i', $s) === 1) {
                    $f->error('sql_constraint', $name, $line);
                }
                if (preg_match('/^(DROP\s+TABLE|DELETE\s+FROM)|\bDROP\s+(COLUMN\s+)?`?\w|\bRENAME\b|\b(MODIFY|CHANGE)\b/i', $s) === 1) {
                    $f->warning('sql_destructive', $name, $line);
                }
                if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?\{(\w+)\}/i', $s, $m) === 1) {
                    $created[$m[1]] = true;
                }
            }
        }
        foreach ($tables as $t) {
            if (!isset($created[$t])) {
                $f->error('table_never_created', 'plugin.json', self::lineOf($files['plugin.json'] ?? '', $t), ['table' => $t]);
            }
        }
    }

    /**
     * @param array<string, string> $files
     *
     * @return array<string, string> só o código que roda no servidor
     */
    public static function sources(array $files): array
    {
        return array_filter($files, static fn (string $f): bool => str_ends_with($f, '.php'), ARRAY_FILTER_USE_KEY);
    }

    /** @param array<string, string> $files */
    private function componentFiles(string $slug, array $files, Findings $f): void
    {
        foreach ($files as $name => $json) {
            if (preg_match('#^components/([a-z0-9-]+)/component\.json$#D', $name, $m) !== 1) {
                continue;
            }
            $dir = 'components/' . $m[1];
            $c = json_decode($json, true);
            if (!is_array($c)) {
                $f->error('json_syntax', $name, 0, ['problem' => json_last_error_msg()]);
                continue;
            }
            $c = Data::toMap($c);
            $schema = Data::map($c, 'schema') + ['type' => 'object'];
            $problems = $this->components->schema($schema);
            if ($problems === []) {
                $problems = $this->components->example(Data::map($c, 'example'), $schema + ['additionalProperties' => false]);
            }
            if (Data::str($c, 'label') === '' && Data::map($c, 'label') === []) {
                $problems[] = ['field' => 'label', 'problem' => 'required: the name shown to people'];
            }
            $problems = [...$problems, ...ComponentCheck::capabilities($c['capabilities'] ?? null, $files[$dir . '/template.twig'] ?? '')];
            foreach ($problems as $p) {
                $f->error('component', $name, 0, ['field' => Data::str($p, 'field'), 'problem' => Data::str($p, 'problem')]);
            }
            $untitled = $problems === [] ? ComponentCheck::untitled($schema) : [];
            if ($untitled !== []) {
                $f->warning('component_titles', $name, 0, ['fields' => implode(', ', array_slice($untitled, 0, 10))]);
            }
            if (!isset($files[$dir . '/template.twig'])) {
                $f->error('file_missing', $name, 0, ['name' => $dir . '/template.twig']);
                continue;
            }
            $unused = $problems === [] ? $this->components->unused($files[$dir . '/template.twig'], $schema, $m[1], self::sources($files)) : [];
            if ($unused !== []) {
                $f->warning('component_unused_fields', $name, 0, ['fields' => implode(', ', array_slice($unused, 0, 10))]);
            }
            foreach ($this->components->code($files[$dir . '/template.twig'], $files[$dir . '/style.css'] ?? '', Components::id($slug . '/' . $m[1]), Data::strings($c, 'capabilities')) as $p) {
                $f->error('component', $dir . '/' . (Data::str($p, 'field') === 'css' ? 'style.css' : 'template.twig'), Data::int($p, 'line'), ['field' => Data::str($p, 'field'), 'problem' => Data::str($p, 'problem')]);
            }
        }
    }

    /** @param array<string, string> $files */
    private function scripts(array $files, Findings $f): void
    {
        foreach ($files as $name => $js) {
            if (!str_ends_with($name, '.js')) {
                continue;
            }
            $lines = explode("\n", $js);
            foreach ($lines as $i => $l) {
                if (preg_match('/\beval\s*\(|new\s+Function\s*\(|\bset(?:Timeout|Interval)\s*\(\s*["\'`]/', $l) === 1) {
                    $f->error('js_eval', $name, $i + 1);
                }
                if (preg_match('/\bdocument\.write|\.setAttribute\(\s*["\'](?:on\w+|style)["\']|createElement\(\s*["\']style["\']/', $l) === 1) {
                    $f->error('js_inline', $name, $i + 1);
                }
                if (preg_match('/\bdocument\.cookie\s*=|\blocalStorage\.setItem|\bsessionStorage\.setItem/', $l) === 1) {
                    $f->warning('js_storage', $name, $i + 1);
                }
                if (str_contains($l, 'serviceWorker.register')) {
                    $f->error('js_worker', $name, $i + 1);
                }
            }
        }
    }

    /**
     * @param list<array{code: string, file: string, line: int, params: array<string, string|int>}> $list
     *
     * @return list<array<string, mixed>>
     */
    private function describe(array $list): array
    {
        $l = $this->settings->str('site.locale');

        return array_map(fn (array $x): array => array_filter(['file' => $x['file'], 'line' => $x['line'], 'code' => $x['code'], 'message' => $this->t->t('check.' . $x['code'], $x['params'], $l), 'fix' => $this->t->t('check.' . $x['code'] . '.fix', $x['params'], $l)], static fn (mixed $v): bool => $v !== 0 && $v !== ''), array_slice($list, 0, self::MAX_FINDINGS));
    }

    private static function lineOf(string $text, string $needle): int
    {
        $at = $needle === '' ? false : strpos($text, '"' . $needle . '"');

        return $at === false ? 0 : substr_count(substr($text, 0, $at), "\n") + 1;
    }
}
