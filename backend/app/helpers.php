<?php
/**
 * Helper functions for backend APIs.
 */

/**
 * Check if origin is allowed and return the appropriate CORS header value.
 *
 * @param string|null $origin The request origin.
 * @return string|null The allowed origin or null if not allowed.
 */
function getAllowedOrigin($origin) {
    if (empty($origin)) {
        return null;
    }

    // Parse the origin to get the host.
    $parsed = parse_url($origin);
    $host = strtolower((string) ($parsed['host'] ?? ''));
    if ($host === '') {
        return null;
    }

    $allowedPatterns = [];
    if (defined('ALLOWED_DOMAINS') && is_array(ALLOWED_DOMAINS)) {
        $allowedPatterns = ALLOWED_DOMAINS;
    }

    // First-party hosts. Keep this in step with backend/api/.htaccess.
    // localhost and 127.0.0.1 are not included here; list them in ALLOWED_DOMAINS.
    $allowedPatterns = array_merge($allowedPatterns, [
        'videncenterfordiabetes.dk',
        '*.videncenterfordiabetes.dk',
        'danishdiabetesknowledgecenter.dk',
        '*.danishdiabetesknowledgecenter.dk',
        'nempubmed.dk',
        '*.nempubmed.dk',
        'quickpubmed.dk',
        '*.quickpubmed.dk',
        'mugin.dk',
        '*.mugin.dk',
        'mugin.ai',
        '*.mugin.ai',
        'muginscholar.dk',
        '*.muginscholar.dk',
    ]);

    foreach (array_unique(array_filter($allowedPatterns, 'is_string')) as $pattern) {
        $pattern = strtolower(trim($pattern));
        if ($pattern === '') {
            continue;
        }
        // Check for wildcard subdomain pattern.
        if (strpos($pattern, '*.') === 0) {
            $baseDomain = substr($pattern, 2); // Remove "*."
            // Match exact domain or any subdomain.
            if ($host === $baseDomain ||
                substr($host, -strlen('.' . $baseDomain)) === '.' . $baseDomain) {
                return $origin;
            }
        }
        // Check for exact match.
        elseif ($host === $pattern) {
            return $origin;
        }
    }

    return null;
}

/**
 * Resolve domain from request parameters.
 *
 * @return string|null
 */
function muginResolveDomain(): ?string
{
    $candidates = [
        $_GET['domain'] ?? null,
        $_POST['domain'] ?? null,
    ];

    foreach ($candidates as $candidate) {
        if (!is_string($candidate)) {
            continue;
        }
        $normalized = strtolower(trim($candidate));
        if ($normalized !== '') {
            return $normalized;
        }
    }

    return null;
}

/**
 * Normalize a domain key used for runtime content/config lookup.
 *
 * @param string|null $domain
 * @return string
 */
function muginNormalizeDomainKey(?string $domain): string
{
    if (!is_string($domain)) {
        return '';
    }
    $normalized = strtolower(trim($domain));
    if ($normalized === '') {
        return '';
    }
    return preg_match('/^[a-z0-9_-]+$/', $normalized) ? $normalized : '';
}

/**
 * Load optional domain-specific runtime config from:
 * data/content/<domain>/domain-config.json
 *
 * @param string|null $domain
 * @return array<string, mixed>
 */
function muginGetDomainRuntimeConfig(?string $domain = null): array
{
    static $cache = [];

    $normalized = muginNormalizeDomainKey($domain);
    if ($normalized === '') {
        return [];
    }
    if (array_key_exists($normalized, $cache)) {
        return $cache[$normalized];
    }

    $path = dirname(__DIR__, 2) . '/data/content/' . $normalized . '/domain-config.json';
    if (!is_file($path)) {
        $cache[$normalized] = [];
        return $cache[$normalized];
    }

    $raw = @file_get_contents($path);
    if (!is_string($raw) || trim($raw) === '') {
        $cache[$normalized] = [];
        return $cache[$normalized];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        $cache[$normalized] = [];
        return $cache[$normalized];
    }

    $cache[$normalized] = $decoded;
    return $cache[$normalized];
}

/**
 * Active LLM provider for Responses calls: openai | requesty.
 * Hard exclusive switch — never a failover chain.
 * Optional $GLOBALS['__muginLlmProviderOverride'] is for offline smoke tests only.
 */
function muginGetLlmProvider(): string
{
    if (isset($GLOBALS['__muginLlmProviderOverride']) && is_string($GLOBALS['__muginLlmProviderOverride'])) {
        $override = strtolower(trim($GLOBALS['__muginLlmProviderOverride']));
        if ($override === 'requesty' || $override === 'openai') {
            return $override;
        }
    }
    $provider = defined('MUGIN_LLM_PROVIDER')
        ? strtolower(trim((string) MUGIN_LLM_PROVIDER))
        : 'openai';
    return $provider === 'requesty' ? 'requesty' : 'openai';
}

/**
 * True when the active LLM provider has both API key and URL configured.
 *
 * @param string|null $domain
 */
function muginIsLlmConfigured(?string $domain = null): bool
{
    return muginGetOpenAIApiKey($domain) !== '' && muginGetOpenAIApiUrl($domain) !== '';
}

/**
 * Resolve Responses API key for the active provider.
 * Requesty: REQUESTY_API_KEY only (domain OpenAI overrides ignored).
 *
 * @param string|null $domain
 * @return string
 */
function muginGetOpenAIApiKey(?string $domain = null): string
{
    if (muginGetLlmProvider() === 'requesty') {
        return defined('REQUESTY_API_KEY') ? trim((string) REQUESTY_API_KEY) : '';
    }

    $runtimeConfig = muginGetDomainRuntimeConfig($domain);
    if (isset($runtimeConfig['openai']) && is_array($runtimeConfig['openai'])) {
        $apiKey = $runtimeConfig['openai']['api_key'] ?? '';
        if (is_string($apiKey) && $apiKey !== '') {
            return $apiKey;
        }
    }

    if (!empty($domain) && defined('OPENAI_DOMAIN_CREDENTIALS') && is_array(OPENAI_DOMAIN_CREDENTIALS)) {
        $domainConfig = OPENAI_DOMAIN_CREDENTIALS[$domain] ?? null;
        if (is_array($domainConfig)) {
            $apiKey = $domainConfig['api_key'] ?? '';
            if (is_string($apiKey) && $apiKey !== '') {
                return $apiKey;
            }
        }
    }

    return defined('OPENAI_API_KEY') ? (string) OPENAI_API_KEY : '';
}

/**
 * Resolve OpenAI organization id for domain with default fallback.
 * Always empty for Requesty (org header must not be sent).
 *
 * @param string|null $domain
 * @return string
 */
function muginGetOpenAIOrgId(?string $domain = null): string
{
    if (muginGetLlmProvider() === 'requesty') {
        return '';
    }

    $runtimeConfig = muginGetDomainRuntimeConfig($domain);
    if (isset($runtimeConfig['openai']) && is_array($runtimeConfig['openai'])) {
        $orgId = $runtimeConfig['openai']['org_id'] ?? '';
        if (is_string($orgId) && $orgId !== '') {
            return $orgId;
        }
    }

    if (!empty($domain) && defined('OPENAI_DOMAIN_CREDENTIALS') && is_array(OPENAI_DOMAIN_CREDENTIALS)) {
        $domainConfig = OPENAI_DOMAIN_CREDENTIALS[$domain] ?? null;
        if (is_array($domainConfig)) {
            $orgId = $domainConfig['org_id'] ?? '';
            if (is_string($orgId) && $orgId !== '') {
                return $orgId;
            }
        }
    }

    return defined('OPENAI_ORG_ID') ? OPENAI_ORG_ID : '';
}

/**
 * Resolve Responses API URL for the active provider.
 * Requesty: REQUESTY_API_URL only (domain OpenAI overrides ignored).
 *
 * @param string|null $domain
 * @return string
 */
function muginGetOpenAIApiUrl(?string $domain = null): string
{
    if (muginGetLlmProvider() === 'requesty') {
        $url = defined('REQUESTY_API_URL') ? trim((string) REQUESTY_API_URL) : '';
        return $url !== '' ? $url : 'https://router.eu.requesty.ai/v1/responses';
    }

    $runtimeConfig = muginGetDomainRuntimeConfig($domain);
    if (isset($runtimeConfig['openai']) && is_array($runtimeConfig['openai'])) {
        $apiUrl = $runtimeConfig['openai']['api_url'] ?? '';
        if (is_string($apiUrl) && $apiUrl !== '') {
            return $apiUrl;
        }
    }

    return defined('OPENAI_API_URL') ? (string) OPENAI_API_URL : 'https://api.openai.com/v1/responses';
}

/**
 * HTTP headers for the active LLM Responses provider.
 *
 * @param string|null $domain
 * @return list<string>
 */
function muginBuildLlmHttpHeaders(?string $domain = null): array
{
    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . muginGetOpenAIApiKey($domain),
    ];

    if (muginGetLlmProvider() === 'requesty') {
        $referer = defined('REQUESTY_HTTP_REFERER') ? trim((string) REQUESTY_HTTP_REFERER) : '';
        if ($referer !== '') {
            $headers[] = 'HTTP-Referer: ' . $referer;
        }
        $title = defined('REQUESTY_APP_TITLE') ? trim((string) REQUESTY_APP_TITLE) : '';
        if ($title !== '') {
            $headers[] = 'X-Title: ' . $title;
        }
        return $headers;
    }

    $orgId = muginGetOpenAIOrgId($domain);
    if ($orgId !== '') {
        $headers[] = 'OpenAI-Organization: ' . $orgId;
    }
    return $headers;
}

/**
 * Strip Azure/Requesty regional suffix (@swedencentral, @eu-central-1, …).
 */
function muginStripLlmModelRegionSuffix(string $model): string
{
    $model = trim($model);
    if ($model === '') {
        return '';
    }
    if (preg_match('/^([^@]+)@[\w.-]+$/', $model, $m)) {
        return trim((string) $m[1]);
    }
    return $model;
}

/**
 * Loose model identity for allowlist matching across short vs Requesty ids.
 * provider/prefix/model@region → model
 */
function muginNormalizeLlmModelIdentity(string $model): string
{
    $model = trim($model);
    if ($model === '') {
        return '';
    }
    if (strpos($model, '/') !== false) {
        $model = substr($model, strrpos($model, '/') + 1);
    }
    return muginStripLlmModelRegionSuffix($model);
}

/**
 * Provider section from MUGIN_LLM_* maps: ['openai'=>..., 'requesty'=>...].
 * Flat legacy maps (no openai/requesty keys) are returned as-is.
 *
 * @param array<string,mixed> $config
 * @return array<string,mixed>
 */
function muginGetLlmProviderConfigSection(array $config): array
{
    $provider = muginGetLlmProvider();
    if (isset($config[$provider]) && is_array($config[$provider])) {
        return $config[$provider];
    }
    if (isset($config['openai']) || isset($config['requesty'])) {
        $fallback = $config['openai'] ?? null;
        return is_array($fallback) ? $fallback : [];
    }
    return $config;
}

/**
 * Exact allowlisted model ids for the active LLM provider.
 *
 * @return list<string>
 */
function muginGetLlmAllowedModels(): array
{
    $raw = null;
    if (defined('MUGIN_LLM_ALLOWED_MODELS') && is_array(MUGIN_LLM_ALLOWED_MODELS)) {
        $raw = MUGIN_LLM_ALLOWED_MODELS;
    } elseif (defined('MUGIN_OPENAI_ALLOWED_MODELS') && is_array(MUGIN_OPENAI_ALLOWED_MODELS)) {
        $raw = MUGIN_OPENAI_ALLOWED_MODELS;
    }
    if (!is_array($raw)) {
        return [];
    }
    $section = muginGetLlmProviderConfigSection($raw);
    // Provider section for allowlists is a list of strings (not task=>settings).
    if ($section !== [] && array_keys($section) !== range(0, count($section) - 1)) {
        // Associative leftover (e.g. wrong shape) — only keep string values.
        $section = array_values(array_filter($section, static function ($value): bool {
            return is_string($value) || is_numeric($value);
        }));
    }
    return array_values(array_filter(array_map(
        static function ($value): string {
            return trim((string) $value);
        },
        $section
    ), static function (string $value): bool {
        return $value !== '';
    }));
}

/**
 * Format model id for the active provider's HTTP boundary.
 * Config should already contain the exact provider model id (esp. Requesty).
 * OpenAI mode strips accidental vendor/region wrappers back to a short id.
 */
function muginFormatLlmModelForProvider(string $model): string
{
    $model = trim($model);
    if ($model === '') {
        return '';
    }
    if (muginGetLlmProvider() !== 'requesty') {
        return muginNormalizeLlmModelIdentity($model);
    }
    return $model;
}

/**
 * Normalize a Responses payload for the active provider (model id formatting).
 * Keep reasoning.effort as configured — Requesty accepts none (verified for
 * Azure GPT and Kimi). Dropping none made reasoning models default to medium
 * and burn max_output_tokens before any output_text (empty summarize streams).
 *
 * @param array<string,mixed> $payload
 * @return array<string,mixed>
 */
