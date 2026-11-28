<?php

namespace rondodevs\toolkit\console\controllers;

use Craft;
use craft\console\Controller;
use craft\helpers\Console;
use rondodevs\toolkit\Toolkit;
use Throwable;
use yii\console\ExitCode;

class SeoController extends Controller
{
    /**
     * @var bool Whether to leave Ether SEO installed after converting its fields.
     */
    public bool $keepEther = false;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['keepEther']);
    }

    public function actionMergeOrgSchema(): int
    {
        if (!Craft::$app->getConfig()->getGeneral()->allowAdminChanges) {
            $this->stderr('Run this command where Project Config can be edited.' . PHP_EOL);

            return ExitCode::UNSPECIFIED_ERROR;
        }

        $result = Toolkit::getInstance()->seo->mergeOrgSchema(true);
        $this->stdout("Merged structured data for {$result['elements']} element(s)." . PHP_EOL);

        if ($result['kept'] !== []) {
            $this->stdout('Add an SEO field to these entry types, then run again: ' . implode(', ', $result['kept']) . '.' . PHP_EOL);
        }

        return ExitCode::OK;
    }

    /**
     * Converts the Ether SEO fields to Toolkit SEO fields in place and uninstalls Ether SEO.
     *
     * ddev craft toolkit/seo/migrate-ether
     */
    public function actionMigrateEther(): int
    {
        $seo = Toolkit::getInstance()->seo;
        $fields = $seo->getEtherFields();

        if ($fields === [] && !$seo->isEtherInstalled()) {
            $this->stdout('Nothing to migrate: no Ether SEO field and Ether SEO is not installed.' . PHP_EOL);
            return ExitCode::OK;
        }

        if ($redirects = $seo->getEtherRedirectCount()) {
            $this->stdout("Ether SEO has $redirects redirect(s): they are imported into Toolkit → Redirects before it's uninstalled." . PHP_EOL);
        }

        try {
            $result = $seo->migrateFromEther(!$this->keepEther);
        } catch (Throwable $e) {
            $this->stderr($e->getMessage() . PHP_EOL, Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        foreach ($result['migrated'] as $handle) {
            $this->stdout("Converted \"$handle\" to Toolkit SEO." . PHP_EOL, Console::FG_GREEN);
        }

        if ($result['uninstalled']) {
            $this->stdout('Uninstalled Ether SEO.' . PHP_EOL, Console::FG_GREEN);
        }

        if ($seo->isEtherInComposer()) {
            $this->stdout('Now remove it from Composer: composer remove ether/seo' . PHP_EOL);
        }

        return ExitCode::OK;
    }
}
