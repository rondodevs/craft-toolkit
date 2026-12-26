<?php

namespace rondodevs\toolkit\services;

use Craft;
use craft\db\Query;
use craft\helpers\App;
use craft\helpers\Assets;
use craft\helpers\FileHelper;
use craft\helpers\Html;
use craft\helpers\Json;
use Imagick;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\support\Normalize;
use rondodevs\toolkit\support\SettingsTable;
use Throwable;
use yii\base\Component;
use yii\db\Schema;

/**
 * What happens to a file when it's uploaded: a size limit per type of file, and images made ready for
 * the web (longest side and JPEG quality capped). The original isn't kept: `notice()` says so
 * where editors upload.
 */
class UploadsService extends Component
{
    public const MIN_QUALITY = 80;
    public const MIN_DIMENSION = 1920;

    /** Lighter images are left as they are, unless they are too large in pixels */
    public const MIN_BYTES = 500_000;

    /** An image that fits is replaced only when it gets at least this much lighter */
    private const MIN_SAVING = 0.15;

    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private ?SettingsTable $table = null;

    private function table(): SettingsTable
    {
        return $this->table ??= new SettingsTable('{{%toolkit_upload_settings}}', [
            'optimize' => Schema::TYPE_BOOLEAN,
            'maxDimension' => Schema::TYPE_INTEGER,
            'quality' => Schema::TYPE_INTEGER,
            'imageLimit' => Schema::TYPE_INTEGER,
            'videoLimit' => Schema::TYPE_INTEGER,
            'otherLimit' => Schema::TYPE_INTEGER,
            'lastRun' => Schema::TYPE_TEXT,
        ], 'upload-settings.json');
    }

    /**
     * Limits are in MB, 0 for none.
     *
     * @return array{optimize:bool, maxDimension:int, quality:int, imageLimit:int, videoLimit:int, otherLimit:int}
     */
    public function getDefaultSettings(): array
    {
        return [
            'optimize' => true,
            'maxDimension' => 3840,
            'quality' => 92,
            'imageLimit' => 30,
            'videoLimit' => 150,
            'otherLimit' => 50,
        ];
    }

    /**
     * @return array{optimize:bool, maxDimension:int, quality:int, imageLimit:int, videoLimit:int, otherLimit:int}
     */
    public function getResolvedSettings(): array
    {
        $row = $this->table()->first() ?? [];
        $settings = $this->getDefaultSettings();

        foreach ($settings as $name => $default) {
            $settings[$name] = ($name === 'optimize' ? Normalize::bool($row[$name] ?? null) : Normalize::int($row[$name] ?? null)) ?? $default;
        }

        return $settings;
    }

    public function saveSettings(array $settings): void
    {
        $defaults = $this->getDefaultSettings();
        $int = static fn(string $name): int => Normalize::int($settings[$name] ?? null) ?? $defaults[$name];

        $this->table()->put([
            'optimize' => (bool)($settings['optimize'] ?? false),
            'maxDimension' => max(self::MIN_DIMENSION, $int('maxDimension')),
            'quality' => min(100, max(self::MIN_QUALITY, $int('quality'))),
            // An emptied limit is no limit
            'imageLimit' => max(0, Normalize::int($settings['imageLimit'] ?? null) ?? 0),
            'videoLimit' => max(0, Normalize::int($settings['videoLimit'] ?? null) ?? 0),
            'otherLimit' => max(0, Normalize::int($settings['otherLimit'] ?? null) ?? 0),
        ]);
    }

    /**
     * GD can't keep color profiles nor read a JPEG's quality: without Imagick images are left alone.
     */
    public function canOptimize(): bool
    {
        return Craft::$app->getImages()->getIsImagick();
    }

    // Size limits
    // =========================================================================

    /**
     * Craft's own limit (`maxUploadFileSize` and PHP's), in bytes: it still applies above these.
     */
    public function getCraftLimit(): int
    {
        return (int)Assets::getMaxUploadSize();
    }

    /**
     * Why a file can't be uploaded, or null when it can.
     */
    public function getSizeError(string $path, string $filename): ?string
    {
        $limit = $this->getResolvedSettings()[$this->limitName(Assets::getFileKindByExtension($filename))];

        if ($limit === 0 || !is_file($path) || filesize($path) <= $limit * 1024 * 1024) {
            return null;
        }

        return Craft::t('toolkit', '{filename} is too large: {size} MB, the limit is {limit} MB.', [
            'filename' => $filename,
            'size' => round(filesize($path) / 1024 / 1024, 1),
            'limit' => $limit,
        ]);
    }

