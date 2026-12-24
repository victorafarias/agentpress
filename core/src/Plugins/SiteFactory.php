<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Analytics\Collector;
use AgentPress\Content\EntrySearch;
use AgentPress\Content\ObjectStore;
use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Paths;
use AgentPress\Net\SafeHttp;
use AgentPress\Plugin\Content;
use AgentPress\Plugin\Database;
use AgentPress\Plugin\Files;
use AgentPress\Plugin\Goals;
use AgentPress\Plugin\Http;
use AgentPress\Plugin\Jobs;
use AgentPress\Plugin\Log;
use AgentPress\Plugin\Mail;
use AgentPress\Plugin\Settings as PublicSettings;
use AgentPress\Plugin\Site;
use AgentPress\Queue\Queue;
use AgentPress\Security\RateLimiter;
use AgentPress\Settings\Settings;
use AgentPress\Site\PageCache;
use AgentPress\Support\Data;
use AgentPress\Users\Users;
use Psr\Log\LoggerInterface;

/** Monta o objeto Site que cada plugin recebe, já limitado ao que é dele. */
final readonly class SiteFactory
{
    public function __construct(
        private Db $db,
        private PluginSettings $settings,
        private SafeHttp $http,
        private Queue $queue,
        private RateLimiter $limits,
        private Collector $collector,
        private EntrySearch $search,
        private ObjectStore $store,
        private Config $config,
        private Settings $core,
        private PageCache $cache,
        private Users $users,
        private Paths $paths,
        private LoggerInterface $log,
        private Trials $trials,
    ) {
    }

    public function for(ActivePlugin $p): Site
    {
        // Prévia não tem ensaio aberto, mas também não pode causar efeitos.
        $trial = $p->trial ? $this->trials->current ?? new Trial([], null, '', $this->paths->storage('plugins/previa')) : null;
        $values = $this->settings->values($p->id, $p->manifest);
        $hosts = $p->hosts();
        foreach (Data::maps($p->manifest, 'settings') as $f) {
            if (Data::str($f, 'type') === 'url') {
                $hosts[] = strtolower((string) parse_url(Data::toStr($values[Data::str($f, 'name')] ?? ''), PHP_URL_HOST));
            }
        }
        $owner = $this->core->str('forms.notify_to');
        if ($owner === '') {
            $owner = $this->users->owner()->email ?? '';
        }

        return new Site(
            new Database($this->db, $p),
            new PublicSettings($values),
            new Http($this->http, array_values(array_filter($hosts, static fn (string $h): bool => $h !== '')), $trial),
            new Mail($this->queue, $this->limits, $p->slug, (preg_split('/[\s,;]+/', trim($owner)) ?: [''])[0], $trial),
            new Jobs($this->queue, $p->slug, $trial),
            new Goals($this->collector, $p->slug, $trial),
            new Content($this->search, $this->store, $this->config),
            new Files($trial === null ? $this->paths->storage('plugins/arquivos') . '/' . $p->slug : $trial->dir . '/' . $p->slug),
            new Log($this->log, $p->slug, $trial),
            $p,
            $this->config,
            $this->core,
            $this->cache,
            $this->limits,
            $trial,
        );
    }
}
