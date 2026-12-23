<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Analytics\Days;
use AgentPress\Analytics\Reports;
use AgentPress\Analytics\Timeline;
use AgentPress\Content\Actors;
use AgentPress\Content\Changesets;
use AgentPress\Http\Route;
use AgentPress\I18n\Formatter;
use AgentPress\I18n\Translator;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use Symfony\Component\HttpFoundation\Response;

/** Indicadores: visão geral com o Registro, audiência e velocidade. Os números são os mesmos de analytics_query. */
final class OverviewController extends PanelController
{
    private const PERIODS = [7, 30, 90, 365];

    public function __construct(
        private readonly Reports $reports,
        private readonly Timeline $timeline,
        private readonly Days $days,
        private readonly Changesets $changesets,
        private readonly Actors $actors,
        private readonly Settings $settings,
        private readonly Translator $t,
    ) {
    }

    #[Route('GET', '/painel', 'panel', 'viewer')]
    public function home(): Response
    {
        [$n, $from, $to] = $this->period();
        [$before, $end] = [Days::add($from, -$n), Days::add($from, -1)];
        $now = $this->reports->overview($from, $to);
        $old = $this->reports->overview($before, $end);
        $changes = [];
        foreach ($this->changesets->list(['published', 'reverted'], 5) as $r) {
            $changes[] = $r + ['quem' => $this->actors->name(Data::str($r, 'actor_type'), Data::intOrNull($r, 'actor_id'))];
        }
        $goals = $this->reports->goals($from, $to);

        return $this->view->page('visao.twig', $this->common($n, $from, $to) + [
            'agora' => $now, 'antes' => $old, 'mudancas' => $changes, 'vazio' => $changes === [] && $now['pageviews'] + $old['pageviews'] === 0,
            'registro' => $this->register($from, $to, $before, $end), 'meta_unica' => count($goals) === 1 ? $goals[0]['label'] : '', 'metas' => count($goals),
            'paginas' => $this->reports->pages($from, $to, 6), 'origens' => $this->sources($from, $to, 6), 'velocidade' => $this->reports->speed($from, $to)['mobile'] ?? [],
        ]);
    }

    #[Route('GET', '/painel/audiencia', 'panel', 'viewer')]
    public function audience(): Response
    {
        [$n, $from, $to] = $this->period();
        $device = fn (string $v): string => in_array($v, ['mobile', 'desktop', 'tablet', 'other'], true) ? $this->t->t('device.' . $v) : $v;
        $named = fn (string $report): array => array_map(static fn (array $r): array => ['nome' => $device($r['value'])] + $r, $this->reports->breakdown($report, $from, $to, 8));

        return $this->view->page('audiencia.twig', $this->common($n, $from, $to) + [
            'agora' => $this->reports->overview($from, $to), 'antes' => $this->reports->overview(Days::add($from, -$n), Days::add($from, -1)), 'dias' => array_reverse($this->reports->byDay($from, $to)),
            'paginas' => $this->reports->pages($from, $to, 25), 'origens' => $this->sources($from, $to, 15), 'metas' => $this->reports->goals($from, $to), 'perdidas' => $this->reports->notFound($from, $to, 15),
            'grupos' => ['entry_pages' => $named('entry_pages'), 'campaigns' => $named('campaigns'), 'devices' => $named('devices'), 'browsers' => $named('browsers'), 'systems' => $named('systems'), 'referrers' => $named('referrers')],
            'guarda' => $this->settings->int('analytics.retention_days'),
        ]);
    }

    #[Route('GET', '/painel/velocidade', 'panel', 'viewer')]
    public function speed(): Response
    {
        [$n, $from, $to] = $this->period();

        return $this->view->page('velocidade.twig', $this->common($n, $from, $to) + ['aparelhos' => $this->reports->speed($from, $to), 'paginas' => $this->reports->speedByPage($from, $to, 25)]);
    }

    #[Route('GET', '/painel/{secao}', 'panel', 'viewer')]
    public function section(string $secao): Response
    {
        $s = ['plugins' => 'plugins', 'pessoas' => 'people'][$secao] ?? throw new \AgentPress\Http\HttpError(404, 'error.not_found');

        return $this->view->page('vazia.twig', ['secao' => $s]);
    }

