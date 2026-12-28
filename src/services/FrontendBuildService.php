<?php

namespace rondodevs\toolkit\services;

use Craft;
use rondodevs\toolkit\jobs\CheckFrontendBuildJob;
use rondodevs\toolkit\support\SettingsTable;
use rondodevs\toolkit\Toolkit;
use yii\base\Component;
use yii\db\Schema;

/**
 * Purges Cloudflare after a deploy of the frontend: until they expire, the edge keeps the pages and
 * `_payload.json` files of the previous build, and Nuxt reloads the whole page when a payload comes
 * from another build than the one running in the browser.
 *
 * The frontend asks for its settings at startup and every minute (FrontendApiController). That request
 * is public, so it only starts a check: the build id is read from the frontend itself, with a signed request.
 */
class FrontendBuildService extends Component
{
    private const CHECK_KEY = 'toolkit_frontend_build_check';
    private const CHECK_EVERY = 60;
    // a check not run after this long (queue cleared, worker down) no longer counts as queued
    private const STALE_JOB = 900;

    private ?SettingsTable $table = null;

    // in the database and not in the cache, which a deploy of Craft may clear together with the frontend's
    private function table(): SettingsTable
    {
        return $this->table ??= new SettingsTable('{{%toolkit_frontend_build}}', [
            'buildId' => Schema::TYPE_STRING,
        ], 'frontend-build.json');
    }

    /**
     * Queues a check, at most one at a time and one a minute. Never throws: the frontend is waiting for its settings.
     */
    public function queueCheck(): void
    {
        try {
            if (
                Toolkit::getInstance()->kvCache->isCloudflareEnabled()
                && Craft::$app->getCache()->add(self::CHECK_KEY, true, self::STALE_JOB)
            ) {
                Craft::$app->getQueue()->push(new CheckFrontendBuildJob());
            }
        } catch (\Throwable $e) {
            Craft::warning('FrontendBuildService: could not queue the build check - ' . $e->getMessage(), __METHOD__);
        }
    }

    /**
     * Run by CheckFrontendBuildJob. While a deploy swaps the containers either of them may answer: a purge
     * too many then, never one too few, since the last build to answer is always followed by a purge.
     */
    public function check(): void
    {
        Craft::$app->getCache()->set(self::CHECK_KEY, true, self::CHECK_EVERY);

        // null: unreachable, or a layer-craft that doesn't report it
        $buildId = Toolkit::getInstance()->health->frontendBuildId();
        $known = $this->table()->first()['buildId'] ?? null;

        if ($buildId === null || $buildId === $known) {
            return;
        }

        $this->table()->put(['buildId' => $buildId]);

        // the first build ever seen: there is nothing to compare it with
        if ($known !== null) {
            Craft::info("FrontendBuildService: new frontend build $buildId, purging Cloudflare.", __METHOD__);
            Toolkit::getInstance()->kvCache->queueCloudflarePurge(null);
        }
    }
}