function muginNormalizeLlmRequestPayload(array $payload): array
{
    if (isset($payload['model']) && is_string($payload['model'])) {
        $payload['model'] = muginFormatLlmModelForProvider($payload['model']);
    }

    return $payload;
}

/**
 * Resolve OpenAlex API key for domain with default fallback.
 *
 * @param string|null $domain
 * @return string
 */
function muginGetOpenAlexApiKey(?string $domain = null): string
{
    $runtimeConfig = muginGetDomainRuntimeConfig($domain);
    if (isset($runtimeConfig['openalex']) && is_array($runtimeConfig['openalex'])) {
        $apiKey = $runtimeConfig['openalex']['api_key'] ?? '';
        if (is_string($apiKey) && $apiKey !== '') {
            return $apiKey;
        }
    }

    return defined('OPENALEX_API_KEY') ? OPENALEX_API_KEY : '';
}

/**
 * Resolve OpenAlex contact email for domain with default fallback.
 *
 * @param string|null $domain
 * @return string
 */
function muginGetOpenAlexEmail(?string $domain = null): string
{
    $runtimeConfig = muginGetDomainRuntimeConfig($domain);
    if (isset($runtimeConfig['openalex']) && is_array($runtimeConfig['openalex'])) {
        $email = $runtimeConfig['openalex']['email'] ?? '';
        if (is_string($email) && $email !== '') {
            return $email;
        }
    }

    return defined('OPENALEX_EMAIL') ? OPENALEX_EMAIL : '';
}

/**
 * Resolve NLM API key for domain with default fallback.
 *
 * @param string|null $domain
 * @return string
 */
function muginGetNlmApiKey(?string $domain = null): string
{
    $runtimeConfig = muginGetDomainRuntimeConfig($domain);
    if (isset($runtimeConfig['nlm']) && is_array($runtimeConfig['nlm'])) {
        $apiKey = $runtimeConfig['nlm']['api_key'] ?? '';
        if (is_string($apiKey) && $apiKey !== '') {
            return $apiKey;
        }
    }

    if (!empty($domain) && defined('NLM_DOMAIN_CREDENTIALS') && is_array(NLM_DOMAIN_CREDENTIALS)) {
        $domainConfig = NLM_DOMAIN_CREDENTIALS[$domain] ?? null;
        if (is_array($domainConfig)) {
            $apiKey = $domainConfig['api_key'] ?? '';
            if (is_string($apiKey) && $apiKey !== '') {
                return $apiKey;
            }
        }
    }

    $apiKey = defined('NLM_API_KEY') ? trim((string) NLM_API_KEY) : '';
    if ($apiKey === '' || stripos($apiKey, 'INSERT-YOUR') !== false || stripos($apiKey, 'REPLACE-WITH') !== false) {
        return '';
    }
    return $apiKey;
}

/**
 * NCBI allows 10 requests/second with an API key and 3 without.
 *
 * @param string|null $domain
 * @return int
 */
function muginNlmRequestsPerSecond(?string $domain = null): int
{
    return muginGetNlmApiKey($domain) !== '' ? 10 : 3;
}

/**
 * Map an Elicit study-type tag onto a publication type the classifier already matches.
 * Unknown tags, including Longitudinal, are kept as given.
 *
 * @param mixed $tag
 * @return string
 */
function muginMapElicitStudyTypeTagToPublicationType($tag): string
{
    $raw = trim((string) $tag);
    if ($raw === '') {
        return '';
    }
    $compact = strtolower((string) preg_replace('/[\s_-]+/', '', $raw));
    if ($compact === 'rct' || $compact === 'randomizedcontrolledtrial' || $compact === 'randomisedcontrolledtrial') {
        return 'Randomized Controlled Trial';
    }
    if ($compact === 'systematicreview') {
        return 'Systematic Review';
    }
    if ($compact === 'metaanalysis') {
        return 'Meta-Analysis';
    }
    if ($compact === 'review') {
        return 'Review';
    }
    return $raw;
}

/**
 * @param mixed $tags
 * @return array<int,string>
 */
function muginMapElicitStudyTypeTagsToPublicationTypes($tags): array
{
    $values = is_array($tags) ? $tags : [$tags];
    $seen = [];
    $output = [];
    foreach ($values as $tag) {
        $mapped = muginMapElicitStudyTypeTagToPublicationType($tag);
        if ($mapped === '') {
            continue;
        }
        $key = strtolower($mapped);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $output[] = $mapped;
    }
    return $output;
}

/**
 * @param mixed $value
 * @return int|null
 */
function muginNormalizeElicitJournalQuartile($value): ?int
{
    if (!is_numeric($value)) {
        return null;
    }
    $quartile = (int) $value;
    if ($quartile < 1 || $quartile > 4) {
        return null;
    }
    return $quartile;
}

/**
 * @param mixed $value
 * @return string
 */
function muginNormalizeElicitFullTextUrl($value): string
{
    $url = trim((string) $value);
    if ($url === '' || preg_match('#^https?://#i', $url) !== 1) {
        return '';
    }
    return $url;
}

/**
 * Ranking signals from one Elicit paper, including a nested `paper` object.
 *
 * @param array<string,mixed> $paper
 * @return array{publicationTypes: array<int,string>, journalQuartile: int|null, fullTextUrl: string}
 */
function muginExtractElicitPaperRankingSignals(array $paper): array
{
    $nested = isset($paper['paper']) && is_array($paper['paper']) ? $paper['paper'] : [];
    $tags = [];
    foreach ([
        $paper['publication_types'] ?? null,
        $nested['publication_types'] ?? null,
        $paper['studyTypeTags'] ?? null,
        $nested['studyTypeTags'] ?? null,
    ] as $list) {
        if (!is_array($list)) {
            continue;
        }
        foreach ($list as $tag) {
            $tags[] = $tag;
        }
    }

    return [
        'publicationTypes' => muginMapElicitStudyTypeTagsToPublicationTypes($tags),
        'journalQuartile' => muginNormalizeElicitJournalQuartile($paper['journalQuartile'] ?? ($nested['journalQuartile'] ?? null)),
        'fullTextUrl' => muginNormalizeElicitFullTextUrl($paper['fullTextUrl'] ?? ($nested['fullTextUrl'] ?? '')),
    ];
}

/**
 * @param mixed $warnings
 * @return string
 */
function muginFormatElicitSearchWarnings($warnings): string
{
    if (!is_array($warnings)) {
        return '';
    }
    $messages = [];
    foreach ($warnings as $warning) {
        if (is_string($warning)) {
            $message = trim($warning);
        } elseif (is_array($warning)) {
            $message = trim((string) ($warning['message'] ?? ''));
        } else {
            $message = '';
        }
        if ($message !== '' && !in_array($message, $messages, true)) {
            $messages[] = $message;
        }
    }
    return implode(' | ', $messages);
}

/**
 * Clip a query at the upstream request boundary. The displayed query stays intact.
 *
 * @param string $query
 * @param int $maxLength
 * @return string
 */
function muginClipExternalSearchQuery(string $query, int $maxLength = 2000): string
{
    if ($maxLength < 1) {
        return '';
    }
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($query, 'UTF-8') <= $maxLength) {
            return $query;
        }
        return mb_substr($query, 0, $maxLength, 'UTF-8');
    }
    if (strlen($query) <= $maxLength) {
        return $query;
    }
    return substr($query, 0, $maxLength);
}

/**
 * Fields the rerank layer reads from iCite. Omits citation and reference lists.
 *
 * @return string
 */
function muginICiteFieldList(): string
{
    return 'pmid,relative_citation_ratio,nih_percentile,is_clinical,cited_by_clin,apt,field_citation_rate';
}

/**
 * Resolve NLM email for domain with default fallback.
 *
 * @param string|null $domain
 * @return string
 */
function muginGetNlmEmail(?string $domain = null): string
{
    $runtimeConfig = muginGetDomainRuntimeConfig($domain);
    if (isset($runtimeConfig['nlm']) && is_array($runtimeConfig['nlm'])) {
        $email = $runtimeConfig['nlm']['email'] ?? '';
        if (is_string($email) && $email !== '') {
            return $email;
        }
    }

    if (!empty($domain) && defined('NLM_DOMAIN_CREDENTIALS') && is_array(NLM_DOMAIN_CREDENTIALS)) {
        $domainConfig = NLM_DOMAIN_CREDENTIALS[$domain] ?? null;
        if (is_array($domainConfig)) {
            $email = $domainConfig['email'] ?? '';
            if (is_string($email) && $email !== '') {
                return $email;
            }
        }
    }

    return NLM_EMAIL;
}

/**
 * Resolve NLM base URL for domain with default fallback.
 *
 * @param string|null $domain
 * @return string
 */
function muginGetNlmBaseUrl(?string $domain = null): string
{
    return NLM_BASE_URL;
}

/**
 * Resolve Unpaywall email for domain with default fallback.
 *
 * @param string|null $domain
 * @return string
 */
function muginGetUnpaywallEmail(?string $domain = null): string
{
    $runtimeConfig = muginGetDomainRuntimeConfig($domain);
    if (isset($runtimeConfig['unpaywall']) && is_array($runtimeConfig['unpaywall'])) {
        $email = $runtimeConfig['unpaywall']['email'] ?? '';
        if (is_string($email) && $email !== '') {
            return $email;
        }
    }

    if (!empty($domain) && defined('UNPAYWALL_DOMAIN_CREDENTIALS') && is_array(UNPAYWALL_DOMAIN_CREDENTIALS)) {
        $domainConfig = UNPAYWALL_DOMAIN_CREDENTIALS[$domain] ?? null;
        if (is_array($domainConfig)) {
            $email = $domainConfig['email'] ?? '';
            if (is_string($email) && $email !== '') {
                return $email;
            }
        }
    }

    return defined('UNPAYWALL_EMAIL') ? (string) UNPAYWALL_EMAIL : '';
}

/**
 * Normalize a configured translation/search source key.
 *
 * @param mixed $value
 * @return string|null
 */
function muginNormalizeTranslationSourceKey($value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $normalized = strtolower(trim($value));
    if ($normalized === '') {
        return null;
    }

    $aliasMap = [
        'pubmed' => 'pubmed',
        'pubmedbestmatch' => 'pubmedBestMatch',
        'pubmed-best-match' => 'pubmedBestMatch',
        'pubmed_best_match' => 'pubmedBestMatch',
        'semanticscholar' => 'semanticScholar',
        'semantic-scholar' => 'semanticScholar',
        'semantic_scholar' => 'semanticScholar',
        'openalex' => 'openAlex',
        'open-alex' => 'openAlex',
        'open_alex' => 'openAlex',
        'elicit' => 'elicit',
    ];

    return $aliasMap[$normalized] ?? null;
}

function muginNormalizeSemanticSourceLimitKey($value): ?string
{
    $normalized = strtolower(trim((string) $value));
    if ($normalized === '') {
        return null;
    }

    $aliasMap = [
        'pubmed' => 'pubmed',
        'pubmedbestmatch' => 'pubmedBestMatch',
        'pubmed-best-match' => 'pubmedBestMatch',
        'pubmed_best_match' => 'pubmedBestMatch',
        'pubmedbestmatchpubmedonly' => 'pubmedBestMatchPubmedOnly',
        'pubmed-best-match-pubmed-only' => 'pubmedBestMatchPubmedOnly',
        'pubmed_best_match_pubmed_only' => 'pubmedBestMatchPubmedOnly',
        'pubmedbestmatchmultisource' => 'pubmedBestMatchMultiSource',
        'pubmed-best-match-multi-source' => 'pubmedBestMatchMultiSource',
        'pubmed_best_match_multi_source' => 'pubmedBestMatchMultiSource',
        'semanticscholar' => 'semanticScholar',
        'semantic-scholar' => 'semanticScholar',
        'semantic_scholar' => 'semanticScholar',
        'openalex' => 'openAlex',
        'open-alex' => 'openAlex',
        'open_alex' => 'openAlex',
        'elicit' => 'elicit',
    ];

    return $aliasMap[$normalized] ?? null;
}

/**
 * Resolve a configured semantic source limit from backend config.
 *
 * @param mixed $sourceKey
 * @param int $default
 * @return int
 */
function muginGetSemanticSourceLimit($sourceKey, int $default): int
{
    $normalizedSourceKey = muginNormalizeSemanticSourceLimitKey($sourceKey);
    $fallback = $default > 0 ? $default : 1;
    if (
        $normalizedSourceKey === null ||
        !defined('MUGIN_SEMANTIC_SOURCE_LIMITS') ||
        !is_array(MUGIN_SEMANTIC_SOURCE_LIMITS)
    ) {
        return $fallback;
    }

    $configured = MUGIN_SEMANTIC_SOURCE_LIMITS[$normalizedSourceKey] ?? null;
    $resolved = is_numeric($configured) ? (int) $configured : $fallback;
    return $resolved > 0 ? $resolved : $fallback;
}

/**
 * Resolve frontend-safe translation/search source defaults from runtime config.
 *
 * Supported runtime keys:
 * - search.translation_sources
 * - features.translation_sources
 *
 * @param string|null $domain
 * @return array<int, string>
 */