    private function limitName(string $kind): string
    {
        return match ($kind) {
            Asset::KIND_IMAGE => 'imageLimit',
            Asset::KIND_VIDEO => 'videoLimit',
            default => 'otherLimit',
        };
    }

    // Optimization
    // =========================================================================

    /**
     * Optimizes the image being uploaded, before Craft stores it. A problem with the image never
     * stops the upload: the file goes on as it is.
     */
    public function handleUpload(Asset $asset): void
    {
        if ($asset->tempFilePath === null
            || !in_array($asset->getScenario(), [Asset::SCENARIO_CREATE, Asset::SCENARIO_REPLACE], true)
            || !$this->getResolvedSettings()['optimize']) {
            return;
        }

        try {
            $this->optimizeFile($asset->tempFilePath, $asset->getExtension());
        } catch (Throwable $e) {
            Craft::warning("Toolkit: couldn't optimize the upload {$asset->getFilename()}: {$e->getMessage()}", __METHOD__);
        }
    }

    /**
     * Rewrites an image file for the web, in place. JPEG: longest side and quality capped. PNG and
     * WebP: longest side only. Left alone: other formats, animations, CMYK, and what is light already.
     *
     * @return int Bytes saved, 0 when the file wasn't touched
     */
    public function optimizeFile(string $path, string $extension): int
    {
        $extension = strtolower($extension);

        if (!$this->canOptimize() || !in_array($extension, self::EXTENSIONS, true)) {
            return 0;
        }

        ['maxDimension' => $maxDimension, 'quality' => $quality] = $this->getResolvedSettings();
        $before = filesize($path);
        $isJpeg = in_array($extension, ['jpg', 'jpeg'], true);

        // The header only: most images stop here
        $header = new Imagick();
        $header->pingImage($path);
        $tooLarge = max($header->getImageWidth(), $header->getImageHeight()) > $maxDimension;
        $skip = $header->getNumberImages() > 1
            || $header->getImageColorspace() === Imagick::COLORSPACE_CMYK
            || (!$tooLarge && (!$isJpeg || $before < self::MIN_BYTES || $header->getImageCompressionQuality() <= $quality));
        $header->clear();

        if ($skip) {
            return 0;
        }

        App::maxPowerCaptain();

        $image = new Imagick($path);
        $optimizedPath = $path . '.optimized.' . $extension;

        try {
            // The pixels turned as the camera's orientation says: some tools ignore it once resized
            $image->autoOrient();

            if ($tooLarge) {
                $image->resizeImage($maxDimension, $maxDimension, Imagick::FILTER_LANCZOS, 1, true);
            }

            if ($isJpeg) {
                // Never a higher quality than the source's: it would only weigh more
                $image->setImageCompressionQuality(min($quality, $image->getImageCompressionQuality() ?: $quality));
                // Full color resolution, unless the source had already lost it
                $image->setOption('jpeg:sampling-factor', $image->getImageProperty('jpeg:sampling-factor') ?: '4:4:4');
                $image->setInterlaceScheme(Imagick::INTERLACE_PLANE);
            } elseif ($extension === 'webp') {
                $image->setImageCompressionQuality($quality);
            }

            $image->writeImage($optimizedPath);
            clearstatcache(true, $optimizedPath);
            $after = filesize($optimizedPath);

            if ($after >= $before * ($tooLarge ? 1 : 1 - self::MIN_SAVING)) {
                return 0;
            }

            // Copied, not renamed: the temp file keeps its owner and permissions
            if (!copy($optimizedPath, $path)) {
                throw new \RuntimeException("Couldn't write $path"); // i18n-exempt: internal error
            }

            clearstatcache(true, $path);

            return $before - $after;
        } finally {
            $image->clear();

            if (is_file($optimizedPath)) {
                FileHelper::unlink($optimizedPath);
            }
        }
    }

    // Images already uploaded
    // =========================================================================

