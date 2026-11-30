<?php

namespace rondodevs\toolkit\services;

use Craft;
use DateTimeImmutable;
use craft\models\Site;
use rondodevs\toolkit\seo\OrgIdentityNodes;
use rondodevs\toolkit\seo\OrgIdentityVocabulary;
use rondodevs\toolkit\support\SettingsTable;
use rondodevs\toolkit\support\Sites;
use yii\base\Component;
use yii\db\Schema;

/**
 * Stores the site-wide default schema.org identity per site, meant to feed
 * Nuxt SEO's schema-org module default identity (see
 * https://nuxtseo.com/docs/schema-org/guides/default-schema-org).
 */
class OrgSchemaService extends Component
{
    private const TABLE = '{{%toolkit_org_schema}}';

    public const TYPES = [
        'Organization',
        'Corporation',
        'NGO',
        'LocalBusiness',
        'ProfessionalService',
        'MedicalBusiness',
        'MedicalClinic',
        'EducationalOrganization',
        'Person',
    ];

    private const ADDRESS_KEYS = ['streetAddress', 'addressLocality', 'addressRegion', 'postalCode', 'addressCountry'];

    private const DAY_ORDER = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];

    /**
     * Per-type property availability, verified directly against schema.org
     * (fetched July 2026):
     *
     * - Organization (schema.org/Organization): "name", "legalName", "logo",
     *   "address", "telephone" etc. are defined directly on Organization —
     *   but NOT "openingHours"/"priceRange", and it does not inherit Place.
     * - Corporation, NGO (schema.org/Corporation, schema.org/NGO): plain
     *   Organization subtypes with no Place inheritance — same as
     *   Organization, no openingHours/priceRange.
     * - LocalBusiness (schema.org/LocalBusiness): defines "openingHours" and
     *   "priceRange" directly. It has *dual* inheritance from both
     *   Organization and Place (Thing > Organization > LocalBusiness AND
     *   Thing > Place > LocalBusiness).
     * - ProfessionalService, MedicalBusiness, MedicalClinic (schema.org/
     *   ProfessionalService, schema.org/MedicalBusiness,
     *   schema.org/MedicalClinic): LocalBusiness subtypes, so they inherit
     *   both "openingHours" and "priceRange". (ProfessionalService is marked
     *   deprecated upstream in favor of more specific types, e.g. Dentist,
     *   Attorney — kept here since it's still in wide use.)
     * - EducationalOrganization (schema.org/EducationalOrganization): inherits
     *   from CivicStructure (Thing > Place > CivicStructure >
     *   EducationalOrganization), which defines "openingHours" directly
     *   (schema.org/CivicStructure) — but CivicStructure/EducationalOrganization
     *   do NOT define "priceRange" anywhere in their hierarchy.
     * - Person (schema.org/Person): inherits only from Thing — no Place
     *   inheritance, so no "openingHours", "priceRange", "logo" or
     *   "legalName" (those aren't Person properties at all).
     */
    private const OPENING_HOURS_TYPES = ['LocalBusiness', 'ProfessionalService', 'MedicalBusiness', 'MedicalClinic', 'EducationalOrganization'];

    private const PRICE_RANGE_TYPES = ['LocalBusiness', 'ProfessionalService', 'MedicalBusiness', 'MedicalClinic'];

    /**
     * Which identity types each conditional CP field applies to. Fields not
     * listed here (name, url, description, email, telephone, addresses,
     * sameAs) are always shown, since they're valid across every type.
     */
    public const CONDITIONAL_FIELDS = [
        'legalName' => ['Organization', 'Corporation', 'NGO', 'LocalBusiness', 'ProfessionalService', 'MedicalBusiness', 'MedicalClinic', 'EducationalOrganization'],
        'logoUrl' => ['Organization', 'Corporation', 'NGO', 'LocalBusiness', 'ProfessionalService', 'MedicalBusiness', 'MedicalClinic', 'EducationalOrganization'],
        'priceRange' => self::PRICE_RANGE_TYPES,
        'openingHours' => self::OPENING_HOURS_TYPES,
    ];

    private ?SettingsTable $table = null;

    private function table(): SettingsTable
    {
        return $this->table ??= new SettingsTable(self::TABLE, [
            'siteHandle' => Schema::TYPE_STRING . ' NOT NULL',
            'dataJson' => Schema::TYPE_TEXT,
            'latestOrgSchemaUpdate' => Schema::TYPE_DATETIME,
        ], 'org-schema.json', ['siteHandle' => 'idx_toolkit_org_schema_site_handle']);
    }

    private function defaultEntry(): array
    {
        return [
            'type' => 'Organization',
            'name' => '',
            'legalName' => '',
            'url' => '',
            'logoAssetId' => null,
            'description' => '',
            'email' => '',
            'telephone' => '',
            'sameAs' => [],
            'contactPoints' => [],
            'additionalProperties' => '',
            'addresses' => [],
        ];
    }

    /**
     * Resolves a picked asset's URL for GraphQL/output, since the CP stores a
     * reference to the Asset element (via an element select input) rather
     * than a raw URL.
     */
    public static function resolveLogoUrl(mixed $logoAssetId): string
    {
        $id = is_numeric($logoAssetId) ? (int)$logoAssetId : null;

        if ($id === null || $id <= 0) {
            return '';
        }

        $asset = Craft::$app->getAssets()->getAssetById($id);

        return $asset?->getUrl() ?? '';
    }

    /**
     * Compiles a set of selected weekdays + open/close times into a
     * schema.org openingHours string, e.g. ['Mo','Tu','We'] + 09:00 + 18:00
     * => "Mo-We 09:00-18:00". Contiguous days are compressed into ranges.
     */
    public static function compileOpeningHours(array $days, string $opens, string $closes, bool $allDay = false): string
    {
        $opens = trim($opens);
        $closes = trim($closes);
        $indices = [];

        foreach ($days as $day) {
            $index = array_search($day, self::DAY_ORDER, true);

            if ($index !== false) {
                $indices[$index] = true;
            }
        }

        $indices = array_keys($indices);
        sort($indices);

        if ($indices === [] || (!$allDay && (!self::isClockTime($opens) || !self::isClockTime($closes) || $opens === $closes))) {
            return '';
        }

        $ranges = [];
        $start = $indices[0];
        $prev = $indices[0];

        foreach (array_slice($indices, 1) as $index) {
            if ($index === $prev + 1) {
                $prev = $index;
                continue;
            }

            $ranges[] = [$start, $prev];
            $start = $index;
            $prev = $index;
        }

        $ranges[] = [$start, $prev];

        $dayParts = array_map(static function(array $range): string {
            [$start, $end] = $range;
            return $start === $end ? self::DAY_ORDER[$start] : self::DAY_ORDER[$start] . '-' . self::DAY_ORDER[$end];
        }, $ranges);

        $dayList = implode(',', $dayParts);

        return $allDay ? $dayList : $dayList . ' ' . $opens . '-' . $closes;
    }

    /** "9:00" or "09:00" → "09:00"; null when it isn't a time of day, from 00:00 to 23:59 */
    private static function clockTime(string $value): ?string
    {
        $time = DateTimeImmutable::createFromFormat('!G:i', trim($value));

        // A time out of range ("25:00", "09:60") is read with a warning, as one on the next hour or day
        return $time && DateTimeImmutable::getLastErrors() === false ? $time->format('H:i') : null;
    }

    private static function isClockTime(string $value): bool
    {
        return self::clockTime($value) === $value;
    }

    /** "Mo-We,Fr" → Mo, Tu, We, Fr. Spaces don't count, unknown days are skipped. */
    private static function dayList(string $value): array
    {
        $days = [];

        foreach (explode(',', str_replace(' ', '', $value)) as $part) {
            // "Mo-We" is a range, "Fr" a range of one day
            [$from, $to] = array_pad(explode('-', $part, 2), 2, $part);
            $first = array_search($from, self::DAY_ORDER, true);
            $last = array_search($to, self::DAY_ORDER, true);

            if ($first !== false && $last !== false && $first <= $last) {
                array_push($days, ...array_slice(self::DAY_ORDER, $first, $last - $first + 1));
            }
        }

        return array_values(array_unique($days));
    }

    /**
     * Reverses compileOpeningHours() for redisplay in the CP picker: "Mo-We 09:00-18:00" is
     * Monday to Wednesday from 09:00 to 18:00, days alone ("Sa,Su") are open all day.
     */
    public static function parseOpeningHoursString(string $value): array
    {
        $unknown = ['days' => [], 'opens' => '', 'closes' => '', 'allDay' => false];
        $value = trim($value);

        // The times are the last word, when there are any
        $lastSpace = strrpos($value, ' ');
        $times = $lastSpace !== false && str_contains(substr($value, $lastSpace), ':') ? substr($value, $lastSpace + 1) : null;
        $days = self::dayList($times === null ? $value : substr($value, 0, $lastSpace));

        if ($days === []) {
            return $unknown;
        }
        if ($times === null) {
            return ['days' => $days, 'opens' => '', 'closes' => '', 'allDay' => true];
        }

        $parts = explode('-', $times);
        $opens = self::clockTime($parts[0]);
        // "24:00" closes at the end of the day: midnight
        $closes = ($parts[1] ?? '') === '24:00' ? '00:00' : self::clockTime($parts[1] ?? '');

        if (count($parts) !== 2 || $opens === null || $closes === null) {
            return $unknown;
        }

        return [
            'days' => $days,
            'opens' => $opens,
            'closes' => $closes,
            'allDay' => $opens === '00:00' && $parts[1] === '24:00',
        ];
    }

    private function defaultAddress(): array
    {
        return [
            'streetAddress' => '',
            'addressLocality' => '',
            'addressRegion' => '',
            'postalCode' => '',
            'addressCountry' => '',
            // Opening hours and price range are properties of a physical place, not
            // of the sitewide identity — so with multiple addresses under one
            // MedicalClinic/LocalBusiness-like identity, each location gets its own.
            'priceRange' => '',
            'openingHours' => [],
        ];
    }

    private function normalizeAddress(array $raw, bool $validateHours): array
    {
        $address = $this->defaultAddress();

        foreach (self::ADDRESS_KEYS as $key) {
            $address[$key] = trim((string)($raw[$key] ?? ''));
        }

        $address['priceRange'] = trim((string)($raw['priceRange'] ?? ''));

        $rawOpeningHours = is_array($raw['openingHours'] ?? null) ? $raw['openingHours'] : [];
        $openingHours = [];

        foreach ($rawOpeningHours as $rawRow) {
            if (is_string($rawRow)) {
                $rawRow = trim($rawRow);

                if ($rawRow !== '') {
                    $openingHours[] = $rawRow;
                }

                continue;
            }

            if (!is_array($rawRow)) {
                continue;
            }

            $days = is_array($rawRow['days'] ?? null) ? $rawRow['days'] : [];
            $opens = trim((string)($rawRow['opens'] ?? ''));
            $closes = trim((string)($rawRow['closes'] ?? ''));
            $allDay = ($rawRow['allDay'] ?? false) === true;
            $compiled = self::compileOpeningHours($days, $opens, $closes, $allDay);

            if ($compiled !== '') {
                $openingHours[] = $compiled;
            } elseif ($validateHours && ($days !== [] || $opens !== '' || $closes !== '' || $allDay)) {
                throw new \InvalidArgumentException(Craft::t('toolkit', 'Choose at least one day and enter different opening and closing times, or choose Open all day.'));
            }
        }

        $address['openingHours'] = $openingHours;

        return $address;
    }

    private function isAddressEmpty(array $address): bool
    {
        foreach ($address as $value) {
            if (is_array($value)) {
                if ($value !== []) {
                    return false;
                }

                continue;
            }

            if ($value !== '') {
                return false;
            }
        }

        return true;
    }

    private function normalizeEntry(array $raw, bool $validate = false): array
    {
        $entry = $this->defaultEntry();

        $type = trim((string)($raw['type'] ?? ''));
        if ($validate && $type !== '' && !OrgIdentityVocabulary::supports($type)) {
            throw new \InvalidArgumentException(Craft::t('toolkit', 'Choose a supported identity type.'));
        }

        $entry['type'] = OrgIdentityVocabulary::supports($type) ? $type : 'Organization';
        $entry['additionalProperties'] = trim((string)($raw['additionalProperties'] ?? ''));
        if ($validate) {
            OrgIdentityNodes::extraProperties($entry['type'], $entry['additionalProperties']);
        }

        foreach (['name', 'legalName', 'url', 'description', 'email', 'telephone'] as $key) {
            $entry[$key] = trim((string)($raw[$key] ?? ''));
        }

        $rawLogoAssetId = $raw['logoAssetId'] ?? null;
        $logoAssetId = is_array($rawLogoAssetId) ? ($rawLogoAssetId[0] ?? null) : $rawLogoAssetId;
        $entry['logoAssetId'] = is_numeric($logoAssetId) && (int)$logoAssetId > 0 ? (int)$logoAssetId : null;

        $sameAs = is_array($raw['sameAs'] ?? null) ? $raw['sameAs'] : [];
        $entry['sameAs'] = array_values(array_filter(array_map(static fn($url) => trim((string)$url), $sameAs), static fn($url) => $url !== ''));

        $contacts = is_array($raw['contactPoints'] ?? null) ? $raw['contactPoints'] : [];
        foreach ($contacts as $contact) {
            if (!is_array($contact)) {
                continue;
            }

            $point = [];
            foreach (['contactType', 'email', 'telephone'] as $key) {
                $point[$key] = is_string($contact[$key] ?? null) ? trim($contact[$key]) : '';
            }

            if ($point['email'] !== '' || $point['telephone'] !== '') {
                $entry['contactPoints'][] = $point;
            } elseif ($validate && $point['contactType'] !== '' && OrgIdentityVocabulary::applies('contactPoint', $entry['type'])) {
                throw new \InvalidArgumentException(Craft::t('toolkit', 'Enter an email address or telephone number for each contact.'));
            }
        }

        $rawAddresses = is_array($raw['addresses'] ?? null) ? $raw['addresses'] : [];
        $addresses = [];

        foreach ($rawAddresses as $rawAddress) {
            if (!is_array($rawAddress)) {
                continue;
            }

            $address = $this->normalizeAddress($rawAddress, $validate && OrgIdentityVocabulary::applies('openingHoursSpecification', $entry['type']));

            if (!$this->isAddressEmpty($address)) {
                $addresses[] = $address;
            }
        }

        $entry['addresses'] = $addresses;

        return $entry;
    }

    private function isEntryEmpty(array $entry): bool
    {
        if ($entry['type'] !== 'Organization' || $entry['name'] !== '' || $entry['legalName'] !== '' || $entry['url'] !== '' || $entry['logoAssetId'] !== null || $entry['description'] !== '' || $entry['email'] !== '' || $entry['telephone'] !== '') {
            return false;
        }

        return $entry['sameAs'] === [] && $entry['contactPoints'] === [] && $entry['addresses'] === [] && $entry['additionalProperties'] === '';
    }

    /**
     * @return array<string, array{entry: array, latestOrgSchemaUpdate: ?string}> Every enabled site
     */
    public function getOverrides(): array
    {
        $rows = $this->table()->rows();
        $stored = [];

        if ($rows !== []) {
            foreach ($rows as $row) {
                $stored[$row['siteHandle']] = [
                    'entry' => json_decode((string)($row['dataJson'] ?? '{}'), true),
                    'latestOrgSchemaUpdate' => $row['latestOrgSchemaUpdate'] ?? null,
                ];
            }
        } else {
            $file = $this->table()->readFile() ?? [];
            $stored = $file['sites'] ?? $file;
        }

        $overrides = [];

        foreach (Sites::enabled() as $handle => $site) {
            $sitePayload = is_array($stored[$handle] ?? null) ? $stored[$handle] : [];
            $overrides[$handle] = [
                'entry' => $this->normalizeEntry(is_array($sitePayload['entry'] ?? null) ? $sitePayload['entry'] : $sitePayload),
                'latestOrgSchemaUpdate' => $sitePayload['latestOrgSchemaUpdate'] ?? null,
            ];
        }

        return $overrides;
    }

    public function getResolvedOrgSchema(): array
    {
        $overrides = $this->getOverrides();

        return [
            'sites' => array_values(array_map(
                fn($site) => $this->resolve($site, $overrides[$site->handle]),
                Sites::enabled(),
            )),
        ];
    }

    public function getResolvedForSite(string $siteHandle): array
    {
        $site = Sites::requireEnabled($siteHandle, 'org schema'); // i18n-exempt: names the API in an exception

        return $this->resolve($site, $this->getOverrides()[$site->handle]);
    }

    public function preview(array $draft): array
    {
        $entry = $this->normalizeEntry($draft, true);
        $entry['logoUrl'] = self::resolveLogoUrl($entry['logoAssetId']);

        return OrgIdentityNodes::build($entry);
    }

    private function resolve(Site $site, array $override): array
    {
        return [
            'siteHandle' => $site->handle,
            'siteName' => $site->name,
            ...$override['entry'],
            'logoUrl' => self::resolveLogoUrl($override['entry']['logoAssetId'] ?? null),
            'latestOrgSchemaUpdate' => $override['latestOrgSchemaUpdate'],
        ];
    }

    /**
     * @param array<string, array> $entriesBySite Site handle => identity, as the CP posts it
     */
    public function saveOverrides(array $entriesBySite): array
    {
        $timestamp = SettingsTable::now();
        $entries = [];

        $sites = Sites::enabled();
        foreach (array_intersect_key($entriesBySite, $sites) as $handle => $raw) {
            if (!is_array($raw)) {
                throw new \InvalidArgumentException(Craft::t('toolkit', 'Invalid identity for this site.'));
            }

            $entry = $this->normalizeEntry($raw, true);
            $entries[$handle] = [
                'entry' => $entry,
                'latestOrgSchemaUpdate' => $this->isEntryEmpty($entry) ? null : $timestamp,
            ];
        }

        if ($entries === []) {
            return $this->getResolvedOrgSchema();
        }

        $table = $this->table();
        if (!$table->isAvailable()) {
            $table->updateFile(static function() use ($table, $entries): array {
                $file = $table->readFile() ?? [];

                return ['sites' => array_replace($file['sites'] ?? $file, $entries)];
            });

            return $this->getResolvedOrgSchema();
        }

        $table->saveRows('siteHandle', function() use ($table, $entries): array {
            // Carry over legacy file settings before the first database write.
            if ($table->rows() === [] && $table->readFile() !== null) {
                $entries += $this->getOverrides();
            }

            return array_map(static fn(array $data): array => [
                'dataJson' => json_encode($data['entry'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'latestOrgSchemaUpdate' => $data['latestOrgSchemaUpdate'],
            ], $entries);
        });

        return $this->getResolvedOrgSchema();
    }
}
