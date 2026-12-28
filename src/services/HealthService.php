<?php

namespace rondodevs\toolkit\services;

use Craft;
use craft\db\Query;
use craft\db\Table;
use craft\helpers\App;
use craft\helpers\UrlHelper;
use craft\queue\Queue;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use rondodevs\toolkit\Toolkit;
use rondodevs\toolkit\support\Compat;
use rondodevs\toolkit\ToolkitSections;
use yii\base\Component;

/**
 * Toolkit → Health: checks that Craft, the frontend and Cloudflare are set up to work together
 * (same cache API token, same backend, cache and CDN on or off on both sides, queue running),
 * naming the variable to set for each problem.
 */
class HealthService extends Component
{
    /** The frontend's report of its own cache settings (layer-craft), behind CACHE_API_TOKEN */
    public const FRONTEND_HEALTH_PATH = '/__toolkit/health';
    // a job waiting longer than this past its delay: the worker is probably not running
    private const QUEUE_STUCK_AFTER = 300;
    // the frontend's last report, kept for the purge jobs (how long Cloudflare waits after Nuxt)
    private const REPORT_CACHE_KEY = 'toolkit_frontend_health_report';
    private const REPORT_TTL = 600;

    /**
     * @return array{message: string, groups: array<int, array{label: string, checks: array}>}
     */
    public function run(): array
    {
        $frontend = $this->fetchFrontendHealth();
        $this->rememberReport($frontend);

        $groups = [
            ['label' => Craft::t('toolkit', 'Craft'), 'checks' => $this->craftChecks()],
            ['label' => Craft::t('toolkit', 'Queue'), 'checks' => $this->queueChecks()],
            ['label' => Craft::t('toolkit', 'Frontend'), 'checks' => $this->frontendChecks($frontend)],
            ['label' => Craft::t('toolkit', 'Cache and purge'), 'checks' => $this->cacheChecks($frontend)],
            ['label' => Craft::t('toolkit', 'Cloudflare'), 'checks' => $this->cloudflareChecks($frontend)],
        ];

        $rows = array_merge(...array_column($groups, 'checks'));
        $failed = count(array_filter($rows, static fn(array $row) => $row['status'] === 'fail'));
        $warned = count(array_filter($rows, static fn(array $row) => $row['status'] === 'warn'));

        return [
            'message' => match (true) {
                $failed > 0 => Craft::t('toolkit', '{failed, plural, one{# problem} other{# problems}}, {warned, plural, one{# warning} other{# warnings}}.', ['failed' => $failed, 'warned' => $warned]),
                $warned > 0 => Craft::t('toolkit', 'No problems, {warned, plural, one{# warning} other{# warnings}}.', ['warned' => $warned]),
                default => Craft::t('toolkit', 'Everything is set up correctly.'),
            },
            'groups' => $groups,
        ];
    }

