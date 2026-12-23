<?php

declare(strict_types=1);

namespace AgentPress\Tests;

use AgentPress\Support\Data;

/**
 * A pousada fictícia dos exemplos, montada só com as ferramentas que um agente tem:
 * cinco páginas, o tipo "quarto" com quatro quartos, um post, menus e tema.
 */
final class CasaAroeira
{
    /** @var array<string, string> endereço => id */
    public array $entries = [];

    public string $changeset = '';

    /** @param \Closure(string, array<string, mixed>): array<string, mixed> $call chama uma ferramenta e exige sucesso */
    public function __construct(private readonly \Closure $call)
    {
    }

    public static function build(Site $site): self
    {
        $c = new self(static fn (string $tool, array $args): array => $site->ok($tool, $args));
        $c->create();

        return $c;
    }

    /** @param array<string, string> $photos nome => id de imagem */
    public function create(array $photos = []): void
    {
        $s = $this;
        $cs = $this->changeset = Data::str($s->ok('changeset_open', ['title' => 'Criar o site da Casa Aroeira', 'reason' => 'Primeira versão do site da pousada.']), 'changeset_id');
        $s->ok('settings_update', ['settings' => ['site.description' => 'Pousada de quatro quartos no alto da serra.', 'seo.organization' => ['type' => 'LodgingBusiness', 'name' => 'Casa Aroeira', 'phone' => '+55 35 90000-0000', 'address' => 'Estrada da Serra, km 12, Gonçalves, MG']]]);
        $s->ok('content_type_save', ['changeset_id' => $cs, 'handle' => 'quarto', 'label' => 'Quarto', 'label_plural' => 'Quartos', 'description' => 'Quatro quartos com varanda, todos com café da manhã.', 'path_prefix' => '/quartos', 'schema_org' => 'HotelRoom',
            'sort' => ['by' => 'diaria', 'direction' => 'asc'],
            'fields' => [
                ['name' => 'resumo', 'type' => 'text', 'label' => 'Resumo'], ['name' => 'diaria', 'type' => 'number', 'label' => 'Diária', 'unit' => 'R$', 'required' => true, 'filterable' => true, 'min' => 0],
                ['name' => 'hospedes', 'type' => 'number', 'label' => 'Hóspedes', 'required' => true, 'filterable' => true, 'min' => 1, 'max' => 8],
                ['name' => 'vista', 'type' => 'select', 'label' => 'Vista', 'options' => ['vale', 'jardim', 'mata'], 'filterable' => true], ['name' => 'fotos', 'type' => 'image', 'label' => 'Fotos', 'multiple' => true],
            ]]);
        foreach ([['Quarto Araucária', 420, 2, 'vale'], ['Quarto Ipê', 380, 2, 'jardim'], ['Quarto Manacá', 520, 4, 'mata'], ['Quarto Jequitibá', 640, 5, 'vale']] as [$t, $price, $n, $view]) {
            $this->entry(['type' => 'quarto', 'title' => $t, 'fields' => ['resumo' => "Quarto com vista para $view.", 'diaria' => $price, 'hospedes' => $n, 'vista' => $view] + (isset($photos[$view]) ? ['fotos' => [$photos[$view]]] : []), 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>Cama grande, lençóis de algodão e varanda com rede.</p>']]]]);
        }
        $this->entry(['type' => 'page', 'title' => 'Casa Aroeira', 'path' => '/', 'seo' => ['description' => 'Pousada de quatro quartos no alto da serra, com café da manhã na varanda.'], 'blocks' => [
            ['id' => 'abertura', 'component' => 'core/hero', 'props' => ['title' => 'Quatro quartos no alto da serra', 'text' => '<p>Café da manhã na varanda e trilha saindo do quintal.</p>', 'action' => ['label' => 'Ver os quartos', 'href' => '/quartos']] + (isset($photos['serra']) ? ['image' => $photos['serra'], 'layout' => 'split'] : ['layout' => 'plain'])],
            ['id' => 'quartos', 'component' => 'core/listing', 'props' => ['title' => 'Quartos', 'type' => 'quarto', 'limit' => 3]],
            ['id' => 'incluido', 'component' => 'core/cards', 'props' => ['title' => 'Incluído na diária', 'items' => [['title' => 'Café da manhã', 'text' => 'Até as 11h, na varanda.', 'icon' => 'clock'], ['title' => 'Trilha', 'text' => 'Mapa e bastões na recepção.', 'icon' => 'pin']]]],
            ['id' => 'chamada', 'component' => 'core/cta', 'props' => ['title' => 'Escolha as datas e fale com a gente', 'action' => ['label' => 'Falar com a pousada', 'href' => '/contato']]],
        ]]);
        $this->entry(['type' => 'page', 'title' => 'A casa', 'path' => '/a-casa', 'seo' => ['description' => 'A história da casa e da família que recebe você.'], 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>A casa é de 1948 e foi reformada com madeira de demolição.</p>']]]]);
        $this->entry(['type' => 'page', 'title' => 'Como chegar', 'path' => '/como-chegar', 'seo' => ['description' => 'Endereço e caminho até a pousada.'], 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>São 12 km de estrada de terra em bom estado.</p>']], ['component' => 'core/map', 'props' => ['address' => 'Gonçalves, MG']]]]);
        $this->entry(['type' => 'page', 'title' => 'Dúvidas', 'path' => '/duvidas', 'seo' => ['description' => 'Perguntas de quem vai se hospedar.'], 'blocks' => [['component' => 'core/faq', 'props' => ['items' => [['question' => 'Aceita cachorro?', 'answer' => '<p>Sim, até dois por quarto.</p>'], ['question' => 'Que horas é a entrada?', 'answer' => '<p>A partir das 14h.</p>']]]]]]);
        $s->ok('form_save', ['changeset_id' => $cs, 'form' => 'contato', 'name' => 'Pedido de contato', 'submit' => 'Enviar pedido', 'success' => 'Recebemos seu pedido. A pousada responde no mesmo dia.', 'fields' => [
            ['name' => 'nome', 'type' => 'text', 'label' => 'Seu nome', 'required' => true], ['name' => 'email', 'type' => 'email', 'label' => 'Seu e-mail', 'required' => true],
            ['name' => 'chegada', 'type' => 'date', 'label' => 'Chegada'], ['name' => 'saida', 'type' => 'date', 'label' => 'Saída'], ['name' => 'pessoas', 'type' => 'number', 'label' => 'Quantas pessoas', 'min' => 1, 'max' => 12],
            ['name' => 'mensagem', 'type' => 'long_text', 'label' => 'Mensagem', 'required' => true, 'help' => 'Conte se vem com crianças ou com cachorro.'],
        ]]);
        $this->entry(['type' => 'page', 'title' => 'Contato', 'path' => '/contato', 'seo' => ['description' => 'Telefone e e-mail da pousada.'], 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p><a href="mailto:reservas@casa.example">reservas@casa.example</a></p>']], ['id' => 'pedido', 'component' => 'core/form', 'props' => ['form' => 'contato']]]]);
        $this->entry(['type' => 'post', 'title' => 'Festa do pinhão', 'fields' => ['summary' => 'O que comer na serra em junho.'], 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>Em junho a serra cheira a pinhão assado.</p>']]]]);
        $s->ok('menu_save', ['changeset_id' => $cs, 'handle' => 'principal', 'label' => 'Principal', 'items' => [['label' => 'Quartos', 'href' => '/quartos'], ['entry_id' => $this->entries['/a-casa']], ['entry_id' => $this->entries['/como-chegar']], ['entry_id' => $this->entries['/contato']]]]);
        $s->ok('menu_save', ['changeset_id' => $cs, 'handle' => 'rodape', 'label' => 'Rodapé', 'items' => [['entry_id' => $this->entries['/duvidas']], ['label' => 'Blog', 'href' => '/blog']]]);
        $s->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    /**
     * A área de hóspedes: um grupo e uma página que só ele abre. Pessoas pedem outra permissão, por isso outro acesso.
     *
     * @param \Closure(string, array<string, mixed>): array<string, mixed> $people
     */
    public function guests(\Closure $people): void
    {
        $people('member_group_save', ['group' => 'hospedes', 'name' => 'Hóspedes']);
        $cs = $this->changeset = Data::str($this->ok('changeset_open', ['title' => 'Área de hóspedes', 'reason' => 'Informações só para quem está hospedado.']), 'changeset_id');
        $this->entry(['type' => 'page', 'title' => 'Área de hóspedes', 'path' => '/hospedes', 'visibility' => 'members', 'groups' => ['hospedes'], 'blocks' => [
            ['component' => 'core/text', 'props' => ['html' => '<p>A rede sem fio é casa-aroeira e a senha é manacá-da-serra.</p><p>O portão fecha às 22h. Depois disso, use o código 7319.</p>']],
            ['component' => 'core/login', 'props' => new \stdClass()],
        ]]);
        $this->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    /**
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    private function ok(string $tool, array $args): array
    {
        return ($this->call)($tool, $args);
    }

    /** @param array<string, mixed> $a */
    private function entry(array $a): void
    {
        $r = $this->ok('content_create', ['changeset_id' => $this->changeset] + $a);
        $this->entries[Data::str($r, 'path')] = Data::str($r, 'entry_id');
    }
}
