<?php

namespace rondodevs\toolkit\services;

use Craft;
use craft\base\ElementInterface;
use craft\db\Query;
use craft\helpers\UrlHelper;
use craft\models\Site;
use rondodevs\toolkit\jobs\DeferredPurgeCacheJob;
use rondodevs\toolkit\redirects\RedirectMatcher;
use rondodevs\toolkit\support\SettingsTable;
use rondodevs\toolkit\support\Sites;
use rondodevs\toolkit\Toolkit;
use yii\base\Component;
use yii\db\Schema;

/**
 * URL redirects for headless frontends: Craft never serves the pages, so the
 * frontend asks it (resolve()) before rendering, caches the answer and
 * clears it under the `redirects` cache tag when they change. Kept in the
 * database, like content: each environment has its own.
 *
 * Sources match like Ether SEO's (RedirectMatcher), in order; Ether's are
 * imported before it's uninstalled. When an entry's URI changes, its old
 * URI redirects to the new one.
 */
class RedirectsService extends Component
{
    /** The frontend's cache tag for its redirect lookups */
    public const CACHE_TAG = 'redirects';

    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_AUTO = 'auto';
    public const SOURCE_ETHER = 'ether';
    public const SOURCE_IMPORT = 'import';

    private const MAX_TRACE_HOPS = 10;
    private const RULES_CACHE_KEY = 'toolkit:redirects:rules';
    private const RULES_VERSION_KEY = 'toolkit:redirects:rules-version';
    private const ETHER_TABLE = '{{%seo_redirects}}';

    private ?SettingsTable $table = null;

    /** @var array<string, string|null> Old URIs of the elements being saved, by "elementId-siteId" */
    private array $previousUris = [];

    public function table(): SettingsTable
    {
        return $this->table ??= new SettingsTable('{{%toolkit_redirects}}', [
            'siteId' => Schema::TYPE_INTEGER . ' DEFAULT NULL',
            'sourceUri' => Schema::TYPE_TEXT . ' NOT NULL',
            'destination' => Schema::TYPE_TEXT . ' NOT NULL',
            'statusCode' => Schema::TYPE_SMALLINT . ' NOT NULL DEFAULT 301',
            'sortOrder' => Schema::TYPE_INTEGER . ' NOT NULL DEFAULT 0',
            'origin' => Schema::TYPE_STRING . '(16) NOT NULL DEFAULT \'manual\'',
            'hits' => Schema::TYPE_INTEGER . ' NOT NULL DEFAULT 0',
            'lastHit' => Schema::TYPE_DATETIME . ' DEFAULT NULL',
        ], 'redirects.json');
    }

    /**
     * @return array<int, array{id: int, siteId: int|null, sourceUri: string, destination: string, statusCode: int, sortOrder: int, origin: string, hits: int, lastHit: string|null, dateCreated: string}>
     */
    public function all(): array
    {
        if (!$this->table()->isAvailable()) {
            return [];
        }

        return array_map(static fn(array $row) => [
            'id' => (int)$row['id'],
            'siteId' => $row['siteId'] !== null ? (int)$row['siteId'] : null,
            'sourceUri' => (string)$row['sourceUri'],
            'destination' => (string)$row['destination'],
            'statusCode' => (int)$row['statusCode'],
            'sortOrder' => (int)$row['sortOrder'],
            'origin' => (string)$row['origin'],
            'hits' => (int)$row['hits'],
            'lastHit' => $row['lastHit'],
            'dateCreated' => (string)$row['dateCreated'],
        ], (new Query())->from('{{%toolkit_redirects}}')->orderBy(['sortOrder' => SORT_ASC, 'id' => SORT_ASC])->all());
    }

