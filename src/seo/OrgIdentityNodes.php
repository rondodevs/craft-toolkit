<?php

namespace rondodevs\toolkit\seo;

use Craft;
use HumanMade\SchemaOrgValidator\Validator;
use rondodevs\toolkit\services\OrgSchemaService;

final class OrgIdentityNodes
{
    private const ADDRESS_FIELDS = ['streetAddress', 'addressLocality', 'addressRegion', 'postalCode', 'addressCountry'];
    private const MANAGED_FIELDS = ['name', 'legalName', 'url', 'logo', 'description', 'email', 'telephone', 'sameAs', 'address', 'priceRange', 'openingHours', 'openingHoursSpecification'];
    private const DAYS = ['Mo' => 'Monday', 'Tu' => 'Tuesday', 'We' => 'Wednesday', 'Th' => 'Thursday', 'Fr' => 'Friday', 'Sa' => 'Saturday', 'Su' => 'Sunday'];

    public static function extraProperties(string $type, string $json): array
    {
        if (trim($json) === '') {
            return [];
        }

        try {
            $object = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException(Craft::t('toolkit', 'Additional properties must be a JSON object.'), previous: $e);
        }

        if (!$object instanceof \stdClass || self::hasContext($object)) {
            throw new \InvalidArgumentException(Craft::t('toolkit', 'Additional properties must be a JSON object without @context.'));
        }

        $values = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        foreach (array_keys($values) as $property) {
            if (in_array($property, self::MANAGED_FIELDS, true) || !OrgIdentityVocabulary::applies((string)$property, $type)) {
                throw new \InvalidArgumentException(Craft::t('toolkit', 'Additional property “{property}” is unavailable for this identity. Use the regular fields for properties already in the form.', ['property' => $property]));
            }
        }

        $report = (new Validator())->validate(['@type' => $type] + $values);
        if (!$report->isValid()) {
            throw new \InvalidArgumentException($report->errors()[0]->message());
        }

        return (array)$object;
    }

    private static function hasContext(mixed $value): bool
    {
        if ($value instanceof \stdClass && property_exists($value, '@context')) {
            return true;
        }

        return (is_object($value) || is_array($value)) && array_any((array)$value, self::hasContext(...));
    }

    public static function build(array $identity): array
    {
        $type = $identity['type'];
        if (($identity['name'] ?? '') === '' || !OrgIdentityVocabulary::supports($type)) {
            return [];
        }

        $base = ['@type' => $type];
        foreach (self::MANAGED_FIELDS as $property) {
            $key = $property === 'logo' ? 'logoUrl' : $property;
            $value = $identity[$key] ?? '';
            if ($value !== '' && $value !== [] && OrgIdentityVocabulary::applies($property, $type)) {
                $base[$property] = $value;
            }
        }

        // Changing the type can leave old, currently inapplicable optional properties in storage.
        try {
            $base += self::extraProperties($type, $identity['additionalProperties'] ?? '');
        } catch (\InvalidArgumentException) {
        }

        if (!empty($identity['contactPoints']) && OrgIdentityVocabulary::applies('contactPoint', $type)) {
            $existing = $base['contactPoint'] ?? [];
            $points = is_array($existing) ? $existing : [$existing];
            foreach ($identity['contactPoints'] as $point) {
                $points[] = ['@type' => 'ContactPoint'] + array_filter($point, static fn(string $value): bool => $value !== '');
            }

            $base['contactPoint'] = $points;
        }

        $supportsAddress = OrgIdentityVocabulary::applies('address', $type);
        $supportsHours = OrgIdentityVocabulary::applies('openingHoursSpecification', $type);
        $supportsTextHours = OrgIdentityVocabulary::applies('openingHours', $type);
        $supportsPrice = OrgIdentityVocabulary::applies('priceRange', $type);
        $locations = [];

        foreach ($identity['addresses'] ?? [] as $address) {
            $postal = array_filter(array_intersect_key($address, array_flip(self::ADDRESS_FIELDS)), static fn($value): bool => $value !== '');
            $location = $supportsAddress && $postal !== [] ? ['address' => ['@type' => 'PostalAddress'] + $postal] : [];
            if ($supportsPrice && ($address['priceRange'] ?? '') !== '') {
                $location['priceRange'] = $address['priceRange'];
            }

            if ($supportsHours) {
                $location += self::hours($address['openingHours'] ?? [], $supportsTextHours);
            }

            if ($location !== []) {
                $locations[] = $location;
            }
        }

        if ($locations === []) {
            return [$base];
        }

        if (!$supportsHours && !$supportsPrice) {
            $addresses = array_column($locations, 'address');
            return [$base + ['address' => count($addresses) === 1 ? $addresses[0] : $addresses]];
        }

        return array_map(static fn(array $location, int $index): array => $base + $location
            + (count($locations) > 1 ? ['@id' => "#$type-$index"] : []), $locations, array_keys($locations));
    }

    private static function hours(array $rows, bool $supportsText): array
    {
        $out = [];

        foreach ($rows as $value) {
            $hours = OrgSchemaService::parseOpeningHoursString($value);
            $normalized = OrgSchemaService::compileOpeningHours($hours['days'], $hours['opens'], $hours['closes'], $hours['allDay']);
            if ($normalized === '') {
                continue;
            }

            if ($supportsText && ($hours['allDay'] || $hours['opens'] <= $hours['closes'])) {
                $out['openingHours'][] = $normalized;
                continue;
            }

            $out['openingHoursSpecification'][] = [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => array_map(static fn(string $day): string => 'https://schema.org/' . self::DAYS[$day], $hours['days']),
                'opens' => $hours['allDay'] ? '00:00' : $hours['opens'],
                'closes' => $hours['allDay'] ? '23:59:59' : $hours['closes'],
            ];
        }

        return $out;
    }
}
