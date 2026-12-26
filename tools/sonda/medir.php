<?php

// Medição do AgentPress em uma hospedagem de verdade: o painel com 100 mil páginas vistas no mês, a página em cache, a leitura
// por agente e a memória. Envie este arquivo para a pasta pública de um site instalado, entre no painel como proprietário e
// abra https://seudominio/agentpress-medir.php. Com linha de comando: php agentpress-medir.php [páginas vistas por mês].
// Para só apagar o que uma medição interrompida deixou: php agentpress-medir.php limpar
//
// Os números de exemplo vão para uma segunda instalação, com outro prefixo no mesmo banco e outra pasta, apagada no fim.
// O site de verdade só é lido. O relatório não traz o domínio, os caminhos nem senhas.
//
// Por segurança, só o proprietário o usa, e ele para de funcionar 24 horas depois do envio. Apague-o quando terminar.

declare(strict_types=1);

use AgentPress\Agents\Agents;
use AgentPress\Analytics\Days;
use AgentPress\Analytics\PagePaths;
use AgentPress\Analytics\Reports;
use AgentPress\Analytics\Summaries;
use AgentPress\Audit\Actor;
use AgentPress\Database\Db;
use AgentPress\Installer\Setup;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Users\Sessions;
use AgentPress\Users\Users;