function muginGetDomainTranslationSources(?string $domain = null): array
{
    $runtimeConfig = muginGetDomainRuntimeConfig($domain);
    $candidates = [];

    if (isset($runtimeConfig['search']) && is_array($runtimeConfig['search'])) {
        $candidates[] = $runtimeConfig['search']['translation_sources'] ?? null;
    }
    if (isset($runtimeConfig['features']) && is_array($runtimeConfig['features'])) {
        $candidates[] = $runtimeConfig['features']['translation_sources'] ?? null;
    }

    foreach ($candidates as $candidate) {
        if (!is_array($candidate)) {
            continue;
        }
        $normalized = [];
        foreach ($candidate as $entry) {
            $sourceKey = muginNormalizeTranslationSourceKey($entry);
            if ($sourceKey !== null) {
                $normalized[$sourceKey] = true;
            }
        }
        return array_values(array_keys($normalized));
    }

    return [];
}

/**
 * Check whether runtime config explicitly defines translation/search sources.
 *
 * @param string|null $domain
 * @return bool
 */
function muginHasDomainTranslationSourcesConfig(?string $domain = null): bool
{
    $runtimeConfig = muginGetDomainRuntimeConfig($domain);
    if (isset($runtimeConfig['search']) && is_array($runtimeConfig['search'])) {
        if (array_key_exists('translation_sources', $runtimeConfig['search'])) {
            return is_array($runtimeConfig['search']['translation_sources']);
        }
    }
    if (isset($runtimeConfig['features']) && is_array($runtimeConfig['features'])) {
        if (array_key_exists('translation_sources', $runtimeConfig['features'])) {
            return is_array($runtimeConfig['features']['translation_sources']);
        }
    }

    return false;
}

/**
 * Resolve the best-effort client IP for the current request.
 *
 * Uses REMOTE_ADDR by default. If MUGIN_ELICIT_UNLOCK['trust_forwarded_for'] is true
 * the first entry from X-Forwarded-For is honored (only enable behind a trusted proxy).
 *
 * @return string
 */
function muginGetClientIp(): string
{
    $trustForwarded = false;
    if (defined('MUGIN_ELICIT_UNLOCK') && is_array(MUGIN_ELICIT_UNLOCK)) {
        $trustForwarded = !empty(MUGIN_ELICIT_UNLOCK['trust_forwarded_for']);
    }
    if ($trustForwarded && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);
        $candidate = trim($parts[0] ?? '');
        if ($candidate !== '') {
            return $candidate;
        }
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return is_string($ip) ? trim($ip) : '';
}

/**
 * Check whether an IP matches a pattern. Pattern may be a plain IP or a CIDR
 * range (IPv4 or IPv6).
 */
function muginIpMatchesPattern(string $ip, string $pattern): bool
{
    $pattern = trim($pattern);
    if ($pattern === '' || $ip === '') {
        return false;
    }
    if (strpos($pattern, '/') === false) {
        return $ip === $pattern;
    }
    [$subnet, $bitsRaw] = explode('/', $pattern, 2);
    $bits = (int) $bitsRaw;
    $ipBin = @inet_pton($ip);
    $subnetBin = @inet_pton(trim($subnet));
    if ($ipBin === false || $subnetBin === false) {
        return false;
    }
    if (strlen($ipBin) !== strlen($subnetBin)) {
        return false;
    }
    $maxBits = strlen($ipBin) * 8;
    if ($bits < 0 || $bits > $maxBits) {
        return false;
    }
    $byteLen = intdiv($bits, 8);
    $bitLen = $bits % 8;
    if ($byteLen > 0 && substr($ipBin, 0, $byteLen) !== substr($subnetBin, 0, $byteLen)) {
        return false;
    }
    if ($bitLen === 0) {
        return true;
    }
    $mask = chr((0xFF << (8 - $bitLen)) & 0xFF);
    return (ord($ipBin[$byteLen]) & ord($mask)) === (ord($subnetBin[$byteLen]) & ord($mask));
}

/**
 * Returns true when MUGIN_ELICIT_UNLOCK contains at least one IP pattern or a
 * non-empty code. When this is true, Elicit is considered "gated": it is only
 * offered to clients whose IP or code matches the config. When it is false
 * (no gating configured), Elicit is offered based on the regular domain
 * translation_sources only.
 */
function muginIsElicitUnlockConfigured(): bool
{
    if (!defined('MUGIN_ELICIT_UNLOCK') || !is_array(MUGIN_ELICIT_UNLOCK)) {
        return false;
    }
    $cfg = MUGIN_ELICIT_UNLOCK;
    $hasIps = !empty($cfg['ips']) && is_array($cfg['ips']);
    $hasCode = !empty(muginGetElicitUnlockCodes());
    return $hasIps || $hasCode;
}

/**
 * Normalises the MUGIN_ELICIT_UNLOCK 'code' entry into a list of non-empty
 * codes. The config value may be a single string (legacy single-code form) or
 * an array of strings (multiple codes, any of which unlock Elicit).
 *
 * @return array<int, string>
 */
function muginGetElicitUnlockCodes(): array
{
    if (!defined('MUGIN_ELICIT_UNLOCK') || !is_array(MUGIN_ELICIT_UNLOCK)) {
        return [];
    }
    $raw = MUGIN_ELICIT_UNLOCK['code'] ?? null;
    if ($raw === null) {
        return [];
    }
    $values = is_array($raw) ? $raw : [$raw];
    $codes = [];
    foreach ($values as $value) {
        if (!is_string($value)) {
            continue;
        }
        $trimmed = trim($value);
        if ($trimmed !== '') {
            $codes[] = $trimmed;
        }
    }
    return $codes;
}

/**
 * Decide whether Elicit should be force-unlocked for the current request.
 *
 * Returns true when MUGIN_ELICIT_UNLOCK is configured and either:
 *   - the client IP matches an entry in 'ips' (plain IPs or CIDR ranges), or
 *   - the provided code matches any entry in 'code' (constant-time compare).
 *     'code' may be a single string or an array of strings.
 */
function muginIsElicitUnlocked(?string $providedCode = null): bool
{
    if (!defined('MUGIN_ELICIT_UNLOCK') || !is_array(MUGIN_ELICIT_UNLOCK)) {
        return false;
    }
    $config = MUGIN_ELICIT_UNLOCK;

    $code = is_string($providedCode) ? trim($providedCode) : '';
    if ($code !== '') {
        foreach (muginGetElicitUnlockCodes() as $expectedCode) {
            if (hash_equals($expectedCode, $code)) {
                return true;
            }
        }
    }

    $ips = isset($config['ips']) && is_array($config['ips']) ? $config['ips'] : [];
    if (!empty($ips)) {
        $clientIp = muginGetClientIp();
        if ($clientIp !== '') {
            foreach ($ips as $pattern) {
                if (is_string($pattern) && muginIpMatchesPattern($clientIp, $pattern)) {
                    return true;
                }
            }
        }
    }

    return false;
}

/**
 * Resolve domain theme overrides from runtime config.
 *
 * @param string|null $domain
 * @return array<string, string>
 */
function muginGetDomainThemeOverrides(?string $domain = null): array
{
    $runtimeConfig = muginGetDomainRuntimeConfig($domain);
    $overrides = $runtimeConfig['theme_overrides'] ?? null;
    if (!is_array($overrides)) {
        return [];
    }

    $result = [];
    foreach ($overrides as $key => $value) {
        if (!is_string($key) || !is_string($value)) {
            continue;
        }
        $trimmedKey = trim($key);
        $trimmedValue = trim($value);
        if ($trimmedKey === '' || $trimmedValue === '') {
            continue;
        }
        $result[$trimmedKey] = $trimmedValue;
    }

    return $result;
}

/**
 * Normalize class token list from string or array input.
 *
 * @param mixed $value
 * @return array<int, string>
 */
function muginNormalizeClassTokenList($value): array
{
    $tokens = [];
    if (is_string($value)) {
        $tokens = preg_split('/\s+/', trim($value)) ?: [];
    } elseif (is_array($value)) {
        foreach ($value as $entry) {
            if (!is_string($entry)) {
                continue;
            }
            $parts = preg_split('/\s+/', trim($entry)) ?: [];
            foreach ($parts as $part) {
                $tokens[] = $part;
            }
        }
    } else {
        return [];
    }

    $normalized = [];
    foreach ($tokens as $token) {
        if (!is_string($token)) {
            continue;
        }
        $className = trim($token);
        if ($className === '') {
            continue;
        }
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $className)) {
            continue;
        }
        $normalized[] = $className;
    }

    return array_values(array_unique($normalized));
}

/**
 * Normalize class overrides map.
 *
 * Shape:
 * {
 *   "mugin_pubmedLink": { "mode": "append|replace", "classes": "class-a class-b" }
 * }
 *
 * @param mixed $overrides
 * @return array<string, array{mode: string, classes: array<int, string>}>
 */
function muginNormalizeClassOverridesMap($overrides): array
{
    if (!is_array($overrides)) {
        return [];
    }

    $result = [];
    foreach ($overrides as $baseClass => $rawRule) {
        if (!is_string($baseClass)) {
            continue;
        }
        $normalizedBaseClass = trim($baseClass);
        if ($normalizedBaseClass === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $normalizedBaseClass)) {
            continue;
        }

        $mode = 'append';
        $classes = [];
        if (is_string($rawRule)) {
            $classes = muginNormalizeClassTokenList($rawRule);
        } elseif (is_array($rawRule)) {
            $isList = function_exists('array_is_list')
                ? array_is_list($rawRule)
                : ($rawRule === [] || array_keys($rawRule) === range(0, count($rawRule) - 1));
            if ($isList) {
                $classes = muginNormalizeClassTokenList($rawRule);
            } else {
                $rawMode = strtolower(trim((string) ($rawRule['mode'] ?? 'append')));
                if ($rawMode === 'replace') {
                    $mode = 'replace';
                }
                $classes = muginNormalizeClassTokenList(
                    $rawRule['classes'] ?? ($rawRule['class_list'] ?? ($rawRule['class'] ?? ''))
                );
            }
        } else {
            continue;
        }

        if ($mode === 'append' && empty($classes)) {
            continue;
        }

        $result[$normalizedBaseClass] = [
            'mode' => $mode,
            'classes' => $classes,
        ];
    }

    return $result;
}

/**
 * Resolve domain class overrides from runtime config.
 *
 * @param string|null $domain
 * @return array<string, array{mode: string, classes: array<int, string>}>
 */
function muginGetDomainClassOverrides(?string $domain = null): array
{
    $runtimeConfig = muginGetDomainRuntimeConfig($domain);
    return muginNormalizeClassOverridesMap($runtimeConfig['class_overrides'] ?? null);
}

/**
 * Global request throttle using file lock.
 * Limits outbound requests per namespace to approximately maxPerSecond.
 *
 * @param string $namespace
 * @param int $maxPerSecond
 * @return void
 */
function muginThrottleRequestRate(string $namespace, int $maxPerSecond = 10): void
{
    if ($maxPerSecond < 1) {
        $maxPerSecond = 1;
    }

    $normalizedNamespace = preg_replace('/[^a-z0-9_-]+/i', '_', trim($namespace));
    if ($normalizedNamespace === '' || $normalizedNamespace === null) {
        $normalizedNamespace = 'default';
    }
    $lockPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mugin_' . $normalizedNamespace . '_rate_limit.lock';
    $intervalUs = (int) floor(1000000 / $maxPerSecond);

    $fp = @fopen($lockPath, 'c+');
    if ($fp === false) {
        // Fail-open to avoid breaking requests if filesystem is unavailable.
        return;
    }

    try {
        if (!flock($fp, LOCK_EX)) {
            fclose($fp);
            return;
        }

        rewind($fp);
        $raw = stream_get_contents($fp);
        $lastTimeUs = is_string($raw) && trim($raw) !== '' ? (int) trim($raw) : 0;
        $nowUs = (int) floor(microtime(true) * 1000000);
        $nextAllowedUs = $lastTimeUs + $intervalUs;

        if ($nowUs < $nextAllowedUs) {
            usleep($nextAllowedUs - $nowUs);
            $nowUs = (int) floor(microtime(true) * 1000000);
        }

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string) $nowUs);
        fflush($fp);
        flock($fp, LOCK_UN);
    } finally {
        fclose($fp);
    }
}

/**
 * Global NLM request throttle using file lock.
 * Limits outbound requests from this server to approximately maxPerSecond.
 *
 * @param int $maxPerSecond
 * @return void
 */
function muginThrottleNlmRequests(int $maxPerSecond = 10): void
{
    muginThrottleRequestRate('nlm', $maxPerSecond);
}

/**
 * Detect requests served from local development hosts.
 *
 * @return bool
 */
function muginIsLocalBackendRequest(): bool
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    return $host !== '' && (
        strpos($host, 'localhost') !== false ||
        strpos($host, '127.0.0.1') !== false ||
        strpos($host, '[::1]') !== false ||
        $host === '::1'
    );
}

