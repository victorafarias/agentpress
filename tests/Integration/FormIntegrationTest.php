<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Forms\Submissions;
use AgentPress\Log\Redactor;
use AgentPress\Mcp\Outcome;
use AgentPress\Net\FetchError;
use AgentPress\Net\SafeHttp;
use AgentPress\Security\Secrets;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\FakeApi;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;
use AgentPress\Users\Users;

/** Formulário ligado a uma API: cadastro com senha, erro devolvido no lugar, e a senha em lugar nenhum. */
final class FormIntegrationTest extends IntegrationTestCase
{
    private const PASSWORD = 'Mandacaru#7 com espaço ';
    private const KEY = 'chave-secreta-do-aplicativo-123';

    private const FIELDS = [
        ['name' => 'nome', 'type' => 'text', 'label' => 'Seu nome', 'required' => true, 'min_length' => 3, 'autocomplete' => 'name'],
        ['name' => 'email', 'type' => 'email', 'label' => 'Seu e-mail', 'required' => true],
        ['name' => 'celular', 'type' => 'phone', 'label' => 'Celular', 'required' => true, 'mask' => '(00) 0000-0000|(00) 00000-0000', 'error_message' => 'Digite o celular com DDD.'],
        ['name' => 'senha', 'type' => 'password', 'label' => 'Crie uma senha', 'required' => true, 'min_length' => 8, 'pattern' => '(?=.*[0-9]).+', 'error_message' => 'Use 8 caracteres ou mais, com um número.', 'toggle' => true],
        ['name' => 'novidades', 'type' => 'checkbox', 'label' => 'Quero receber novidades'],
        ['name' => 'indicacao', 'type' => 'text', 'label' => 'Quem indicou'],
    ];

    private const ACTION = [
        'url' => 'https://api.exemplo.com.br/v1/cadastro', 'method' => 'POST', 'headers' => ['Authorization' => 'Bearer {secret:CHAVE_CADASTRO}', 'X-Origem' => 'site'],
        'body' => ['user' => ['name' => '{nome}', 'email' => '{email}', 'password' => '{senha}'], 'phone' => '+55{celular|digits}', 'news' => '{novidades}', 'referral' => '{indicacao}', 'terms' => true, 'utm' => ['source' => '{query:utm_source}', 'campaign' => '{query:utm_campaign}']],
    ];

    private static int $n = 0;