if (!class_exists('AgentPressMedida', false)) {
    final class AgentPressMedida
    {
        /** Dois períodos de 30 dias: o painel compara com o anterior. */
        public const DAYS = 60;
        /** Milissegundos e megabytes. As três últimas vêm de docs/plano-de-concepcao.md. */
        public const GOALS = ['painel' => 500, 'refazendo' => 1500, 'pagina' => 100, 'leitura' => 500, 'memoria' => 64];
        private const SCREENS = ['/painel' => 'Visão geral', '/painel/audiencia' => 'Audiência', '/painel/velocidade' => 'Velocidade', '/painel/conta' => 'Conta (base de comparação)'];

        /** Cada parte da medição, na ordem. Uma que falha não leva as outras junto. */
        private const PARTS = ['servidor', 'dados', 'tela 0', 'tela 1', 'tela 2', 'tela 3', 'pagina', 'leitura'];

        private readonly string $dir;

        /** A única conexão com o banco, usada por todos os sistemas que a medição abre. */
        private ?object $connection = null;

        /** @var list<int> segundos entre as tentativas de conexão; 0 é a última */
        private array $waits = [1, 4, 10, 0];

        /** Milissegundos para abrir a conexão. Um acesso de verdade sempre os gasta. */
        private float $connecting = 0;

        /** Lido aqui porque quem usa a medição pelo navegador aumenta o limite depois. */
        private readonly int $limit;

        public function __construct(private readonly Paths $site)
        {
            $this->dir = $site->storage('medida');
            $this->limit = (int) ini_get('max_execution_time');
        }

        /** O sistema de verdade, já com a conexão da medição. */
        public function site(): Kernel
        {
            return $this->share(new Kernel($this->site));
        }

        /** @return array<string, mixed> */
        public function state(): array
        {
            return Json::map(@file_get_contents($this->dir . '/estado.json') ?: '');
        }

        public function start(int $views): void
        {
            $config = Config::load($this->site->config()) ?? throw new RuntimeException('Site não instalado.');
            // Aberta antes de criar qualquer coisa: se o banco passar a recusar, ainda dá para apagar.
            $this->connection();
            // Anotado antes de criar qualquer coisa: se parar no meio, dá para saber o que apagar.
            $this->save(['prefixo' => 'apm' . bin2hex(random_bytes(3)) . '_', 'visitas' => max(1000, $views), 'fase' => 'instalar', 'i' => 0, 'url' => $config->url()]);
        }

        /** Trabalha por alguns segundos e devolve de 0 a 100. */
        public function step(float $seconds): int
        {
            $lock = fopen($this->dir . '/trava', 'c');
            if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
                return $this->progress();
            }
            $end = microtime(true) + $seconds;
            do {
                $s = $this->state();
                $i = Data::int($s, 'i');
                $s = match (Data::str($s, 'fase')) {
                    'instalar' => ['fase' => 'encher'] + $this->install($s),
                    'encher' => ($i + 1 < self::DAYS ? ['i' => $i + 1] : ['fase' => 'resumir', 'i' => 0]) + $this->fillDay($s, $i),
                    'resumir' => ($i + 1 < self::DAYS ? ['i' => $i + 1] : ['fase' => 'medir', 'i' => 0]) + $this->sumDay($s, $i),
                    'medir' => ($i + 1 < count(self::PARTS) ? ['i' => $i + 1] : ['fase' => 'limpar', 'i' => 0]) + $this->measure($s, self::PARTS[$i]),
                    'limpar' => $this->clean($s),
                    default => $s,
                };
                $this->save($s);
                // Uma parte medida por vez: no navegador, cada uma fica em uma requisição.
            } while (!in_array($s['fase'] ?? 'pronto', ['pronto', 'medir'], true) && microtime(true) < $end);
            flock($lock, LOCK_UN);

            return $this->progress();
        }

        public function progress(): int
        {
            $s = $this->state();
            $i = Data::int($s, 'i');

            return match (Data::str($s, 'fase')) {
                'instalar' => 0, 'encher' => 5 + intdiv(55 * $i, self::DAYS), 'resumir' => 60 + intdiv(30 * $i, self::DAYS), 'medir' => 90 + $i, 'limpar' => 98, default => 100,
            };
        }

        /** Desiste e apaga o que foi criado. Se não der, a exceção diz o que sobrou, e chamar de novo tenta outra vez. */
        public function cancel(): void
        {
            $s = $this->state();
            if (Data::str($s, 'prefixo') !== '') {
                $prefix = self::prefix($s);
                try {
                    $this->clean($s);
                } catch (Throwable) {
                    // A conexão pode ter caído no meio. Tenta com uma nova antes de desistir.
                    $this->connection = null;
                    try {
                        $this->clean($s);
                    } catch (Throwable $e) {
                        throw new RuntimeException("Não deu para apagar o que a medição criou: as tabelas do banco que começam por $prefix e a pasta storage/medida, dentro da pasta de dados. O site não mudou. "
                            . 'Espere alguns minutos e abra este arquivo de novo no navegador para apagar, ou rode: php ' . basename(__FILE__) . ' limpar', 0, $e);
                    }
                }
            }
            @unlink($this->dir . '/estado.json');
        }

        /** @param array<string, mixed> $s */
        private static function prefix(array $s): string
        {
            $prefix = Data::str($s, 'prefixo');
            if (preg_match('/^apm[0-9a-f]{6}_$/D', $prefix) !== 1) {
                throw new RuntimeException('Prefixo inesperado: nada foi apagado.');
            }

            return $prefix;
        }

        /** Enche um dia com sessões, páginas vistas e medidas de velocidade. O resultado é sempre o mesmo para o mesmo dia. */
        public static function fill(Db $db, Days $days, PagePaths $known, int $views, int $i): void
        {
            $paths = [];
            foreach ($db->column('SELECT path FROM {entries} WHERE path IS NOT NULL ORDER BY path LIMIT 7') as $p) {
                $paths[] = $known->known(Data::toStr($p));
            }
            $paths = array_values(array_filter($paths, is_int(...)));
            $n = count($paths) - 1;
            mt_srand(3 + $i);
            $d = Days::add($days->today(), $i + 1 - self::DAYS);
            // Três páginas por sessão.
            $perDay = (int) ceil($views / 30 / 3);
            $sources = [['google', 'organic'], ['direct', 'none'], ['instagram', 'social'], ['guiadaserra.example', 'referral'], ['boletim', 'email']];
            $start = strtotime($days->start($d) . ' UTC');
            $s = $e = $v = [];
            for ($k = 0; $k < $perDay; ++$k) {
                $id = random_bytes(16);
                $at = $start + mt_rand(0, 80_000);
                [$source, $medium] = $sources[mt_rand(0, 4)];
                array_push($s, $id, substr(hash('sha256', (string) mt_rand(1, $perDay * 30), true), 0, 16), mt_rand(0, 1), gmdate('Y-m-d H:i:s', $at), gmdate('Y-m-d H:i:s', $at + 90), $paths[mt_rand(0, $n)], $paths[0], $source, $medium, mt_rand(0, 1) === 1 ? 'mobile' : 'desktop', 'Chrome', 'Android', 3, mt_rand(0, 90_000));
                for ($p = 0; $p < 3; ++$p) {
                    array_push($e, $id, gmdate('Y-m-d H:i:s', $at + $p * 30), 'pageview', $paths[mt_rand(0, $n)], 20_000);
                }
            }
            foreach ($paths as $p) {
                foreach (['lcp' => 160, 'inp' => 100, 'cls' => 120, 'ttfb' => 110] as $m => $mid) {
                    foreach (range(-8, 8) as $b) {
                        array_push($v, $d, $p, 'mobile', $m, $mid + $b, mt_rand(1, 20));
                    }
                }
            }
            foreach ([
                ['an_sessions (id, visitor_id, is_new, started_at, last_seen_at, entry_path_id, exit_path_id, source, medium, device, browser, os, pageviews, engaged_ms)', 14, $s],
                ['an_events (session_id, occurred_at, kind, path_id, engaged_ms)', 5, $e],
                ['an_vitals_daily (day, path_id, device, metric, bucket, samples)', 6, $v],
            ] as [$into, $columns, $values]) {
                [$table, $names] = explode(' ', $into, 2);
                $row = '(' . implode(',', array_fill(0, $columns, '?')) . ')';
                foreach (array_chunk($values, $columns * 500) as $c) {
                    $db->exec('INSERT INTO {' . $table . '} ' . $names . ' VALUES ' . implode(',', array_fill(0, intdiv(count($c), $columns), $row)), $c);
                }
            }
        }

        /**
         * Abre uma tela do painel como o proprietário, no próprio processo: conta o servidor, e não a rede. O tempo de abrir a
         * conexão com o banco é somado, porque aqui ela é uma só e em um acesso de verdade cada tela abre a sua.
         *
         * @return array<string, mixed>
         */
        public function screen(Paths $paths, string $url, int $which): array
        {
            $path = array_keys(self::SCREENS)[$which];
            $request = self::vendor('Symfony\Component\HttpFoundation\Request');
            $response = self::vendor('Symfony\Component\HttpFoundation\Response');
            $r = new $response();
            $this->with($paths, static fn (Kernel $k) => Kernel::service($k->container(), Sessions::class)->open('panel', Kernel::service($k->container(), Users::class)->owner()->id ?? 0, [], $request::create($url . '/painel'), $r));
            $cookies = [];
            foreach ($r->headers->getCookies() as $k) {
                $cookies[$k->getName()] = $k->getValue();
            }
            $open = fn (): float => $this->connecting + $this->with($paths, static function (Kernel $k) use ($path, $url, $request, $cookies): float {
                $t = microtime(true);
                $r = $k->handle($request::create($url . $path, 'GET', [], $cookies, [], ['HTTP_SEC_FETCH_DEST' => 'document', 'HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_SITE' => 'same-origin']));
                $ms = (microtime(true) - $t) * 1000;
                if ($r->getStatusCode() !== 200) {
                    throw new RuntimeException($path . ' respondeu ' . $r->getStatusCode());
                }

                return $ms;
            });
            $ms = [];
            $peak = 0;
            for ($i = 0; $i < 12; ++$i) {
                memory_reset_peak_usage();
                $ms[] = $open();
                $peak = max($peak, memory_get_peak_usage(true));
            }
            $this->with($paths, static fn (Kernel $k) => Kernel::service($k->container(), Db::class)->exec("DELETE FROM {settings} WHERE name = '_an_fresh'"));
            $cold = $open();
            sort($ms);

            return ['tela' => self::SCREENS[$path], 'mediana_ms' => (int) round($ms[6]), 'pior_ms' => (int) round($ms[11]), 'refazendo_o_dia_ms' => (int) round($cold), 'pico_mb' => round($peak / 1_048_576, 1), 'ok' => $ms[6] <= self::GOALS['painel'] && $cold <= self::GOALS['refazendo']];
        }

        /** Quantas telas há para medir. */
        public static function screenCount(): int
        {
            return count(self::SCREENS);
        }

        /**
         * @param array<string, mixed> $s
         *
         * @return array<string, mixed>
         */
        private function install(array $s): array
        {
            $site = Config::load($this->site->config()) ?? throw new RuntimeException('Site não instalado.');
            $db = $site->database();
            $values = Setup::config($site->url(), ['host' => $db['host'], 'port' => $db['port'], 'name' => $db['name'], 'user' => $db['user'], 'prefix' => Data::str($s, 'prefixo')], $db['password']);
            if (is_array($values['banco'])) {
                $values['banco']['socket'] = $db['socket'];
            }
            $paths = $this->copy();
            @mkdir($paths->media(), 0o755, true);
            [$c] = Setup::run($paths, $values, [
                'locale' => 'pt-BR', 'site' => ['name' => 'Medição', 'locale' => 'pt-BR', 'timezone' => 'America/Sao_Paulo', 'starter' => 'serra'],
                'account' => ['name' => 'Medição', 'email' => 'medicao@example.com'], 'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                'privacy' => ['controller' => 'Medição', 'contact' => 'medicao@example.com', 'consent' => true],
            ]);
            Config::write($paths->config(), $values);
            Kernel::service($c, Db::class)->conn()->close();
            unset($c);
            gc_collect_cycles();

            return $s;
        }

        /**
         * @param array<string, mixed> $s
         *
         * @return array<string, mixed>
         */
        private function fillDay(array $s, int $i): array
        {
            $this->with($this->copy(), static function (Kernel $k) use ($s, $i): void {
                $c = $k->container();
                self::fill(Kernel::service($c, Db::class), Kernel::service($c, Days::class), Kernel::service($c, PagePaths::class), Data::int($s, 'visitas'), $i);
            });

            return $s;
        }

        /**
         * @param array<string, mixed> $s
         *
         * @return array<string, mixed>
         */
        private function sumDay(array $s, int $i): array
        {
            $ms = $this->with($this->copy(), static function (Kernel $k) use ($i): float {
                $c = $k->container();
                $t = microtime(true);
                Kernel::service($c, Summaries::class)->recompute(Days::add(Kernel::service($c, Days::class)->today(), $i + 1 - self::DAYS));

                return (microtime(true) - $t) * 1000;
            });

            return ['resumo_ms' => Data::int($s, 'resumo_ms') + (int) $ms] + $s;
        }

        /**
         * @param array<string, mixed> $s
         *
         * @return array<string, mixed>
         */
        private function measure(array $s, string $part): array
        {
            $copy = $this->copy();
            $url = Data::str($s, 'url');
            try {
                $this->connection();
                $done = match ($part) {
                    'servidor' => $this->server(),
                    'dados' => $this->with($copy, static function (Kernel $k): array {
                        $today = Kernel::service($k->container(), Days::class)->today();
                        $o = Kernel::service($k->container(), Reports::class)->overview(Days::add($today, -29), $today);

                        return ['paginas_vistas_em_30_dias' => $o['pageviews'], 'sessoes_em_30_dias' => $o['sessions']];
                    }) + ['resumir_um_dia_ms' => intdiv(Data::int($s, 'resumo_ms'), self::DAYS)],
                    'pagina' => $this->cachedPage($url),
                    'leitura' => $this->agentReads($copy, $url),
                    default => $this->screen($copy, $url, (int) substr($part, 5)),
                };
            } catch (Throwable $e) {
                // O que já foi medido vale. O relatório diz o que faltou e por quê.
                if (!$this->alive()) {
                    $this->connection = null;
                }
                $done = ['ok' => false, 'erro' => mb_substr(AgentPress\Log\Redactor::text($e->getMessage()), 0, 300)];
            }
            $parts = [$part => $done] + Data::map($s, 'partes');

            return ['partes' => $parts, 'relatorio' => $this->report($parts)] + $s;
        }

        /**
         * @param array<string, mixed> $parts
         *
         * @return array<string, mixed>
         */
        private function report(array $parts): array
        {
            $screens = $missing = [];
            foreach (self::PARTS as $i => $name) {
                $p = Data::map($parts, $name);
                if (str_starts_with($name, 'tela ')) {
                    $label = array_values(self::SCREENS)[$i - 2];
                    $p === [] || $screens[] = ['tela' => $label] + $p;
                    $name = $label;
                }
                if ($p === [] || isset($p['erro'])) {
                    $missing[] = $name;
                }
            }
            $peak = max([0, ...array_map(static fn (array $t): float => (float) ($t['pico_mb'] ?? 0), $screens)]);
            $memory = ['pico_mb' => $peak, 'meta_mb' => self::GOALS['memoria'], 'ok' => $peak > 0 && $peak <= self::GOALS['memoria']];
            $page = Data::map($parts, 'pagina');
            $read = Data::map($parts, 'leitura');

            return ['medida' => 2, 'quando' => gmdate('Y-m-d\TH:i:s\Z'), 'agentpress' => Version::CURRENT] + Data::map($parts, 'servidor') + [
                'conexao_ms' => round($this->connecting, 1),
                'como_ler' => 'A medição usa uma conexão com o banco só, porque há hospedagem que recusa muitas seguidas. Um acesso de verdade abre a sua: os tempos do painel e da leitura por agente já somam conexao_ms.',
                'dados' => Data::map($parts, 'dados'),
                'painel' => ['meta_ms' => self::GOALS['painel'], 'meta_refazendo_ms' => self::GOALS['refazendo'], 'telas' => $screens],
                'pagina_em_cache' => $page, 'leitura_por_agente' => $read, 'memoria' => $memory,
                'faltou' => $missing,
                'aprovado' => $missing === [] && !in_array(false, [...array_column($screens, 'ok'), $page['ok'] ?? null, $read['ok'] ?? null, $memory['ok']], true),
            ];
        }

        /** @return array<string, mixed> */
        private function server(): array
        {
            [$version, $cron] = $this->with($this->site, static fn (Kernel $k): array => [
                Data::toStr(Kernel::service($k->container(), Db::class)->value('SELECT VERSION()')), Data::toStr(Kernel::service($k->container(), Settings::class)->internal('cron_last')),
            ]);
            $software = is_string($_SERVER['SERVER_SOFTWARE'] ?? null) ? $_SERVER['SERVER_SOFTWARE'] : '';
            $cache = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
            $use = is_array($cache) ? Data::map(Data::toMap($cache), 'opcache_statistics') : [];

            return [
                'php' => ['versao' => PHP_VERSION, 'modo' => PHP_SAPI, 'memoria' => ini_get('memory_limit'), 'segundos' => $this->limit],
                'servidor' => $software === '' ? 'desconhecido' : preg_replace('/[^\w .\/()-]/', '', $software),
                'banco' => $version,
                'cdn' => match (true) {
                    isset($_SERVER['HTTP_CF_RAY']) => 'cloudflare', isset($_SERVER['HTTP_X_HCDN_REQUEST_ID']) => 'hostinger', isset($_SERVER['HTTP_CDN_LOOP']) => 'cdn', default => null,
                },
                'opcache' => ['limite_de_arquivos' => (int) ini_get('opcache.max_accelerated_files'), 'memoria_mb' => (int) ini_get('opcache.memory_consumption'), 'arquivos_em_uso' => $use === [] ? null : Data::int($use, 'num_cached_scripts'), 'maximo_real' => $use === [] ? null : Data::int($use, 'max_cached_keys'), 'cheio' => is_array($cache) ? ($cache['cache_full'] ?? null) : null],
                'agendador_na_ultima_hora' => $cron > Clock::sql('-1 hour'),
            ];
        }

        /**
         * A página inicial do site de verdade, pedida pelo próprio servidor. Desconta a conexão.
         *
         * @return array<string, mixed>
         */
        private function cachedPage(string $url): array
        {
            $ms = [];
            $cached = false;
            for ($i = 0; $i < 12 && function_exists('curl_init'); ++$i) {
                $h = curl_init($url . '/');
                if ($h === false) {
                    break;
                }
                curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_HEADER => true, CURLOPT_USERAGENT => 'AgentPress-Medida']);
                $inside = getenv('AGENTPRESS_LOOPBACK');
                if (is_string($inside) && $inside !== '') {
                    curl_setopt($h, CURLOPT_CONNECT_TO, [parse_url($url, PHP_URL_HOST) . ':' . (parse_url($url, PHP_URL_PORT) ?? 80) . ':' . $inside]);
                }
                $body = curl_exec($h);
                if (curl_getinfo($h, CURLINFO_RESPONSE_CODE) !== 200) {
                    continue;
                }
                // As duas primeiras podem ser as que montam a página.
                if ($i > 1) {
                    $cached = stripos((string) $body, 'x-agentpress-cache: sim') !== false;
                    $ms[] = (curl_getinfo($h, CURLINFO_STARTTRANSFER_TIME) - curl_getinfo($h, CURLINFO_PRETRANSFER_TIME)) * 1000;
                }
            }
            sort($ms);
            $median = $ms === [] ? null : (int) round($ms[intdiv(count($ms), 2)]);

            // Sem conseguir pedir a página a si mesmo, não há medida: nem aprova nem reprova.
            return ['mediana_ms' => $median, 'veio_do_cache' => $median === null ? null : $cached, 'meta_ms' => self::GOALS['pagina'], 'ok' => $median === null ? null : $cached && $median <= self::GOALS['pagina']];
        }

        /**
         * Leituras pelo endereço dos agentes, com token, validação e auditoria.
         *
         * @return array<string, mixed>
         */
        private function agentReads(Paths $copy, string $url): array
        {
            [$token, $today] = $this->with($copy, static function (Kernel $k): array {
                $c = $k->container();
                $owner = Kernel::service($c, Users::class)->owner() ?? throw new RuntimeException('Medição sem proprietário.');
                $agents = Kernel::service($c, Agents::class);
                $a = $agents->create('Medição', $owner, Actor::user($owner->id));

                return [$agents->issue('personal', $a['id'], ['content:read', 'analytics:read'], '+1 hour')[0], Kernel::service($c, Days::class)->today()];
            });
            $request = self::vendor('Symfony\Component\HttpFoundation\Request');
            $ms = [];
            $connecting = $this->connecting;
            for ($i = 0; $i < 40; ++$i) {
                [$tool, $args] = [['site_overview', new stdClass()], ['content_search', ['type' => 'page']], ['analytics_query', ['report' => 'pages', 'from' => Days::add($today, -29), 'to' => $today]]][$i % 3];
                $ms[] = $connecting + $this->with($copy, static function (Kernel $k) use ($request, $url, $token, $i, $tool, $args): float {
                    $t = microtime(true);
                    $r = $k->handle($request::create($url . '/mcp', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'HTTP_MCP_PROTOCOL_VERSION' => '2025-11-25'], (string) json_encode(['jsonrpc' => '2.0', 'id' => $i + 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]])));
                    $took = (microtime(true) - $t) * 1000;
                    $body = Json::map((string) $r->getContent());
                    if ($r->getStatusCode() !== 200 || Data::map($body, 'result') === [] || Data::bool($body, 'result.isError')) {
                        throw new RuntimeException($tool . ' respondeu ' . $r->getStatusCode() . ': ' . mb_substr((string) $r->getContent(), 0, 300));
                    }

                    return $took;
                });
            }
            sort($ms);

            return ['chamadas' => 40, 'mediana_ms' => (int) round($ms[20]), 'percentil_95_ms' => (int) round($ms[37]), 'meta_ms' => self::GOALS['leitura'], 'ok' => $ms[37] <= self::GOALS['leitura']];
        }

        /**
         * @param array<string, mixed> $s
         *
         * @return array<string, mixed>
         */
        private function clean(array $s): array
        {
            $prefix = self::prefix($s);
            $db = Kernel::service($this->site()->container(), Db::class);
            $tables = array_map(static fn (mixed $t): string => '`' . Data::toStr($t) . '`', $db->column('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ?', [str_replace('_', '\_', $prefix) . '%']));
            if ($tables !== []) {
                // O MariaDB recusa apagar uma tabela citada por outra, mesmo quando as duas vão no mesmo comando.
                $db->exec('SET FOREIGN_KEY_CHECKS = 0');
                try {
                    $db->exec('DROP TABLE IF EXISTS ' . implode(', ', $tables));
                } finally {
                    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
                }
            }
            self::remove($this->dir . '/site');

            return ['fase' => 'pronto', 'relatorio' => Data::map($s, 'relatorio')];
        }

        /**
         * Abre a conexão na primeira vez e devolve sempre a mesma. Há hospedagem que recusa muitas aberturas seguidas, mesmo com
         * as anteriores fechadas: se recusar, espera um pouco e tenta de novo.
         */
        private function connection(): object
        {
            foreach ($this->waits as $wait) {
                try {
                    if ($this->connection === null) {
                        $db = Kernel::service((new Kernel($this->site))->container(), Db::class);
                        $t = microtime(true);
                        $this->connection = $db->conn();
                        $this->connecting = (microtime(true) - $t) * 1000;
                    }

                    return $this->connection;
                } catch (Throwable $e) {
                    if ($wait === 0) {
                        // Já esperou o bastante uma vez: daqui em diante, uma tentativa só.
                        $this->waits = [0];
                        throw $e;
                    }
                    sleep($wait);
                }
            }
            throw new LogicException('Sem conexão.');
        }

        private function alive(): bool
        {
            try {
                return $this->connection !== null && Kernel::service($this->site()->container(), Db::class)->value('SELECT 1') !== null;
            } catch (Throwable) {
                return false;
            }
        }

        private function share(Kernel $kernel): Kernel
        {
            // A instalação à parte fica no mesmo banco, com outro prefixo, e o prefixo não é da conexão. O site medido pode ser de uma
            // versão sem como receber a conexão pronta, daí a reflexão.
            (new ReflectionProperty(Db::class, 'conn'))->setValue(Kernel::service($kernel->container(), Db::class), $this->connection());

            return $kernel;
        }

        /**
         * Usa um sistema novo, como em cada requisição, mas sobre a mesma conexão.
         *
         * @template T
         *
         * @param Closure(Kernel): T $use
         *
         * @return T
         */
        private function with(Paths $paths, Closure $use): mixed
        {
            $kernel = $this->share(new Kernel($paths));
            try {
                return $use($kernel);
            } finally {
                $db = Kernel::service($kernel->container(), Db::class)->conn();
                while ($db->isTransactionActive()) {
                    $db->rollBack();
                }
                unset($kernel, $use, $db);
                gc_collect_cycles();
            }
        }

        private function copy(): Paths
        {
            return new Paths($this->site->root, $this->dir . '/site/public', $this->dir . '/site/dados');
        }

        /** @param array<string, mixed> $s */
        private function save(array $s): void
        {
            file_put_contents($this->dir . '/estado.json', Json::encode($s), LOCK_EX);
        }

        private static function remove(string $dir): void
        {
            if (!is_dir($dir)) {
                return;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            /** @var SplFileInfo $f */
            foreach ($it as $f) {
                $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            }
            @rmdir($dir);
        }

        /** No pacote, as bibliotecas têm outro nome. */
        private static function vendor(string $class): string
        {
            return class_exists('AgentPressVendor\\' . $class) ? 'AgentPressVendor\\' . $class : $class;
        }
    }
}

