export const labels = {
  button: t('Help'),
  title: (section: string) => t('{section} help', { section }),
}

export const helpBySection: Record<string, string[]> = {
  'health': [t('Run the checks to see how Craft, the frontend, and Cloudflare are connected. Follow the link beside a result to open its settings.')],
  'site-config': [t('Leave a field blank to use the default shown in the input.')],
  'frontend': [t('Environment variables on the frontend take precedence over settings saved here. Check Health to see what the frontend is using.')],
  'kv-cache': [t('Use the explorer to inspect cached items and purge specific entries or tags. Use Utilities → Caches to clear entire cache layers.')],
  'cloudflare': [t('Verification uses the saved zone and token. The token needs Cache Purge and, to manage cache rules, Cache Rules Edit.')],
  'static-labels': [t('Each key is shared across sites. Switch sites to edit a translation. Choose Plural to enter the wording for zero, one, and many.')],
  'uploads': [t('Set the largest file editors can upload, and whether large images are made lighter for the web. A changed limit applies to new uploads only.')],
  'average-color': [t('Enable the volumes that have an average color field. Craft fills it when an image is saved.')],
  'block-presets': [t('Create an entry in Block Presets, add the blocks you want to reuse, and optionally upload a screenshot to help editors recognize it.')],
  'block-preview': [t('Click a block in Live Preview to open it in the editor. Hold Alt or Option to follow a link.')],
  'redirect': [t('The root redirect controls where visitors to the Craft site root go.')],
  'redirects': [
    t('The first matching rule wins. Use the arrows to change their order.'),
    t('A path such as `/blog/old-post` matches that path. Include the query string to match it exactly.'),
    t('A pattern such as `blog/(.*)` can redirect to `news/$1`. Patterns match the whole path, case-insensitively. You can also write a full regular expression.'),
    t('Use a full URL to match a specific domain. Relative destinations use the redirect’s site.'),
  ],
  'org-schema': [t('Choose the type that best describes the site. Add each location as a separate address if it has its own hours or price range.')],
  'seo': [
    t('The SEO field supplies the defaults. To use different title, description, or image rules for an entry type, open its field layout and edit the SEO field settings there.'),
    t('GraphQL returns the resolved values, including automatic fallbacks.'),
  ],
  'streaming-video': [t('New videos are processed in the queue. The original video remains available while its streaming formats are being prepared.')],
  'unused-assets': [t('Check the scan results before moving assets to the trash. A link stored outside Craft’s normal content fields may not appear in the scan.')],
  'advanced': [t('When several layers are selected, Craft is cleared first, then the frontend cache, then Cloudflare.')],
}
