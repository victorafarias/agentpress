<?php

declare(strict_types=1);

namespace AgentPress\Tests;

use AgentPress\Analytics\Collector;
use AgentPress\Analytics\Consent;
use AgentPress\Analytics\Days;
use AgentPress\Kernel\Kernel;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Ids;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Simulador de tráfego. Gera visitas pelo mesmo caminho das reais (Collector), com o relógio no passado,
 * e soma à parte o que cada uma deveria render. O painel tem de chegar aos mesmos números.
 */
final class Traffic
{
    private const AGENTS = [
        'mobile' => ['Mozilla/5.0 (Linux; Android 15; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1'],
        'desktop' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Safari/605.1.15'],
    ];

    /** origem => [referência, etiquetas, resultado esperado, peso] */
    private const SOURCES = [
        ['https://www.google.com/', [], 'google / organic', 46], ['', [], 'direct / none', 22], ['https://l.instagram.com/', [], 'instagram / social', 14],
        ['https://guiadaserra.example/', [], 'guiadaserra.example / referral', 6], ['', ['s' => 'boletim', 'm' => 'email', 'c' => 'inverno'], 'boletim / email', 7], ['https://www.google.com/', ['k' => 'gclid'], 'google / paid', 5],
    ];

    /** @var array<string, int|float> */
    public array $total = ['sessions' => 0, 'visitors' => 0, 'new_visitors' => 0, 'engaged_sessions' => 0, 'pageviews' => 0, 'pageviews_with_consent' => 0, 'goals' => 0, 'not_found' => 0];

    /** @var array<string, int> */
    public array $pages = [];

    /** @var array<string, int> */
    public array $sources = [];

    /** @var array<string, int> */
    public array $days = [];

    /** @var array<string, array<string, list<float>>> aparelho => medida => valores */
    public array $vitals = [];

    /** @var list<array{string, string}> visitantes de dias anteriores, que podem voltar: cookie e navegador */
    private array $known = [];

    /** @var list<array{string, string}> */
    private array $today = [];

    private Collector $collector;

    private Days $calendar;

    private Settings $settings;

    private int $people = 0;

    /**
     * @param list<string> $paths páginas do site; a primeira é a mais procurada
     * @param string $goal página cuja visita é meta (uma vez por sessão); vazio = nenhuma
     */
    public function __construct(ContainerInterface $c, private readonly array $paths, private readonly string $goal = '', int $seed = 7)
    {
        $this->collector = Kernel::service($c, Collector::class);
        $this->calendar = Kernel::service($c, Days::class);
        $this->settings = Kernel::service($c, Settings::class);
        mt_srand($seed);
    }

    /** @param \Closure(string): int $visits visitas de cada dia */
    public function run(string $from, string $to, \Closure $visits): self
    {
        foreach (Days::between($from, $to) as $day) {
            $start = Clock::parse($this->calendar->start($day))->getTimestamp();
            for ($i = $visits($day); $i > 0; --$i) {
                // Entre 7h e 22h no horário do site.
                $this->visit($day, $start + mt_rand(7 * 3600, 22 * 3600));
            }
            $this->known = array_slice([...$this->known, ...$this->today], -400);
            $this->today = [];
        }
        Clock::freeze(null);

        return $this;
    }