    /**
     * The rules that match URLs, in order, from Craft's data cache: the frontend asks for every
     * path it hasn't cached yet, and reading the whole table each time is what that costs. Hits
     * aren't in it, so counting a visit doesn't clear it; every change to the rules does
     * (forgetRules()). Craft's cacheDuration bounds it, as for GraphQL, for a database changed
     * from outside, say a dump imported from another environment.
     *
     * @return array<int, array{id: int, siteId: int|null, sourceUri: string, destination: string, statusCode: int}>
     */
    private function rules(): array
    {
        $cache = Craft::$app->getCache();

        // The version is read before the table: rules read while they change are stored under a version already replaced
        $version = $cache->get(self::RULES_VERSION_KEY);
        if (!is_string($version)) {
            $version = $this->newRulesVersion();
        }

        $key = self::RULES_CACHE_KEY . ':' . $version;
        $rules = $cache->get($key);
        if (is_array($rules)) {
            return $rules;
        }

        $rules = array_map(static fn(array $redirect): array => [
            'id' => $redirect['id'],
            'siteId' => $redirect['siteId'],
            'sourceUri' => $redirect['sourceUri'],
            'destination' => $redirect['destination'],
            'statusCode' => $redirect['statusCode'],
        ], $this->all());

        // Not cached while the table can't be read: all() is empty then, which isn't the answer
        if ($this->table()->isAvailable()) {
            $cache->set($key, $rules, Craft::$app->getConfig()->getGeneral()->cacheDuration);
        }

        return $rules;
    }

    /**
     * After any change to the rules: the next lookup reads them again. Hits don't call it.
     */
    private function forgetRules(): void
    {
        $this->newRulesVersion();
    }

    private function newRulesVersion(): string
    {
        $version = \craft\helpers\StringHelper::randomString(12);
        Craft::$app->getCache()->set(self::RULES_VERSION_KEY, $version, 0);

        return $version;
    }

    /**
     * The first redirect, in order, matching a URL on a site: its id, the
     * absolute destination and the status code.
     *
     * @return array{id: int, to: string, type: int}|null
     */
    public function resolve(string $url, Site $site): ?array
    {
        return $this->match($url, $site, $this->rules());
    }

    /**
     * resolve() with the chain followed here, as the URL tester does: one request from the frontend
     * instead of one per redirect. `to` is the end of the chain, `hits` every redirect used, and the
     * type is temporary when any redirect in the chain is (the frontend's own rule for chains).
     *
     * @return array{id: int, to: string, type: int, hits: int[]}|null
     */
    public function resolveChain(string $url, Site $site): ?array
    {
        $steps = $this->trace($url, $site)['steps'];

        if ($steps === []) {
            return null;
        }

        $type = null;
        foreach ($steps as $step) {
            $type = $type !== null && !in_array($type, [301, 308], true) ? $type : $step['type'];
        }

        return [
            'id' => $steps[0]['id'],
            'to' => end($steps)['to'],
            'type' => $type,
            'hits' => array_column($steps, 'id'),
        ];
    }

