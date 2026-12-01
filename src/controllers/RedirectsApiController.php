<?php

namespace rondodevs\toolkit\controllers;

use Craft;
use craft\helpers\App;
use craft\web\Controller;
use rondodevs\toolkit\Toolkit;
use yii\web\BadRequestHttpException;
use yii\web\UnauthorizedHttpException;
use yii\web\Response;

/**
 * The redirects for the frontend: Craft is headless and never serves the
 * pages, so the frontend asks before rendering (nuxt-craft-toolkit).
 *
 * GET actions/toolkit/redirects-api/resolve?url=https://site.com/old/&site=en
 * → `{"id": 3, "to": "https://site.com/new", "type": 301}` or `null`
 * With `&follow=1` the chain is followed here: `to` is its end, plus `"hits": [3, 5]`
 * POST actions/toolkit/redirects-api/hit {id} after the frontend redirected
 */
class RedirectsApiController extends Controller
{
    private const MAX_URL_LENGTH = 2048;

    protected array|bool|int $allowAnonymous = ['resolve', 'hit'];

    public function beforeAction($action): bool
    {
        // Called server to server, without a session
        if ($action->id === 'hit') {
            $this->enableCsrfValidation = false;
        }

        return parent::beforeAction($action);
    }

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

    public function actionHit(): Response
    {
        $this->requirePostRequest();

        $token = (string)App::env('TOOLKIT_REDIRECT_HIT_TOKEN');
        $received = $this->request->getHeaders()->get('X-Toolkit-Redirect-Hit-Token', '');

        if (strlen($token) < 32 || !hash_equals($token, $received)) {
            throw new UnauthorizedHttpException();
        }

        $id = filter_var($this->request->getBodyParam('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new BadRequestHttpException(Craft::t('toolkit', 'Invalid redirect ID.'));
        }

        Toolkit::getInstance()->redirects->recordHit($id);

        return $this->asJson(null);
    }
}