    private function craftChecks(): array
    {
        $general = Craft::$app->getConfig()->getGeneral();
        $rows = [];

        $environment = App::env('CRAFT_ENVIRONMENT');
        $rows[] = $this->row(Craft::t('toolkit', 'Environment'), 'ok', $environment ? Craft::t('toolkit', 'CRAFT_ENVIRONMENT is “{value}”.', ['value' => $environment]) : Craft::t('toolkit', 'CRAFT_ENVIRONMENT is not set.'));

        $rows[] = App::devMode()
            ? $this->row(Craft::t('toolkit', 'Dev mode'), 'warn', Craft::t('toolkit', 'On: fine locally, set {variable}=false on staging and production. With dev mode on, frontend and Cloudflare purges are off unless switched on by hand.', ['variable' => Compat::isCraft6() ? 'APP_DEBUG' : 'CRAFT_DEV_MODE']))
            : $this->row(Craft::t('toolkit', 'Dev mode'), 'ok', Craft::t('toolkit', 'Off.'));

        $rows[] = $general->allowAdminChanges && !App::devMode()
            ? $this->row(Craft::t('toolkit', 'Admin changes'), 'warn', Craft::t('toolkit', 'Allowed outside dev mode: project config edited here is overwritten by the next deploy. Set CRAFT_ALLOW_ADMIN_CHANGES=false.'))
            : $this->row(Craft::t('toolkit', 'Admin changes'), 'ok', $general->allowAdminChanges ? Craft::t('toolkit', 'Allowed (dev mode).') : Craft::t('toolkit', 'Not allowed.'));

        $rows[] = $general->enableGraphqlCaching
            ? $this->row(Craft::t('toolkit', 'GraphQL cache'), 'ok', Craft::t('toolkit', 'On.'))
            : $this->row(Craft::t('toolkit', 'GraphQL cache'), 'warn', Craft::t('toolkit', 'Off: every frontend cache miss runs the full query. Turn on enableGraphqlCaching in config/general.php.'));

        $backendUrl = $this->backendUrl();
        $rows[] = App::env('CRAFT_BACKEND_URL')
            ? $this->row(Craft::t('toolkit', 'Backend URL'), 'ok', Craft::t('toolkit', 'CRAFT_BACKEND_URL is {url}.', ['url' => $backendUrl]))
            : $this->row(Craft::t('toolkit', 'Backend URL'), 'warn', Craft::t('toolkit', 'CRAFT_BACKEND_URL is not set: compared with the frontend as {url}, this request’s host.', ['url' => $backendUrl]));

        return $rows;
    }

    private function queueChecks(): array
    {
        $queue = Craft::$app->getQueue();
        $link = ['url' => UrlHelper::cpUrl('utilities/queue-manager'), 'label' => Craft::t('toolkit', 'Queue manager')];
        $rows = [];

        if (!$queue instanceof Queue) {
            return [$this->row(Craft::t('toolkit', 'Queue'), 'skip', Craft::t('toolkit', 'Not Craft\'s database queue: not checked.'))];
        }

        $failed = $queue->getTotalFailed();
        $rows[] = $failed > 0
            ? $this->row(Craft::t('toolkit', 'Failed jobs'), 'fail', Craft::t('toolkit', '{count, plural, one{# failed job} other{# failed jobs}}: purges or encodes among them did not run. Retry them once the cause is fixed.', ['count' => $failed]), $link)
            : $this->row(Craft::t('toolkit', 'Failed jobs'), 'ok', Craft::t('toolkit', 'None.'));

        $oldest = $this->oldestWaitingJobTime();
        $late = $oldest !== null ? time() - $oldest : 0;
        $rows[] = $late > self::QUEUE_STUCK_AFTER
            ? $this->row(Craft::t('toolkit', 'Worker'), 'fail', Craft::t('toolkit', 'A job has been waiting {minutes} minutes: the queue worker (the “worker” service) is probably not running, so purges are not sent.', ['minutes' => round($late / 60)]), $link)
            : $this->row(Craft::t('toolkit', 'Worker'), 'ok', Craft::t('toolkit', '{count, plural, =0{No jobs} one{# job} other{# jobs}} waiting, none stuck.', ['count' => $queue->getTotalWaiting()]));

        return $rows;
    }

    /**
     * When the oldest job still waiting became due (a Unix time), or null.
     * Craft 5 keeps jobs in its own `queue` table, Craft 6 in Laravel's
     * `jobs` table (database queue connection).
     */
    private function oldestWaitingJobTime(): ?int
    {
        if (!Compat::isCraft6()) {
            $oldest = (new Query())
                ->from(Table::QUEUE)
                ->where(['fail' => false, 'dateReserved' => null])
                ->min('[[timePushed]] + [[delay]]');

            return $oldest ? (int)$oldest : null;
        }

        $connection = (string)config('queue.default');

        if (config("queue.connections.$connection.driver") !== 'database') {
            return null;
        }

        $oldest = \Illuminate\Support\Facades\DB::connection(config("queue.connections.$connection.connection"))
            ->table((string)config("queue.connections.$connection.table", 'jobs'))
            ->whereNull('reserved_at')
            ->min('available_at');

        return $oldest ? (int)$oldest : null;
    }

