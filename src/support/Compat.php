<?php

namespace rondodevs\toolkit\support;

/**
 * Craft 5 / Craft 6 differences. The Toolkit is one codebase for both: on
 * Craft 6 it runs through craftcms/yii2-adapter, and only what the adapter
 * doesn't cover is switched here.
 */
final class Compat
{
    private static ?bool $craft6 = null;

    /**
     * The version-dependent aliases in src/compat. Loaded up front: PHP doesn't
     * autoload a class for a type check, so a hint on an alias nobody loaded
     * yet would reject every value.
     */
    private const ALIASES = [
        \rondodevs\toolkit\compat\Asset::class,
        \rondodevs\toolkit\compat\FieldInterface::class,
        \rondodevs\toolkit\compat\fields\Assets::class,
        \rondodevs\toolkit\compat\fields\Color::class,
        \rondodevs\toolkit\compat\fields\Link::class,
        \rondodevs\toolkit\compat\fields\Matrix::class,
        \rondodevs\toolkit\compat\fields\MissingField::class,
        \rondodevs\toolkit\compat\fields\Number::class,
        \rondodevs\toolkit\compat\fields\PlainText::class,
    ];

    public static function loadAliases(): void
    {
        foreach (self::ALIASES as $alias) {
            class_exists($alias) || interface_exists($alias);
        }
    }

    /**
     * The class an alias of src/compat stands for, for Yii's class-level events: `Alias::class` is
     * the alias's own name, which Yii compares with the sender's real class and parents, so
     * `Event::on(Alias::class, …)` never fires. `Event::on(Compat::eventClass(Alias::class), …)` does.
     *
     * @param class-string $alias
     * @return class-string
     */
    public static function eventClass(string $alias): string
    {
        return (new \ReflectionClass($alias))->getName();
    }

    /**
     * Craft 6 (Laravel): its own classes live under CraftCms\Cms.
     */
    public static function isCraft6(): bool
    {
        return self::$craft6 ??= class_exists(\CraftCms\Cms\Cms::class);
    }

    /**
     * Craft 6: `/graphql` as a Laravel route to Craft's GraphQL API, like the
     * Yii URL rule does on Craft 5. Same middleware as Craft's own action
     * routes, and exempt from CSRF like `actions/graphql/api`: the frontend
     * calls it with a token, not a session.
     *
     * Also exempts the anonymous POST actions the frontend calls server side:
     * on Craft 6 every request goes through Laravel's CSRF middleware, so the
     * controllers' `enableCsrfValidation = false` alone no longer does it.
     */
    public static function registerCraft6Routes(): void
    {
        $actions = trim((string)\CraftCms\Cms\Cms::config()->actionTrigger, '/');

        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::except([
            'graphql',
            "$actions/toolkit/redirects-api/hit",
        ]);

        app('router')
            ->middleware(['web', 'craft'])
            ->any('graphql', \CraftCms\Cms\Http\Controllers\Gql\ApiController::class)
            ->name('toolkit.graphql');
    }

    /**
     * Elements of a query one at a time, without loading them all: Yii's
     * batched `each()` on Craft 5, a lazy cursor on Craft 6 (where `each()`
     * is Laravel's and takes a callback).
     *
     * @return iterable<\craft\base\ElementInterface>
     */
    public static function eachElement(object $query): iterable
    {
        return self::isCraft6() ? $query->cursor() : $query->each();
    }

    /**
     * The app's secret: Craft 5's security key. On Craft 6 the legacy
     * CRAFT_SECURITY_KEY when a project still sets it (so what is derived
     * from it, like the request signing key, survives the upgrade), else
     * Laravel's APP_KEY.
     */
    public static function appSecret(): string
    {
        if (!self::isCraft6()) {
            return (string)\Craft::$app->getConfig()->getGeneral()->securityKey;
        }

        $legacy = getenv('CRAFT_SECURITY_KEY');

        return is_string($legacy) && $legacy !== '' ? $legacy : (string)config('app.key');
    }
}
