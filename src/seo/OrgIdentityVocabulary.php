<?php

namespace rondodevs\toolkit\seo;

use Composer\InstalledVersions;
use HumanMade\SchemaOrgValidator\Vocabulary;

final class OrgIdentityVocabulary
{
    private const ROOTS = ['Organization', 'Person', 'Place'];

    public static function supports(string $type): bool
    {
        $vocabulary = Vocabulary::default();

        return $vocabulary->hasType($type)
            && array_any(self::ROOTS, static fn(string $root): bool => $vocabulary->isSubtypeOf($type, $root));
    }

    public static function applies(string $property, string $type): bool
    {
        return Vocabulary::default()->propertyAppliesTo($property, $type);
    }

    /** @return list<string> */
    public static function types(): array
    {
        $path = InstalledVersions::getInstallPath('humanmade/schema-org-validator');
        $data = require $path . '/data/vocabulary.php';
        $vocabulary = Vocabulary::default();

        return array_values(array_filter(
            array_keys($data['types']),
            static fn(string $type): bool => self::supports($type)
                && !$vocabulary->isPending($type)
                && $vocabulary->supersededBy($type) === [],
        ));
    }

    public static function fields(array $types): array
    {
        $properties = [
            'legalName' => 'legalName',
            'logoUrl' => 'logo',
            'email' => 'email',
            'telephone' => 'telephone',
            'contactPoint' => 'contactPoint',
            'address' => 'address',
            'priceRange' => 'priceRange',
            'openingHours' => 'openingHoursSpecification',
        ];
        $fields = [];

        foreach ($properties as $field => $property) {
            $fields[$field] = array_values(array_filter($types, static fn(string $type): bool => self::applies($property, $type)));
        }

        return $fields;
    }
}