    private function frontendChecks(array $frontend): array
    {
        $kvCacheLink = ['url' => ToolkitSections::url('kv-cache'), 'label' => Craft::t('toolkit', 'KV Cache settings')];

        if ($frontend['url'] === null) {
            return [$this->row(Craft::t('toolkit', 'Frontend URL'), 'fail', Craft::t('toolkit', 'Not set: set CRAFT_FRONTEND_URL (the frontend\'s public URL), or the Frontend URL on the KV Cache screen.'), $kvCacheLink)];
        }

        $rows = [$this->row(Craft::t('toolkit', 'Frontend URL'), 'ok', $frontend['url'] . '.')];

        $rows[] = match ($frontend['status']) {
            'ok' => $this->row(Craft::t('toolkit', 'Health endpoint'), 'ok', Craft::t('toolkit', 'Reachable, and it accepts Craft\'s requests.')),
            'unauthorized' => $this->row(Craft::t('toolkit', 'Health endpoint'), 'fail', Craft::t('toolkit', 'The frontend refuses Craft\'s requests: it could not check their signature (it fetches Craft\'s public key from NUXT_PUBLIC_BACKEND_URL, so that address must reach this Craft), and CACHE_API_TOKEN, if set, differs between the two services.')),
            'missing' => $this->row(Craft::t('toolkit', 'Health endpoint'), 'warn', Craft::t('toolkit', 'Not found ({path}): the frontend runs an older @studio-fes/layer-craft. Update it to check its settings from here.', ['path' => self::FRONTEND_HEALTH_PATH])),
            default => $this->row(Craft::t('toolkit', 'Health endpoint'), 'fail', Craft::t('toolkit', 'Unreachable: {error}', ['error' => $frontend['error']])),
        };

        if ($frontend['data'] === null) {
            return $rows;
        }

        $data = $frontend['data'];
        $frontendBackend = $this->host($data['backendUrl'] ?? null);
        $craftBackend = $this->host($this->backendUrl());

        $rows[] = match (true) {
            $frontendBackend === null => $this->row(Craft::t('toolkit', 'Backend used by the frontend'), 'fail', Craft::t('toolkit', 'The frontend has no NUXT_PUBLIC_BACKEND_URL.')),
            $frontendBackend !== $craftBackend => $this->row(Craft::t('toolkit', 'Backend used by the frontend'), 'fail', Craft::t('toolkit', 'The frontend reads from {frontend}, not from this Craft ({craft}): check NUXT_PUBLIC_BACKEND_URL.', ['frontend' => $frontendBackend, 'craft' => $craftBackend])),
            default => $this->row(Craft::t('toolkit', 'Backend used by the frontend'), 'ok', Craft::t('toolkit', '{url}, this Craft.', ['url' => $frontendBackend])),
        };

        $frontendBase = $this->host($data['baseUrl'] ?? null);
        if ($frontendBase !== null && $frontendBase !== $this->host($frontend['url'])) {
            $rows[] = $this->row(Craft::t('toolkit', 'Frontend base URL'), 'warn', Craft::t('toolkit', 'NUXT_PUBLIC_BASE_URL is {frontend}, the Frontend URL here is {craft}: canonical URLs and purges point to different hosts.', ['frontend' => $frontendBase, 'craft' => $this->host($frontend['url'])]));
        }

        return $rows;
    }