    private function match(string $url, Site $site, array $rules): ?array
    {
        $parts = parse_url($url);

        if (!isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $path = trim(rawurldecode($parts['path'] ?? ''), '/');
        $fullUrl = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . rtrim('/' . $path, '/') . $query;

        foreach ($rules as $redirect) {
            if ($redirect['siteId'] !== null && $redirect['siteId'] !== $site->id) {
                continue;
            }

            $to = RedirectMatcher::match($redirect['sourceUri'], $redirect['destination'], $path . $query, $fullUrl);

            if ($to !== null && $to !== '') {
                return [
                    'id' => $redirect['id'],
                    'to' => str_contains($to, '://') ? $to : $this->onRequestedHost($to, $site, $parts),
                    'type' => $redirect['statusCode'],
                ];
            }
        }

        return null;
    }

    /**
     * A relative destination, in the site's path (its language prefix too) on the host that was
     * asked: the frontend's. The site's base URL can be Craft's own host, in development for one.
     */
    private function onRequestedHost(string $to, Site $site, array $parts): string
    {
        $siteUrl = parse_url(UrlHelper::siteUrl($to, null, null, $site->id));

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . ($siteUrl['path'] ?? '/')
            . (isset($siteUrl['query']) ? '?' . $siteUrl['query'] : '')
            . (isset($siteUrl['fragment']) ? '#' . $siteUrl['fragment'] : '');
    }

    public function trace(string $url, Site $site): array
    {
        $rules = $this->rules();
        $current = $url;
        $seen = [$this->traceKey($url) => true];
        $steps = [];
        $stop = 'complete';
        $origin = parse_url($url, PHP_URL_HOST);

        for ($hop = 0; $hop < self::MAX_TRACE_HOPS; $hop++) {
            $match = $this->match($current, $site, $rules);
            if ($match === null) {
                break;
            }

            $steps[] = ['from' => $current, ...$match];
            $current = $match['to'];
            if (strcasecmp((string)parse_url($current, PHP_URL_HOST), (string)$origin) !== 0
                || parse_url($current, PHP_URL_PORT) !== parse_url($url, PHP_URL_PORT)) {
                $stop = 'external';
                break;
            }

            $key = $this->traceKey($current);
            if (isset($seen[$key])) {
                $stop = 'loop';
                break;
            }

            $seen[$key] = true;
            if ($hop === self::MAX_TRACE_HOPS - 1 && $this->match($current, $site, $rules) !== null) {
                $stop = 'limit';
            }
        }

        return ['steps' => $steps, 'stop' => $stop, 'destination' => $current];
    }

    private function traceKey(string $url): string
    {
        $parts = parse_url($url) ?: [];
        return strtolower(($parts['scheme'] ?? '') . '://' . ($parts['host'] ?? ''))
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . '/' . trim($parts['path'] ?? '', '/')
            . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    public function precedenceWarnings(int $id): array
    {
        $rules = $this->all();
        foreach ($rules as $index => $rule) {
            if ($rule['id'] !== $id) {
                continue;
            }

            // A regular expression has no single source URL to probe.
            if (RedirectMatcher::isRegex($rule['sourceUri'])) {
                return [];
            }

            $earlierRules = array_slice($rules, 0, $index);
            $warnings = [];
            foreach (Sites::enabled() as $site) {
                if ($rule['siteId'] !== null && $rule['siteId'] !== $site->id) {
                    continue;
                }

                $url = $this->urlForSite($rule['sourceUri'], $site);
                if ($this->match($url, $site, [$rule]) === null) {
                    $base = parse_url($site->getBaseUrl() ?? '');
                    if (!isset($base['scheme'], $base['host'])) {
                        continue;
                    }

                    $origin = $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
                    $url = $origin . '/' . ltrim($rule['sourceUri'], '/');
                    if ($this->match($url, $site, [$rule]) === null) {
                        continue;
                    }
                }

                $match = $this->match($url, $site, $earlierRules);
                if ($match !== null) {
                    $warnings[] = ['site' => $site->name, 'id' => $match['id']];
                }
            }

            return $warnings;
        }

        return [];
    }

    public function urlForSite(string $source, Site $site): string
    {
        return str_contains($source, '://')
            ? $source
            : rtrim($site->getBaseUrl() ?? 'https://example.com', '/') . '/' . ltrim($source, '/');
    }

    public function recordHit(int $id): void
    {
        if (!$this->table()->isAvailable()) {
            return;
        }

        Craft::$app->getDb()->createCommand()->update('{{%toolkit_redirects}}', [
            'hits' => new \yii\db\Expression('[[hits]] + 1'),
            'lastHit' => SettingsTable::now(),
        ], ['id' => $id], [], false)->execute();
    }

    /**
     * Adds or updates a redirect (by id), returning its id.
     */
    public function save(array $data, ?int $id = null, string $origin = self::SOURCE_MANUAL, bool $purge = true): int
    {
        $rule = $this->normalizeRule($data);

        if (!$this->table()->isAvailable()) {
            throw new \RuntimeException(Craft::t('toolkit', 'The redirects table could not be created.'));
        }

        $db = Craft::$app->getDb();
        $now = SettingsTable::now();
        $row = $rule + ['dateUpdated' => $now];

        if ($id !== null) {
            $db->createCommand()->update('{{%toolkit_redirects}}', $row, ['id' => $id])->execute();
        } else {
            $id = $this->insertRule($rule, $origin, $this->nextSortOrder(), $now);
        }

        $this->forgetRules();

        if ($purge) {
            $this->purgeFrontend();
        }

        return $id;
    }

    private function insertRule(array $rule, string $origin, int $order, string $timestamp): int
    {
        $db = Craft::$app->getDb();
        $db->createCommand()->insert('{{%toolkit_redirects}}', $rule + [
            'sortOrder' => $order,
            'origin' => $origin,
            'dateCreated' => $timestamp,
            'dateUpdated' => $timestamp,
            'uid' => \craft\helpers\StringHelper::UUID(),
        ])->execute();

        return (int)$db->getLastInsertID();
    }

    private function normalizeRule(array $data): array
    {
        $source = trim((string)($data['sourceUri'] ?? ''));
        $destination = trim((string)($data['destination'] ?? ''));
        $statusCode = (int)($data['statusCode'] ?? 301);
        $siteId = isset($data['siteId']) && $data['siteId'] !== '' && $data['siteId'] !== null ? (int)$data['siteId'] : null;

        if ($source === '' || $destination === '') {
            throw new \InvalidArgumentException(Craft::t('toolkit', 'A redirect needs a source and a destination.'));
        }

        if (!in_array($statusCode, [301, 302, 307, 308], true)) {
            throw new \InvalidArgumentException(Craft::t('toolkit', 'The status code must be 301, 302, 307 or 308.'));
        }

        if ($siteId !== null && Craft::$app->getSites()->getSiteById($siteId) === null) {
            throw new \InvalidArgumentException(Craft::t('toolkit', 'Unknown site.'));
        }

        return ['siteId' => $siteId, 'sourceUri' => $source, 'destination' => $destination, 'statusCode' => $statusCode];
    }

    /**
     * @param int[] $ids
     */
    public function delete(array $ids): int
    {
        if ($ids === [] || !$this->table()->isAvailable()) {
            return 0;
        }

        $count = Craft::$app->getDb()->createCommand()->delete('{{%toolkit_redirects}}', ['id' => array_map('intval', $ids)])->execute();
        $this->forgetRules();
        $this->purgeFrontend();

        return $count;
    }

    /**
     * Saves the order of the redirects: the ids in their new order.
     *
     * @param int[] $ids
     */
    public function reorder(array $ids): void
    {
        $submitted = array_values(array_map('intval', $ids));
        $sorted = $submitted;
        sort($sorted, SORT_NUMERIC);

        $db = Craft::$app->getDb();
        $db->transaction(function() use ($db, $submitted, $sorted): void {
            $current = array_column($this->all(), 'id');
            sort($current, SORT_NUMERIC);

            if ($current !== $sorted) {
                throw new \InvalidArgumentException(Craft::t('toolkit', 'The redirect list has changed. Reload the page before reordering.'));
            }

            foreach ($submitted as $position => $id) {
                $db->createCommand()->update('{{%toolkit_redirects}}', ['sortOrder' => $position + 1], ['id' => $id], [], false)->execute();
            }
        });

        $this->forgetRules();
        $this->purgeFrontend();
    }

    public function previewCsv(string $csv): array
    {
        [$rows, $rules] = $this->planCsv($csv);

        return [
            'rows' => $rows,
            'added' => count($rules),
            'skipped' => count($rows) - count($rules),
            'review' => hash('sha256', serialize([$rows, $rules])),
        ];
    }

    /** The review is rebuilt against the stored rules before committing the import. */
    public function importCsv(string $csv, ?string $review = null): array
    {
        if (!$this->table()->isAvailable()) {
            throw new \RuntimeException(Craft::t('toolkit', 'The redirects table could not be created.'));
        }

        $mutex = Craft::$app->getMutex();
        $lock = 'toolkit-redirect-csv-import';
        if (!$mutex->acquire($lock, 10)) {
            throw new \InvalidArgumentException(Craft::t('toolkit', 'A redirect import is already in progress.'));
        }

        try {
            $result = Craft::$app->getDb()->transaction(function() use ($csv, $review): array {
                [$rows, $rules] = $this->planCsv($csv);
                if ($review !== null && !hash_equals(hash('sha256', serialize([$rows, $rules])), $review)) {
                    throw new \InvalidArgumentException(Craft::t('toolkit', 'The import preview changed. Review the CSV again.'));
                }

                if ($rules !== []) {
                    $order = $this->nextSortOrder();
                    $timestamp = SettingsTable::now();
                    foreach ($rules as $rule) {
                        $this->insertRule($rule, self::SOURCE_IMPORT, $order++, $timestamp);
                    }
                }

                return ['added' => count($rules), 'skipped' => count($rows) - count($rules)];
            });
        } finally {
            $mutex->release($lock);
        }

        if ($result['added'] > 0) {
            $this->forgetRules();
            $this->purgeFrontend();
        }

        return $result;
    }

    private function planCsv(string $csv): array
    {
        if (strlen($csv) > 1024 * 1024) {
            throw new \InvalidArgumentException(Craft::t('toolkit', 'The CSV must be 1 MB or smaller.'));
        }

        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $existing = $this->keys();
        $sites = Craft::$app->getSites();
        $rows = [];
        $rules = [];
        $first = true;
        $separator = null;

        foreach (preg_split('/\R/', $csv) ?: [] as $index => $line) {
            if (trim($line) === '') {
                continue;
            }

            if (count($rows) >= 2000) {
                throw new \InvalidArgumentException(Craft::t('toolkit', 'The CSV can contain up to 2,000 rules.'));
            }

            if ($separator === null) {
                $comma = str_getcsv($line, ',', escape: '\\');
                $semicolon = str_getcsv($line, ';', escape: '\\');
                if (max(count($comma), count($semicolon)) > 1) {
                    $separator = count($semicolon) > count($comma) ? ';' : ',';
                }
            }

            $cells = str_getcsv($line, $separator ?? ',', escape: '\\');
            $source = trim($cells[0] ?? '');
            if ($first && in_array(strtolower($source), ['source', 'from', 'uri', 'old url'], true)) { // i18n-exempt: CSV headers
                $first = false;
                continue;
            }
            $first = false;

            $destination = trim($cells[1] ?? '');
            $status = trim($cells[2] ?? '');
            $handle = trim($cells[3] ?? '');
            $site = $handle !== '' ? $sites->getSiteByHandle($handle) : null;
            $reason = null;

            try {
                if ($handle !== '' && $site === null) {
                    throw new \InvalidArgumentException(Craft::t('toolkit', 'Unknown site: {handle}.', ['handle' => $handle]));
                }
                if ($status !== '' && !in_array($status, ['301', '302', '307', '308'], true)) {
                    throw new \InvalidArgumentException(Craft::t('toolkit', 'Invalid HTTP status code.'));
                }

                $rule = $this->normalizeRule([
                    'sourceUri' => $source,
                    'destination' => $destination,
                    'statusCode' => $status === '' ? 301 : (int)$status,
                    'siteId' => $site?->id,
                ]);
                $key = $this->key($site?->id, $source);
                if (isset($existing[$key])) {
                    throw new \InvalidArgumentException(Craft::t('toolkit', 'This source and site already have a rule.'));
                }

                $rules[] = $rule;
                $existing[$key] = true;
            } catch (\InvalidArgumentException $error) {
                $reason = $error->getMessage();
            }

            $rows[] = [
                'line' => $index + 1,
                'source' => $source,
                'destination' => $destination,
                'status' => $status === '' ? '301' : $status,
                'site' => $handle,
                'reason' => $reason,
            ];
        }

        return [$rows, $rules];
    }

    public function exportCsv(): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['source', 'destination', 'status', 'site', 'hits', 'last hit'], escape: '\\'); // i18n-exempt: CSV headers

        foreach ($this->all() as $redirect) {
            fputcsv($out, [
                $redirect['sourceUri'],
                $redirect['destination'],
                $redirect['statusCode'],
                $redirect['siteId'] !== null ? Craft::$app->getSites()->getSiteById($redirect['siteId'])?->handle : '',
                $redirect['hits'],
                $redirect['lastHit'] ?? '',
            ], escape: '\\');
        }

        rewind($out);

        return (string)stream_get_contents($out);
    }