/**
 * Local Vite-proxy gate. The fallback only tries localhost and 127.0.0.1, so ::1 does not count.
 * LLM streaming uses muginIsLocalBackendRequest(), which also treats IPv6 loopback as local.
 *
 * @return bool
 */
function muginIsLocalDevProxyHost(): bool
{
    $requestHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    return $requestHost !== '' && (
        strpos($requestHost, 'localhost') !== false ||
        strpos($requestHost, '127.0.0.1') !== false
    );
}

/**
 * Single-use, in-memory (request-lifetime only) cache used to let a
 * muginHttpRequestMulti() prefetch of one or more sources' *first* HTTP call
 * transparently satisfy that same call when the normal sequential
 * source-fetch function later makes it, without restructuring that
 * function's control flow at all. See muginPublicSearchPrefetchInitialSourceRequests()
 * in public-search-lib.php for the caller. Falls through to a real request
 * (unchanged behavior) whenever nothing was prefetched for a given
 * method+url+body combination, so this is purely additive/opt-in.
 *
 * @param 'get'|'set' $action
 */
function muginHttpRequestPrefetchStore(string $action, string $key, ?array $result = null): ?array
{
    static $store = [];
    if ($action === 'set') {
        $store[$key] = $result;
        return null;
    }
    if ($action === 'peek') {
        return array_key_exists($key, $store) ? $store[$key] : null;
    }
    if (!array_key_exists($key, $store)) {
        return null;
    }
    $value = $store[$key];
    unset($store[$key]);
    return $value;
}

/**
 * True when the next muginHttpRequest() for this URL/options would hit the
 * single-use prefetch store (so callers can skip outbound rate throttling).
 *
 * @param array<string,mixed> $options
 */
function muginHttpRequestHasPrefetch(string $url, array $options = []): bool
{
    return muginHttpRequestPrefetchStore('peek', muginHttpRequestCacheKey($url, $options)) !== null;
}

/**
 * Throttle only when the request will actually leave the process (prefetch miss).
 *
 * @param array<string,mixed> $options
 */
function muginThrottleRequestRateUnlessPrefetched(
    string $namespace,
    int $maxPerSecond,
    string $url,
    array $options = []
): void {
    if (muginHttpRequestHasPrefetch($url, $options)) {
        return;
    }
    muginThrottleRequestRate($namespace, $maxPerSecond);
}

/**
 * @param array<string,mixed> $options
 */
function muginHttpRequestCacheKey(string $url, array $options): string
{
    $method = strtoupper((string) ($options['method'] ?? 'GET'));
    $body = (string) ($options['body'] ?? '');
    return $method . '|' . $url . '|' . md5($body);
}

/**
 * Registers a pre-fetched response (already executed via muginHttpRequestMulti())
 * so the next muginHttpRequest() call for the exact same method+url+body returns
 * it instantly instead of making a real network call.
 *
 * @param array<string,mixed> $options Same $options that will be passed to muginHttpRequest() for this URL.
 * @param array{ok:bool,status:int,body:string,content_type:string,error:string,response_headers:array<int,string>} $result
 */
function muginHttpRequestPrefetch(string $url, array $options, array $result): void
{
    muginHttpRequestPrefetchStore('set', muginHttpRequestCacheKey($url, $options), $result);
}

/**
 * HTTP request helper with cURL + stream fallback.
 *
 * @param string $url
 * @param array $options
 * @return array{ok: bool, status: int, body: string, content_type: string, error: string, response_headers: array<int,string>}
 */
function muginHttpRequest(string $url, array $options = []): array
{
    $prefetched = muginHttpRequestPrefetchStore('get', muginHttpRequestCacheKey($url, $options));
    if ($prefetched !== null) {
        return $prefetched;
    }
    $method = strtoupper((string) ($options['method'] ?? 'GET'));
    $headers = $options['headers'] ?? [];
    $timeout = (int) ($options['timeout'] ?? 30);
    $userAgent = (string) ($options['user_agent'] ?? 'MuginScholar/1.0');
    $body = (string) ($options['body'] ?? '');

    if (function_exists('curl_init')) {
        $curlHeaders = [];
        foreach ($headers as $name => $value) {
            if (is_int($name)) {
                $curlHeaders[] = (string) $value;
            } else {
                $curlHeaders[] = $name . ': ' . $value;
            }
        }
        if (!empty($userAgent)) {
            $curlHeaders[] = 'User-Agent: ' . $userAgent;
        }

        $responseHeaders = [];
        $ch = curl_init($url);
        $curlOptions = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HEADERFUNCTION => static function ($curl, $line) use (&$responseHeaders) {
                $trimmed = trim((string) $line);
                if ($trimmed !== '') {
                    $responseHeaders[] = $trimmed;
                }
                return strlen((string) $line);
            },
        ];

        if (defined('CURLSSLOPT_NATIVE_CA')) {
            $curlOptions[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }

        if (muginIsLocalBackendRequest()) {
            $curlOptions[CURLOPT_PROXY] = '';
        }

        curl_setopt_array($ch, $curlOptions);

        $responseBody = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) (curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?? '');
        $error = curl_errno($ch) ? (string) curl_error($ch) : '';

        if ($responseBody === false) {
            $responseBody = '';
        }

        return [
            'ok' => $error === '',
            'status' => $status,
            'body' => (string) $responseBody,
            'content_type' => $contentType,
            'error' => $error,
            'response_headers' => $responseHeaders,
        ];
    }

    $headerLines = [];
    foreach ($headers as $name => $value) {
        if (is_int($name)) {
            $headerLines[] = (string) $value;
        } else {
            $headerLines[] = $name . ': ' . $value;
        }
    }
    if (!empty($userAgent)) {
        $headerLines[] = 'User-Agent: ' . $userAgent;
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines),
            'content' => $body,
            'timeout' => $timeout,
            'ignore_errors' => true,
        ],
    ]);

    $responseBody = @file_get_contents($url, false, $context);
    $responseHeaders = $http_response_header ?? [];
    $status = 0;
    $contentType = '';

    if (is_array($responseHeaders)) {
        foreach ($responseHeaders as $index => $line) {
            if ($index === 0 && preg_match('/\s(\d{3})\s/', $line, $m)) {
                $status = (int) $m[1];
                continue;
            }
            if (stripos($line, 'Content-Type:') === 0) {
                $contentType = trim(substr($line, strlen('Content-Type:')));
            }
        }
    }

    $error = '';
    if ($responseBody === false) {
        $responseBody = '';
        $error = 'HTTP request failed (stream fallback)';
    }

    return [
        'ok' => $error === '',
        'status' => $status,
        'body' => (string) $responseBody,
        'content_type' => $contentType,
        'error' => $error,
        'response_headers' => is_array($responseHeaders) ? array_values($responseHeaders) : [],
    ];
}

/**
 * Fire off several independent HTTP requests concurrently with curl_multi,
 * instead of the sequential muginHttpRequest() calls the rest of the codebase
 * uses. Intended for cases with 2+ requests that do not depend on each
 * other's results (e.g. iCite + OpenAlex Authority enrichment lookups),
 * where sequential fetching would add pure, avoidable request-latency to the
 * critical path.
 *
 * Falls back to sequential muginHttpRequest() calls (same as before this
 * function existed) when the cURL extension is unavailable, so behavior on
 * installs without cURL is unaffected.
 *
 * @param array<string,array{url:string,options?:array<string,mixed>}> $namedRequests Keyed by an arbitrary caller-chosen name.
 * @param callable|null $onRequestComplete Called as (string $name, int $elapsedMs)
 *        as soon as each individual request completes.
 * @return array<string,array{ok:bool,status:int,body:string,content_type:string,error:string,response_headers:array<int,string>,elapsed_ms:int}> Same keys as $namedRequests.
 */
function muginHttpRequestMulti(array $namedRequests, ?callable $onRequestComplete = null): array
{
    if (empty($namedRequests)) {
        return [];
    }

    if (!function_exists('curl_multi_init')) {
        $results = [];
        foreach ($namedRequests as $name => $spec) {
            $requestStartedAt = microtime(true);
            $results[$name] = muginHttpRequest((string) ($spec['url'] ?? ''), (array) ($spec['options'] ?? []));
            $results[$name]['elapsed_ms'] = max(
                0,
                (int) round((microtime(true) - $requestStartedAt) * 1000)
            );
            if ($onRequestComplete !== null) {
                $onRequestComplete((string) $name, (int) $results[$name]['elapsed_ms'], $results[$name]);
            }
        }
        return $results;
    }

    $multiHandle = curl_multi_init();
    $curlHandles = [];
    $responseHeadersByName = [];

    foreach ($namedRequests as $name => $spec) {
        $url = (string) ($spec['url'] ?? '');
        $options = (array) ($spec['options'] ?? []);
        $method = strtoupper((string) ($options['method'] ?? 'GET'));
        $headers = $options['headers'] ?? [];
        $timeout = (int) ($options['timeout'] ?? 30);
        $userAgent = (string) ($options['user_agent'] ?? 'MuginScholar/1.0');
        $body = (string) ($options['body'] ?? '');

        $curlHeaders = [];
        foreach ($headers as $headerName => $headerValue) {
            $curlHeaders[] = is_int($headerName) ? (string) $headerValue : ($headerName . ': ' . $headerValue);
        }
        if ($userAgent !== '') {
            $curlHeaders[] = 'User-Agent: ' . $userAgent;
        }

        $responseHeadersByName[$name] = [];
        $ch = curl_init($url);
        $curlOptions = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HEADERFUNCTION => static function ($curlHandle, $line) use (&$responseHeadersByName, $name) {
                $trimmed = trim((string) $line);
                if ($trimmed !== '') {
                    $responseHeadersByName[$name][] = $trimmed;
                }
                return strlen((string) $line);
            },
        ];
        if (defined('CURLSSLOPT_NATIVE_CA')) {
            $curlOptions[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }
        if (function_exists('muginIsLocalBackendRequest') && muginIsLocalBackendRequest()) {
            $curlOptions[CURLOPT_PROXY] = '';
        }
        curl_setopt_array($ch, $curlOptions);
        curl_multi_add_handle($multiHandle, $ch);
        $curlHandles[$name] = $ch;
    }

    $running = null;
    $completionNotified = [];
    do {
        $status = curl_multi_exec($multiHandle, $running);
        while (($completion = curl_multi_info_read($multiHandle)) !== false) {
            $completedHandle = $completion['handle'] ?? null;
            foreach ($curlHandles as $name => $ch) {
                if ($ch !== $completedHandle || isset($completionNotified[$name])) {
                    continue;
                }
                $completionNotified[$name] = true;
                if ($onRequestComplete !== null) {
                    $elapsedMs = max(
                        0,
                        (int) round(((float) curl_getinfo($ch, CURLINFO_TOTAL_TIME)) * 1000)
                    );
                    $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    $error = curl_error($ch);
                    $onRequestComplete((string) $name, $elapsedMs, [
                        'ok' => $error === '' && $httpStatus > 0,
                        'status' => $httpStatus,
                        'body' => (string) (curl_multi_getcontent($ch) ?? ''),
                        'content_type' => (string) (curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?? ''),
                        'error' => $error,
                        'response_headers' => $responseHeadersByName[$name] ?? [],
                        'elapsed_ms' => $elapsedMs,
                    ]);
                }
                break;
            }
        }
        if ($running > 0) {
            curl_multi_select($multiHandle, 1.0);
        }
    } while ($running > 0 && $status === CURLM_OK);

    $results = [];
    foreach ($curlHandles as $name => $ch) {
        $responseBody = curl_multi_getcontent($ch);
        $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) (curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?? '');
        $elapsedMs = max(
            0,
            (int) round(((float) curl_getinfo($ch, CURLINFO_TOTAL_TIME)) * 1000)
        );
        if (!isset($completionNotified[$name]) && $onRequestComplete !== null) {
            $error = curl_error($ch);
            $onRequestComplete((string) $name, $elapsedMs, [
                'ok' => $error === '' && $httpStatus > 0,
                'status' => $httpStatus,
                'body' => (string) ($responseBody ?? ''),
                'content_type' => $contentType,
                'error' => $error,
                'response_headers' => $responseHeadersByName[$name] ?? [],
                'elapsed_ms' => $elapsedMs,
            ]);
        }
        $error = curl_error($ch);
        curl_multi_remove_handle($multiHandle, $ch);

        $results[$name] = [
            'ok' => $error === '' && $httpStatus > 0,
            'status' => $httpStatus,
            'body' => (string) ($responseBody ?? ''),
            'content_type' => $contentType,
            'error' => $error,
            'response_headers' => $responseHeadersByName[$name] ?? [],
            'elapsed_ms' => $elapsedMs,
        ];
    }
    curl_multi_close($multiHandle);

    return $results;
}

/**
 * Convert raw response headers to a lower-cased map.
 *
 * @param array<int,string> $headers
 * @return array<string,string>
 */
function muginBuildResponseHeaderMap(array $headers): array
{
    $headerMap = [];
    foreach ($headers as $line) {
        $separatorPos = strpos((string) $line, ':');
        if ($separatorPos === false) {
            continue;
        }
        $name = strtolower(trim(substr((string) $line, 0, $separatorPos)));
        $value = trim(substr((string) $line, $separatorPos + 1));
        if ($name === '') {
            continue;
        }
        if (isset($headerMap[$name]) && $headerMap[$name] !== '' && $value === '') {
            continue;
        }
        $headerMap[$name] = $value;
    }
    return $headerMap;
}

