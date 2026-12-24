<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use AgentPress\Database\Db;
use AgentPress\Log\Redactor;
use AgentPress\Net\FetchError;
use AgentPress\Net\SafeHttp;
use AgentPress\Security\RateLimiter;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\System\DailyTask;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;

/**
 * Aplicativos conhecidos. Dois caminhos: o aplicativo publica um documento de metadados e usa o endereço
 * dele como identificador (CIMD), ou se registra na hora (registro dinâmico).
 */
final readonly class Clients implements ClientRepositoryInterface, DailyTask
{
    public const MAX_BYTES = 16_384;

    private const FRESH = '-1 hour';

    public function __construct(private Db $db, private SafeHttp $http, private RateLimiter $limits, private Grants $grants)
    {
    }

    public function getClientEntity(string $clientIdentifier): ?ClientEntityInterface
    {
        $r = $this->row($clientIdentifier);
        if ($r === null || $clientIdentifier === '') {
            return null;
        }

        return new Client(Data::int($r, 'id'), $clientIdentifier, Data::str($r, 'name'), Json::strings($r['redirect_uris']), Data::str($r, 'registration'), Data::strOrNull($r, 'secret_hash'));
    }

    public function validateClient(string $clientIdentifier, ?string $clientSecret, ?string $grantType): bool
    {
        $c = $this->getClientEntity($clientIdentifier);

        return $c instanceof Client && ($c->secretHash === null || hash_equals($c->secretHash, hash('sha256', (string) $clientSecret, true)));
    }

    /**
     * Busca o documento do aplicativo quando ele se identifica por endereço. Só na hora de autorizar:
     * renovar um acesso já concedido não depende do servidor de outra empresa estar no ar.
     *
     * @throws ClientError
     */
    public function discover(string $clientId, string $ip): void
    {
        if (!str_starts_with($clientId, 'https://')) {
            return;
        }
        $r = $this->row($clientId);
        if ($r !== null && Data::str($r, 'fetched_at') > Clock::sql(self::FRESH)) {
            return;
        }
        $path = (string) parse_url($clientId, PHP_URL_PATH);
        if (strlen($clientId) > 500 || preg_match('/^[\x21-\x7E]+$/D', $clientId) !== 1 || str_contains($clientId, '#') || $path === '' || $path === '/' || preg_match('#/\.\.?(/|$)#', $path) === 1) {
            throw new ClientError('invalid_client', 'The client_id URL must be https, have a path and no fragment or dot segments.');
        }
        if ($this->limits->hit('oauth-cimd', $ip, 30, 3600) > 0 || $this->limits->hit('oauth-cimd-total', '*', 300, 3600) > 0) {
            throw new ClientError('temporarily_unavailable', 'Too many new clients. Try again later.', 429);
        }
        try {
            $doc = $this->http->get($clientId, self::MAX_BYTES, 8, 'application/json');
        } catch (FetchError $e) {
            throw new ClientError('invalid_client', 'The client metadata document could not be read (' . $e->why . '). It must be public, over https on port 443, without redirects and up to 16 KB.');
        }
        if ($doc->type !== 'application/json' && !str_ends_with($doc->type, '+json')) {
            throw new ClientError('invalid_client', 'The client metadata document must be served as application/json.');
        }
        $m = Json::map($doc->body);
        if (Data::str($m, 'client_id') !== $clientId) {
            throw new ClientError('invalid_client', 'The client_id inside the metadata document must be exactly its own URL.');
        }
        if (isset($m['client_secret']) || Data::str($m, 'token_endpoint_auth_method', 'none') !== 'none') {
            throw new ClientError('invalid_client', 'Clients identified by a metadata document must use token_endpoint_auth_method "none" with PKCE.');
        }
        $uris = self::redirects($m);
        $values = ['registration' => 'metadata_document', 'name' => self::name($m, (string) parse_url($clientId, PHP_URL_HOST)), 'redirect_uris' => Json::encode($uris), 'metadata' => Json::encode((object) self::keep($m)), 'fetched_at' => Clock::sql()];
        if ($r !== null) {
            $this->db->update('oauth_clients', $values, ['id' => $r['id']]);
        } else {
            $this->db->insert('oauth_clients', $values + ['client_id' => $clientId, 'client_id_hash' => hash('sha256', $clientId, true), 'created_at' => Clock::sql()]);
        }
    }

    /**
     * Registro dinâmico (RFC 7591).
     *
     * @param array<string, mixed> $m
     *
     * @return array<string, mixed>
     *
     * @throws ClientError
     */
    public function register(array $m, string $ip): array
    {
        if ($this->limits->hit('oauth-registro', $ip, 20, 3600) > 0 || $this->limits->hit('oauth-registro-total', '*', 300, 86_400) > 0) {
            throw new ClientError('temporarily_unavailable', 'Too many registrations. Try again later.', 429);
        }
        $uris = self::redirects($m);
        foreach (['grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code']] as $field => $known) {
            if (isset($m[$field]) && array_intersect(Data::strings($m, $field), $known) === []) {
                throw new ClientError('invalid_client_metadata', "Unsupported $field. Supported: " . implode(', ', $known) . '.');
            }
        }
        // A RFC manda supor client_secret_basic quando o aplicativo não diz.
        $auth = Data::str($m, 'token_endpoint_auth_method', 'client_secret_basic');
        if (!in_array($auth, ['none', 'client_secret_basic', 'client_secret_post'], true)) {
            throw new ClientError('invalid_client_metadata', 'Unsupported token_endpoint_auth_method. Use none with PKCE.');
        }
        $id = 'apc_' . Ids::ulid();
        $secret = $auth === 'none' ? null : 'aps_' . Ids::secret();
        if ($secret !== null) {
            Redactor::register($secret);
        }
        $name = self::name($m, (string) parse_url($uris[0], PHP_URL_HOST));
        $this->db->insert('oauth_clients', [
            'client_id' => $id, 'client_id_hash' => hash('sha256', $id, true), 'registration' => 'dynamic', 'name' => $name, 'redirect_uris' => Json::encode($uris),
            'secret_hash' => $secret === null ? null : hash('sha256', $secret, true), 'metadata' => Json::encode((object) self::keep($m)), 'created_at' => Clock::sql(),
        ]);

        return ['client_id' => $id, 'client_id_issued_at' => Clock::now()->getTimestamp()] + ($secret === null ? [] : ['client_secret' => $secret, 'client_secret_expires_at' => 0])
            + ['client_name' => $name, 'redirect_uris' => $uris, 'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'], 'token_endpoint_auth_method' => $auth];
    }

    public function used(int $id): void
    {
        $this->db->update('oauth_clients', ['last_used_at' => Clock::sql()], ['id' => $id]);
    }

    /** Aplicativo registrado e nunca autorizado some em um dia; sem acesso válido, em 90. */
    public function daily(): void
    {
        $this->grants->daily();
        $this->db->exec("DELETE FROM {oauth_clients} WHERE registration <> 'manual' AND ((last_used_at IS NULL AND created_at < ?)
            OR (last_used_at < ? AND NOT EXISTS (SELECT 1 FROM {access_tokens} t WHERE t.client_id = {oauth_clients}.id AND t.revoked_at IS NULL AND t.expires_at > ?)))", [Clock::sql('-1 day'), Clock::sql('-90 days'), Clock::sql()]);
    }

    /**
     * Um aplicativo no computador da pessoa abre uma porta qualquer a cada vez (RFC 8252). A biblioteca já aceita
     * isso em 127.0.0.1 e [::1]; aqui o mesmo vale para "localhost", que é o que os aplicativos usam na prática.
     */
    public static function redirectAllowed(string $uri, Client $client): bool
    {
        if (in_array($uri, $client->redirectUris, true)) {
            return true;
        }
        $strip = static fn (string $u): string => (string) preg_replace('#^(http://(?:localhost|127\.0\.0\.1|\[::1\]))(?::\d{1,5})?(?=/|\?|$)#', '$1', $u);

        return preg_match('#^http://(localhost|127\.0\.0\.1|\[::1\])(:\d{1,5})?([/?]|$)#', $uri) === 1 && in_array($strip($uri), array_map($strip, $client->redirectUris), true);
    }

    /** @return array<string, mixed>|null */
    private function row(string $clientId): ?array
    {
        return $this->db->row('SELECT * FROM {oauth_clients} WHERE client_id_hash = ?', [hash('sha256', $clientId, true)]);
    }

    /**
     * @param array<string, mixed> $m
     *
     * @return non-empty-list<string>
     */
    private static function redirects(array $m): array
    {
        $uris = Data::strings($m, 'redirect_uris');
        if ($uris === [] || count($uris) > 20) {
            throw new ClientError('invalid_redirect_uri', 'redirect_uris must have between 1 and 20 addresses.');
        }
        foreach ($uris as $u) {
            if (!self::validRedirect($u)) {
                throw new ClientError('invalid_redirect_uri', 'Not accepted as redirect_uri: ' . Text::clean($u, 120) . '. Use https, http on localhost, or a private scheme of your app such as com.example.app:/callback.');
            }
        }

        return $uris;
    }

    /** O navegador vai abrir este endereço: esquema que executa ou lê coisas locais nunca passa. */
    private static function validRedirect(string $u): bool
    {
        if (strlen($u) > 2000 || preg_match('/^[\x21-\x7E]+$/D', $u) !== 1 || str_contains($u, '#') || preg_match('/["<>\\\\^`{|}]/', $u) === 1 || preg_match('#^([a-z][a-z0-9+.-]*):#i', $u, $s) !== 1) {
            return false;
        }
        $p = parse_url($u);
        $scheme = strtolower($s[1]);
        if (!is_array($p) || isset($p['user']) || isset($p['pass'])) {
            return false;
        }

        return match ($scheme) {
            'https' => ($p['host'] ?? '') !== '',
            'http' => in_array($p['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true),
            'javascript', 'data', 'file', 'blob', 'about', 'vbscript', 'ftp', 'ws', 'wss', 'view-source', 'filesystem', 'mailto', 'tel', 'sms', 'intent', 'chrome', 'edge', 'jar', 'resource' => false,
            default => true,
        };
    }

    /** @param array<string, mixed> $m */
    private static function name(array $m, string $host): string
    {
        $n = Text::clean(Data::str($m, 'client_name'), 80);

        return $n !== '' ? $n : ($host !== '' ? $host : 'App');
    }

    /**
     * @param array<string, mixed> $m
     *
     * @return array<string, string>
     */
    private static function keep(array $m): array
    {
        $out = [];
        foreach (['client_uri', 'software_id', 'software_version'] as $k) {
            if (Data::str($m, $k) !== '') {
                $out[$k] = Text::clean(Data::str($m, $k), 300);
            }
        }

        return $out;
    }
}
