<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

use AgentPress\Kernel\Config;
use AgentPress\Plugins\ActivePlugin;
use AgentPress\Plugins\Trial;
use AgentPress\Security\RateLimiter;
use AgentPress\Settings\Settings as Core;
use AgentPress\Site\PageCache;
use AgentPress\Support\Clock;

/** Porta única do plugin para o sistema. É entregue pronta aos manipuladores. */
final readonly class Site
{
    /** @internal */
    public function __construct(
        public Database $db,
        public Settings $settings,
        public Http $http,
        public Mail $mail,
        public Jobs $jobs,
        public Goals $goals,
        public Content $content,
        public Files $files,
        public Log $log,
        private ActivePlugin $plugin,
        private Config $config,
        private Core $core,
        private PageCache $cache,
        private RateLimiter $limits,
        private ?Trial $trial,
    ) {
    }

    public function name(): string
    {
        return $this->core->str('site.name');
    }

    public function locale(): string
    {
        return $this->core->str('site.locale');
    }

    public function timezone(): string
    {
        return $this->core->str('site.timezone');
    }

    public function url(string $path = '/'): string
    {
        return $this->config->url() . $path;
    }

    public function path(string $path = '/'): string
    {
        return $this->config->basePath() . $path;
    }

    public function asset(string $file): string
    {
        return $this->config->basePath() . '/_ap/plugin/' . $this->plugin->slug . '/' . rawurlencode($this->plugin->version) . '/' . ltrim($file, '/');
    }

    public function now(): \DateTimeImmutable
    {
        return Clock::now();
    }

    public function today(): string
    {
        return Clock::now()->setTimezone(new \DateTimeZone($this->timezone()))->format('Y-m-d');
    }

    public function refreshPages(): void
    {
        if ($this->trial?->record('refresh_pages', []) !== true) {
            $this->cache->purge(['plugin:' . $this->plugin->slug]);
        }
    }

    public function tooMany(string $what, string $who, int $max, int $seconds): bool
    {
        return $this->trial === null && $this->limits->hit('plugin', $this->plugin->slug . '|' . $what . '|' . $who, $max, $seconds) > 0;
    }
}
