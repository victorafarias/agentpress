<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Content\Changeset;
use AgentPress\Mcp\ToolError;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/** Monta uma versão nova a partir de uma anterior e das mudanças pedidas, confere e grava. */
final readonly class Writer
{
    private const SLUG = '/^(?=.{2,24}$)[a-z][a-z0-9]*(-[a-z0-9]+)*$/D';
    /** Nomes que já significam outra coisa em identificadores de blocos e permissões. */
    private const RESERVED = ['core', 'site', 'plugin', 'agentpress'];

    public function __construct(private Versions $versions, private Checker $checker, private PluginChanges $changes)
    {
    }

    /**
     * @param array<string, mixed> $in files, edits, delete e base
     *
     * @return array{version: array<string, mixed>, report: array{errors: list<array<string, mixed>>, warnings: list<array<string, mixed>>}, files: int}
     */
    public function write(string $slug, array $in, ?Changeset $c): array
    {
        if (preg_match(self::SLUG, $slug) !== 1 || in_array($slug, self::RESERVED, true)) {
            throw new ToolError('plugin_bad_slug', ['plugin' => mb_substr($slug, 0, 40)]);
        }
        $files = $this->base($slug, Data::str($in, 'base', 'latest'));
        $problems = [];
        foreach (Data::strings($in, 'delete') as $path) {
            if (!isset($files[$path])) {
                $problems[] = ['path' => $path, 'problem' => 'not in this version, so it cannot be deleted'];
            }
            unset($files[$path]);
        }
        foreach (Data::maps($in, 'files') as $f) {
            $path = Data::str($f, 'path');
            $content = Data::str($f, 'text');
            if (isset($f['base64'])) {
                $content = base64_decode((string) preg_replace('/\s+/', '', Data::str($f, 'base64')), true);
                if ($content === false) {
                    $problems[] = ['path' => $path, 'problem' => 'base64 could not be decoded'];
                    continue;
                }
            }
            $files[$path] = self::opened($path, $content);
        }
        foreach (Data::maps($in, 'edits') as $e) {
            $path = Data::str($e, 'path');
            $find = str_replace("\r\n", "\n", Data::str($e, 'find'));
            $n = isset($files[$path]) && $find !== '' ? substr_count($files[$path], $find) : 0;
            if (!isset($files[$path])) {
                $problems[] = ['path' => $path, 'problem' => 'there is no such file in this version. Send it complete in "files"'];
            } elseif ($n === 0) {
                $problems[] = ['path' => $path, 'problem' => 'text of "find" not found: ' . mb_strcut($find, 0, 120)];
            } elseif ($n > 1 && !Data::bool($e, 'all')) {
                $problems[] = ['path' => $path, 'problem' => "text of \"find\" appears $n times. Include more of the surrounding lines, or send all: true"];
            } else {
                $files[$path] = str_replace($find, str_replace("\r\n", "\n", Data::str($e, 'replace')), $files[$path]);
            }
        }
        array_push($problems, ...self::acceptable($files));
        if ($problems !== []) {
            throw new ToolError('plugin_bad_files', ['plugin' => $slug, 'n' => count($problems)], ['problems' => array_slice($problems, 0, 30)]);
        }

        return $this->save($slug, $files, $c);
    }

    /**
     * Versão enviada inteira em um .zip, com os arquivos na raiz ou em uma única pasta.
     *
     * @return array{version: array<string, mixed>, report: array{errors: list<array<string, mixed>>, warnings: list<array<string, mixed>>}, files: int}
     */
    public function zip(string $slug, string $file, ?Changeset $c): array
    {
        $z = new \ZipArchive();
        if ($z->open($file, \ZipArchive::RDONLY) !== true) {
            throw new ToolError('plugin_bad_files', ['plugin' => $slug, 'n' => 1], ['problems' => [['path' => '', 'problem' => 'the file is not a .zip']]]);
        }
        $files = [];
        $total = 0;
        $problems = [];
        try {
            $names = [];
            for ($i = 0; $i < min($z->numFiles, 2000); ++$i) {
                $s = $z->statIndex($i);
                // Pastas e o que os sistemas de arquivos deixam para trás.
                if ($s !== false && !str_ends_with($s['name'], '/') && preg_match('#(^|/)(\.DS_Store|Thumbs\.db|\.git/.*|__MACOSX/.*)$#D', $s['name']) !== 1) {
                    $names[$i] = $s;
                }
            }
            $tops = array_unique(array_map(static fn (array $s): string => explode('/', $s['name'])[0], $names));
            $root = count($tops) === 1 && !in_array('plugin.json', array_column($names, 'name'), true) ? $tops[array_key_first($tops)] . '/' : '';
            foreach ($names as $i => $s) {
                $path = substr($s['name'], strlen($root));
                $total += $s['size'];
                if ($s['size'] > Checker::MAX_FILE || $total > Checker::MAX_TOTAL || count($files) > Checker::MAX_FILES) {
                    // Antes de abrir: um .zip pequeno pode conter um arquivo enorme.
                    $problems[] = ['path' => $path, 'problem' => 'over the size limit'];
                    break;
                }
                $content = $z->getFromIndex($i, Checker::MAX_FILE + 1);
                $files[$path] = self::opened($path, $content === false ? '' : $content);
            }
        } finally {
            $z->close();
        }
        array_push($problems, ...self::acceptable($files));
        if ($problems !== []) {
            throw new ToolError('plugin_bad_files', ['plugin' => $slug, 'n' => count($problems)], ['problems' => array_slice($problems, 0, 30)]);
        }

        return $this->save($slug, $files, $c);
    }

    /**
     * @param array<string, string> $files
     *
     * @return array{version: array<string, mixed>, report: array{errors: list<array<string, mixed>>, warnings: list<array<string, mixed>>}, files: int}
     */
    private function save(string $slug, array $files, ?Changeset $c): array
    {
        $report = $this->checker->check($slug, $files);
        $v = $this->versions->create($slug, $files, Json::map($files['plugin.json'] ?? ''), $report, $c?->id);
        if ($c !== null) {
            $this->changes->stage($c, Data::int($v, 'plugin_id'), Data::int($v, 'id'));
        }

        return ['version' => $v, 'report' => $report, 'files' => count($files)];
    }

    /** @return array<string, string> */
    private function base(string $slug, string $which): array
    {
        if ($which === 'none') {
            return [];
        }
        $v = $this->versions->find($slug, $which);
        if ($v === null) {
            return $which === 'latest' ? [] : throw new ToolError('plugin_version_not_found', ['plugin' => $slug, 'version' => $which]);
        }
        $a = $this->versions->active($v);
        $altered = $this->versions->altered($a->dir, $a->files, $a->treeHash, true);
        if ($altered !== null) {
            // Partir de um arquivo trocado no disco levaria a troca para dentro de uma versão aprovada.
            throw new ToolError('plugin_altered', ['plugin' => $slug, 'version' => $a->version, 'file' => $altered]);
        }

        return $this->versions->contents($v);
    }

    /**
     * Firewalls de hospedagem recusam envios com a marca de abertura do PHP. Ela pode vir ou não;
     * quando falta, entra na mesma linha, para os números de linha continuarem valendo.
     */
    private static function opened(string $path, string $content): string
    {
        $content = str_replace("\r\n", "\n", $content);

        return str_ends_with($path, '.php') && !str_starts_with(ltrim($content), '<?') ? '<?php ' . $content : $content;
    }

    /** O contrário de opened(), para a leitura também passar pelos firewalls. */
    public static function closed(string $path, string $content): string
    {
        return str_ends_with($path, '.php') ? (string) preg_replace('/^<\?php[ \t]?/', '', $content) : $content;
    }

    /**
     * @param array<string, string> $files
     *
     * @return list<array{path: string, problem: string}>
     */
    private static function acceptable(array $files): array
    {
        $out = [];
        $lower = [];
        foreach ($files as $path => $content) {
            if (preg_match(Checker::PATHS, $path) !== 1) {
                $out[] = ['path' => mb_strcut($path, 0, 160), 'problem' => 'not a place plugins can write to. Use plugin.json, plugin.php, src/Name.php, components/<name>/{component.json,template.twig,style.css}, migrations/001_name.sql or assets/name.js'];
            } elseif (isset($lower[strtolower($path)])) {
                $out[] = ['path' => $path, 'problem' => 'same name as ' . $lower[strtolower($path)] . ' except for upper and lower case'];
            }
            $lower[strtolower($path)] = $path;
            if (strlen($content) > Checker::MAX_FILE) {
                $out[] = ['path' => $path, 'problem' => 'over ' . Checker::MAX_FILE . ' bytes'];
            }
            if (preg_match('/\.(php|json|twig|css|sql|js|md|svg)$/D', $path) === 1 && !mb_check_encoding($content, 'UTF-8')) {
                $out[] = ['path' => $path, 'problem' => 'text must be UTF-8'];
            }
        }
        if ($files === []) {
            $out[] = ['path' => '', 'problem' => 'no files'];
        }
        if (count($files) > Checker::MAX_FILES || array_sum(array_map(strlen(...), $files)) > Checker::MAX_TOTAL) {
            $out[] = ['path' => '', 'problem' => 'a version can have at most ' . Checker::MAX_FILES . ' files and ' . Checker::MAX_TOTAL . ' bytes'];
        }

        return $out;
    }
}
