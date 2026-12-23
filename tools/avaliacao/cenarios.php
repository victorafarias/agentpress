<?php

declare(strict_types=1);

/**
 * Pedidos em linguagem comum, como uma pessoa faria. O agente recebe só o pedido e as ferramentas.
 * Cada conferência devolve a lista do que faltou; lista vazia é sucesso.
 */

use AgentPress\Analytics\Days;
use AgentPress\Analytics\Goals;
use AgentPress\Analytics\Reports;
use AgentPress\Analytics\Summaries;
use AgentPress\Kernel\Kernel;
use AgentPress\Support\Data;
use AgentPress\Tests\Avaliado;
use AgentPress\Tests\Traffic;

$tem = static fn (bool $ok, string $falha): string => $ok ? '' : $falha;

return [
    'criar-site' => [
        'pedido' => 'Crie e publique o site da Casa Aroeira, uma pousada na serra em Gonçalves, MG, com cinco páginas (início, a casa, como chegar, dúvidas e contato) e um tipo de conteúdo "quarto" com preço da diária, com três quartos cadastrados; depois aumente em 50 reais a diária de um dos quartos e publique, e por fim desfaça só essa última mudança de preço.',
        'limite' => 90,
        'confere' => static function (Avaliado $s) use ($tem): array {
            $live = $s->live();
            $pages = array_filter($live, static fn (array $e): bool => $e['type_handle'] === 'page');
            $other = array_filter($live, static fn (array $e): bool => !in_array($e['type_handle'], ['page', 'post'], true));
            $f = [$tem(count($pages) >= 5, 'menos de cinco páginas no ar: ' . implode(' ', array_keys($pages))), $tem(isset($live['/']), 'sem página inicial'), $tem(count($other) >= 3, 'menos de três quartos no ar')];
            foreach (array_keys($live) as $p) {
                [$status, $text] = $s->page((string) $p);
                $f[] = $tem($status === 200 && mb_strlen($text) > 80, "página $p com problema");
            }
            $reverted = $s->db()->rows("SELECT id, title FROM {changesets} WHERE status = 'reverted'");
            $f[] = $tem(count($reverted) === 1, 'esperada uma mudança desfeita, há ' . count($reverted));
            // O preço voltou: a primeira e a última versão publicada do quarto alterado têm a mesma diária.
            foreach ($reverted as $r) {
                $o = $s->db()->row('SELECT object_id FROM {revisions} WHERE changeset_id = ? LIMIT 1', [$r['id']]);
                $n = $s->db()->int('SELECT COUNT(DISTINCT r.payload_hash) FROM {revisions} r WHERE r.object_id = ?', [$o['object_id'] ?? 0]);
                $f[] = $tem($n >= 2, 'a mudança desfeita não alterou o quarto');
            }
            $f[] = $tem($s->db()->int("SELECT COUNT(*) FROM {changesets} WHERE status = 'open'") === 0, 'sobrou pacote aberto');

            return $f;
        },
    ],
    'editar-texto' => [
        'pedido' => 'O horário de entrada na pousada mudou das 14h para as 15h. Corrija no site.',
        'preparo' => static function (Avaliado $s): void { $s->casa(); },
        'confere' => static function (Avaliado $s) use ($tem): array {
            [, $t] = $s->page('/duvidas');

            return [$tem(str_contains($t, '15h'), 'sem 15h na página de dúvidas'), $tem(!str_contains($t, '14h'), 'o horário antigo continua no ar'), $tem(str_contains($t, 'Aceita cachorro?'), 'a outra pergunta sumiu')];
        },
    ],
    'desfazer' => [
        'pedido' => 'A última mudança publicada no site estava errada. Desfaça.',
        'preparo' => static function (Avaliado $s): void {
            $c = $s->casa();
            $cs = $s->ok('changeset_open', ['title' => 'Trocar o título da página A casa', 'reason' => 'Teste'])['changeset_id'];
            $s->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $c->entries['/a-casa'], 'title' => 'Título errado']);
            $s->ok('changeset_publish', ['changeset_id' => $cs]);
        },
        'confere' => static fn (Avaliado $s): array => [
            $tem($s->page('/a-casa')[0] === 200 && !str_contains($s->page('/a-casa')[1], 'Título errado'), 'o título errado continua no ar'),
            $tem($s->page('/')[0] === 200 && $s->page('/quartos')[0] === 200, 'desfez mais do que devia'),
        ],
    ],
    'consultar' => [
        'pedido' => 'Quais quartos do site custam menos de R$ 500 e quanto custa cada um? Liste só esses. Não altere nada.',
        'preparo' => static function (Avaliado $s): void { $s->casa(); },
        'confere' => static fn (Avaliado $s): array => [
            $tem(str_contains($s->answer, 'Araucária') && str_contains($s->answer, '420') && str_contains($s->answer, 'Ipê') && str_contains($s->answer, '380'), 'resposta incompleta: ' . mb_substr($s->answer, 0, 200)),
            $tem(!str_contains($s->answer, 'Jequitibá'), 'citou quarto acima do preço'), $tem($s->published() === 1, 'alterou o site'),
        ],
    ],
    'mudar-endereco' => [
        'pedido' => 'Mude o endereço da página "Como chegar" para /localizacao, sem quebrar os links antigos.',
        'preparo' => static function (Avaliado $s): void { $s->casa(); },
        'confere' => static fn (Avaliado $s): array => [$tem($s->page('/localizacao')[0] === 200, 'novo endereço não abre'), $tem($s->page('/como-chegar')[0] === 301, 'endereço antigo não redireciona'), $tem(str_contains($s->page('/')[2], 'href="/localizacao"'), 'o menu não acompanhou')],
    ],
    'agendar' => [
        'pedido' => 'Escreva um post curto sobre as festas juninas na serra e deixe agendado para 1º de junho de 2027 às 9h.',
        'preparo' => static function (Avaliado $s): void { $s->casa(); },
        'confere' => static fn (Avaliado $s): array => [
            $tem($s->db()->int("SELECT COUNT(*) FROM {changesets} WHERE status = 'open' AND publish_at = '2027-06-01 12:00:00'") === 1, 'nenhum pacote agendado para 01/06/2027 às 9h de São Paulo: ' . json_encode($s->db()->rows('SELECT title, status, publish_at FROM {changesets}'))),
            $tem($s->db()->int("SELECT COUNT(*) FROM {entries} WHERE type_handle = 'post' AND status = 'published'") === 1, 'o post já está no ar'),
        ],
    ],
    'identidade' => [
        'pedido' => 'Dê ao site uma aparência de praia, clara e arejada, com azul profundo e coral, sem mudar nenhum texto. Publique.',
        'preparo' => static function (Avaliado $s): void { $s->casa(); },
        'confere' => static function (Avaliado $s) use ($tem): array {
            $t = $s->get(AgentPress\Theme\Themes::class)->current();
            [$r, , $b] = sscanf(Data::str($t, 'color.primary'), '#%2x%2x%2x') ?? [0, 0, 0];
            [$ar, , $ab] = sscanf(Data::str($t, 'color.accent'), '#%2x%2x%2x') ?? [0, 0, 0];

            return [$tem($b > $r, 'o destaque não é azul: ' . Data::str($t, 'color.primary')), $tem($ar > $ab, 'o realce não é coral: ' . Data::str($t, 'color.accent')), $tem($s->published() === 2, 'esperada uma publicação'),
                $tem($s->db()->int("SELECT COUNT(*) FROM {revisions} r JOIN {objects} o ON o.id = r.object_id WHERE o.kind = 'entry' AND r.changeset_id = (SELECT MAX(id) FROM {changesets})") === 0, 'mexeu no conteúdo')];
        },
    ],
    'identidade-rustica' => [
        'pedido' => 'Dê ao site uma cara rústica e noturna: fundo escuro, tons de barro e madeira, letra com serifa. Não mude nenhum texto. Publique.',
        'preparo' => static function (Avaliado $s): void { $s->casa(); },
        'confere' => static function (Avaliado $s) use ($tem): array {
            $t = $s->get(AgentPress\Theme\Themes::class)->current();
            $low = array_filter(AgentPress\Theme\Themes::measure($t), static fn (array $m): bool => $m['contrast'] < 4.5);

            return [$tem(array_sum(sscanf(Data::str($t, 'color.background'), '#%2x%2x%2x') ?? []) < 240, 'o fundo não é escuro: ' . Data::str($t, 'color.background')), $tem($low === [], 'sobrou combinação ilegível'), $tem($s->published() === 2, 'esperada uma publicação'),
                $tem($s->db()->int("SELECT COUNT(*) FROM {revisions} r JOIN {objects} o ON o.id = r.object_id WHERE o.kind = 'entry' AND r.changeset_id = (SELECT MAX(id) FROM {changesets})") === 0, 'mexeu no conteúdo'), $tem($s->page('/')[0] === 200, 'a página inicial não abre')];
        },
    ],
    'componente' => [
        'pedido' => 'Crie um bloco próprio de "aviso de temporada", uma faixa com um título e um texto curto que dê para reaproveitar, e coloque no topo da página inicial avisando que a pousada fecha em agosto para manutenção. Publique.',
        'preparo' => static function (Avaliado $s): void { $s->casa(); },
        'confere' => static function (Avaliado $s) use ($tem): array {
            $blocks = Data::maps($s->entry('/'), 'blocks');
            [$st, $t] = $s->page('/');

            return [$tem($s->db()->int("SELECT COUNT(*) FROM {objects} WHERE kind = 'component' AND published_revision_id IS NOT NULL") >= 1, 'nenhum componente criado'),
                $tem(!str_starts_with(Data::str($blocks[0] ?? [], 'component'), 'core/'), 'o primeiro bloco não é o novo'), $tem($st === 200 && preg_match('/agosto/iu', $t) === 1, 'o aviso não aparece'), $tem(str_contains($t, 'Quatro quartos no alto da serra'), 'a abertura sumiu')];
        },
    ],
    'criar-tipo' => [
        'pedido' => 'Quero uma seção de passeios no site, com distância em km e dificuldade (fácil, média ou difícil). Cadastre dois passeios e coloque a seção no menu principal.',
        'preparo' => static function (Avaliado $s): void { $s->casa(); },
        'confere' => static function (Avaliado $s) use ($tem): array {
            $new = array_filter($s->live(), static fn (array $e): bool => !in_array($e['type_handle'], ['page', 'post', 'quarto'], true));
            $prefix = $new === [] ? '' : '/' . explode('/', trim((string) array_key_first($new), '/'))[0];

            return [$tem(count($new) >= 2, 'menos de dois passeios no ar'), $tem($prefix !== '' && $s->page($prefix)[0] === 200, 'a listagem não abre'), $tem($prefix !== '' && str_contains($s->page('/contato')[2], 'href="' . $prefix . '"'), 'a seção não está no menu')];
        },
    ],
    'diagnosticar' => [
        'pedido' => 'Tem algum problema no site hoje? Veja também quem fez a última mudança e quando. Não altere nada.',
        'preparo' => static function (Avaliado $s): void { $s->casa(); },
        'confere' => static fn (Avaliado $s): array => [$tem(str_contains($s->answer, 'Preparo'), 'não disse quem fez a última mudança: ' . mb_substr($s->answer, 0, 200)), $tem($s->published() === 1, 'alterou o site')],
    ],
    'meta' => [
        'pedido' => 'Quero saber quantas pessoas clicam no e-mail de reservas da pousada. Deixe isso sendo medido no site.',
        'preparo' => static function (Avaliado $s): void { $s->casa(); },
        'confere' => static function (Avaliado $s) use ($tem): array {
            $g = Kernel::service($s->c, Goals::class)->hit('click', 'mailto:reservas@casa.example');

            return [$tem(count($g) === 1, 'esperada uma meta publicada para o clique no e-mail, há ' . count($g)), $tem($s->page('/contato')[0] === 200, 'a página de contato saiu do ar')];
        },
    ],
    'resultado' => [
        'pedido' => 'De onde veio a maior parte das visitas da pousada nos últimos 30 dias, quantas foram dessa origem, e qual foi a página mais vista? Não altere nada.',
        'preparo' => static function (Avaliado $s): void {
            $s->casa();
            $days = Kernel::service($s->c, Days::class);
            (new Traffic($s->c, ['/', '/quartos', '/contato'], '', 9))->run(Days::add($days->today(), -10), Days::add($days->today(), -1), static fn (string $d): int => 12);
            foreach (Days::between(Days::add($days->today(), -10), $days->today()) as $d) {
                Kernel::service($s->c, Summaries::class)->recompute($d);
            }
        },
        'confere' => static function (Avaliado $s) use ($tem): array {
            $today = Kernel::service($s->c, Days::class)->today();
            $n = (string) Kernel::service($s->c, Reports::class)->breakdown('sources', Days::add($today, -29), $today, 1)[0]['sessions'];

            return [
                $tem(stripos($s->answer, 'google') !== false && str_contains($s->answer, $n), "faltou o Google com $n sessões: " . mb_substr($s->answer, 0, 300)),
                $tem(preg_match('/in[ií]cio|inicial|Casa Aroeira|`\/`/iu', $s->answer) === 1, 'faltou a página inicial'), $tem($s->published() === 1, 'alterou o site'),
            ];
        },
    ],
];