    /**
     * The images an optimization would look at: heavy, or too large in pixels.
     *
     * @return array{count:int, bytes:int}
     */
    public function getCandidates(): array
    {
        $maxDimension = $this->getResolvedSettings()['maxDimension'];

        $row = (new Query())
            ->select(['count' => 'COUNT(*)', 'bytes' => 'SUM([[assets.size]])'])
            ->from(['assets' => '{{%assets}}'])
            ->innerJoin(['elements' => '{{%elements}}'], '[[elements.id]] = [[assets.id]]')
            ->where(['elements.dateDeleted' => null, 'assets.kind' => Asset::KIND_IMAGE])
            ->andWhere(['or', ...array_map(static fn(string $extension) => ['like', 'assets.filename', "%.$extension", false], self::EXTENSIONS)])
            ->andWhere(['or',
                ['>=', 'assets.size', self::MIN_BYTES],
                ['>', 'assets.width', $maxDimension],
                ['>', 'assets.height', $maxDimension],
            ])
            ->one();

        return ['count' => (int)($row['count'] ?? 0), 'bytes' => (int)($row['bytes'] ?? 0)];
    }

    /**
     * Optimizes the file of a stored image: same asset, same name, same URL.
     *
     * @return int Bytes saved
     */
    public function optimizeAsset(Asset $asset): int
    {
        $maxDimension = $this->getResolvedSettings()['maxDimension'];

        if (!in_array(strtolower($asset->getExtension()), self::EXTENSIONS, true)
            || ($asset->size < self::MIN_BYTES && max($asset->getWidth(), $asset->getHeight()) <= $maxDimension)) {
            return 0;
        }

        $path = $asset->getCopyOfFile();

        try {
            $saved = $this->optimizeFile($path, $asset->getExtension());

            if ($saved === 0) {
                return 0;
            }

            // Craft's own "Replace file", with the filename and the uploader left as they are
            $asset->tempFilePath = $path;
            $asset->setScenario(Asset::SCENARIO_REPLACE);

            // Cleaned when it was uploaded: once more would only compress it again (Craft 5.3+)
            if (property_exists($asset, 'sanitizeOnUpload')) {
                $asset->sanitizeOnUpload = false;
            }

            if (!Craft::$app->getElements()->saveElement($asset)) {
                throw new \RuntimeException(implode(' ', $asset->getFirstErrors()));
            }

            return $saved;
        } finally {
            if (is_file($path)) {
                FileHelper::unlink($path);
            }
        }
    }

    /**
     * @return array{images:int, bytes:int, finished:bool}|null
     */
    public function getLastRun(): ?array
    {
        $run = Json::decodeIfJson($this->table()->first()['lastRun'] ?? null);

        return is_array($run) ? $run : null;
    }

    public function saveRun(int $images, int $bytes, bool $finished): void
    {
        if ($this->table()->isAvailable()) {
            $this->table()->put(['lastRun' => Json::encode(['images' => $images, 'bytes' => $bytes, 'finished' => $finished])]);
        }
    }

    // Notice
    // =========================================================================

    /**
     * What editors read where they upload: images are changed, the original isn't kept, the limits.
     *
     * @param string[]|null $kinds The file kinds that can be uploaded there, null for any
     */
    public function notice(?array $kinds = null): string
    {
        $settings = $this->getResolvedSettings();
        $allows = static fn(string $kind): bool => $kinds === null || in_array($kind, $kinds, true);
        $sentences = [];

        if ($settings['optimize'] && $this->canOptimize() && $allows(Asset::KIND_IMAGE)) {
            $sentences[] = Craft::t('toolkit', 'Images are optimized for the web when you upload them (up to {pixels} px on the longest side): the original file isn’t kept.', [
                'pixels' => $settings['maxDimension'],
            ]);
        }

        $limits = [];

        if ($settings['imageLimit'] && $allows(Asset::KIND_IMAGE)) {
            $limits[] = Craft::t('toolkit', 'images {limit} MB', ['limit' => $settings['imageLimit']]);
        }

        if ($settings['videoLimit'] && $allows(Asset::KIND_VIDEO)) {
            $limits[] = Craft::t('toolkit', 'videos {limit} MB', ['limit' => $settings['videoLimit']]);
        }

        if ($settings['otherLimit'] && ($kinds === null || array_diff($kinds, [Asset::KIND_IMAGE, Asset::KIND_VIDEO]))) {
            $limits[] = Craft::t('toolkit', 'other files {limit} MB', ['limit' => $settings['otherLimit']]);
        }

        if ($limits) {
            $sentences[] = Craft::t('toolkit', 'Maximum size: {limits}.', ['limits' => implode(', ', $limits)]);
        }

        return $sentences ? Html::tag('p', Html::encode(implode(' ', $sentences)), ['class' => ['light', 'smalltext']]) : '';
    }
}