    /**
     * Copies Ether SEO's redirects, in their order, skipping the ones already
     * here: run before Ether is uninstalled (its table goes with it), by the
     * migration and on any uninstall, project config included.
     */
    public function importFromEther(): int
    {
        $db = Craft::$app->getDb();

        if (!$db->tableExists(self::ETHER_TABLE) || !$this->table()->isAvailable()) {
            return 0;
        }

        $existing = $this->keys();
        $imported = 0;

        foreach ((new Query())->from(self::ETHER_TABLE)->orderBy(['order' => SORT_ASC, 'id' => SORT_ASC])->all() as $row) {
            $siteId = $row['siteId'] !== null ? (int)$row['siteId'] : null;

            if (isset($existing[$this->key($siteId, (string)$row['uri'])])) {
                continue;
            }

            try {
                $this->save([
                    'sourceUri' => $row['uri'],
                    'destination' => $row['to'],
                    'statusCode' => (int)$row['type'] ?: 301,
                    'siteId' => $siteId,
                ], null, self::SOURCE_ETHER, false);
                $imported++;
            } catch (\InvalidArgumentException $e) {
                Craft::warning("Toolkit: Ether redirect \"{$row['uri']}\" not imported - " . $e->getMessage(), __METHOD__);
            }
        }

        if ($imported > 0) {
            $this->purgeFrontend();
        }

        return $imported;
    }

