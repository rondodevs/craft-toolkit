<?php

namespace rondodevs\toolkit\services;

use Craft;
use craft\base\Component;
use craft\helpers\FileHelper;
use craft\utilities\ClearCaches;
use rondodevs\toolkit\Toolkit;
use Throwable;
use yii\base\InvalidArgumentException;

/**
 * Emergency purges across every cache layer: Craft, the Nuxt KV cache and Cloudflare.
 */
class PurgeService extends Component
{
    public const LAYERS = ['craft', 'frontend', 'cloudflare'];

    /**
     * Clears every cache listed in Craft's "Caches" utility (data, GraphQL, compiled templates,
     * asset indexes, CP resources, temp files and any added by plugins), like `craft clear-caches/all`.
     */
    public function clearCraftCaches(): array
    {
        $failed = [];

        foreach (ClearCaches::cacheOptions() as $option) {
            $action = $option['action'];

            try {
                if (is_string($action)) {
                    FileHelper::clearDirectory($action);
                } elseif (isset($option['params'])) {
                    call_user_func_array($action, $option['params']);
                } else {
                    $action();
                }
            } catch (InvalidArgumentException) {
                // the directory does not exist, nothing to clear
            } catch (Throwable $e) {
                Craft::warning('PurgeService: could not clear "' . $option['key'] . '" - ' . $e->getMessage(), __METHOD__);
                $failed[] = $option['label'];
            }
        }

        if ($failed !== []) {
            return [
                'success' => false,
                'message' => Craft::t('toolkit', 'Craft caches cleared, except: {caches}.', ['caches' => implode(', ', $failed)]),
            ];
        }

        Craft::info('PurgeService: Craft caches cleared.', __METHOD__);

        return [
            'success' => true,
            'message' => Craft::t('toolkit', 'Craft caches cleared.'),
        ];
    }

    /**
     * Purges every cache, from the origin outwards: Craft first, so the KV cache refills from fresh
     * GraphQL data, then the KV cache, then Cloudflare (purged before KV it would refetch stale pages).
     * A failing Craft cache does not stop the KV and Cloudflare purges.
     */
    public function purgeAll(): array
    {
        return $this->purgeSelected(self::LAYERS);
    }

    /** @param string[] $layers */
    public function purgeSelected(array $layers): array
    {
        $results = [];
        if (in_array('craft', $layers, true)) {
            $results[] = $this->clearCraftCaches();
        }

        $kv = in_array('frontend', $layers, true);
        $cloudflare = in_array('cloudflare', $layers, true);
        $service = Toolkit::getInstance()->kvCache;

        try {
            if ($kv && $cloudflare) {
                $results[] = $service->purgeEverything();
            } elseif ($kv) {
                $results[] = $service->flushKv();
            } elseif ($cloudflare) {
                $results[] = $service->purgeCloudflareEverything();
            }
        } catch (Throwable $e) {
            Craft::error('PurgeService: frontend cache purge failed - ' . $e->getMessage(), __METHOD__);
            $results[] = [
                'success' => false,
                'message' => $cloudflare && $kv ? Craft::t('toolkit', 'KV cache flush failed, Cloudflare not purged.') : Craft::t('toolkit', 'Cache purge failed.'),
            ];
        }

        $success = !in_array(false, array_column($results, 'success'), true);

        return [
            'success' => $success,
            'message' => $success && array_diff(self::LAYERS, $layers) === []
                ? Craft::t('toolkit', 'Craft, KV and Cloudflare caches purged.')
                : implode(' ', array_column($results, 'message')),
        ];
    }
}