if (defined('AGENTPRESS_MEDIDA')) {
    // Só a classe: quem carregou este arquivo cuida do resto.
    return;
}

$public = __DIR__;
$root = $public . '/agentpress';
if (!is_file($root . '/core/boot.php')) {
    PHP_SAPI === 'cli' || http_response_code(500);
    exit("Envie este arquivo para a pasta do site, ao lado de index.php.\nUpload this file to the site folder, next to index.php.\n");
}
require $root . '/vendor/autoload.php';
$paths = Paths::detect($root, $public);
$measure = new AgentPressMedida($paths);
if (PHP_SAPI === 'cli') {
    $say = static fn (string $text): mixed => fwrite(STDERR, AgentPress\Log\Redactor::text($text) . "\n");
    $clean = static function () use ($measure, $say): bool {
        try {
            $measure->cancel();

            return true;
        } catch (Throwable $e) {
            $say($e->getMessage());

            return false;
        }
    };
    if (!$clean()) {
        exit(2);
    }
    if (($argv[1] ?? '') === 'limpar') {
        exit(0);
    }
    $failed = false;
    try {
        $measure->start((int) ($argv[1] ?? 100_000));
        do {
            $done = $measure->step(10);
            $say($done . '%');
        } while ($done < 100);
    } catch (Throwable $e) {
        $say($e->getMessage());
        $failed = true;
    }
    // O relatório sai antes da limpeza: o que já foi medido não se perde se ela falhar.
    $report = Data::map($measure->state(), 'relatorio');
    if ($report !== []) {
        echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    }
    exit(!$clean() || $failed ? 2 : (($report['aprovado'] ?? false) === true ? 0 : 1));
}

