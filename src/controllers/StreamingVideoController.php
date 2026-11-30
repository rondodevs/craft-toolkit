<?php

namespace rondodevs\toolkit\controllers;

use Craft;
use craft\web\UploadedFile;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\cp\screens\StreamingVideoScreen;
use rondodevs\toolkit\streamingvideo\Poster;
use rondodevs\toolkit\Toolkit;
use Throwable;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class StreamingVideoController extends ApiController
{
    // The Streaming block on a video's edit form: whoever can save the video
    protected array $editorActions = ['reprocess', 'image', 'upload-poster', 'poster'];

    public function actionSave(): Response
    {
        $this->requirePostRequest();
        $service = Toolkit::getInstance()->streamingVideo;

        return $this->attempt(function() use ($service) {
            $service->saveSettings([
                'qualities' => $this->body('qualities') ?: [],
                'aboveHd' => (bool)$this->body('aboveHd', false),
            ] + $service->getSettings());

            return $this->asSaved(Craft::t('toolkit', 'Streaming video settings saved. Queue the videos to apply them to existing ones.'), StreamingVideoScreen::props());
        }, Craft::t('toolkit', 'Unable to save the streaming video settings.'));
    }

    public function actionQueue(): Response
    {
        $this->requirePostRequest();
        $service = Toolkit::getInstance()->streamingVideo;

        if (!$service->isEnabled()) {
            return $this->asFailure(Craft::t('toolkit', 'Streaming video is switched off: set {variable}=true.', ['variable' => $service::ENV_VAR]));
        }

        $queued = $service->queueAll();

        return $this->asSaved($queued === 0
            ? Craft::t('toolkit', 'Every video is already encoded with the current settings.')
            : "$queued videos queued for encoding.", StreamingVideoScreen::props());
    }

    /**
     * Queues the video again, even if it's already encoded with the current
     * settings: the MP4, the HLS streams or both (`target`).
     */
    public function actionReprocess(): Response
    {
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $service = Toolkit::getInstance()->streamingVideo;
        $asset = $this->requireStreamingVideo((int)$this->request->getRequiredBodyParam('assetId'));

        $target = $this->request->getBodyParam('target', 'all');

        if (!in_array($target, ['all', 'mp4', 'hls'], true)) {
            throw new BadRequestHttpException(Craft::t('toolkit', 'Invalid target'));
        }

        $service->reprocess($asset, $target);

        return $this->asJson(['message' => Craft::t('toolkit', 'Queued. The status updates when the page reloads.')]);
    }

    /**
     * Thumbnail of an image chosen as the poster, shown until the video is saved.
     */
    public function actionImage(): Response
    {
        $this->requireAcceptsJson();

        $image = Asset::find()->id((int)$this->request->getRequiredQueryParam('imageId'))->kind(Asset::KIND_IMAGE)->status(null)->one();

        if (!$image) {
            return $this->asFailure(Craft::t('toolkit', 'Choose an image.'));
        }

        if (!Craft::$app->getElements()->canView($image)) {
            throw new ForbiddenHttpException(Craft::t('toolkit', 'You can\'t view this image.'));
        }

        return $this->asJson($this->imageData($image));
    }

    /**
     * Saves an uploaded image next to the posters: it becomes the poster
     * when the video is saved with it.
     */
    public function actionUploadPoster(): Response
    {
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $asset = $this->requireStreamingVideo((int)$this->request->getRequiredBodyParam('assetId'));
        $upload = UploadedFile::getInstanceByName('poster');
        $extension = strtolower((string)$upload?->getExtension());

        if (!$upload || $upload->getHasError() || !in_array($extension, Poster::EXTENSIONS, true)) {
            return $this->asFailure(Craft::t('toolkit', 'Upload a {formats} image.', ['formats' => strtoupper(implode(', ', Poster::EXTENSIONS))]));
        }

        $path = $upload->saveAsTempFile();

        if (!$path) {
            return $this->asFailure(Craft::t('toolkit', 'Could not read the uploaded image.'));
        }

        try {
            $image = Toolkit::getInstance()->streamingVideo->uploadPosterImage($asset, $path, $extension);
        } catch (Throwable $e) {
            Craft::error('Poster upload failed: ' . $e->getMessage(), __METHOD__);

            return $this->asFailure(Craft::t('toolkit', 'Could not save the poster: {error}', ['error' => $e->getMessage()]));
        } finally {
            if (file_exists($path)) {
                @unlink($path);
            }
        }

        return $this->asJson($this->imageData($image));
    }

    public function actionPoster(): Response
    {
        $this->requireAcceptsJson();

        return $this->asJson($this->posterData($this->requireStreamingVideo((int)$this->request->getRequiredQueryParam('assetId'))));
    }

    /**
     * @return array{imageId: int, thumbUrl: ?string}
     */
    private function imageData(Asset $image): array
    {
        return [
            'imageId' => $image->id,
            'thumbUrl' => Craft::$app->getAssets()->getThumbUrl($image, 640, 360),
        ];
    }

    /**
     * @return array{version: ?string, thumbUrl: ?string, kind: string, time: ?float, pending: bool}
     */
    private function posterData(Asset $asset): array
    {
        $service = Toolkit::getInstance()->streamingVideo;
        $poster = $service->getPoster($asset);

        return [
            // Changes with every new poster file
            'version' => $poster ? $poster->id . ':' . $poster->getFilename() : null,
            'thumbUrl' => $poster ? Craft::$app->getAssets()->getThumbUrl($poster, 640, 360) : null,
            // A frame still to be extracted after the last save
            'pending' => $service->needsPoster($asset),
            // Seconds of the frame the poster shows, null for a custom image
            'time' => $poster && !$service->isCustomPoster($asset) ? $service->getPosterTime($asset) : null,
            'kind' => match (true) {
                $poster === null => '',
                $service->isCustomPoster($asset) => 'Custom image', // i18n-exempt: the kind the CP app compares, not shown
                default => 'Frame at ' . number_format($service->getPosterTime($asset), 1) . 's', // i18n-exempt: the kind the CP app compares, not shown
            },
        ];
    }

    private function requireStreamingVideo(int $assetId): Asset
    {
        $service = Toolkit::getInstance()->streamingVideo;
        $asset = Asset::find()->id($assetId)->status(null)->one();

        if (!$asset || !$service->isVideo($asset)) {
            throw new NotFoundHttpException(Craft::t('toolkit', 'Video not found.'));
        }

        if (!Craft::$app->getElements()->canSave($asset)) {
            throw new ForbiddenHttpException(Craft::t('toolkit', 'You can\'t edit this video.'));
        }

        if (!$service->isEnabled()) {
            throw new BadRequestHttpException(Craft::t('toolkit', 'Streaming video is switched off: set {variable}=true.', ['variable' => $service::ENV_VAR]));
        }

        return $asset;
    }
}