    private function cacheChecks(array $frontend): array
    {
        $kvCache = Toolkit::getInstance()->kvCache;
        $kvCacheLink = ['url' => ToolkitSections::url('kv-cache'), 'label' => Craft::t('toolkit', 'KV Cache settings')];
        $rows = [];

        $data = $frontend['data'];
        array_push($rows, ...$this->authChecks($data));

        if ($frontend['url'] !== null) {
            $stats = $kvCache->checkStats();
            $rows[] = $stats['success']
                ? $this->row(Craft::t('toolkit', 'Purge endpoint'), 'ok', Craft::t('toolkit', 'Craft can reach the frontend\'s purge API.'))
                : $this->row(Craft::t('toolkit', 'Purge endpoint'), 'fail', $stats['message'] . ' ' . Craft::t('toolkit', 'Purges on save do not reach the frontend.'), $kvCacheLink);
        }

        if ($data === null) {
            return $rows;
        }

        $frontendCache = (bool)($data['dataCache']['enabled'] ?? false);
        $driver = $data['dataCache']['driver'] ?? 'none';
        $purging = $kvCache->isEnabled();

        $rows[] = $frontendCache
            ? $this->row(Craft::t('toolkit', 'Frontend data cache'), 'ok', Craft::t('toolkit', 'On ({driver}).', ['driver' => $driver]))
            : $this->row(Craft::t('toolkit', 'Frontend data cache'), 'warn', Craft::t('toolkit', 'Off: every page asks Craft for its data. Set NUXT_CACHE_ENABLED=true (or NUXT_REDIS_URL) on the frontend.'));

        $rows[] = match (true) {
            $frontendCache && !$purging => $this->row(Craft::t('toolkit', 'Purge on save'), 'fail', Craft::t('toolkit', 'The frontend caches with no expiry, but Craft does not purge it on save: edits never show up. Switch purging on (it is off in dev mode by default).'), $kvCacheLink),
            !$frontendCache && $purging => $this->row(Craft::t('toolkit', 'Purge on save'), 'warn', Craft::t('toolkit', 'Craft purges on save, but the frontend caches nothing yet.')),
            $purging => $this->row(Craft::t('toolkit', 'Purge on save'), 'ok', Craft::t('toolkit', 'On, on both sides.')),
            default => $this->row(Craft::t('toolkit', 'Purge on save'), 'skip', Craft::t('toolkit', 'No cache, no purges.')),
        };

        array_push($rows, ...$this->multiCacheChecks($data, $purging, $kvCacheLink));

        return $rows;
    }