if (filemtime(__FILE__) < time() - 86400) {
    http_response_code(410);
    exit('A medição expirou. Envie o arquivo de novo. / It expired. Upload the file again.');
}
$pt = !str_starts_with(strtolower(is_string($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null) ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : 'pt'), 'en');
$page = static function (string $body, int $status = 200) use ($pt): never {
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    header('Referrer-Policy: same-origin');
    echo '<!doctype html><html lang="' . ($pt ? 'pt-BR' : 'en') . '"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>AgentPress</title><style>body{font:16px/1.5 system-ui,sans-serif;max-width:44rem;margin:2rem auto;padding:0 1rem;color:#1b1f1d;background:#fff}button{font:inherit;padding:.6rem 1rem}pre{overflow:auto;background:#f3f4f2;padding:1rem}progress{width:100%}</style><main>' . $body . '</main></html>';
    exit;
};
$container = $measure->site()->container();
$request = (class_exists('AgentPressVendor\Symfony\Component\HttpFoundation\Request') ? 'AgentPressVendor\Symfony\Component\HttpFoundation\Request' : 'Symfony\Component\HttpFoundation\Request')::createFromGlobals();
$session = Kernel::service($container, Sessions::class)->current('panel', $request);
$owner = $session === null ? null : Kernel::service($container, Users::class)->find($session->subjectId);
if ($session === null || $owner === null || !$owner->atLeast('owner')) {
    $page($pt
        ? '<h1>Medição do AgentPress</h1><p>Entre no painel como proprietário, nesta mesma janela, e abra este endereço de novo.</p>'
        : '<h1>AgentPress measurement</h1><p>Sign in to the panel as the owner, in this same window, and open this address again.</p>', 403);
}
@set_time_limit(120);
ignore_user_abort(true);
$proof = hash_hmac('sha256', 'medida', $session->idHash);
$form = static fn (string $do, string $label): string => '<form method="post"><input type="hidden" name="prova" value="' . $proof . '"><button name="faz" value="' . $do . '">' . $label . '</button></form>';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($proof, is_string($_POST['prova'] ?? null) ? $_POST['prova'] : '')) {
        $page('403', 403);
    }
    try {
        $measure->cancel();
    } catch (Throwable $e) {
        $page('<h1>' . ($pt ? 'Ainda não deu para apagar' : 'It could not be deleted yet') . '</h1><p>' . htmlspecialchars($e->getMessage()) . '</p>' . $form('limpar', $pt ? 'Tentar apagar de novo' : 'Try to delete again'), 500);
    }
    if (($_POST['faz'] ?? '') === 'comecar') {
        $measure->start(max(1000, min(100_000, (int) ($_POST['visitas'] ?? 100_000))));
    }
    header('Location: ' . basename(__FILE__), true, 303);
    exit;
}
$state = $measure->state();
if ($state === []) {
    $page($pt
        ? '<h1>Medição do AgentPress</h1><p>Mede o painel com 100 mil páginas vistas no mês, a página em cache, a leitura por agente e a memória. Leva poucos minutos.</p><p>Os números de exemplo vão para uma instalação à parte, no mesmo banco, apagada no fim. O seu site não muda. Mantenha esta página aberta até o relatório aparecer.</p>' . $form('comecar', 'Começar')
        : '<h1>AgentPress measurement</h1><p>Measures the panel with 100 thousand page views a month, the cached page, agent reads and memory. It takes a few minutes.</p><p>The sample numbers go to a separate installation, in the same database, deleted at the end. Your site does not change. Keep this page open until the report appears.</p>' . $form('comecar', 'Start'));
}
if (Data::str($state, 'fase') !== 'pronto') {
    try {
        $done = $measure->step(8);
    } catch (Throwable $e) {
        $partial = Data::map($measure->state(), 'relatorio');
        $page('<h1>' . ($pt ? 'A medição parou' : 'The measurement stopped') . '</h1><pre>' . htmlspecialchars(AgentPress\Log\Redactor::text($e->getMessage())) . '</pre>'
            . ($partial === [] ? '' : '<p>' . ($pt ? 'O que já foi medido:' : 'What was already measured:') . '</p><pre>' . htmlspecialchars((string) json_encode($partial, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</pre>') . $form('limpar', $pt ? 'Apagar o que foi criado' : 'Delete what was created'), 500);
    }
    header('Refresh: 1');
    $page('<h1>' . ($pt ? 'Medindo' : 'Measuring') . '</h1><p><progress max="100" value="' . $done . '">' . $done . '%</progress></p><p>' . ($pt ? 'Mantenha esta página aberta. Ela segue sozinha.' : 'Keep this page open. It goes on by itself.') . '</p>' . $form('limpar', $pt ? 'Parar e apagar' : 'Stop and delete'));
}
$report = Data::map($state, 'relatorio');
$page('<h1>' . (($report['aprovado'] ?? false) === true ? ($pt ? 'Dentro das metas' : 'Within the goals') : (($report['faltou'] ?? []) !== [] ? ($pt ? 'Uma parte não pôde ser medida' : 'Some parts could not be measured') : ($pt ? 'Alguma medida passou da meta' : 'Some measure went over the goal'))) . '</h1><p>' . ($pt ? 'Copie o relatório e apague este arquivo do servidor. Os dados de exemplo já foram apagados.' : 'Copy the report and delete this file from the server. The sample data is already deleted.') . '</p><pre>' . htmlspecialchars((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</pre>' . $form('comecar', $pt ? 'Medir de novo' : 'Measure again'));