    public function isAutoEnabled(): bool
    {
        return (bool)(Craft::$app->getProjectConfig()->get('toolkit.redirects.auto') ?? true);
    }

    public function setAutoEnabled(bool $enabled): void
    {
        Craft::$app->getProjectConfig()->set('toolkit.redirects.auto', $enabled, 'Toolkit: automatic redirects'); // i18n-exempt: a project config message
    }

    /**
     * Before an element is saved: its current URI on that site.
     */
    public function rememberUri(ElementInterface $element): void
    {
        if (!$this->tracks($element)) {
            return;
        }

        $this->previousUris[$element->id . '-' . $element->siteId] = (new Query())
            ->select('uri')
            ->from('{{%elements_sites}}')
            ->where(['elementId' => $element->id, 'siteId' => $element->siteId])
            ->scalar() ?: null;
    }

    /**
     * After it's saved: when the URI changed, the old one redirects to the
     * new one, redirects to the old one go to the new one too (no chains),
     * and a redirect from the new URI, which would hide the page, goes.
     */
    public function redirectChangedUri(ElementInterface $element): void
    {
        $key = $element->id . '-' . $element->siteId;
        $old = $this->previousUris[$key] ?? null;
        unset($this->previousUris[$key]);

        if (!$this->tracks($element) || $old === null || $element->uri === null || $old === $element->uri || $old === '__home__') {
            return;
        }

        $new = $element->uri === '__home__' ? '' : $element->uri;
        $db = Craft::$app->getDb();
        $siteId = $element->siteId;

        foreach ($this->all() as $redirect) {
            if ($redirect['siteId'] !== null && $redirect['siteId'] !== $siteId) {
                continue;
            }

            if (trim($redirect['sourceUri'], '/') === trim($new, '/')) {
                $db->createCommand()->delete('{{%toolkit_redirects}}', ['id' => $redirect['id']])->execute();
            } elseif (trim($redirect['destination'], '/') === trim($old, '/')) {
                $db->createCommand()->update('{{%toolkit_redirects}}', ['destination' => $new === '' ? '/' : $new], ['id' => $redirect['id']])->execute();
            }
        }

        if (!isset($this->keys()[$this->key($siteId, $old)])) {
            $this->save(['sourceUri' => $old, 'destination' => $new === '' ? '/' : $new, 'statusCode' => 301, 'siteId' => $siteId], null, self::SOURCE_AUTO, false);
        }

        $this->forgetRules();
        $this->queuePurge();
    }