    /**
     * nuxt-multi-cache on the frontend (layer-craft 1.2 reports it): its version, a module token that
     * would refuse Craft's signed purges, how purges by tag run, the page cache and the tag registry.
     */
    private function multiCacheChecks(array $data, bool $purging, array $kvCacheLink): array
    {
        $multiCache = $data['multiCache'] ?? null;

        // layer-craft before 1.2: nothing more to compare
        if (!is_array($multiCache)) {
            return [];
        }

        $rows = [];
        $version = $multiCache['version'] ?? null;
        $major = $version ? (int)explode('.', (string)$version)[0] : null;

        $rows[] = match (true) {
            $major === null => $this->row('nuxt-multi-cache', 'skip', Craft::t('toolkit', 'The frontend did not report its version.')),
            $major < 5 => $this->row('nuxt-multi-cache', 'warn', Craft::t('toolkit', 'Version {version}: update @studio-fes/layer-craft, which brings nuxt-multi-cache 5 (synchronous purges, page cache, tag registry).', ['version' => $version])),
            default => $this->row('nuxt-multi-cache', 'ok', Craft::t('toolkit', 'Version {version}.', ['version' => $version])),
        };

        if ($multiCache['moduleTokenSet'] ?? false) {
            $rows[] = $this->row(Craft::t('toolkit', 'Module token'), 'fail', Craft::t('toolkit', 'NUXT_MULTI_CACHE_API_AUTHORIZATION_TOKEN is set on the frontend: nuxt-multi-cache requires it on every purge, and Craft\'s signed requests don\'t send it, so purges get 401. Remove it: the layer already protects the cache API.'));
        }

        $delay = $multiCache['cacheTagInvalidationDelay'] ?? null;
        if (is_int($delay)) {
            $rows[] = $delay === 0
                ? $this->row(Craft::t('toolkit', 'Tag purges'), 'ok', Craft::t('toolkit', 'Applied during the request: Cloudflare is purged right after the frontend.'))
                : $this->row(Craft::t('toolkit', 'Tag purges'), 'warn', Craft::t('toolkit', 'Applied {seconds}s after the request (cacheTagInvalidationDelay): Cloudflare waits for them. With the page cache on, set it to 0, as @studio-fes/layer-craft 1.2 does.', ['seconds' => round($delay / 1000, 1)]));
        }

        $routeCache = $data['routeCache'] ?? null;
        if (is_array($routeCache)) {
            $driver = $data['dataCache']['driver'] ?? 'none';
            $maxAge = $routeCache['maxAge'] ?? null;
            $kept = $maxAge ? ' ' . Craft::t('toolkit', 'Pages are kept {hours}h at most.', ['hours' => round($maxAge / 3600, 1)]) : '';

            $rows[] = match (true) {
                !($routeCache['enabled'] ?? false) => $this->row(Craft::t('toolkit', 'Page cache'), 'skip', Craft::t('toolkit', 'Off: pages are rendered on every request, from cached data. NUXT_MULTI_CACHE_ROUTE=true on the frontend serves their HTML from the cache, purged on save like the data.')),
                !$purging => $this->row(Craft::t('toolkit', 'Page cache'), 'fail', Craft::t('toolkit', 'On, but Craft does not purge it on save: edits show up only when pages expire.') . $kept, $kvCacheLink),
                $driver === 'fs' => $this->row(Craft::t('toolkit', 'Page cache'), 'warn', Craft::t('toolkit', 'On, on the frontend’s disk: fine for a single instance, emptied on every deploy. With more instances set NUXT_REDIS_URL, or purges reach one of them only.') . $kept),
                default => $this->row(Craft::t('toolkit', 'Page cache'), 'ok', Craft::t('toolkit', 'On ({driver}), purged on save.', ['driver' => $driver]) . $kept),
            };
        }

        if (($data['dataCache']['driver'] ?? null) === 'redis') {
            $rows[] = ($data['cacheTagRegistry'] ?? false)
                ? $this->row(Craft::t('toolkit', 'Tag registry'), 'ok', Craft::t('toolkit', 'On Redis: a purge by tag only touches the items with that tag.'))
                : $this->row(Craft::t('toolkit', 'Tag registry'), 'warn', Craft::t('toolkit', 'None: every purge by tag reads the whole cache, slower as it grows. Update @studio-fes/layer-craft.'));
        }

        return $rows;
    }

    /**
     * How long, in milliseconds, the frontend waits before applying a purge by tag
     * (nuxt-multi-cache's cacheTagInvalidationDelay), from its last report: 0 means the purge is
     * done when its request returns. `null` when unknown (older layer, frontend unreachable).
     */
    public function frontendTagPurgeDelay(): ?int
    {
        $report = Craft::$app->getCache()->get(self::REPORT_CACHE_KEY);

        if ($report === false) {
            $report = $this->rememberReport($this->fetchFrontendHealth());
        }

        $delay = $report['data']['multiCache']['cacheTagInvalidationDelay'] ?? null;

        return is_int($delay) ? $delay : null;
    }

    /**
     * The build the frontend is running, asked now: null when it doesn't answer or doesn't report it
     * (layer-craft before 1.2).
     */
    public function frontendBuildId(): ?string
    {
        $buildId = $this->fetchFrontendHealth()['data']['routeCache']['buildId'] ?? null;

        return is_string($buildId) && $buildId !== '' ? $buildId : null;
    }

    private function rememberReport(array $frontend): array
    {
        // only what the purge jobs need, and a failed fetch is kept too: it's retried after the TTL
        $report = ['data' => $frontend['data'] === null ? null : ['multiCache' => $frontend['data']['multiCache'] ?? null]];
        Craft::$app->getCache()->set(self::REPORT_CACHE_KEY, $report, self::REPORT_TTL);

        return $report;
    }

