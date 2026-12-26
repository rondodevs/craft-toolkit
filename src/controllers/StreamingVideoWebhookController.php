<?php

namespace rondodevs\toolkit\controllers;

use craft\web\Controller;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\streamingvideo\ConversionStatuses;
use rondodevs\toolkit\Toolkit;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Notifications from the streaming service that a video changed (encoded, failed).
 *
 * POST actions/toolkit/streaming-video-webhook?provider=cloudflare|mux
 *
 * Public on purpose, checked by the service's signature. The body only says which video: its
 * state is read back from the service's API, as SyncVideoJob does.
 */
class StreamingVideoWebhookController extends Controller
{
    public $enableCsrfValidation = false;

    protected array|bool|int $allowAnonymous = ['index'];

    public function actionIndex(string $provider): Response
    {
        $this->requirePostRequest();
        $service = Toolkit::getInstance()->streamingVideo;
        $client = $service->getProvider($provider);

        if (!$client?->isConfigured()) {
            throw new NotFoundHttpException();
        }

        $headers = array_change_key_case(array_map(static fn($values) => implode(',', (array)$values), $this->request->getHeaders()->toArray()));
        $remoteId = $client->webhookVideoId($this->request->getRawBody(), $headers);

        if ($remoteId === null) {
            throw new BadRequestHttpException('Invalid signature'); // i18n-exempt: answered to the streaming service
        }

        $assetId = ConversionStatuses::findByRemoteId($provider, $remoteId);
        $asset = $assetId ? Asset::find()->id($assetId)->status(null)->one() : null;

        if ($asset) {
            $service->syncRemote($asset);
        }

        // A video Craft doesn't know (uploaded elsewhere on the same account) is fine too
        return $this->asJson(['ok' => true]);
    }
}