/**
 * Extract the first integer value from a response header.
 *
 * @param mixed $value
 * @return ?int
 */
function muginParseIntegerHeaderValue($value): ?int
{
    $normalizedValue = trim((string) $value);
    if ($normalizedValue === '') {
        return null;
    }

    if (preg_match('/-?\d+/', $normalizedValue, $matches)) {
        return (int) $matches[0];
    }

    return null;
}

/**
 * Parse rate-limit reset information into ISO datetime and seconds remaining.
 *
 * @param mixed $resetValue
 * @param mixed $retryAfterValue
 * @return array{resetAt: string, resetInSeconds: ?int}
 */
function muginParseRateLimitResetWindow($resetValue, $retryAfterValue = ''): array
{
    $nowTs = time();
    $targetTs = 0;
    $normalizedResetValue = trim((string) $resetValue);
    $normalizedRetryAfterValue = trim((string) $retryAfterValue);

    if ($normalizedResetValue !== '') {
        $numericReset = muginParseIntegerHeaderValue($normalizedResetValue);
        if ($numericReset !== null) {
            if ($numericReset > 1000000000000) {
                $targetTs = (int) floor($numericReset / 1000);
            } elseif ($numericReset > 1000000000) {
                $targetTs = $numericReset;
            } elseif ($numericReset > 0) {
                $targetTs = $nowTs + $numericReset;
            }
        } else {
            $parsedTs = strtotime($normalizedResetValue);
            if ($parsedTs !== false) {
                $targetTs = (int) $parsedTs;
            }
        }
    }

    if ($targetTs <= 0 && $normalizedRetryAfterValue !== '') {
        if (preg_match('/^\d+$/', $normalizedRetryAfterValue)) {
            $targetTs = $nowTs + (int) $normalizedRetryAfterValue;
        } else {
            $parsedTs = strtotime($normalizedRetryAfterValue);
            if ($parsedTs !== false) {
                $targetTs = (int) $parsedTs;
            }
        }
    }

    if ($targetTs <= 0) {
        return [
            'resetAt' => '',
            'resetInSeconds' => null,
        ];
    }

    return [
        'resetAt' => gmdate('c', $targetTs),
        'resetInSeconds' => max(0, $targetTs - $nowTs),
    ];
}

/**
 * Return a normalised list of supported semantic source keys for rate limit caching.
 *
 * @return array<int,string>
 */
function muginGetSourceRateLimitCacheKeys(): array
{
    return ['openAlex', 'semanticScholar', 'elicit'];
}

/**
 * Resolve the filesystem path used for a source's shared rate limit snapshot.
 *
 * @param string $sourceKey
 * @return string
 */
function muginGetSourceRateLimitCachePath(string $sourceKey): string
{
    $normalized = preg_replace('/[^A-Za-z0-9_-]/', '', trim($sourceKey));
    if (!is_string($normalized) || $normalized === '') {
        $normalized = 'default';
    }
    require_once __DIR__ . '/file-cache.php';
    $runtimeDir = muginEnsureDataSubdir('runtime');
    return $runtimeDir . DIRECTORY_SEPARATOR . 'source-rate-limit-' . $normalized . '.json';
}

/**
 * Persist the latest rate limit snapshot for a source so that visitors who have
 * not yet performed a search can still see the remaining request counts.
 *
 * @param string $sourceKey
 * @param array<string,mixed> $rateLimit
 * @return void
 */
function muginStoreSourceRateLimitSnapshot(string $sourceKey, array $rateLimit): void
{
    if (empty($rateLimit) || !in_array($sourceKey, muginGetSourceRateLimitCacheKeys(), true)) {
        return;
    }
    $limitVal = $rateLimit['limit'] ?? null;
    $remainingVal = $rateLimit['remaining'] ?? null;
    $resetAtVal = trim((string) ($rateLimit['resetAt'] ?? ''));
    $resetSecondsVal = $rateLimit['resetInSeconds'] ?? null;
    $statusVal = (int) ($rateLimit['status'] ?? 0);
    $isLimitedVal = !empty($rateLimit['isLimited']);
    if (
        ($limitVal === null || $limitVal === '') &&
        ($remainingVal === null || $remainingVal === '') &&
        $resetAtVal === '' &&
        ($resetSecondsVal === null || $resetSecondsVal === '') &&
        $statusVal <= 0 &&
        !$isLimitedVal
    ) {
        return;
    }
    $payload = [
        'limit' => array_key_exists('limit', $rateLimit) ? $rateLimit['limit'] : null,
        'remaining' => array_key_exists('remaining', $rateLimit) ? $rateLimit['remaining'] : null,
        'resetAt' => isset($rateLimit['resetAt']) ? (string) $rateLimit['resetAt'] : '',
        'resetInSeconds' => array_key_exists('resetInSeconds', $rateLimit) ? $rateLimit['resetInSeconds'] : null,
        'status' => isset($rateLimit['status']) ? (int) $rateLimit['status'] : 0,
        'isLimited' => !empty($rateLimit['isLimited']),
        'updatedAt' => gmdate('c'),
    ];
    $encoded = json_encode($payload);
    if (!is_string($encoded)) {
        return;
    }
    $path = muginGetSourceRateLimitCachePath($sourceKey);
    $tmpPath = $path . '.tmp';
    if (@file_put_contents($tmpPath, $encoded, LOCK_EX) === false) {
        return;
    }
    @rename($tmpPath, $path);
}

/**
 * Read the cached rate limit snapshot for a source. Returns null when no usable
 * snapshot is stored. The returned `resetInSeconds` is recalculated from
 * `resetAt` so consumers see a live countdown rather than the value captured at
 * write time.
 *
 * @param string $sourceKey
 * @return array<string,mixed>|null
 */