    /**
     * Clears the frontend's cached lookups, through the KV Cache settings.
     */
    public function purgeFrontend(): void
    {
        Toolkit::getInstance()->kvCache->purgeAfterSave([self::CACHE_TAG]);
    }

    /**
     * The same from an element save: in the queue, like the element's own purge.
     */
    private function queuePurge(): void
    {
        $kvCache = Toolkit::getInstance()->kvCache;

        if ($kvCache->isEnabled() && !$kvCache->isEndpointUnreachable()) {
            Craft::$app->getQueue()->push(new DeferredPurgeCacheJob(['elementTags' => [self::CACHE_TAG]]));
        }
    }

    /**
     * Live, canonical elements with URIs: drafts, revisions and propagation
     * copies of a new element have no old address worth keeping.
     */
    private function tracks(ElementInterface $element): bool
    {
        return $this->isAutoEnabled()
            && $element->id !== null
            && !$element->getIsDraft()
            && !$element->getIsRevision()
            && $element->getIsCanonical()
            && !$element->firstSave
            && $element->getStatus() === 'live';
    }

    /**
     * @return array<string, true>
     */
    private function keys(): array
    {
        $keys = [];

        foreach ($this->all() as $redirect) {
            $keys[$this->key($redirect['siteId'], $redirect['sourceUri'])] = true;
        }

        return $keys;
    }

    private function key(?int $siteId, string $source): string
    {
        return ($siteId ?? '*') . '|' . strtolower(trim($source, '/'));
    }

    private function nextSortOrder(): int
    {
        return (int)(new Query())->from('{{%toolkit_redirects}}')->max('[[sortOrder]]') + 1;
    }
}
