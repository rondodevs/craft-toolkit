<?php

namespace rondodevs\toolkit\controllers;

use Craft;
use craft\web\Controller;
use rondodevs\toolkit\Toolkit;
use yii\web\BadRequestHttpException;
use yii\web\Response;

/**
 * The redirects for the frontend: Craft is headless and never serves the
 * pages, so the frontend asks before rendering (nuxt-craft-toolkit).
 *
 * GET actions/toolkit/redirects-api/resolve?url=https://site.com/old/&site=en
 * → `{"id": 3, "to": "https://site.com/new", "type": 301}` or `null`
 * With `&follow=1` the chain is followed here: `to` is its end, plus `"hits": [3, 5]`,
 * the redirects used (layer-craft reads it as a chain already followed)
 */
class RedirectsApiController extends Controller
{
    private const MAX_URL_LENGTH = 2048;

    protected array|bool|int $allowAnonymous = ['resolve'];

    public function actionResolve(): Response
    {
        $url = $this->request->getRequiredQueryParam('url');

        if (!is_string($url) || strlen($url) > self::MAX_URL_LENGTH || !isset(parse_url($url)['host'])) {
            throw new BadRequestHttpException(Craft::t('toolkit', 'Invalid url.'));
        }

        $sites = Craft::$app->getSites();
        $site = $sites->getSiteByHandle((string)$this->request->getQueryParam('site', '')) ?? $sites->getPrimarySite();

        // `follow`: newer layer-craft versions ask for the whole chain at once; older ones follow it themselves
        $redirects = Toolkit::getInstance()->redirects;
        $redirect = $this->request->getQueryParam('follow')
            ? $redirects->resolveChain($url, $site)
            : $redirects->resolve($url, $site);

        // Not cached over HTTP: the frontend caches answers until Craft clears them
        $response = $this->asJson($redirect);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