    private function cloudflareChecks(array $frontend): array
    {
        $kvCache = Toolkit::getInstance()->kvCache;
        $cloudflareLink = ['url' => ToolkitSections::url('cloudflare'), 'label' => Craft::t('toolkit', 'Cloudflare settings')];
        $hasCredentials = $kvCache->getCloudflareZoneId() !== null && $kvCache->getCloudflareApiToken() !== null;
        $purging = $kvCache->isCloudflareEnabled();
        $cdnHeaders = $frontend['data'] === null ? null : (bool)($frontend['data']['cdnCache'] ?? false);
        $rows = [];

        $rows[] = match (true) {
            $cdnHeaders === null => $this->row(Craft::t('toolkit', 'Edge cache'), 'skip', Craft::t('toolkit', 'The frontend\'s settings could not be read.')),
            $cdnHeaders && !$purging => $this->row(Craft::t('toolkit', 'Edge cache'), 'fail', Craft::t('toolkit', 'Cloudflare caches the pages (NUXT_CDN_CACHE_ENABLED), but Craft never purges it: set CLOUDFLARE_ZONE_ID and CLOUDFLARE_API_TOKEN on Craft, and switch purging on.'), $cloudflareLink),
            !$cdnHeaders && $purging => $this->row(Craft::t('toolkit', 'Edge cache'), 'warn', Craft::t('toolkit', 'Craft purges Cloudflare, but the frontend sends no CDN headers, so nothing is cached at the edge: set NUXT_CDN_CACHE_ENABLED=true on the frontend.')),
            $cdnHeaders => $this->row(Craft::t('toolkit', 'Edge cache'), 'ok', Craft::t('toolkit', 'Cached at the edge and purged from Craft.')),
            default => $this->row(Craft::t('toolkit', 'Edge cache'), 'skip', Craft::t('toolkit', 'Not used (NUXT_CDN_CACHE_ENABLED off, no Cloudflare purging).')),
        };

        if (!$hasCredentials) {
            return $rows;
        }

        $verify = $kvCache->verifyCloudflare();
        $rows[] = $verify['success']
            ? $this->row(Craft::t('toolkit', 'Cloudflare API'), 'ok', $verify['message'])
            : $this->row(Craft::t('toolkit', 'Cloudflare API'), 'fail', $verify['message'] . ' ' . Craft::t('toolkit', 'Check CLOUDFLARE_ZONE_ID and CLOUDFLARE_API_TOKEN (Zone → Cache Purge).'), $cloudflareLink);

        if ($cdnHeaders || $purging) {
            // proxy, edge hits, previews never cached, Cache Rule: the Cloudflare screen's check
            foreach (Toolkit::getInstance()->cloudflareCacheRule->check()['checks'] as $row) {
                $rows[] = $row + ['link' => null];
            }
        }

        return $rows;
    }