function muginReadSourceRateLimitSnapshot(string $sourceKey): ?array
{
    if (!in_array($sourceKey, muginGetSourceRateLimitCacheKeys(), true)) {
        return null;
    }
    $path = muginGetSourceRateLimitCachePath($sourceKey);
    if (!is_file($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return null;
    }

    $resetAt = isset($decoded['resetAt']) ? (string) $decoded['resetAt'] : '';
    $resetInSeconds = null;
    if ($resetAt !== '') {
        $resetTs = strtotime($resetAt);
        if ($resetTs !== false) {
            $resetInSeconds = max(0, $resetTs - time());
        }
    }
    if ($resetInSeconds === null && isset($decoded['resetInSeconds']) && is_numeric($decoded['resetInSeconds'])) {
        $resetInSeconds = max(0, (int) $decoded['resetInSeconds']);
    }

    return [
        'limit' => array_key_exists('limit', $decoded) ? $decoded['limit'] : null,
        'remaining' => array_key_exists('remaining', $decoded) ? $decoded['remaining'] : null,
        'resetAt' => $resetAt,
        'resetInSeconds' => $resetInSeconds,
        'status' => isset($decoded['status']) ? (int) $decoded['status'] : 0,
        'isLimited' => !empty($decoded['isLimited']),
        'updatedAt' => isset($decoded['updatedAt']) ? (string) $decoded['updatedAt'] : '',
    ];
}

/**
 * Read cached rate limit snapshots for all known sources.
 *
 * @return array<string,array<string,mixed>|null>
 */
function muginReadAllSourceRateLimitSnapshots(): array
{
    $snapshots = [];
    foreach (muginGetSourceRateLimitCacheKeys() as $sourceKey) {
        $snapshots[$sourceKey] = muginReadSourceRateLimitSnapshot($sourceKey);
    }
    return $snapshots;
}

/**
 * Client IP for first-party rate limiting. Uses REMOTE_ADDR only (no
 * X-Forwarded-For trust) so spoofed headers cannot bypass limits.
 */
function muginClientIpAddress(): string
{
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    return $ip !== '' ? $ip : 'unknown';
}

/**
 * Ceiling for first-party LLM proxy bodies. Widget summaries send the prompt
 * plus selected abstracts and stay under this. Empty Origin is unchanged.
 */
function muginOpenAiProxyMaxBodyBytes(): int
{
    if (defined('MUGIN_OPENAI_PROXY_MAX_BODY_BYTES')) {
        $configured = (int) MUGIN_OPENAI_PROXY_MAX_BODY_BYTES;
        if ($configured > 0) {
            return $configured;
        }
    }
    return 32 * 1024 * 1024;
}

function muginRequestBodyExceedsLimit(int $contentLength, int $maxBytes): bool
{
    return $contentLength > $maxBytes;
}

/**
 * Read php://input, stopping once the body is larger than $maxBytes.
 * Bodies at or under the limit are returned whole, as file_get_contents did.
 */
function muginReadBoundedRequestBody(int $maxBytes): string
{
    $maxBytes = max(1, $maxBytes);
    $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
    if (muginRequestBodyExceedsLimit($contentLength, $maxBytes)) {
        http_response_code(413);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Request body too large'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $handle = fopen('php://input', 'rb');
    if ($handle === false) {
        return '';
    }
    $body = stream_get_contents($handle, $maxBytes + 1);
    fclose($handle);
    if (!is_string($body)) {
        return '';
    }
    if (strlen($body) > $maxBytes) {
        http_response_code(413);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Request body too large'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    return $body;
}

/**
 * @return array{limit: int, remaining: int|null, resetAt: string, resetInSeconds: int|null, status: int, isLimited: bool}
 */
function muginConsumeIpRateLimit(string $routeClass, int $limitPerMinute): array
{
    require_once __DIR__ . '/file-cache.php';
    $limit = max(1, $limitPerMinute);
    $runtimeDir = muginEnsureDataSubdir('runtime');
    $safeClass = preg_replace('/[^a-z0-9_-]+/i', '_', trim($routeClass));
    if (!is_string($safeClass) || $safeClass === '') {
        $safeClass = 'default';
    }
    $safeIp = preg_replace('/[^a-z0-9\.:_-]+/i', '_', muginClientIpAddress());
    if (!is_string($safeIp) || $safeIp === '') {
        $safeIp = 'unknown';
    }
    $path = $runtimeDir . DIRECTORY_SEPARATOR . 'mugin-ip-rate-limit-' . $safeClass . '-' . $safeIp . '.json';
    $fp = @fopen($path, 'c+');
    if ($fp === false) {
        throw new RuntimeException('Rate limit store unavailable. Please try again shortly.', 503);
    }

    $now = time();
    $windowStart = $now;
    $count = 0;
    $limited = false;

    try {
        if (!flock($fp, LOCK_EX)) {
            throw new RuntimeException('Rate limit store unavailable. Please try again shortly.', 503);
        }
        rewind($fp);
        $raw = stream_get_contents($fp);
        $state = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : [];
        if (is_array($state)) {
            $windowStart = (int) ($state['windowStart'] ?? $now);
            $count = (int) ($state['count'] ?? 0);
        }
        if ($windowStart <= 0 || ($now - $windowStart) >= 60) {
            $windowStart = $now;
            $count = 0;
        }
        if ($count >= $limit) {
            $limited = true;
        } else {
            $count++;
        }
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode([
            'windowStart' => $windowStart,
            'count' => $count,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fp);
        flock($fp, LOCK_UN);
    } finally {
        if (is_resource($fp)) {
            fclose($fp);
        }
    }

    muginMaybeSweepIpRateLimitFiles($runtimeDir);

    $resetAt = $windowStart + 60;
    return [
        'limit' => $limit,
        'remaining' => max(0, $limit - $count),
        'resetAt' => gmdate('c', $resetAt),
        'resetInSeconds' => max(0, $resetAt - $now),
        'status' => $limited ? 429 : 200,
        'isLimited' => $limited,
    ];
}

/**
 * Enforce configured first-party IP rate limit for a route class.
 * Exits with 429/503 JSON on limit or store failure.
 */
function muginEnforceFirstPartyIpRateLimit(string $routeClass): void
{
    $defaults = [
        'unifiedSearch' => 30,
        'openaiProxy' => 60,
        'resourceCheck' => 60,
    ];
    $limits = $defaults;
    if (defined('MUGIN_FIRST_PARTY_IP_RATE_LIMITS') && is_array(MUGIN_FIRST_PARTY_IP_RATE_LIMITS)) {
        foreach (MUGIN_FIRST_PARTY_IP_RATE_LIMITS as $key => $value) {
            $limits[(string) $key] = (int) $value;
        }
    }
    $limit = (int) ($limits[$routeClass] ?? 0);
    if ($limit <= 0) {
        return;
    }
    try {
        $result = muginConsumeIpRateLimit($routeClass, $limit);
    } catch (RuntimeException $exception) {
        $status = $exception->getCode() === 503 ? 503 : 500;
        http_response_code($status);
        header('Content-Type: application/json');
        if ($status === 503) {
            header('Retry-After: 60');
        }
        echo json_encode(['error' => $exception->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (($result['isLimited'] ?? false) === true) {
        $retryAfter = max(1, (int) ($result['resetInSeconds'] ?? 60));
        http_response_code(429);
        header('Content-Type: application/json');
        header('Retry-After: ' . (string) $retryAfter);
        echo json_encode([
            'error' => 'Rate limit exceeded',
            'rateLimit' => $result,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/**
 * Allowlisted models for the active LLM provider. Unknown models map to default.
 * Returns the exact allowlisted id (Requesty may be openai-responses/…@region).
 * Loose matching accepts short ids vs prefixed/regional variants.
 */
function muginMatchAllowedLlmModel(string $candidate): string
{
    $allowed = muginGetLlmAllowedModels();
    $candidate = trim($candidate);
    if ($candidate === '' || $allowed === []) {
        return '';
    }
    if (in_array($candidate, $allowed, true)) {
        return $candidate;
    }
    $identity = muginNormalizeLlmModelIdentity($candidate);
    if ($identity === '') {
        return '';
    }
    foreach ($allowed as $entry) {
        if (muginNormalizeLlmModelIdentity($entry) === $identity) {
            return $entry;
        }
    }
    return '';
}

function muginResolveAllowedOpenAiModel($requestedModel, string $defaultModel = ''): string
{
    $allowed = muginGetLlmAllowedModels();
    if ($allowed === []) {
        return '';
    }

    $resolved = muginMatchAllowedLlmModel((string) $requestedModel);
    if ($resolved !== '') {
        return $resolved;
    }
    $resolved = muginMatchAllowedLlmModel($defaultModel);
    if ($resolved !== '') {
        return $resolved;
    }
    return $allowed[0];
}

function muginClampOpenAiMaxOutputTokens($value, int $default = 2048, int $max = 4096): int
{
    $tokens = (int) $value;
    if ($tokens <= 0) {
        return max(1, $default);
    }
    return min(max(1, $tokens), max(1, $max));
}

function muginClampOpenAiReasoningEffort($value, string $default = 'none'): string
{
    $effort = strtolower(trim((string) $value));
    if (in_array($effort, ['minimal', 'none', 'low', 'medium', 'high', 'xhigh'], true)) {
        return $effort;
    }
    return $default;
}

/**
 * Responses reasoning object. summary is what Requesty stores on the
 * type=reasoning output item (auto|concise|detailed). Effort alone does not.
 *
 * @param mixed $summary
 * @return array{effort:string,summary?:string}
 */
function muginResponsesReasoningFromSettings(string $effort, $summary = null): array
{
    $reasoning = ['effort' => $effort];
    $clamped = muginClampOpenAiReasoningSummary($summary);
    if ($clamped !== null) {
        $reasoning['summary'] = $clamped;
    }
    return $reasoning;
}

function muginClampOpenAiReasoningSummary($value, ?string $default = null): ?string
{
    $summary = strtolower(trim((string) $value));
    if (in_array($summary, ['auto', 'concise', 'detailed'], true)) {
        return $summary;
    }
    if ($default === null) {
        return null;
    }
    $fallback = strtolower(trim($default));
    return in_array($fallback, ['auto', 'concise', 'detailed'], true) ? $fallback : null;
}

/**
 * Echo LLM stream text to the client, splitting upstream batches so the UI can
 * paint more smoothly (Claude/Requesty often deliver medium/large deltas).
 */
function muginEchoLlmStreamText(string $content, int $chunkBytes = 24): void
{
    if ($content === '') {
        return;
    }
    $len = strlen($content);
    $chunkBytes = max(8, $chunkBytes);
    if ($len <= $chunkBytes) {
        echo $content;
        @ob_flush();
        @flush();
        return;
    }
    for ($offset = 0; $offset < $len; ) {
        $size = min($chunkBytes, $len - $offset);
        // Avoid splitting UTF-8 multibyte sequences.
        while (
            $size > 0
            && $offset + $size < $len
            && (ord($content[$offset + $size]) & 0xC0) === 0x80
        ) {
            $size--;
        }
        if ($size <= 0) {
            $size = min($chunkBytes, $len - $offset);
        }
        echo substr($content, $offset, $size);
        @ob_flush();
        @flush();
        $offset += $size;
        // Pace batched upstream chunks so the browser can paint between flushes.
        if ($offset < $len) {
            usleep(16000);
        }
    }
}

/**
 * Merge optional ResponsesRequest fields from a prompt onto an API payload.
 * Field names follow backend/docs/external-apis/requesty-openapi.json.
 *
 * @param array<string,mixed> $request
 * @param array<string,mixed> $prompt
 * @return array<string,mixed>
 */
function muginEnrichResponsesRequestFromPrompt(array $request, array $prompt): array
{
    if (isset($prompt['reasoning']) && is_array($prompt['reasoning'])) {
        $reasoning = isset($request['reasoning']) && is_array($request['reasoning'])
            ? $request['reasoning']
            : [];
        if (array_key_exists('effort', $prompt['reasoning'])) {
            $reasoning['effort'] = muginClampOpenAiReasoningEffort(
                $prompt['reasoning']['effort'] ?? null,
                (string) ($reasoning['effort'] ?? 'none')
            );
        }
        $summary = muginClampOpenAiReasoningSummary($prompt['reasoning']['summary'] ?? null);
        if ($summary !== null) {
            $reasoning['summary'] = $summary;
        }
        if ($reasoning !== []) {
            $request['reasoning'] = $reasoning;
        }
    }

    if (isset($prompt['text']) && is_array($prompt['text'])) {
        $text = isset($request['text']) && is_array($request['text']) ? $request['text'] : [];
        if (isset($prompt['text']['verbosity'])) {
            $verbosity = strtolower(trim((string) $prompt['text']['verbosity']));
            if (in_array($verbosity, ['low', 'medium', 'high'], true)) {
                $text['verbosity'] = $verbosity;
            }
        }
        if (isset($prompt['text']['format']) && is_array($prompt['text']['format'])) {
            $text['format'] = $prompt['text']['format'];
        }
        if ($text !== []) {
            $request['text'] = $text;
        }
    }

    if (isset($prompt['max_output_tokens']) && $prompt['max_output_tokens'] !== null && $prompt['max_output_tokens'] !== '') {
        $request['max_output_tokens'] = muginClampOpenAiMaxOutputTokens($prompt['max_output_tokens']);
    } elseif (isset($prompt['max_tokens']) && $prompt['max_tokens'] !== null && $prompt['max_tokens'] !== '') {
        $request['max_output_tokens'] = muginClampOpenAiMaxOutputTokens($prompt['max_tokens']);
    }

    if (isset($prompt['temperature']) && $prompt['temperature'] !== null && $prompt['temperature'] !== '') {
        $temperature = (float) $prompt['temperature'];
        if ($temperature >= 0.0 && $temperature <= 2.0) {
            $request['temperature'] = $temperature;
        }
    }
    if (isset($prompt['top_p']) && $prompt['top_p'] !== null && $prompt['top_p'] !== '') {
        $topP = (float) $prompt['top_p'];
        if ($topP >= 0.0 && $topP <= 1.0) {
            $request['top_p'] = $topP;
        }
    }
    if (array_key_exists('parallel_tool_calls', $prompt) && $prompt['parallel_tool_calls'] !== null) {
        $request['parallel_tool_calls'] = (bool) $prompt['parallel_tool_calls'];
    }
    if (array_key_exists('store', $prompt) && $prompt['store'] !== null) {
        $request['store'] = (bool) $prompt['store'];
    }
    if (isset($prompt['truncation']) && is_string($prompt['truncation']) && trim($prompt['truncation']) !== '') {
        $request['truncation'] = trim($prompt['truncation']);
    }
    if (isset($prompt['instructions']) && is_string($prompt['instructions']) && trim($prompt['instructions']) !== '') {
        $request['instructions'] = trim($prompt['instructions']);
    }

    return $request;
}

/**
 * Per-task model/reasoning/verbosity for the active LLM provider
 * (MUGIN_LLM_TASK_MODELS[openai|requesty]).
 * Model names come only from config — code defaults never set a product model id.
 * Verbosity is Responses API text.verbosity: low|medium|high.
 *
 * @return array<string,mixed>
 */
function muginGetOpenAiTaskSettings(string $taskKey): array
{
    // Structural defaults only (no model names). Models must be in config.
    $defaults = [
        'summarizeArticle' => [
            'reasoningEffort' => 'none',
            'verbosity' => 'medium',
        ],
        'summarizeAbstract' => [
            'reasoningEffort' => 'none',
            'verbosity' => 'medium',
        ],
        'translate' => [
            'reasoningEffort' => 'none',
            'verbosity' => 'medium',
        ],
        'semanticIntent' => [
            'reasoningEffort' => 'none',
            'verbosity' => 'low',
        ],
        'mesh' => [
            'reasoningEffort' => 'none',
            'verbosity' => 'medium',
        ],
        // Verbosity intentionally omitted: check=low / align=medium in prompt files.
        'searchflow' => [
            'reasoningEffort' => 'none',
        ],
        'finalRerank' => [
            'reasoningEffort' => 'none',
        ],
    ];

    $key = trim($taskKey);
    $base = $defaults[$key] ?? [
        'reasoningEffort' => 'none',
        'verbosity' => 'medium',
    ];
    $raw = [];
    $taskMap = null;
    if (defined('MUGIN_LLM_TASK_MODELS') && is_array(MUGIN_LLM_TASK_MODELS)) {
        $taskMap = MUGIN_LLM_TASK_MODELS;
    } elseif (defined('MUGIN_OPENAI_TASK_MODELS') && is_array(MUGIN_OPENAI_TASK_MODELS)) {
        $taskMap = MUGIN_OPENAI_TASK_MODELS;
    }
    if (is_array($taskMap)) {
        $section = muginGetLlmProviderConfigSection($taskMap);
        $entry = $section[$key] ?? null;
        if (is_array($entry)) {
            $raw = $entry;
        }
    }

    $model = trim((string) ($raw['model'] ?? ''));
    $effortDefault = (string) ($base['reasoningEffort'] ?? 'none');
    $effort = muginClampOpenAiReasoningEffort(
        $raw['reasoningEffort'] ?? $effortDefault,
        $effortDefault
    );

    $out = [
        'model' => muginResolveAllowedOpenAiModel($model, ''),
        'reasoningEffort' => $effort,
    ];
    $fallbackRaw = trim((string) ($raw['fallbackModel'] ?? ''));
    if ($fallbackRaw !== '') {
        $fallbackModel = muginMatchAllowedLlmModel($fallbackRaw);
        if ($fallbackModel !== '' && $fallbackModel !== $out['model']) {
            $out['fallbackModel'] = $fallbackModel;
        }
    }

    $hasVerbosity = array_key_exists('verbosity', $raw)
        || array_key_exists('verbosity', $base);
    if ($hasVerbosity) {
        $verbosity = strtolower(trim((string) ($raw['verbosity'] ?? $base['verbosity'] ?? 'medium')));
        if (!in_array($verbosity, ['low', 'medium', 'high'], true)) {
            $verbosity = 'medium';
        }
        $out['verbosity'] = $verbosity;
    }

    if (array_key_exists('reasoningSummary', $raw) && $raw['reasoningSummary'] !== null && $raw['reasoningSummary'] !== '') {
        $summary = muginClampOpenAiReasoningSummary($raw['reasoningSummary']);
        if ($summary !== null) {
            $out['reasoningSummary'] = $summary;
        }
    }
    if (array_key_exists('maxOutputTokens', $raw) && $raw['maxOutputTokens'] !== null && $raw['maxOutputTokens'] !== '') {
        $out['maxOutputTokens'] = muginClampOpenAiMaxOutputTokens($raw['maxOutputTokens']);
    }
    if (array_key_exists('temperature', $raw) && $raw['temperature'] !== null && $raw['temperature'] !== '') {
        $temperature = (float) $raw['temperature'];
        if ($temperature >= 0.0 && $temperature <= 2.0) {
            $out['temperature'] = $temperature;
        }
    }
    if (array_key_exists('topP', $raw) && $raw['topP'] !== null && $raw['topP'] !== '') {
        $topP = (float) $raw['topP'];
        if ($topP >= 0.0 && $topP <= 1.0) {
            $out['topP'] = $topP;
        }
    }
    if (array_key_exists('parallelToolCalls', $raw) && $raw['parallelToolCalls'] !== null) {
        $out['parallelToolCalls'] = (bool) $raw['parallelToolCalls'];
    }
    if (array_key_exists('store', $raw) && $raw['store'] !== null) {
        $out['store'] = (bool) $raw['store'];
    }
    if (array_key_exists('truncation', $raw) && is_string($raw['truncation']) && trim($raw['truncation']) !== '') {
        $out['truncation'] = trim($raw['truncation']);
    }
    if (array_key_exists('instructions', $raw) && is_string($raw['instructions']) && trim($raw['instructions']) !== '') {
        $out['instructions'] = trim($raw['instructions']);
    }

    return $out;
}

/**
 * Frontend-safe subset of active-provider MUGIN_LLM_TASK_MODELS (no secrets).
 *
 * @return array<string,array<string,mixed>>
 */
function muginGetOpenAiTaskModelsForFrontend(): array
{
    $keys = [
        'summarizeArticle',
        'summarizeAbstract',
        'translate',
        'semanticIntent',
        'mesh',
        'searchflow',
        'finalRerank',
    ];
    $out = [];
    foreach ($keys as $key) {
        $settings = muginGetOpenAiTaskSettings($key);
        $entry = [
            'model' => (string) ($settings['model'] ?? ''),
            'reasoningEffort' => (string) ($settings['reasoningEffort'] ?? 'none'),
        ];
        if (trim((string) ($settings['fallbackModel'] ?? '')) !== '') {
            $entry['fallbackModel'] = (string) $settings['fallbackModel'];
        }
        foreach ([
            'verbosity',
            'reasoningSummary',
            'maxOutputTokens',
            'temperature',
            'topP',
            'parallelToolCalls',
            'store',
            'truncation',
            'instructions',
        ] as $optionalKey) {
            if (array_key_exists($optionalKey, $settings)) {
                $entry[$optionalKey] = $settings[$optionalKey];
            }
        }
        $out[$key] = $entry;
    }
    return $out;
}

/**
 * English system prompt for the final-rerank relevance score.
 * One text for the public API and the widget endpoint.
 *
 * @return array<int,string>
 */
function muginFinalRerankSystemPromptLines(): array
{
    return [
        'You score already validated scholarly search candidates.',
        'Score each candidate on its own. Return a relevance integer from 0 to 9 for every provided id.',
        'The id and the position in the list are labels, not a relevance ranking.',
        'Score only how directly the candidate answers userQuestion, using title, abstract, and topics together.',
        'retrievalQuery is only the string the databases were searched with. Use it to see why a candidate was retrieved. Do not treat its keywords as extra topics the user asked for.',
        'Do not score journal prestige, citation counts, publication type, or recency. Publication type and study design matter only when they change whether the paper answers userQuestion.',
        'When selectedLimits are present, they are part of the question. If a candidate clearly falls outside one of them, it does not directly answer the question and must not score above 3, "same subject, but a different question". If the candidate does not say whether it meets a limit, do not lower it. A study type the user selected counts as such a limit.',
        'When resultFocus is present, it is part of the question. If a candidate answers the question but clearly falls outside that focus, it must not score above 3, "same subject, but a different question". If the candidate does not say what the focus asks about, do not lower it.',
        'When topics are provided, use them as additive topical evidence together with title and abstract.',
        'Missing topics must not lower a candidate. Do not prefer a candidate merely because it has MeSH or a PMID.',
        'OpenAlex and Semantic Scholar topics are valid substitutes when MeSH is absent.',
        'A missing abstract cannot score above 6.',
        'Use these anchors: ' . implode('. ', array_map(
            static function (int $index, string $label): string {
                return $index . ' = ' . $label;
            },
            array_keys(muginFinalRerankDecisionCriteria()),
            muginFinalRerankDecisionCriteria()
        )) . '.',
    ];
}

function muginFinalRerankTaskLine(): string
{
    return 'Score how directly each candidate answers userQuestion. Return every id once with an integer relevance from 0 to 9.';
}

function muginFinalRerankMinScoreGap(): int
{
    return 2;
}

function muginFinalRerankMissingAbstractCap(): int
{
    return 6;
}

/**
 * Strict score schema. minimum/maximum are omitted so a provider that rejects
 * those keywords still accepts the call. PHP enforces 0-9.
 *
 * @return array<string,mixed>
 */
function muginFinalRerankScoreSchema(int $candidateCount): array
{
    $candidateCount = max(0, $candidateCount);
    return [
        'type' => 'object',
        'additionalProperties' => false,
        'required' => ['scores'],
        'properties' => [
            'scores' => [
                'type' => 'array',
                'minItems' => $candidateCount,
                'maxItems' => $candidateCount,
                'items' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['id', 'relevance'],
                    'properties' => [
                        'id' => ['type' => 'string'],
                        'relevance' => ['type' => 'integer'],
                    ],
                ],
            ],
        ],
    ];
}

/**
 * Model ids are strings. A JSON integer id is normalized to that string.
 */
function muginFinalRerankNormalizeScoreId($value): string
{
    if (is_int($value)) {
        return (string) $value;
    }
    if (is_float($value) && is_finite($value) && floor($value) === $value) {
        return (string) (int) $value;
    }
    if (is_string($value)) {
        return trim($value);
    }
    return '';
}

/**
 * Whole numbers 0-9. 0 is a valid score. null means reject the whole set.
 */
function muginFinalRerankParseRelevance($value): ?int
{
    if (is_bool($value) || $value === null) {
        return null;
    }
    if (is_int($value)) {
        return ($value >= 0 && $value <= 9) ? $value : null;
    }
    if (is_float($value)) {
        if (!is_finite($value) || floor($value) !== $value) {
            return null;
        }
        $asInt = (int) $value;
        return ($asInt >= 0 && $asInt <= 9) ? $asInt : null;
    }
    if (!is_string($value)) {
        return null;
    }
    $trimmed = trim($value);
    if ($trimmed === '') {
        return null;
    }
    if (preg_match('/^[+-]?\d+$/', $trimmed) === 1) {
        $asInt = (int) $trimmed;
        return ($asInt >= 0 && $asInt <= 9) ? $asInt : null;
    }
    if (preg_match('/^[+-]?\d+\.0+$/', $trimmed) === 1) {
        $asInt = (int) $trimmed;
        return ($asInt >= 0 && $asInt <= 9) ? $asInt : null;
    }
    return null;
}

/**
 * @return array{relevance:int,relevanceRaw:?int}
 */
function muginFinalRerankCapRelevance(int $relevance, bool $hasAbstract): array
{
    $cap = muginFinalRerankMissingAbstractCap();
    if (!$hasAbstract && $relevance > $cap) {
        return ['relevance' => $cap, 'relevanceRaw' => $relevance];
    }
    return ['relevance' => $relevance, 'relevanceRaw' => null];
}

/**
 * Lookup is by id. The order of the scores array is ignored.
 * A failure rejects the whole set; rawById is empty.
 *
 * @param mixed $scores
 * @param array<int,string> $expectedIds
 * @return array{ok:bool,reason:string,rawById:array<string,int>}
 */
function muginFinalRerankValidateRawScores($scores, array $expectedIds): array
{
    $fail = static function (string $reason): array {
        return ['ok' => false, 'reason' => $reason, 'rawById' => []];
    };
    if (!is_array($scores)) {
        return $fail('scores_invalid');
    }
    $expectedLookup = array_fill_keys($expectedIds, true);
    $rawById = [];
    foreach ($scores as $entry) {
        if (!is_array($entry) || !array_key_exists('relevance', $entry)) {
            return $fail('scores_invalid');
        }
        $id = muginFinalRerankNormalizeScoreId($entry['id'] ?? null);
        if ($id === '' || !isset($expectedLookup[$id])) {
            return $fail('scores_unknown_id');
        }
        if (array_key_exists($id, $rawById)) {
            return $fail('scores_duplicate_id');
        }
        $relevance = muginFinalRerankParseRelevance($entry['relevance']);
        if ($relevance === null) {
            return $fail('scores_relevance_out_of_range');
        }
        $rawById[$id] = $relevance;
    }
    if (count($rawById) !== count($expectedIds)) {
        return $fail('scores_count_mismatch');
    }
    return ['ok' => true, 'reason' => '', 'rawById' => $rawById];
}

/**
 * Cached raw scores are a map of id => relevance. null means the cache entry
 * does not match the current ids and the model must be called.
 *
 * @param array<mixed,mixed> $rawById
 * @param array<int,string> $expectedIds
 * @return array<string,int>|null
 */
function muginFinalRerankNormalizeRawScoreMap(array $rawById, array $expectedIds): ?array
{
    $normalized = [];
    foreach ($rawById as $id => $relevance) {
        $normalizedId = muginFinalRerankNormalizeScoreId($id);
        $parsed = muginFinalRerankParseRelevance($relevance);
        if ($normalizedId === '' || $parsed === null || array_key_exists($normalizedId, $normalized)) {
            return null;
        }
        $normalized[$normalizedId] = $parsed;
    }
    if (count($normalized) !== count($expectedIds)) {
        return null;
    }
    foreach ($expectedIds as $expectedId) {
        if (!array_key_exists($expectedId, $normalized)) {
            return null;
        }
    }
    return $normalized;
}

/**
 * Best-match order: highest returned score first. Ties keep the retrieval order.
 * Unscored ids follow the scored ones. Retracted ids follow every other id.
 *
 * @param array<int,string> $idsInOrder
 * @param array<string,float|int> $scoreById
 * @param array<string,bool> $retractedById
 * @return array<int,string>
 */
function muginFinalRerankOrderByDecisionScore(
    array $idsInOrder,
    array $scoreById,
    array $retractedById = []
): array {
    $rows = [];
    foreach (array_values($idsInOrder) as $index => $id) {
        $hasScore = array_key_exists($id, $scoreById);
        $rows[] = [
            'id' => (string) $id,
            'index' => $index,
            'retracted' => !empty($retractedById[$id]),
            'hasScore' => $hasScore,
            'score' => $hasScore ? (float) $scoreById[$id] : 0.0,
        ];
    }
    usort($rows, static function (array $left, array $right): int {
        if ($left['retracted'] !== $right['retracted']) {
            return $left['retracted'] <=> $right['retracted'];
        }
        if ($left['hasScore'] !== $right['hasScore']) {
            return $right['hasScore'] <=> $left['hasScore'];
        }
        if ($left['hasScore'] && $left['score'] !== $right['score']) {
            return $right['score'] <=> $left['score'];
        }
        return $left['index'] <=> $right['index'];
    });
    $ordered = [];
    foreach ($rows as $row) {
        $ordered[] = $row['id'];
    }
    return $ordered;
}

/**
 * Best match shows the returned 0-9 score on the same curve as relevance.
 * A strong answer of 7.5 is 90%. Higher scores approach 100. The value is
 * the model's exact score, such as 5.31, not the rounded step.
 */
function muginFinalRerankDecisionScorePercent(float $score): int
{
    if ($score <= 0) {
        return 0;
    }
    $score = min($score, 9.0);
    $pivot = 7.5 * 0.10 / 0.90;
    return (int) round(100 * $score / ($score + $pivot));
}

/**
 * Empty abstracts stay at the same cap as the rounded score.
 */
function muginFinalRerankBestMatchDisplayScore(float $score, bool $hasAbstract): float
{
    $score = max(0.0, min(9.0, $score));
    $cap = (float) muginFinalRerankMissingAbstractCap();
    if (!$hasAbstract && $score > $cap) {
        return $cap;
    }
    return $score;
}

/**
 * Bubble an id upward only while its capped score leads the neighbor by at
 * least $minGap and the moving id is not retracted. A gap of 0 or 1 stays put.
 * Pinned ids stay where they are and cannot be passed. Scored ids reorder
 * only inside the gaps between pinned ids. Promoted ids move to the front of
 * their gap, highest score first, with the previous order breaking ties.
 *
 * @param array<int,string> $idsInOrder
 * @param array<string,int> $cappedById
 * @param array<string,bool> $retractedById
 * @param array<string,bool> $pinnedById
 * @param array<string,bool> $promotedById
 * @return array<int,string>
 */
function muginFinalRerankOrderByRelevanceMargin(
    array $idsInOrder,
    array $cappedById,
    array $retractedById,
    int $minGap = 2,
    array $pinnedById = [],
    array $promotedById = []
): array {
    $ordered = [];
    $segment = [];
    $flush = static function () use (&$segment, &$ordered, $cappedById, $retractedById, $minGap, $promotedById): void {
        if ($segment === []) {
            return;
        }
        $ordered = array_merge(
            $ordered,
            muginFinalRerankOrderScoreSegment($segment, $cappedById, $retractedById, $minGap, $promotedById)
        );
        $segment = [];
    };
    foreach (array_values($idsInOrder) as $id) {
        if (!empty($pinnedById[$id])) {
            $flush();
            $ordered[] = $id;
            continue;
        }
        $segment[] = $id;
    }
    $flush();
    return $ordered;
}

/**
 * @param array<int,string> $idsInOrder
 * @param array<string,int> $cappedById
 * @param array<string,bool> $retractedById
 * @param array<string,bool> $promotedById
 * @return array<int,string>
 */
function muginFinalRerankOrderScoreSegment(
    array $idsInOrder,
    array $cappedById,
    array $retractedById,
    int $minGap,
    array $promotedById = []
): array {
    $promoted = [];
    $rest = [];
    foreach (array_values($idsInOrder) as $id) {
        if (!empty($promotedById[$id]) && empty($retractedById[$id]) && array_key_exists($id, $cappedById)) {
            $promoted[] = $id;
            continue;
        }
        $rest[] = $id;
    }
    $promotedRows = [];
    foreach ($promoted as $index => $id) {
        $promotedRows[] = ['id' => $id, 'index' => $index, 'score' => $cappedById[$id]];
    }
    usort($promotedRows, static function (array $left, array $right): int {
        if ($left['score'] !== $right['score']) {
            return $right['score'] <=> $left['score'];
        }
        return $left['index'] <=> $right['index'];
    });
    $promotedIds = [];
    foreach ($promotedRows as $row) {
        $promotedIds[] = $row['id'];
    }
    $ordered = array_values($rest);
    $count = count($ordered);
    for ($i = 1; $i < $count; $i++) {
        $j = $i;
        while (
            $j > 0
            && empty($retractedById[$ordered[$j]])
            && array_key_exists($ordered[$j], $cappedById)
            && array_key_exists($ordered[$j - 1], $cappedById)
            && $cappedById[$ordered[$j]] >= $cappedById[$ordered[$j - 1]] + $minGap
        ) {
            $swap = $ordered[$j - 1];
            $ordered[$j - 1] = $ordered[$j];
            $ordered[$j] = $swap;
            $j--;
        }
    }
    return array_merge($promotedIds, $ordered);
}

/**
 * A decisions article is promoted when both the capped score and the model
 * confidence clear the configured bars. Chat scores have no confidence.
 *
 * @param array<string,int> $cappedById
 * @param array<string,mixed> $confidenceById
 * @param array<string,bool> $retractedById
 * @return array<string,bool>
 */
function muginFinalRerankPromotedIdMap(
    array $cappedById,
    array $confidenceById,
    float $minConfidence,
    int $cutoffScore,
    array $retractedById = []
): array {
    $promoted = [];
    foreach ($cappedById as $id => $score) {
        if (!empty($retractedById[$id]) || !array_key_exists($id, $confidenceById)) {
            continue;
        }
        $confidence = $confidenceById[$id];
        if (is_bool($confidence) || !is_numeric($confidence)) {
            continue;
        }
        if ((float) $confidence >= $minConfidence && (int) $score >= $cutoffScore) {
            $promoted[(string) $id] = true;
        }
    }
    return $promoted;
}

function muginFinalRerankModelUsesDecisions(string $model): bool
{
    return strpos(strtolower(trim($model)), 'decisions') !== false;
}

/**
 * Ten English labels, lowest first. The answer index is the 0-9 score.
 * Decision models reject more than 10 levels.
 *
 * @return array<int,string>
 */
function muginFinalRerankDecisionCriteria(): array
{
    return [
        'different subject',
        'shares a word with the question but answers something else',
        'names the subject, but not the question',
        'same subject, but a different question',
        'raises the user\'s question, but does not answer it',
        'same question, answered only indirectly',
        'same question, answered only in part',
        'answers the question',
        'answers the question, including the specific point the user asked about',
        'directly answers every part of the question',
    ];
}

/**
 * @param array<int,mixed> $selectedLimits
 * @return array<int,string>
 */
function muginFinalRerankNormalizeConstraintLabels(array $selectedLimits): array
{
    $labels = [];
    $seen = [];
    foreach ($selectedLimits as $label) {
        if (!is_string($label) && !is_numeric($label)) {
            continue;
        }
        $trimmed = trim((string) $label);
        if ($trimmed === '') {
            continue;
        }
        $key = strtolower($trimmed);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $labels[] = $trimmed;
    }
    return $labels;
}

function muginFinalRerankFocusConstrainsScore(string $focusId): bool
{
    return in_array($focusId, ['highest-evidence', 'clinical-practice'], true);
}

/**
 * @param array<int,mixed> $selectedLimits
 */
function muginFinalRerankDecisionInstructions(
    string $userQuestion,
    string $retrievalQuery,
    array $selectedLimits = [],
    string $focusId = '',
    string $focusDescription = ''
): string
{
    $lines = [
        'How directly does this article answer the user question?',
        'User question: ' . $userQuestion,
    ];
    $retrievalQuery = trim($retrievalQuery);
    if ($retrievalQuery !== '') {
        $lines[] = 'The databases were searched with this retrieval query. Use it only to see why the article was retrieved. Do not treat its keywords as extra topics the user asked for: ' . $retrievalQuery;
    }
    $constraints = muginFinalRerankNormalizeConstraintLabels($selectedLimits);
    if ($constraints !== []) {
        $lines[] = 'The user also set these search constraints. They are part of the question: ' . implode('; ', $constraints) . '.';
        $lines[] = 'If the article clearly falls outside one of them, it does not directly answer the question. Score it no higher than: same subject, but a different question.';
        $lines[] = 'If the article does not say whether it meets a constraint, do not lower it.';
        $lines[] = 'A study type the user selected is one of these constraints.';
    }
    $focusId = trim($focusId);
    $focusDescription = trim($focusDescription);
    if (muginFinalRerankFocusConstrainsScore($focusId)) {
        $focusLine = 'The user chose this result focus. It is part of the question';
        if ($focusDescription !== '') {
            $focusLine .= ': ' . $focusDescription;
        }
        $lines[] = $focusLine . '.';
        $lines[] = 'If the article answers the free-text question but clearly falls outside that focus, it does not directly answer the question. Score it no higher than: same subject, but a different question.';
        $lines[] = 'If the article does not say what the focus asks about, do not lower it.';
    }
    $lines[] = 'Score this article alone. Read the title, abstract, topics, and any bibliographic lines together. Bibliographic lines may name the source, date, volume, issue, pages, and publication type. Do not score journal prestige, citation counts, or recency. Publication type, issue, and pages matter only when they change whether the article answers the user question.';
    $lines[] = 'Missing topics must not lower the article.';
    return implode("\n", $lines);
}

/**
 * Bibliographic lines for the decisions article text. Empty fields are omitted.
 *
 * @param array<string,mixed> $bibliography
 * @return array<int,string>
 */
function muginFinalRerankBibliographyLines(array $bibliography): array
{
    $lines = [];
    $append = static function (string $label, $value) use (&$lines): void {
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $entry) {
                $text = trim((string) $entry);
                if ($text !== '') {
                    $parts[] = $text;
                }
            }
            $value = implode(', ', $parts);
        }
        $text = trim((string) $value);
        if ($text !== '') {
            $lines[] = $label . ': ' . $text;
        }
    };
    $append('Source', $bibliography['source'] ?? '');
    $append('Date', $bibliography['date'] ?? '');
    $append('Volume', $bibliography['volume'] ?? '');
    $append('Issue', $bibliography['issue'] ?? '');
    $append('Pages', $bibliography['pages'] ?? '');
    $append('Publication type', $bibliography['publicationTypes'] ?? ($bibliography['publicationType'] ?? ''));
    return $lines;
}

/**
 * @param array<string,mixed> $entry
 * @return array<string,mixed>
 */
function muginFinalRerankBibliographyFromEntry(array $entry): array
{
    $journal = isset($entry['journal']) && is_array($entry['journal']) ? $entry['journal'] : [];
    $types = $entry['publicationTypes'] ?? ($entry['pubTypes'] ?? ($entry['pubtype'] ?? ($entry['pubType'] ?? [])));
    if (!is_array($types)) {
        $types = [$types];
    }
    return [
        'source' => trim((string) ($journal['name'] ?? ($entry['sourceLabel'] ?? ($entry['fulljournalname'] ?? '')))),
        'date' => trim((string) ($entry['publicationDate'] ?? ($entry['pubDate'] ?? ($entry['year'] ?? '')))),
        'volume' => trim((string) ($journal['volume'] ?? ($entry['volume'] ?? ''))),
        'issue' => trim((string) ($journal['issue'] ?? ($entry['issue'] ?? ''))),
        'pages' => trim((string) ($journal['pages'] ?? ($entry['pages'] ?? ''))),
        'publicationTypes' => $types,
    ];
}

function muginFinalRerankArticleInputText(string $title, string $abstract, array $topics = [], array $bibliography = []): string
{
    $lines = ['Title: ' . trim($title)];
    foreach (muginFinalRerankBibliographyLines($bibliography) as $line) {
        $lines[] = $line;
    }
    $abstract = trim($abstract);
    if ($abstract !== '') {
        $lines[] = 'Abstract: ' . $abstract;
    }
    $topicLabels = [];
    foreach ($topics as $topic) {
        if (!is_array($topic)) {
            continue;
        }
        $label = trim((string) ($topic['label'] ?? ''));
        if ($label === '') {
            continue;
        }
        $source = trim((string) ($topic['source'] ?? ''));
        $topicLabels[] = $source !== '' ? $label . ' (' . $source . ')' : $label;
    }
    if ($topicLabels !== []) {
        $lines[] = 'Topics: ' . implode('; ', $topicLabels);
    }
    return implode("\n", $lines);
}

/**
 * @param array<int,mixed> $selectedLimits
 * @return array<string,mixed>
 */
function muginFinalRerankBuildDecisionRequest(
    string $model,
    string $articleText,
    string $userQuestion,
    string $retrievalQuery,
    int $maxOutputTokens,
    array $selectedLimits = [],
    string $focusId = '',
    string $focusDescription = ''
): array {
    return [
        'model' => $model,
        'input' => $articleText,
        'text' => [
            'format' => [
                'type' => 'questions',
                'questions' => [
                    'relevance' => [
                        'type' => 'score',
                        'instructions' => muginFinalRerankDecisionInstructions(
                            $userQuestion,
                            $retrievalQuery,
                            $selectedLimits,
                            $focusId,
                            $focusDescription
                        ),
                        'criteria' => muginFinalRerankDecisionCriteria(),
                    ],
                ],
            ],
        ],
        'max_output_tokens' => max(64, $maxOutputTokens),
    ];
}

/**
 * @return array{score:int,scoreExact:float,confidence:?float}|null
 */
function muginFinalRerankParseDecisionAnswer(string $text): ?array
{
    $parsed = json_decode($text, true);
    if (!is_array($parsed) || !isset($parsed['relevance']) || !is_array($parsed['relevance'])) {
        return null;
    }
    $value = $parsed['relevance']['score'] ?? null;
    if (is_bool($value) || $value === null || $value === '' || !is_numeric($value)) {
        return null;
    }
    $number = (float) $value;
    if (!is_finite($number)) {
        return null;
    }
    $max = count(muginFinalRerankDecisionCriteria()) - 1;
    if ($number < -0.5 || $number > ($max + 0.5)) {
        return null;
    }
    $confidence = null;
    $rawConfidence = $parsed['relevance']['confidence'] ?? null;
    if (!is_bool($rawConfidence) && is_numeric($rawConfidence)) {
        $confidenceNumber = (float) $rawConfidence;
        if (is_finite($confidenceNumber) && $confidenceNumber >= 0.0 && $confidenceNumber <= 1.0) {
            $confidence = $confidenceNumber;
        }
    }
    $exact = max(0.0, min((float) $max, $number));
    return [
        'score' => max(0, min($max, (int) round($exact))),
        'scoreExact' => $exact,
        'confidence' => $confidence,
    ];
}

/**
 * Midpoint 4.5 leaves the existing score unchanged. A measured confidence of 0
 * does not move the article. A missing confidence, as from a chat model, counts
 * as 1 so the score can still boost.
 */
function muginFinalRerankDecisionBoostFactor(float $score, $confidence, float $weight): float
{
    $weight = max(0.0, min(0.95, $weight));
    $score = max(0.0, min(9.0, $score));
    $measured = is_numeric($confidence) && !is_bool($confidence);
    if ($measured && (float) $confidence === 0.0) {
        return 1.0;
    }
    $confidenceValue = $measured ? max(0.0, min(1.0, (float) $confidence)) : 1.0;
    $centered = (($score / 9.0) - 0.5) * 2.0;
    return 1.0 + ($confidenceValue * $weight * $centered);
}

function muginFinalRerankParseDecisionScoreText(string $text): ?int
{
    $answer = muginFinalRerankParseDecisionAnswer($text);
    return $answer === null ? null : $answer['score'];
}

/**
 * @param array<string,mixed> $responsePayload
 */
function muginFinalRerankExtractResponseText(array $responsePayload): string
{
    if (isset($responsePayload['output_text']) && is_string($responsePayload['output_text'])) {
        $direct = trim($responsePayload['output_text']);
        if ($direct !== '') {
            return $direct;
        }
    }
    $parts = [];
    $outputs = isset($responsePayload['output']) && is_array($responsePayload['output'])
        ? $responsePayload['output']
        : [];
    foreach ($outputs as $output) {
        if (!is_array($output)) {
            continue;
        }
        $outputType = strtolower(trim((string) ($output['type'] ?? '')));
        if (in_array($outputType, ['reasoning', 'summary'], true)) {
            continue;
        }
        $contentItems = isset($output['content']) && is_array($output['content']) ? $output['content'] : [];
        foreach ($contentItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $itemType = strtolower(trim((string) ($item['type'] ?? '')));
            if (in_array($itemType, ['reasoning', 'summary_text'], true)) {
                continue;
            }
            $text = $item['text'] ?? ($item['content'] ?? '');
            if (is_array($text)) {
                $text = $text['value'] ?? ($text['text'] ?? '');
            }
            if (is_string($text) && trim($text) !== '') {
                $parts[] = trim($text);
            }
        }
    }
    if ($parts !== []) {
        return trim(implode("\n", $parts));
    }
    $choice = $responsePayload['choices'][0]['message']['content'] ?? null;
    return is_string($choice) ? trim($choice) : '';
}