    private function visit(string $day, int $at): void
    {
        $consent = mt_rand(1, 100) <= 70;
        $device = mt_rand(1, 100) <= 64 ? 'mobile' : 'desktop';
        $agent = self::AGENTS[$device][mt_rand(0, 1)];
        [$ref, $utm, $source] = $this->source();
        $n = $this->length();
        if (!$consent) {
            for ($i = 0; $i < $n; ++$i) {
                $p = $this->page($i);
                $this->send($at + $i * 40, ['k' => 'anon', 'p' => $p], [], $agent);
                ++$this->total['pageviews'];
                $this->pages[$p] = ($this->pages[$p] ?? 0) + 1;
            }

            return;
        }
        $cookies = [Consent::COOKIE => $this->settings->str('consent.version') . '.' . Ids::ulid() . '.1.0'];
        if ($this->known !== [] && mt_rand(1, 100) <= 25) {
            // Uma volta por dia: duas no mesmo dia poderiam cair dentro de trinta minutos e ser uma visita só.
            [[$cookies[Consent::VISITOR], $agent]] = array_splice($this->known, mt_rand(0, count($this->known) - 1), 1);
            $device = str_contains($agent, 'Mobile') ? 'mobile' : 'desktop';
        } else {
            ++$this->total['new_visitors'];
            ++$this->people;
        }
        ++$this->total['sessions'];
        $this->days[$day] = ($this->days[$day] ?? 0) + 1;
        $this->sources[$source] = ($this->sources[$source] ?? 0) + 1;
        $engaged = false;
        $reached = false;
        $seen = 0;
        $ms = 0;
        for ($i = 0; $i < $n; ++$i) {
            $lost = mt_rand(1, 100) <= 2;
            $p = $lost ? '/pagina-antiga-' . mt_rand(1, 5) : $this->page($i);
            $cookies = $this->send($at, ['k' => 'view', 'p' => $p, 'r' => $i === 0 ? $ref : '', 'l' => 'pt-BR', 'u' => $i === 0 ? $utm : []], $cookies, $agent);
            if ($lost) {
                ++$this->total['not_found'];
                $at += 5;
                continue;
            }
            ++$seen;
            ++$this->total['pageviews'];
            ++$this->total['pageviews_with_consent'];
            $this->pages[$p] = ($this->pages[$p] ?? 0) + 1;
            if ($p === $this->goal && !$reached) {
                $reached = $engaged = true;
                ++$this->total['goals'];
            }
            $e = mt_rand(1, 100) <= 30 ? mt_rand(500, 4000) : mt_rand(4000, 60000);
            $ms += $e;
            $slow = $device === 'mobile' ? 1.5 : 1.0;
            $m = ['lcp' => round($slow * mt_rand(700, 2100)), 'inp' => round($slow * mt_rand(40, 190)), 'cls' => mt_rand(0, 90) / 1000, 'ttfb' => round($slow * mt_rand(60, 420))];
            foreach ($m as $k => $v) {
                $this->vitals[$device][$k][] = $v;
            }
            $cookies = $this->send($at + (int) ceil($e / 1000), ['k' => 'leave', 'p' => $p, 'e' => $e, 'm' => $m], $cookies, $agent);
            $at += (int) ceil($e / 1000) + 2;
        }
        $this->total['engaged_sessions'] += $engaged || $seen >= 2 || $ms >= 10_000 ? 1 : 0;
        $this->today[] = [$cookies[Consent::VISITOR] ?? '', $agent];
        $this->total['visitors'] = $this->people;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $cookies
     *
     * @return array<string, string>
     */
    private function send(int $at, array $data, array $cookies, string $agent): array
    {
        Clock::freeze(gmdate('Y-m-d H:i:s', $at));
        // Um endereço por visita: o limite por origem não pode atrapalhar a conta.
        $r = Request::create('https://casa.example/_ap/coletar', 'POST', [], $cookies, [], ['REMOTE_ADDR' => '198.51.' . mt_rand(0, 255) . '.' . mt_rand(1, 254), 'HTTP_USER_AGENT' => $agent]);
        $res = new Response();
        $this->collector->receive($r, $res, $data);
        foreach ($res->headers->getCookies() as $c) {
            $cookies[$c->getName()] = (string) $c->getValue();
        }

        return $cookies;
    }

    /** @return array{string, array<string, string>, string} */
    private function source(): array
    {
        $x = mt_rand(1, 100);
        foreach (self::SOURCES as [$ref, $utm, $name, $weight]) {
            if (($x -= $weight) <= 0) {
                return [$ref, $utm, $name];
            }
        }

        return ['', [], 'direct / none'];
    }

    private function page(int $i): string
    {
        // As primeiras da lista recebem mais visitas, como em um site de verdade.
        $n = count($this->paths);

        return $this->paths[$i === 0 && mt_rand(1, 100) <= 55 ? 0 : (int) floor($n * (mt_rand(0, 9999) / 10000) ** 1.6)];
    }

    private function length(): int
    {
        return [1, 1, 1, 2, 2, 3, 3, 4, 5, 7][mt_rand(0, 9)];
    }
}
