<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\I18n\Translator;
use AgentPress\Kernel\Version;
use AgentPress\Support\Data;

/** O guia plugin-api: assinaturas lidas do código, explicações dos textos api.*. */
final readonly class Reference
{
    private const SECTIONS = [
        'start' => ['Plugin', 'Registry'],
        'site' => ['Site', 'Database', 'Settings', 'Http', 'HttpResponse', 'Mail', 'Jobs', 'Goals', 'Content', 'Files', 'Log'],
        'web' => ['Request', 'Response'],
        'tools' => ['Tool'],
        'events' => ['Events'],
        'errors' => ['PluginError', 'DatabaseError'],
    ];
    /** Como cada classe aparece no código de quem escreve o plugin. */
    private const AS = ['Plugin' => '', 'Registry' => '$r->', 'Site' => '$site->', 'Database' => '$site->db->', 'HttpResponse' => '$answer->', 'Request' => '$request->', 'Response' => '$response->', 'PluginError' => '$e->', 'DatabaseError' => '$e->', 'Tool' => '$tool->'];

    public function __construct(private Translator $t)
    {
    }

    public function markdown(string $locale): string
    {
        $text = fn (string $k): string => $this->t->t('api.' . $k, [], $locale);
        $out = ['# ' . $this->t->t('api.title', ['version' => Version::PLUGIN_API], $locale), $text('summary'), $text('intro'), "```json plugin_list\n{}\n```"];
        $classes = Contract::describe()['classes'];
        foreach (self::SECTIONS as $section => $names) {
            $out[] = '## ' . $text('section.' . $section);
            foreach ($names as $name) {
                $lines = [];
                foreach ($classes[$name] ?? [] as $member => $d) {
                    $key = $name . '.' . ($member === '__construct()' ? 'new' : trim($member, '$()'));
                    $line = self::signature($name, $member, Data::toMap($d));
                    if ($line !== null) {
                        $lines[] = "- `$line`: " . $text($key);
                    }
                }
                $out[] = "### $name\n\n" . $text($name);
                $out[] = implode("\n", $lines);
            }
        }
        $rows = [];
        self::fields(Manifest::schema(), '', $rows);
        $table = ['| ' . $text('table.field') . ' | ' . $text('table.type') . ' | ' . $text('table.use') . ' |', '| --- | --- | --- |'];
        foreach ($rows as [$path, $schema, $required]) {
            $table[] = "| `$path` | " . $this->type($schema, $text) . ($required ? ', ' . $text('required') : '') . ' | ' . $text('manifest.' . str_replace('[]', '', $path)) . ' |';
        }
        $out[] = '## ' . $text('section.manifest');
        $out[] = implode("\n", $table);
        $out[] = '## ' . $text('section.limits');
        $s = Host::SECONDS;
        $limits = $this->t->t('api.limits', ['route' => $s['route'], 'component' => $s['component'], 'tool' => $s['tool'], 'job' => $s['job'], 'files' => Checker::MAX_FILES, 'total' => intdiv(Checker::MAX_TOTAL, 1_000_000)], $locale);
        $out[] = '- ' . str_replace("\n", "\n- ", $limits);

        return implode("\n\n", array_filter($out, static fn (string $x): bool => $x !== '')) . "\n";
    }

    /** @param array<string, mixed> $d */
    private static function signature(string $class, string $member, array $d): ?string
    {
        if (array_key_exists('constant', $d)) {
            return is_string($d['constant']) ? "$class::$member (" . $d['constant'] . ')' : null;
        }
        if (str_starts_with($member, '$')) {
            if ($class === 'Tool') {
                return null;
            }

            return (self::AS[$class] ?? '') . substr($member, 1) . ': ' . self::short(Data::str($d, 'type'));
        }
        $args = [];
        foreach (Data::maps($d, 'params') as $p) {
            $args[] = self::short(Data::str($p, 'type')) . ' $' . Data::str($p, 'name') . (array_key_exists('default', $p) ? ' = ' . self::value($p['default']) : '');
        }
        $args = '(' . implode(', ', $args) . ')';
        if ($member === '__construct()') {
            return "new $class$args";
        }
        $as = Data::bool($d, 'static') ? "$class::" : (self::AS[$class] ?? '$site->' . lcfirst($class) . '->');

        return $as . substr($member, 0, -2) . $args . ': ' . self::short(Data::str($d, 'returns'));
    }

    private static function short(string $type): string
    {
        return str_replace('AgentPress\\Plugin\\', '', $type);
    }

    private static function value(mixed $v): string
    {
        return match (true) {
            $v === [] => '[]',
            is_string($v) => "'" . $v . "'",
            default => strtolower(var_export($v, true)),
        };
    }

    /**
     * @param array<string, mixed> $schema
     * @param list<array{string, array<string, mixed>, bool}> $rows
     */
    private static function fields(array $schema, string $at, array &$rows): void
    {
        foreach (Data::map($schema, 'properties') as $name => $p) {
            $p = Data::toMap($p);
            $rows[] = [$at . $name, $p, in_array($name, Data::strings($schema, 'required'), true)];
            self::fields($p, $at . $name . '.', $rows);
            self::fields(Data::map($p, 'items'), $at . $name . '[].', $rows);
        }
    }

    /**
     * @param array<string, mixed> $s
     * @param \Closure(string): string $text
     */
    private function type(array $s, \Closure $text): string
    {
        $enum = Data::strings($s, 'enum');
        if ($enum !== []) {
            return '`' . implode('`, `', $enum) . '`';
        }
        $type = Data::str($s, 'type', 'any');
        if ($type === 'array') {
            $max = Data::int($s, 'maxItems');

            return $text('list_of') . ' ' . Data::str($s, 'items.type') . ($max > 0 ? ', ' . $text('up_to') . ' ' . $max : '');
        }

        return $type;
    }
}
