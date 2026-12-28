<?php

namespace rondodevs\toolkit\jobs;

use Craft;
use craft\queue\BaseJob;
use rondodevs\toolkit\Toolkit;

/**
 * Purges Cloudflare when the frontend was deployed, see FrontendBuildService.
 */
class CheckFrontendBuildJob extends BaseJob
{
    protected function defaultDescription(): string
    {
        return Craft::t('toolkit', 'Frontend build check');
    }

    public function execute($queue): void
    {
        Toolkit::getInstance()->frontendBuild->check();
    }
}