    /** @return array{int, string, string} */
    private function period(): array
    {
        $n = (int) $this->ctx->query('dias');
        $n = in_array($n, self::PERIODS, true) ? $n : 30;
        $to = $this->days->today();

        return [$n, Days::add($to, 1 - $n), $to];
    }

    /** @return array<string, mixed> */
    private function common(int $n, string $from, string $to): array
    {
        return ['dias_n' => $n, 'periodos' => self::PERIODS, 'de' => $from, 'ate' => $to, 'coleta' => $this->settings->bool('analytics.enabled')];
    }

    /** @return list<array<string, mixed>> */
    private function sources(string $from, string $to, int $limit): array
    {
        return array_map(function (array $r): array {
            [$source, $medium] = explode(' / ', $r['value'] . ' / ', 3);
            $name = ['google' => 'Google', 'bing' => 'Bing', 'duckduckgo' => 'DuckDuckGo', 'chatgpt' => 'ChatGPT', 'claude' => 'Claude', 'gemini' => 'Gemini', 'copilot' => 'Copilot', 'perplexity' => 'Perplexity', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'whatsapp' => 'WhatsApp', 'x' => 'X', 'other' => $this->t->t('source.other')][$source] ?? (str_contains($source, '.') ? $source : ucfirst($source));
            $known = in_array($medium, ['organic', 'social', 'paid', 'email', 'referral', 'ai', 'campaign'], true);

            return ['nome' => $medium === 'none' ? $this->t->t('source.direct') : $name . ', ' . ($known ? $this->t->t('source.medium_' . $medium) : $medium)] + $r;
        }, $this->reports->breakdown('sources', $from, $to, $limit));
    }

    /**
     * Dados do gráfico e da tabela equivalente.
     *
     * @return array<string, mixed>
     */
    private function register(string $from, string $to, string $before, string $end): array
    {
        $l = $this->t->locale();
        $now = $this->reports->byDay($from, $to);
        $old = $this->reports->byDay($before, $end);
        $index = array_flip(array_column($now, 'day'));
        $days = array_map(static fn (array $d): string => Formatter::date($d['day'], $l, 'UTC', 'day'), $now);
        $marks = $table = [];
        foreach ($this->timeline->marks($from, $to) as $m) {
            $many = count($m['items']) > 1;
            $title = $many ? $this->t->t('register.many', ['n' => count($m['items'])]) : $m['items'][0]['title'];
            $i = $index[$m['day']] ?? 0;
            $marks[] = [
                'dia' => $i, 'trilha' => $m['lane'], 'hora' => (new \DateTimeImmutable($m['at'], new \DateTimeZone('UTC')))->setTimezone($this->days->zone())->format('H:i'), 'nome' => $title, 'desfeita' => $m['reverted'],
                'por' => implode(', ', array_unique(array_column($m['items'], 'by'))), 'texto' => $many ? implode('. ', array_column($m['items'], 'title')) : $m['items'][0]['reason'],
                'link' => $this->config->basePath() . '/painel/historico' . ($many ? '' : '/' . $m['items'][0]['id']),
            ];
            $table[$i][] = implode('; ', array_column($m['items'], 'title'));
        }
        $rows = [];
        foreach ($now as $i => $d) {
            $rows[] = ['dia' => $d['day'], 'atual' => $d['sessions'], 'antes' => $old[$i]['sessions'] ?? 0, 'mudancas' => implode('; ', $table[$i] ?? [])];
        }
        $t = fn (string $k): string => $this->t->t('register.' . $k);

        return ['tabela' => array_reverse($rows), 'dados' => [
            'idioma' => $l, 'dias' => $days, 'atual' => array_column($now, 'sessions'), 'antes' => array_column($old, 'sessions'), 'mudancas' => $marks,
            'trilhas' => array_map(static fn (string $k): string => $t('lane_' . $k), Timeline::LANES),
            'textos' => ['unidade' => $t('unit'), 'anterior' => $t('previous'), 'antes7' => $t('before7'), 'depois7' => $t('after7'), 'porDia' => $t('per_day'), 'comparacao' => $t('comparison'), 'falta7' => $t('too_early'), 'desfeita' => $t('undone'), 'ver' => $t('open')],
        ]];
    }
}