    private FakeApi $api;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$site->get(Settings::class)->set('forms.remote_hosts', 'api.exemplo.com.br');
        self::$site->get(Secrets::class)->set('CHAVE_CADASTRO', self::KEY);
        $cs = self::open();
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'variants' => ['escuro' => ['color' => ['background' => '#101418', 'surface' => '#1a2026', 'text' => '#f2f4f6', 'text_soft' => '#b8c0c8', 'line' => '#3a444e', 'primary' => '#7fc8a0', 'on_primary' => '#0c1410']]]]);
        self::$site->ok('form_save', ['changeset_id' => $cs, 'form' => 'cadastro', 'name' => 'Criar conta', 'fields' => self::FIELDS, 'submit' => 'Começar', 'redirect' => '/cadastro-sucesso', 'redirect_preserve_query' => true, 'remote_action' => self::ACTION, 'store_submissions' => false]);
        self::$site->ok('form_save', ['changeset_id' => $cs, 'form' => 'lista', 'name' => 'Lista de espera', 'fields' => [self::FIELDS[1], self::FIELDS[3]], 'success' => 'Você está na lista.', 'remote_action' => ['url' => 'https://api.exemplo.com.br/lista']]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Comece agora', 'path' => '/comece', 'theme_variant' => 'escuro', 'hide_header' => true, 'hide_footer' => true, 'blocks' => [['component' => 'core/form', 'props' => ['form' => 'cadastro']], ['component' => 'core/form', 'props' => ['form' => 'lista']]]]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Conta criada', 'path' => '/cadastro-sucesso', 'blocks' => []]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    protected function setUp(): void
    {
        $this->api = new FakeApi();
    }

    private static function open(): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => 'Cadastro', 'reason' => 'Teste.']), 'changeset_id');
    }

    private function visitor(string $at = '/comece?utm_source=instagram&utm_campaign=volta%20%C3%A0s%20aulas&fbclid=abc&interno=1'): Browser
    {
        $b = new Browser(self::$site);
        $b->ip = '198.51.100.' . ++self::$n;

        return $this->api->in($b)->get($at);
    }

    /**
     * @param array<string, mixed> $change
     *
     * @return array<string, mixed>
     */
    private static function filled(Browser $b, array $change = [], string $form = 'cadastro'): array
    {
        preg_match('/data-enviar="' . $form . '".*?name="_v" value="([^"]+)"/s', $b->body(), $m);

        // Um e-mail por envio: dois iguais em seguida contam como repetição, e isso tem teste próprio.
        return $change + ['_v' => $m[1] ?? '', '_tempo' => '20', 'nome' => 'Ana Lima', 'email' => 'ana' . ++self::$n . '@example.com', 'celular' => '11 98765-4321', 'senha' => self::PASSWORD, 'novidades' => '1', 'indicacao' => ''];
    }

    /** @param array<string, mixed> $in */
    private static function send(Browser $b, array $in, bool $script = false, string $form = 'cadastro'): Browser
    {
        return $b->send('POST', "/_ap/formulario/$form", $in, $script ? ['Accept' => 'application/json', 'Sec-Fetch-Dest' => 'empty', 'Sec-Fetch-Mode' => 'cors'] : [], false);
    }

    private static function code(Outcome $o): string
    {
        return Data::str($o->data, 'error.code', 'sem erro');
    }

    /** Todo o banco e toda a pasta de dados, como texto. */
    private static function everythingKept(): string
    {
        $all = '';
        foreach (self::db()->column('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()') as $t) {
            foreach (self::db()->rows('SELECT * FROM `' . Data::toStr($t) . '`') as $r) {
                $all .= Data::toStr($t) . ' ' . implode('|', array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $r)) . "\n";
            }
        }
        foreach ([self::$site->paths->storage(), self::$site->paths->media()] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $all .= $f . "\n" . file_get_contents((string) $f);
            }
        }

        return $all;
    }

    private static function assertPasswordNowhere(string $where, string $text): void
    {
        foreach ([self::PASSWORD, trim(self::PASSWORD), 'Mandacaru', htmlspecialchars(self::PASSWORD), rawurlencode(self::PASSWORD), base64_encode(self::PASSWORD), hash('sha256', self::PASSWORD), md5(self::PASSWORD)] as $form) {
            self::assertStringNotContainsString($form, $text, $where);
        }
    }

    public function testSignUpReachesTheApiAndGoesOnWithTheCampaign(): void
    {
        $mails = self::db()->int('SELECT COUNT(*) FROM {jobs}');
        $b = $this->visitor();
        self::send($b, $in = self::filled($b));
        self::assertSame(303, $b->status());
        self::assertSame('/cadastro-sucesso/?utm_source=instagram&utm_campaign=volta%20%C3%A0s%20aulas&fbclid=abc', $b->header('Location'), 'só os parâmetros de campanha seguem');
        self::assertCount(1, $this->api->calls);
        $c = $this->api->calls[0];
        self::assertSame('https://api.exemplo.com.br/v1/cadastro', $c['url']);
        self::assertSame(['Bearer ' . self::KEY, 'site', 'application/json'], [$c['headers']['Authorization'], $c['headers']['X-Origem'], $c['headers']['Content-Type']]);
        self::assertEquals([
            'user' => ['name' => 'Ana Lima', 'email' => $in['email'], 'password' => self::PASSWORD], 'phone' => '+5511987654321', 'news' => true, 'terms' => true, 'utm' => ['source' => 'instagram', 'campaign' => 'volta às aulas'],
        ], $c['body'], 'a senha vai inteira, com o espaço do fim; o campo opcional em branco não vai');
        // Nada ficou aqui: nem mensagem, nem e-mail, nem aviso a plugin.
        self::assertSame(0, self::db()->int('SELECT COUNT(*) FROM {form_submissions}'));
        self::assertSame($mails, self::db()->int('SELECT COUNT(*) FROM {jobs}'));
    }

    public function testScriptGetsTheSameAnswers(): void
    {
        $b = $this->visitor();
        $in = self::filled($b, ['_q' => '?utm_source=email&x=1']);
        self::send($b, $in, true);
        self::assertSame([200, '/cadastro-sucesso/?utm_source=email'], [$b->status(), $b->data()['para'] ?? '']);
        $this->api->answer = [409, '{"message": "Este e-mail já tem conta."}'];
        self::send($b, self::filled($this->visitor()), true);
        self::assertSame([422, ['' => 'Este e-mail já tem conta.']], [$b->status(), Data::map($b->data(), 'erros')]);
        self::assertPasswordNowhere('resposta', $b->body());
    }

    public function testErrorsOfTheApiComeBackInTheFormWithoutThePassword(): void
    {
        $this->api->answer = [422, Json::encode(['message' => 'Dados inválidos', 'errors' => ['user.email' => ['Este e-mail já está em uso. <script>alert(1)</script>'], 'phone' => ['Número inválido']]])];
        $b = $this->visitor();
        self::send($b, $in = self::filled($b, ['nome' => 'Ana "Aspas" Lima', 'indicacao' => '<b>Bia</b>']));
        self::assertSame(422, $b->status());
        self::assertSame('no-store, private', $b->header('Cache-Control'));
        self::assertMatchesRegularExpression('#id="e-f-cadastro-email">Este e-mail já está em uso\.[^<]*<#', $b->body(), 'ao lado do campo');
        self::assertMatchesRegularExpression('#id="e-f-cadastro-celular">Número inválido<#', $b->body(), 'phone é o celular no corpo enviado');
        self::assertStringNotContainsString('<script>alert', $b->body());
        // O que a pessoa digitou volta, menos a senha.
        self::assertStringContainsString('value="Ana &quot;Aspas&quot; Lima"', $b->body());
        self::assertStringContainsString('value="' . Data::str($in, 'email') . '"', $b->body());
        self::assertStringContainsString('value="&lt;b&gt;Bia&lt;/b&gt;"', $b->body());
        self::assertMatchesRegularExpression('/<input id="f-cadastro-senha"[^>]* value=""/', $b->body());
        self::assertPasswordNowhere('página de erro', $b->body());
        // A página do erro tem as cores e a moldura da página de origem.
        self::assertStringContainsString('data-theme="escuro"', $b->body());
        self::assertStringNotContainsString('site-topo', $b->body());
        // E a segunda tentativa, a partir dela, não perde a campanha.
        preg_match('/name="_q" value="([^"]*)"/', $b->body(), $q);
        preg_match('/name="_pagina" value="([^"]*)"/', $b->body(), $p);
        self::assertSame('/comece/', $p[1] ?? '');
        $b->url = '/_ap/formulario/cadastro';
        $this->api->answer = [200, ''];
        self::send($b, ['_q' => html_entity_decode($q[1] ?? ''), '_pagina' => '/comece'] + $in);
        self::assertSame('/cadastro-sucesso/?utm_source=instagram&utm_campaign=volta%20%C3%A0s%20aulas&fbclid=abc', $b->header('Location'));
    }

    public function testEveryKindOfFailureHasAReadableAnswer(): void
    {
        $friendly = 'Não conseguimos confirmar o envio agora. Espere um minuto e tente de novo.';
        $refused = 'Não foi possível concluir. Confira os dados e tente de novo.';
        $long = str_repeat('a', 400);
        foreach ([
            'demorou' => [new FetchError('unreachable'), $friendly], 'página no lugar de JSON' => [[500, '<html><h1>Fatal error in /var/www</h1></html>'], $friendly], 'sem corpo' => [[400, ''], $refused], 'desvio' => [[302, ''], $friendly],
            'texto no erro 500' => [[503, '{"error": "Estamos em manutenção até as 14h."}'], 'Estamos em manutenção até as 14h.'], 'erro com objeto' => [[400, '{"error": {"code": "X1", "message": "Convite vencido."}}'], 'Convite vencido.'],
            'só o código' => [[400, '{"error": {"code": "X1"}}'], $refused], 'lista sem campo' => [[400, '{"errors": [{"message": "CPF bloqueado."}]}'], 'CPF bloqueado.'], 'lista com campo' => [[422, '{"detail": [{"loc": ["body", "user", "email"], "msg": "Domínio recusado."}]}'], 'Domínio recusado.'],
            'longo demais' => [[400, Json::encode(['message' => $long])], str_repeat('a', 299) . '…'], 'repete a senha e a chave' => [[400, Json::encode(['message' => 'Senha ' . self::PASSWORD . 'fraca, chave ' . self::KEY])], 'Senha [oculto]fraca, chave [oculto]'],
        ] as $what => [$answer, $text]) {
            $this->api->answer = $answer;
            $b = $this->visitor();
            self::send($b, self::filled($b));
            self::assertSame(422, $b->status(), $what);
            self::assertStringContainsString($text, $b->text(), $what);
            self::assertPasswordNowhere($what, $b->body());
            self::assertStringNotContainsString(self::KEY, $b->body(), $what);
        }
        // O lugar do texto, quando a API usa um próprio.
        $cs = self::open();
        self::$site->ok('form_save', ['changeset_id' => $cs, 'form' => 'proprio', 'name' => 'Próprio', 'fields' => [self::FIELDS[1]], 'remote_action' => ['url' => 'https://api.exemplo.com.br/x', 'error_path' => 'falha.texto']]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Próprio', 'path' => '/proprio', 'blocks' => [['component' => 'core/form', 'props' => ['form' => 'proprio']]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $this->api->answer = [400, '{"message": "genérico", "falha": {"texto": "Convite já usado."}}'];
        $b = $this->visitor('/proprio');
        self::assertStringContainsString('Convite já usado.', self::send($b, self::filled($b, [], 'proprio'), false, 'proprio')->text());
    }

    public function testThePasswordIsNotKeptAnywhere(): void
    {
        $b = $this->visitor();
        self::send($b, self::filled($b));
        $this->api->answer = [500, '{"message": "Erro"}'];
        self::send($b, self::filled($b));
        $this->api->answer = new FetchError('unreachable');
        self::send($b, self::filled($b), true);
        // Um campo errado, e o formulário que guarda mensagens.
        self::send($b, self::filled($b, ['email' => 'nada']));
        $this->api->answer = [200, '{}'];
        $b = $this->visitor();
        self::send($b, self::filled($b, [], 'lista'), false, 'lista');
        self::assertSame('/_ap/formulario/lista/enviado', $b->header('Location'));
        $m = self::$site->get(Submissions::class)->search(['form' => 'lista', 'status' => 'all'], 1, 0)['rows'][0] ?? [];
        self::assertSame(['email'], array_column(Data::maps($m, 'fields'), 'name'), 'a mensagem guardada não cita a senha');
        self::assertSame(self::PASSWORD, end($this->api->calls)['body']['senha'] ?? null, 'sem body, cada campo vai com o próprio nome');
        self::assertGreaterThan(0, self::db()->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'mail.send'"), 'esse formulário avisa a equipe');
        $kept = self::everythingKept();
        self::assertStringContainsString('O formulário não chegou à API', $kept, 'a falha fica no registro');
        self::assertPasswordNowhere('banco e arquivos', $kept);
        self::assertStringNotContainsString(self::KEY, $kept, 'a chave só existe cifrada');
        // E o que quer que ainda seja registrado nesta requisição sai sem ela.
        self::assertSame('x [oculto]', Redactor::text('x ' . self::PASSWORD));
    }

    public function testTheSameSignUpIsNotSentTwice(): void
    {
        self::sameWindow();
        $b = $this->visitor();
        $in = self::filled($b);
        self::send($b, $in);
        self::send($b, $in);
        self::assertSame(303, $b->status(), 'quem clicou duas vezes também chega à página seguinte');
        self::assertCount(1, $this->api->calls);
        // Recusado não conta: corrigir e tentar de novo precisa chegar à API, quantas vezes for.
        $this->api->answer = [422, '{"message": "Senha fraca"}'];
        $b = $this->visitor();
        $in = self::filled($b);
        for ($i = 0; $i < 4; ++$i) {
            self::assertStringContainsString('Senha fraca', self::send($b, $in)->text());
        }
        self::assertCount(5, $this->api->calls);
        $this->api->answer = [201, ''];
        self::assertSame(303, self::send($b, $in)->status());
        self::assertCount(6, $this->api->calls);
        Clock::freeze(Clock::sql('+3 minutes'));
        self::send($b, $in);
        self::assertCount(7, $this->api->calls, 'passado o tempo, é um pedido novo');
    }

    public function testManyPeopleBehindOneAddressCanSignUp(): void
    {
        self::sameWindow();
        $b = $this->visitor();
        // Sem os dados, o envio conta no limite e não chega à API.
        $empty = ['_v' => self::filled($b)['_v']];
        $status = [];
        for ($i = 0; $i < 61; ++$i) {
            $status[] = self::send($b, $empty, true)->status();
        }
        self::assertSame(array_fill(0, 60, 422), array_slice($status, 0, 60));
        self::assertSame(429, $status[60]);
        // O formulário comum continua com o limite dele, e os cadastros não o gastaram.
        $cs = self::open();
        self::$site->ok('form_save', ['changeset_id' => $cs, 'form' => 'recado', 'name' => 'Recado', 'fields' => [['name' => 'texto', 'type' => 'long_text', 'label' => 'Texto', 'required' => true]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $status = [];
        for ($i = 0; $i < 11; ++$i) {
            $status[] = self::send($b, [], true, 'recado')->status();
        }
        self::assertNotContains(429, array_slice($status, 0, 10));
        self::assertSame(429, $status[10]);
        self::assertSame([], $this->api->calls);
    }

    public function testSpamNeverReachesTheApiAndIsNotToldItWorked(): void
    {
        foreach ([['_site' => 'x'], ['_tempo' => '0']] as $bot) {
            $b = $this->visitor();
            self::send($b, self::filled($b, $bot));
            self::assertSame(422, $b->status());
        }
        self::assertSame([], $this->api->calls);
        $b = $this->visitor();
        self::assertSame(403, $b->send('POST', '/_ap/formulario/cadastro', self::filled($b), ['Sec-Fetch-Site' => 'cross-site'], false)->status());
        self::assertSame([], $this->api->calls);
    }

    public function testFieldRulesAreCheckedOnTheServer(): void
    {
        $b = $this->visitor();
        self::assertStringContainsString('minlength="3"', $b->body());
        self::assertMatchesRegularExpression('/<input id="f-cadastro-senha" name="senha" type="password" value="" maxlength="200" autocomplete="new-password" minlength="8" pattern="[^"]+" title="[^"]+" data-erro="[^"]+" required>/', $b->body());
        self::assertStringContainsString('data-mascara="(00) 0000-0000|(00) 00000-0000" inputmode="numeric"', $b->body());
        self::assertMatchesRegularExpression('/<button class="mostrar-senha como-link" type="button" data-mostrar="f-cadastro-senha"[^>]* hidden>Mostrar senha</', $b->body(), 'sem script o botão não aparece');
        foreach ([
            [['nome' => 'Al'], 'Digite pelo menos 3 caracteres.'], [['celular' => '1198'], 'Digite o celular com DDD.'], [['senha' => 'curta1'], 'Use 8 caracteres ou mais, com um número.'], [['senha' => 'semnumero'], 'Use 8 caracteres ou mais, com um número.'],
            [['senha' => ''], 'Preencha este campo.'], [['senha' => ['a']], 'Preencha este campo.'], [['senha' => str_repeat('a1', 101)], 'Use 8 caracteres ou mais, com um número.'],
        ] as [$in, $text]) {
            $b = $this->visitor();
            self::assertStringContainsString($text, self::send($b, self::filled($b, $in))->text());
            self::assertSame(422, $b->status());
        }
        self::assertSame([], $this->api->calls);
        // Só o que foi digitado fora do formato da máscara muda de forma; quem está sem script digita como quiser.
        $b = $this->visitor();
        self::send($b, self::filled($b, ['celular' => '11987654321'], 'lista'), false, 'lista');
        self::assertSame(303, $b->status());
    }

    public function testMistakesInTheDefinitionAreExplained(): void
    {
        $cs = self::open();
        $save = static fn (array $a): Outcome => self::$site->call('form_save', $a + ['changeset_id' => $cs, 'form' => 'novo', 'name' => 'Novo', 'fields' => [self::FIELDS[1], self::FIELDS[3]]]);
        $url = 'https://api.exemplo.com.br/x';
        foreach ([
            'senha sem destino' => [[], 'needs remote_action'], 'nada guardado e sem destino' => [['fields' => [self::FIELDS[1]], 'store_submissions' => false], 'would be lost'],
            'domínio não liberado' => [['remote_action' => ['url' => 'https://mal.example/x']], 'has not allowed forms to be sent to mal.example'], 'sem https' => [['remote_action' => ['url' => 'http://api.exemplo.com.br/x']], 'full https://'], 'outra porta' => [['remote_action' => ['url' => 'https://api.exemplo.com.br:8443/x']], 'standard port'],
            'chave no endereço' => [['remote_action' => ['url' => $url . '?api_key=abc']], 'visible to anyone'], 'chave escrita' => [['remote_action' => ['url' => $url, 'headers' => ['X-Api-Key' => 'abc123']]], 'Never write the value here'], 'chave no corpo' => [['remote_action' => ['url' => $url, 'body' => ['token' => 'abc', 'p' => '{senha}']]], 'Never write the value here'],
            'segredo que não existe' => [['remote_action' => ['url' => $url, 'headers' => ['Authorization' => 'Bearer {secret:OUTRA}']]], 'no secret named OUTRA'], 'campo que não existe' => [['remote_action' => ['url' => $url, 'body' => ['a' => '{nada}', 'p' => '{senha}']]], 'no field \"nada\"'],
            'senha que não vai' => [['remote_action' => ['url' => $url, 'body' => ['email' => '{email}']]], 'is not sent anywhere'], 'campo no cabeçalho' => [['remote_action' => ['url' => $url, 'headers' => ['X-Senha' => '{senha}']]], 'only {secret:NAME}'], 'cabeçalho do servidor' => [['remote_action' => ['url' => $url, 'headers' => ['Host' => 'x']]], 'not accepted'],
            'espaço que não se entende' => [['remote_action' => ['url' => $url, 'body' => ['a' => '{{email}}', 'p' => '{senha}']]], 'is not understood'],
            'padrão inválido' => [['fields' => [['name' => 'a', 'type' => 'text', 'label' => 'A', 'pattern' => 'a)|(b']]], 'not a valid regular expression'], 'verbo do PCRE' => [['fields' => [['name' => 'a', 'type' => 'text', 'label' => 'A', 'pattern' => '(*LIMIT_MATCH=9)a']]], 'not a valid regular expression'], 'regra no tipo errado' => [['fields' => [['name' => 'a', 'type' => 'date', 'label' => 'A', 'min_length' => 3]]], 'only for'],
        ] as $what => [$in, $text]) {
            $o = $save($in);
            self::assertSame('invalid_form', self::code($o), $what);
            self::assertStringContainsString($text, Json::encode($o->data), $what);
        }
        self::assertSame('invalid_arguments', self::code($save(['remote_action' => ['url' => $url, 'method' => 'GET']])));
        // O que foi recusado também passa pelo histórico, e ele não pode guardar a chave que alguém escreveu por engano.
        self::assertSame(0, self::db()->int("SELECT COUNT(*) FROM {audit_log} WHERE CAST(detail AS CHAR) LIKE '%abc123%'"));
    }

    public function testAgentsSeeNamesAndNeverValues(): void
    {
        $r = self::$site->ok('form_list', []);
        self::assertSame(['allowed_hosts' => ['api.exemplo.com.br'], 'secrets' => ['CHAVE_CADASTRO'], 'turnstile' => false, 'turnstile_forward' => false], $r['integrations']);
        self::assertStringContainsString('{secret:CHAVE_CADASTRO}', Json::encode($r));
        foreach ([$r, self::$site->ok('settings_get', []), self::$site->ok('site_overview', []), self::$site->ok('changeset_list', [])] as $out) {
            self::assertStringNotContainsString(self::KEY, Json::encode($out));
        }
        self::assertStringNotContainsString('api.exemplo.com.br', $this->visitor()->body(), 'a página não diz para onde o formulário envia');
        self::assertSame('invalid_settings', self::code(self::$site->call('settings_update', ['settings' => ['forms.remote_hosts' => 'mal.example']])));
        // Uma variável do servidor também serve de segredo.
        $_SERVER['AGENTPRESS_SECRET_DO_SERVIDOR'] = 'valor-do-ambiente';
        try {
            self::assertSame(['CHAVE_CADASTRO' => true, 'DO_SERVIDOR' => false], self::$site->get(Secrets::class)->names());
            self::assertSame('valor-do-ambiente', self::$site->get(Secrets::class)->get('DO_SERVIDOR'));
        } finally {
            unset($_SERVER['AGENTPRESS_SECRET_DO_SERVIDOR']);
        }
    }

    public function testTheOwnerDecidesWhereFormsMaySend(): void
    {
        $p = (new Browser(self::$site))->login()->get('/painel/pessoas/mensagens');
        self::assertStringContainsString('api.exemplo.com.br', $p->body());
        self::assertStringContainsString('CHAVE_CADASTRO', $p->text());
        self::assertStringNotContainsString(self::KEY, $p->body());
        $p->post('/painel/pessoas/integracoes', ['acao' => 'dominios', 'hosts' => 'api.exemplo.com.br, isto não']);
        self::assertStringContainsString('Confira os domínios', $p->text());
        $p->get('/painel/pessoas/mensagens')->post('/painel/pessoas/integracoes', ['acao' => 'guardar', 'name' => 'outra_chave', 'secret_value' => 'valor muito secreto']);
        self::assertStringContainsString('OUTRA_CHAVE', $p->text());
        self::assertSame('valor muito secreto', self::$site->again()->get(Secrets::class)->get('OUTRA_CHAVE'));
        $p->post('/painel/pessoas/integracoes', ['acao' => 'apagar', 'name' => 'OUTRA_CHAVE']);
        self::assertStringNotContainsString('OUTRA_CHAVE', $p->get('/painel/pessoas/mensagens')->text());
        $p->post('/painel/pessoas/integracoes', ['acao' => 'dominios', 'hosts' => 'https://outra.example/']);
        self::assertSame('outra.example', self::$site->again()->get(Settings::class)->str('forms.remote_hosts'));

        // Fora da lista, o formulário que já está no ar para de enviar, e o diagnóstico diz por quê.
        $b = $this->visitor();
        self::send($b, self::filled($b));
        self::assertSame([422, []], [$b->status(), $this->api->calls]);
        $d = Json::encode(self::$site->again()->ok('site_diagnose', []));
        self::assertStringContainsString('forms_that_cannot_send', $d);
        self::assertStringContainsString('has not allowed forms to be sent to api.exemplo.com.br', $d);
        // Mudar outra coisa no formulário continua possível.
        self::$site->again()->ok('form_save', ['changeset_id' => self::open(), 'form' => 'cadastro', 'submit' => 'Criar conta']);
        self::$site->get(Settings::class)->set('forms.remote_hosts', 'api.exemplo.com.br');

        // Visualizador não mexe nisso.
        self::$site->get(Users::class)->create('vera@example.com', 'Vera', Site::PASSWORD, 'viewer', 'pt-BR');
        self::assertSame(403, (new Browser(self::$site))->login('vera@example.com')->post('/painel/pessoas/integracoes', ['acao' => 'dominios', 'hosts' => 'x.example'])->status());
    }

    public function testAnAllowedNameThatPointsInsideIsRefused(): void
    {
        foreach (['127.0.0.1', '10.0.0.5', '169.254.169.254'] as $ip) {
            $this->api->ip = $ip;
            $b = $this->visitor();
            self::send($b, self::filled($b));
            self::assertSame([422, []], [$b->status(), $this->api->calls], $ip);
        }
    }

    public function testRemovingTheActionMakesItACommonFormAgain(): void
    {
        $cs = self::open();
        self::$site->ok('form_save', ['changeset_id' => $cs, 'form' => 'lista', 'fields' => [self::FIELDS[1]], 'remote_action' => null]);
        $f = Data::maps(self::$site->ok('form_list', ['form' => 'lista', 'changeset_id' => $cs]), 'forms')[0];
        self::assertArrayNotHasKey('remote_action', $f);
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
        self::assertInstanceOf(SafeHttp::class, $this->api);
    }

    /** O HTML abaixo saiu da versão anterior às integrações, com um campo de cada tipo. As quebras de linha entre os campos são só daqui. */
    public function testAFormFromBeforeStaysTheSame(): void
    {
        $fields = [
            ['name' => 'nome', 'type' => 'text', 'label' => 'Nome', 'required' => true], ['name' => 'apelido', 'type' => 'text', 'label' => 'Apelido', 'help' => 'Se tiver'], ['name' => 'email', 'type' => 'email', 'label' => 'E', 'required' => true], ['name' => 'fone', 'type' => 'phone', 'label' => 'F'],
            ['name' => 'n', 'type' => 'number', 'label' => 'N', 'min' => 1, 'max' => 3], ['name' => 'd', 'type' => 'date', 'label' => 'D'], ['name' => 's', 'type' => 'select', 'label' => 'S', 'options' => ['a', 'b']], ['name' => 'c', 'type' => 'choice', 'label' => 'C', 'options' => ['a', 'b'], 'required' => true],
            ['name' => 'cs', 'type' => 'choices', 'label' => 'CS', 'options' => ['a', 'b']], ['name' => 'ok', 'type' => 'checkbox', 'label' => 'OK'], ['name' => 'm', 'type' => 'long_text', 'label' => 'M'],
        ];
        $cs = self::open();
        self::$site->ok('form_save', ['changeset_id' => $cs, 'form' => 'tudo', 'name' => 'Tudo', 'consent' => "Aceito.\nSim.", 'redirect' => '/contato', 'submit' => 'Vai', 'fields' => $fields]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Tudo', 'path' => '/tudo', 'blocks' => [['component' => 'core/form', 'props' => ['form' => 'tudo']]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertSame(1, preg_match('#<form class="formulario".*?</form>#s', $this->visitor('/tudo')->body(), $m));
        $expected = <<<'HTML'
            <form class="formulario" method="post" action="/_ap/formulario/tudo" data-enviar="tudo"><div class="campo"><label for="f-tudo-nome">Nome</label><input id="f-tudo-nome" name="nome" type="text" value="" maxlength="300" autocomplete="name" required></div>
            <div class="campo"><label for="f-tudo-apelido">Apelido <span class="opcional">(opcional)</span></label><input id="f-tudo-apelido" name="apelido" type="text" value="" maxlength="300" aria-describedby="d-f-tudo-apelido"><small id="d-f-tudo-apelido">Se tiver</small></div>
            <div class="campo"><label for="f-tudo-email">E</label><input id="f-tudo-email" name="email" type="email" value="" maxlength="190" autocomplete="email" required></div>
            <div class="campo"><label for="f-tudo-fone">F <span class="opcional">(opcional)</span></label><input id="f-tudo-fone" name="fone" type="tel" value="" maxlength="40" autocomplete="tel"></div>
            <div class="campo"><label for="f-tudo-n">N <span class="opcional">(opcional)</span></label><input id="f-tudo-n" name="n" type="number" value="" step="any" min="1" max="3"></div>
            <div class="campo"><label for="f-tudo-d">D <span class="opcional">(opcional)</span></label><input id="f-tudo-d" name="d" type="date" value=""></div>
            <div class="campo"><label for="f-tudo-s">S <span class="opcional">(opcional)</span></label><select id="f-tudo-s" name="s"><option value="">Escolha</option><option>a</option><option>b</option></select></div>
            <fieldset data-campo="c"><legend>C</legend><div class="opcao"><input id="f-tudo-c-0" name="c" type="radio" value="a" required><label for="f-tudo-c-0">a</label></div><div class="opcao"><input id="f-tudo-c-1" name="c" type="radio" value="b" required><label for="f-tudo-c-1">b</label></div></fieldset>
            <fieldset data-campo="cs"><legend>CS <span class="opcional">(opcional)</span></legend><div class="opcao"><input id="f-tudo-cs-0" name="cs[]" type="checkbox" value="a"><label for="f-tudo-cs-0">a</label></div><div class="opcao"><input id="f-tudo-cs-1" name="cs[]" type="checkbox" value="b"><label for="f-tudo-cs-1">b</label></div></fieldset>
            <div class="campo"><div class="opcao"><input id="f-tudo-ok" name="ok" type="checkbox" value="1"><label for="f-tudo-ok">OK <span class="opcional">(opcional)</span></label></div></div>
            <div class="campo"><label for="f-tudo-m">M <span class="opcional">(opcional)</span></label><textarea id="f-tudo-m" name="m" rows="6" maxlength="5000"></textarea></div>
            <div class="campo"><div class="opcao"><input id="f-tudo-aceite" name="_aceite" type="checkbox" value="1" required><label for="f-tudo-aceite">Aceito.<br />
            Sim.</label></div></div>
            <p class="extra" aria-hidden="true"><label>Deixe este campo em branco <input name="_site" type="text" tabindex="-1" autocomplete="off"></label></p><input type="hidden" name="_v" value="VERSAO"><button class="botao" type="submit">Vai</button></form>
            HTML;
        self::assertSame(preg_replace('#(</div>|</fieldset>)\n#', '$1', $expected), preg_replace('/name="_v" value="[^"]+"/', 'name="_v" value="VERSAO"', $m[0]));
        // Nada do que é novo entra em um formulário que não pediu.
        $saved = Data::maps(self::$site->ok('form_list', ['form' => 'tudo']), 'forms')[0];
        self::assertSame([], array_intersect(['remote_action', 'store_submissions', 'redirect_preserve_query'], array_keys($saved)));
        self::assertEquals($fields, Data::maps($saved, 'fields'));
    }

    /** Endpoint que só entende o formato dos formulários da web, e a volta para um endereço de fora com os parâmetros escolhidos. */
    public function testFormEncodedAndAnOutsideDestination(): void
    {
        $cs = self::open();
        $form = ['changeset_id' => $cs, 'form' => 'trial', 'name' => 'Teste grátis', 'fields' => self::FIELDS, 'store_submissions' => false, 'redirect' => 'https://app.exemplo.com.br/entrar?origem=site', 'redirect_preserve_query' => true, 'redirect_params' => ['oppref'],
            'remote_action' => ['url' => 'https://api.exemplo.com.br/trial', 'format' => 'form', 'body' => ['user' => ['email' => '{email}', 'password' => '{senha}'], 'news' => '{novidades}', 'phone' => '{celular|digits}', 'tags' => ['a', 'b'], 'referral' => '{indicacao}', 'oppref' => '{query:oppref}']]];
        foreach ([['redirect' => 'http://sem-cifra.example/x'], ['redirect' => '//fora.example/x'], ['redirect' => 'https://ana:senha@fora.example/'], ['redirect' => 'javascript:alert(1)'], ['redirect_params' => ['a b']], ['redirect_params' => ['previa']], ['remote_action' => ['format' => 'xml'] + $form['remote_action']], ['captcha' => 'recaptcha']] as $bad) {
            self::assertContains(self::code(self::$site->call('form_save', $bad + $form)), ['invalid_form', 'invalid_arguments'], Json::encode($bad));
        }
        self::$site->ok('form_save', $form);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Teste', 'path' => '/trial', 'blocks' => [['component' => 'core/form', 'props' => ['form' => 'trial']]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

        $b = $this->visitor('/trial?oppref=X1%262&utm_source=instagram&interno=1&origem=falsa');
        self::assertMatchesRegularExpression("#form-action 'self' https://app\\.exemplo\\.com\\.br;#", $b->header('Content-Security-Policy'));
        self::send($b, self::filled($b, ['email' => 'ana@example.com', 'novidades' => null], 'trial') + ['_q' => '?oppref=X1%262&utm_source=instagram&interno=1&origem=falsa'], true, 'trial');
        self::assertSame(200, $b->status(), $b->body());
        self::assertSame('https://app.exemplo.com.br/entrar?origem=site&oppref=X1%262&utm_source=instagram', Data::str($b->data(), 'para'), 'só os nomes escolhidos, e o que o destino já diz não muda');
        self::assertSame('application/x-www-form-urlencoded', $this->api->calls[0]['headers']['Content-Type']);
        parse_str($this->api->calls[0]['raw'], $got);
        self::assertEquals(['user' => ['email' => 'ana@example.com', 'password' => self::PASSWORD], 'news' => '0', 'phone' => '11987654321', 'tags' => ['a', 'b'], 'oppref' => 'X1&2'], $got);
        // Sem script, o servidor redireciona.
        $c = $this->visitor('/trial');
        self::send($c, self::filled($c, [], 'trial'), false, 'trial');
        self::assertSame([303, 'https://app.exemplo.com.br/entrar?origem=site'], [$c->status(), $c->header('Location')]);
        // Um formulário de antes não ganhou nada no que está gravado.
        self::assertSame([], array_intersect(['redirect_params', 'captcha'], array_keys(Data::maps(self::$site->ok('form_list', ['form' => 'cadastro']), 'forms')[0])));
    }

    public function testTurnstileDecidesOnTheServer(): void
    {
        $cs = self::open();
        $form = ['changeset_id' => $cs, 'form' => 'protegido', 'name' => 'Protegido', 'fields' => [self::FIELDS[1]], 'captcha' => 'turnstile'];
        $o = self::$site->call('form_save', $form);
        self::assertStringContainsString('has not saved the Cloudflare Turnstile keys', Json::encode($o->data));
        $settings = self::$site->get(Settings::class);
        $settings->set('forms.turnstile_site_key', '1x00000000000000000000AA');
        $settings->set('forms.turnstile_secret', 'chave-do-turnstile-0987654321');
        self::$site->ok('form_save', $form);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Protegido', 'path' => '/protegido', 'blocks' => [['component' => 'core/form', 'props' => ['form' => 'protegido']]]]);
        $p = (new Browser(self::$site))->get(Data::str(self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/protegido']), 'url'));
        self::assertStringNotContainsString('challenges.cloudflare.com', $p->body() . $p->header('Content-Security-Policy'), 'a prévia não chama ninguém de fora');
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $b = $this->visitor('/protegido');
        self::assertStringContainsString('class="formulario-verificacao cf-turnstile" data-sitekey="1x00000000000000000000AA"', $b->body());
        self::assertStringContainsString('<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>', $b->body());
        $csp = $b->header('Content-Security-Policy');
        self::assertMatchesRegularExpression('#script-src [^;]*https://challenges\\.cloudflare\\.com;.*frame-src https://challenges\\.cloudflare\\.com;#', $csp);
        self::assertStringNotContainsString('cloudflare', $this->visitor()->body() . $this->visitor()->header('Content-Security-Policy'), 'só na página que usa');
        self::assertStringNotContainsString('chave-do-turnstile', $b->body());

        $before = self::db()->int('SELECT COUNT(*) FROM {form_submissions}');
        $filled = self::filled($b, [], 'protegido');
        $try = static fn (string $answer): Browser => self::send($b, ['cf-turnstile-response' => $answer] + $filled, true, 'protegido');
        self::assertSame(422, $try('')->status(), 'sem resposta nem pergunta ao Turnstile');
        self::assertSame([], $this->api->calls);
        $this->api->answer = [200, '{"success": false, "error-codes": ["timeout-or-duplicate"]}'];
        self::assertSame(422, $try('resposta-velha')->status());
        self::assertStringContainsString('antirrobô', Data::str($b->data(), 'mensagem'));
        self::assertSame(['https://challenges.cloudflare.com/turnstile/v0/siteverify', ['secret' => 'chave-do-turnstile-0987654321', 'response' => 'resposta-velha']], array_merge(...array_map(static fn (array $c): array => [$c['url'], $c['body']], $this->api->calls)));
        $this->api->answer = new FetchError('timeout');
        self::assertSame(422, $try('resposta')->status(), 'sem o Turnstile, o envio não passa');
        self::assertSame($before, self::db()->int('SELECT COUNT(*) FROM {form_submissions}'));
        $this->api->answer = [200, '{"success": true}'];
        self::assertSame(200, $try('resposta-boa')->status(), $b->body());
        self::assertSame($before + 1, self::db()->int('SELECT COUNT(*) FROM {form_submissions}'));

        // As chaves não saem pelas ferramentas nem mudam por elas, e a falta delas aparece no diagnóstico.
        self::assertStringNotContainsString('chave-do-turnstile', Json::encode(self::$site->ok('settings_get')) . Json::encode(self::$site->ok('form_list')) . self::everythingKept());
        self::assertSame('invalid_settings', self::code(self::$site->call('settings_update', ['settings' => ['forms.turnstile_secret' => 'x']])));
        $settings->set('forms.turnstile_secret', '');
        self::assertStringContainsString('Turnstile', Json::encode(self::$site->ok('site_diagnose')));
        self::assertSame(422, $try('resposta-boa')->status(), 'sem a chave, nada passa');
    }

    /** @param array<string, mixed> $more */
    private static function linked(string $name, array $more): Outcome
    {
        $cs = self::open();
        $o = self::$site->call('form_save', $more + ['changeset_id' => $cs, 'form' => $name, 'name' => 'Conta', 'fields' => self::FIELDS, 'store_submissions' => false]);
        if ($o->error) {
            self::$site->ok('changeset_discard', ['changeset_id' => $cs]);

            return $o;
        }
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Página ' . $name, 'path' => "/$name", 'blocks' => [['component' => 'core/form', 'props' => ['form' => $name]]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

        return $o;
    }

    public function testAttributionReachesTheApi(): void
    {
        self::linked('atribuicao', ['redirect' => '/cadastro-sucesso', 'remote_action' => ['url' => 'https://api.exemplo.com.br/v1/cadastro', 'headers' => ['X-Client-Platform' => 'web', 'X-Clique' => '{cookie:casa_gclid}', 'X-Pagina' => '{page_url}'], 'body' => [
            'email' => '{email}', 'password' => '{senha}', 'page' => '{page_url}', 'fbc' => '{cookie:_fbc}', 'fbp' => '{cookie:_fbp}', 'gclid' => '{cookie:casa_gclid}',
        ]]]);
        $settings = self::$site->get(Settings::class);
        $consent = $settings->bool('consent.enabled');
        try {
            $settings->set('consent.enabled', false);
            $b = $this->visitor('/atribuicao/?utm_source=insta&previa=chave');
            $b->cookies += ['_fbc' => 'fb.1.170.abc', 'casa_gclid' => "Cj0\r\nX-Outro: 1", 'ap_sessao' => 'nunca'];
            self::send($b, self::filled($b, form: 'atribuicao'), form: 'atribuicao');
            self::assertSame(303, $b->status(), $b->text());
            $c = $this->api->calls[0];
            $page = 'https://casa.example/atribuicao/?utm_source=insta';
            self::assertSame(['web', $page], [$c['headers']['X-Client-Platform'], $c['headers']['X-Pagina']]);
            self::assertDoesNotMatchRegularExpression('/[\r\n]/', $c['headers']['X-Clique'], 'um cookie não abre outro cabeçalho');
            $body = Data::toMap($c['body']);
            self::assertSame([$page, 'fb.1.170.abc'], [$body['page'], $body['fbc']]);
            self::assertArrayNotHasKey('fbp', $body, 'o cookie que a pessoa não tem não vai');
            self::assertStringNotContainsString('nunca', $c['raw']);

            // Com o aviso de cookies, só depois do aceite de marketing.
            $settings->set('consent.enabled', true);
            $id = str_repeat('0', 26);
            foreach (['' => false, "$id.1.0" => false, "$id.0.1" => true] as $choice => $goes) {
                $b = $this->visitor('/atribuicao/');
                $b->cookies += ['_fbc' => 'fb.1.170.abc'] + ($choice === '' ? [] : [\AgentPress\Analytics\Consent::COOKIE => $settings->str('consent.version') . '.' . $choice]);
                self::send($b, self::filled($b, form: 'atribuicao'), form: 'atribuicao');
                $last = end($this->api->calls);
                self::assertNotFalse($last);
                self::assertSame($goes, isset(Data::toMap($last['body'])['fbc']), $choice);
            }
        } finally {
            $settings->set('consent.enabled', $consent);
        }
        foreach (['{cookie:ap_sessao}', '{cookie:PHPSESSID}', '{cookie:access_token}', '{cookie:a b}', '{cookie:}'] as $hole) {
            $o = self::linked('ruim', ['remote_action' => ['url' => 'https://api.exemplo.com.br/x', 'body' => ['a' => $hole, 's' => '{senha}']]]);
            self::assertStringContainsString('remote_action.body.a', Json::encode($o->data), $hole);
        }
    }

    public function testTheApiChecksTheTurnstileToken(): void
    {
        $action = ['url' => 'https://api.exemplo.com.br/v1/cadastro', 'body' => ['email' => '{email}', 'password' => '{senha}', 'turnstileToken' => '{turnstile_token}']];
        $forward = ['captcha' => 'turnstile', 'captcha_mode' => 'forward', 'remote_action' => $action];
        $settings = self::$site->get(Settings::class);
        $keys = ['forms.turnstile_site_key' => $settings->str('forms.turnstile_site_key'), 'forms.turnstile_secret' => $settings->str('forms.turnstile_secret')];
        array_map(static fn (string $k) => $settings->set($k, ''), array_keys($keys));
        self::assertStringContainsString('site key', Json::encode(self::linked('ruim', $forward)->data), 'sem a chave pública não há como mostrar a verificação');
        $settings->set('forms.turnstile_site_key', '1x00000000000000000000AA');
        try {
            // Encaminhar não exige a chave secreta aqui: quem a tem é a API.
            self::assertSame('', $settings->str('forms.turnstile_secret'));
            self::assertFalse(self::linked('repassa', $forward)->error);
            foreach ([['captcha_mode' => 'check'] + $forward, ['captcha' => 'none'] + $forward, ['remote_action' => ['body' => ['s' => '{senha}']] + $action] + $forward, ['remote_action' => []] + $forward] as $bad) {
                self::assertTrue(self::linked('ruim', $bad)->error, Json::encode($bad));
            }
            $token = '0.' . str_repeat('Ab-_', 30);
            $b = $this->visitor('/repassa');
            self::assertStringContainsString('1x00000000000000000000AA', $b->body());
            self::send($b, self::filled($b, ['cf-turnstile-response' => $token], 'repassa'), form: 'repassa');
            self::assertSame(303, $b->status(), $b->text());
            self::assertCount(1, $this->api->calls, 'só a API recebe o token: a Cloudflare não é consultada daqui');
            self::assertSame($token, Data::toMap($this->api->calls[0]['body'])['turnstileToken']);
            self::assertStringNotContainsString($token, self::everythingKept());

            // Sem token, ou com algo que não pode ser um, a API nem é chamada.
            $this->api->calls = [];
            foreach (['', 'com espaço', "a\nb", str_repeat('a', 2049)] as $no) {
                $b = $this->visitor('/repassa');
                self::send($b, self::filled($b, ['cf-turnstile-response' => $no], 'repassa'), form: 'repassa');
                self::assertSame(422, $b->status());
            }
            self::assertSame([], $this->api->calls);
        } finally {
            array_map(static fn (string $k, string $v) => $settings->set($k, $v), array_keys($keys), $keys);
        }
    }

    public function testKnownStatusHasItsOwnTextAndLink(): void
    {
        $known = ['409' => ['message' => 'Este e-mail já tem conta.', 'link_label' => 'Entrar', 'link_url' => 'https://app.exemplo.com.br/entrar'], '429' => ['message' => 'Muitas tentativas. Espere um pouco.']];
        $action = ['url' => 'https://api.exemplo.com.br/v1/cadastro', 'body' => ['email' => '{email}', 'password' => '{senha}']];
        self::linked('conhecida', ['redirect' => '/cadastro-sucesso', 'redirect_preserve_query' => true, 'remote_action' => $action + ['on_status' => $known]]);
        $this->api->answer = [409, '{"message": "E_DUPLICATE", "errors": {"email": "taken"}}'];
        $b = $this->visitor('/conhecida?utm_source=insta');
        self::send($b, self::filled($b, form: 'conhecida'), form: 'conhecida');
        self::assertSame(422, $b->status());
        self::assertStringContainsString('Este e-mail já tem conta.', $b->body());
        self::assertStringContainsString('<a href="https://app.exemplo.com.br/entrar?utm_source=insta">Entrar</a>', $b->body());
        self::assertStringNotContainsString('E_DUPLICATE', $b->body());
        $b = $this->visitor('/conhecida');
        self::send($b, self::filled($b, form: 'conhecida'), true, 'conhecida');
        self::assertSame(['Este e-mail já tem conta.', ['texto' => 'Entrar', 'url' => 'https://app.exemplo.com.br/entrar']], [$b->data()['mensagem'], $b->data()['link']]);
        $this->api->answer = [429, ''];
        $b = $this->visitor('/conhecida');
        self::send($b, self::filled($b, form: 'conhecida'), true, 'conhecida');
        self::assertSame(['Muitas tentativas. Espere um pouco.', false], [$b->data()['mensagem'], isset($b->data()['link'])]);
        $this->api->answer = [400, '{"message": "Outro erro."}'];
        $b = $this->visitor('/conhecida');
        self::send($b, self::filled($b, form: 'conhecida'), true, 'conhecida');
        self::assertSame('Outro erro.', $b->data()['mensagem'], 'o que não está no mapa continua como antes');
        foreach ([['200' => ['message' => 'x']], ['409' => ['link_label' => 'a', 'link_url' => '/b']], ['409' => ['message' => 'x', 'link_label' => 'só o texto']], ['409' => ['message' => 'x', 'link_label' => 'a', 'link_url' => 'javascript:alert(1)']], ['409' => ['message' => 'x', 'html' => '<b>']]] as $bad) {
            self::assertTrue(self::linked('ruim', ['remote_action' => $action + ['on_status' => $bad]])->error, Json::encode($bad));
        }
    }

    public function testNextPageGetsTheStateTheFormNames(): void
    {
        $action = ['url' => 'https://api.exemplo.com.br/v1/cadastro', 'body' => ['email' => '{email}', 'password' => '{senha}']];
        $state = ['via' => 'session', 'values' => ['passo' => '{response:nextStep}', 'email' => '{email}']];
        self::linked('segue', ['redirect' => '/cadastro-sucesso', 'redirect_state' => $state, 'remote_action' => $action]);
        $this->api->answer = [201, '{"nextStep": "verify-email", "accessToken": "segredo-da-api"}'];
        $b = $this->visitor('/segue');
        self::send($b, $in = self::filled($b, form: 'segue'), true, 'segue');
        self::assertEquals(['/cadastro-sucesso/', ['passo' => 'verify-email', 'email' => $in['email']]], [$b->data()['para'], $b->data()['estado']]);
        self::assertStringNotContainsString('segredo-da-api', $b->body());
        self::assertPasswordNowhere('estado', $b->body());
        // Sem script não há onde guardar: a pessoa segue, e o endereço não ganha o e-mail dela.
        $b = $this->visitor('/segue');
        self::send($b, self::filled($b, form: 'segue'), form: 'segue');
        self::assertSame('/cadastro-sucesso/', $b->header('Location'));

        self::linked('segue-endereco', ['redirect' => 'https://api.exemplo.com.br/continuar?a=1', 'redirect_state' => ['via' => 'query'] + $state, 'remote_action' => $action]);
        $b = $this->visitor('/segue-endereco');
        self::send($b, $in = self::filled($b, form: 'segue-endereco'), form: 'segue-endereco');
        parse_str((string) parse_url($b->header('Location'), PHP_URL_QUERY), $q);
        self::assertStringStartsWith('https://api.exemplo.com.br/continuar?a=1&', $b->header('Location'));
        self::assertEquals(['a' => '1', 'passo' => 'verify-email', 'email' => $in['email']], $q);
        foreach ([['redirect' => 'https://fora.example/x', 'redirect_state' => ['via' => 'query'] + $state], ['redirect' => '/x', 'redirect_state' => ['values' => ['s' => '{senha}']]], ['redirect' => '/x', 'redirect_state' => ['values' => ['t' => '{response:accessToken}']]], ['redirect_state' => $state]] as $bad) {
            self::assertStringContainsString('redirect_state', Json::encode(self::linked('ruim', $bad + ['remote_action' => $action])->data), Json::encode($bad));
        }
    }
}
