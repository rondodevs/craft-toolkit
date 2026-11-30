<?php

namespace rondodevs\toolkit\services;

use Craft;
use craft\helpers\FileHelper;
use getID3;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\compat\fields\Number as NumberField;
use Throwable;
use yii\base\Component;

/**
 * Width, height and duration of video assets, read on save with getID3 (pure
 * PHP, no ffmpeg needed). Takes over from the Video Dimensions Universal
 * plugin (ynmstudio/craft-video-dimensions-universal): same behaviour, same
 * optional duration field, so a project can drop the plugin and keep its data.
 *
 * - width/height go to the asset itself (the `assets` table), like an image's.
 * - the duration in seconds goes to a Number field with the handle
 *   `vduVideoDuration` (the plugin's default, or the `durationFieldHandle` set
 *   in the project's `config/video-dimensions-universal.php`), when the asset's
 *   field layout has one.
 */
class VideoDimensionsService extends Component
{
    public const LEGACY_PLUGIN_HANDLE = 'video-dimensions-universal';
    private const DEFAULT_DURATION_FIELD = 'vduVideoDuration';

    private ?getID3 $getID3 = null;

    /**
     * IDs of assets re-saved by this service, to skip the save events those
     * re-saves trigger.
     *
     * @var array<int, true>
     */
    private array $internalSaves = [];

    /**
     * Off while the old plugin is still enabled: both would analyse the file.
     */
    public function isEnabled(): bool
    {
        return !Craft::$app->getPlugins()->isPluginEnabled(self::LEGACY_PLUGIN_HANDLE);
    }

    public function getDurationFieldHandle(): string
    {
        $legacy = Craft::$app->getConfig()->getConfigFromFile(self::LEGACY_PLUGIN_HANDLE);
        $handle = is_array($legacy) ? ($legacy['durationFieldHandle'] ?? null) : null;

        return is_string($handle) && $handle !== '' ? $handle : self::DEFAULT_DURATION_FIELD;
    }

    public function handleAfterSave(Asset $asset): void
    {
        if ($asset->kind !== Asset::KIND_VIDEO || !$this->isEnabled()) {
            return;
        }

        // Saves triggered here and multi-site propagation would analyse the same file again
        if (isset($this->internalSaves[$asset->id]) || $asset->propagating) {
            return;
        }

        try {
            $metadata = $this->read($asset);
        } catch (Throwable $e) {
            Craft::warning("Toolkit: couldn't read the dimensions of video asset $asset->id: {$e->getMessage()}", __METHOD__);

            return;
        }

        if ($metadata === null) {
            return;
        }

        $this->storeDimensions($asset, $metadata['width'], $metadata['height']);
        $this->storeDuration($asset, $metadata);
    }

    /**
     * @return array{width: int, height: int, duration: float|null}|null
     */
    public function read(Asset $asset): ?array
    {
        $localPath = $this->localPath($asset);

        if ($localPath !== null) {
            return $this->analyse($localPath);
        }

        // Remote filesystems: Craft copies the file to a temp path
        $tempPath = $asset->getCopyOfFile();

        try {
            return $this->analyse($tempPath);
        } finally {
            if (is_file($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    /**
     * The file on disk for local filesystems, read in place instead of copied.
     */
    private function localPath(Asset $asset): ?string
    {
        // Craft 6 has Laravel disks instead of filesystems: the copy below works there
        try {
            $volume = $asset->getVolume();
            $fs = $volume->getFs();
        } catch (Throwable) {
            return null;
        }

        if (!$fs instanceof \craft\fs\Local) {
            return null;
        }

        $path = FileHelper::normalizePath(implode(DIRECTORY_SEPARATOR, array_filter([
            $fs->getRootPath(),
            $volume->getSubpath(false),
            $asset->getPath(),
        ], static fn($part) => $part !== '')));

        return is_file($path) ? $path : null;
    }

    /**
     * @return array{width: int, height: int, duration: float|null}|null
     */
    private function analyse(string $path): ?array
    {
        $file = ($this->getID3 ??= new getID3())->analyze($path);
        $width = $file['video']['resolution_x'] ?? null;
        $height = $file['video']['resolution_y'] ?? null;

        if (!$width || !$height) {
            return null;
        }

        return [
            'width' => (int)$width,
            'height' => (int)$height,
            'duration' => isset($file['playtime_seconds']) ? (float)$file['playtime_seconds'] : null,
        ];
    }

    /**
     * Straight to the table: a full element save just for this would run
     * every after-save handler (cache purges, encodes) once more.
     */
    private function storeDimensions(Asset $asset, int $width, int $height): void
    {
        if ($asset->getWidth() === $width && $asset->getHeight() === $height) {
            return;
        }

        Craft::$app->getDb()->createCommand()
            ->update('{{%assets}}', ['width' => $width, 'height' => $height], ['id' => $asset->id])
            ->execute();

        $asset->setWidth($width);
        $asset->setHeight($height);
    }

    /**
     * @param array{width: int, height: int, duration: float|null} $metadata
     */
    private function storeDuration(Asset $asset, array $metadata): void
    {
        $duration = $metadata['duration'];
        $handle = $this->getDurationFieldHandle();
        $field = $duration === null ? null : $asset->getFieldLayout()?->getFieldByHandle($handle);

        if ($field === null) {
            return;
        }

        // Number fields store at their own precision: compare at that precision,
        // or a low-precision field would look changed on every save
        if ($field instanceof NumberField) {
            $duration = round($duration, $field->decimals);
        }

        $current = $asset->getFieldValue($handle);

        if ($current !== null && abs((float)$current - $duration) < 0.000001) {
            return;
        }

        $asset->setFieldValue($handle, $duration);

        $this->internalSaves[$asset->id] = true;

        try {
            // No validation: an unrelated invalid field mustn't block the
            // duration. No propagation: an outer save propagates this element
            // to the other sites right after its after-save handlers.
            Craft::$app->getElements()->saveElement($asset, false, false, false);
        } finally {
            unset($this->internalSaves[$asset->id]);
        }
    }
}