    /**
     * How the frontend let Craft in: a signature checked with Craft's public key needs nothing
     * configured (layer-craft 1.2); a token has to match on both sides.
     */
    private function authChecks(?array $data): array
    {
        $kvCache = Toolkit::getInstance()->kvCache;
        $kvCacheLink = ['url' => ToolkitSections::url('kv-cache'), 'label' => Craft::t('toolkit', 'KV Cache settings')];
        $env = KvCacheService::AUTH_TOKEN_ENV;
        $tokenSource = $kvCache->getAuthToken()['source'];
        $signatureError = $data['signature']['error'] ?? null;
        $rows = [];

        if ($data === null) {
            return [];
        }

        $rows[] = match ($data['authorizedBy'] ?? null) {
            'signature' => $this->row(Craft::t('toolkit', 'Authentication'), 'ok', Craft::t('toolkit', 'Craft signs its requests and the frontend checks them with Craft\'s public key: no token to configure.')),
            'token' => $signatureError
                ? $this->row(Craft::t('toolkit', 'Authentication'), 'warn', Craft::t('toolkit', 'With {variable}, since the frontend can’t check signatures: {error}', ['variable' => $env, 'error' => $signatureError]))
                : $this->row(Craft::t('toolkit', 'Authentication'), 'ok', Craft::t('toolkit', 'With {variable}.', ['variable' => $env])),
            'legacy-token' => $this->row(Craft::t('toolkit', 'Authentication'), 'warn', Craft::t('toolkit', 'With the old public default token, since the frontend can’t check signatures: {error}', ['error' => $signatureError ?? Craft::t('toolkit', 'unknown error.')])),
            default => $this->row(Craft::t('toolkit', 'Authentication'), 'warn', Craft::t('toolkit', 'With a token: the frontend runs @studio-fes/layer-craft before 1.2, which can’t check Craft’s signatures. Update it, or give both services the same {variable}.', ['variable' => $env])),
        };

        if ($tokenSource === 'setting') {
            $rows[] = $this->row(Craft::t('toolkit', 'Token (Craft)'), 'warn', Craft::t('toolkit', 'Saved on the KV Cache screen, which overrides {variable}: clear the field unless the frontend needs that token.', ['variable' => $env]), $kvCacheLink);
        }

        // before 1.2 the frontend only has the token, and accepts the public default without one
        if (!isset($data['authorizedBy']) && !($data['cacheApiToken']['fromEnv'] ?? false)) {
            $rows[] = $this->row(Craft::t('toolkit', 'Token (frontend)'), 'warn', Craft::t('toolkit', '{variable} is not set on the frontend: it accepts the old public default token, anyone can empty its cache.', ['variable' => $env]));
        }

        return $rows;
    }

    /**
     * @return array{url: ?string, status: 'ok'|'unauthorized'|'missing'|'error'|'skipped', data: ?array, error: ?string}
     */
    private function fetchFrontendHealth(): array
    {
        $kvCache = Toolkit::getInstance()->kvCache;
        $settings = $kvCache->getResolvedSettings();
        $url = $settings['frontendUrl'] ? rtrim($settings['frontendUrl'], '/') : null;
        $result = ['url' => $url, 'status' => 'skipped', 'data' => null, 'error' => null];

        if ($url === null) {
            return $result;
        }

        try {
            $response = (new Client(['timeout' => 10, 'connect_timeout' => 5]))->get($url . self::FRONTEND_HEALTH_PATH, [
                'headers' => $kvCache->authHeaders('GET', $url . self::FRONTEND_HEALTH_PATH),
            ]);
            $data = json_decode((string)$response->getBody(), true);

            return ['status' => 'ok', 'data' => is_array($data) ? $data : null] + $result;
        } catch (RequestException $e) {
            $code = $e->getResponse()?->getStatusCode();

            return match ($code) {
                // a 403 is a proxy or firewall in the way (Cloudflare, Vite's allowed hosts), not the frontend's answer
                401 => ['status' => 'unauthorized'] + $result,
                404 => ['status' => 'missing'] + $result,
                default => ['status' => 'error', 'error' => $code ? "HTTP $code." : $e->getMessage()] + $result,
            };
        } catch (\Throwable $e) {
            return ['status' => 'error', 'error' => $e->getMessage()] + $result;
        }
    }

    private function backendUrl(): string
    {
        return rtrim((string)(App::env('CRAFT_BACKEND_URL') ?: Craft::$app->getRequest()->getHostInfo()), '/');
    }

    private function host(?string $url): ?string
    {
        $host = $url ? parse_url($url, PHP_URL_HOST) : null;

        return $host ? strtolower($host) : null;
    }

    private function row(string $label, string $status, string $message, ?array $link = null): array
    {
        return ['label' => $label, 'status' => $status, 'message' => $message, 'link' => $link];
    }
}
