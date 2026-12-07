<?php
/**
 * Theme configuration endpoint.
 * Exposes frontend-safe CSS variable overrides from backend config.
 */

$configPath = dirname(__DIR__) . '/config/config.php';
if (!file_exists($configPath)) {
    $configPath = dirname(__DIR__) . '/config.php';
}
require_once $configPath;

// CORS headers - check both Origin and Referer for compatibility
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (empty($origin) && !empty($_SERVER['HTTP_REFERER'])) {
    $parsed = parse_url($_SERVER['HTTP_REFERER']);
    $origin = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '');
}
$allowedOrigin = getAllowedOrigin($origin);

if ($allowedOrigin) {
    header('Access-Control-Allow-Origin: ' . $allowedOrigin);
    header('Access-Control-Allow-Credentials: true');
} elseif ($origin !== '') {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Origin is not allowed']);
    exit;
}
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Vary: Origin');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit(0);
}

$domain = muginNormalizeDomainKey((string) ($_GET['domain'] ?? ''));
$globalTheme = defined('MUGIN_THEME_GLOBAL_OVERRIDES') && is_array(MUGIN_THEME_GLOBAL_OVERRIDES)
    ? MUGIN_THEME_GLOBAL_OVERRIDES
    : [];
$themeByDomain = defined('MUGIN_THEME_DOMAIN_OVERRIDES') && is_array(MUGIN_THEME_DOMAIN_OVERRIDES)
    ? MUGIN_THEME_DOMAIN_OVERRIDES
    : [];
$globalClassOverrides = defined('MUGIN_CLASS_OVERRIDES_GLOBAL') && is_array(MUGIN_CLASS_OVERRIDES_GLOBAL)
    ? muginNormalizeClassOverridesMap(MUGIN_CLASS_OVERRIDES_GLOBAL)
    : [];
$unpaywall = [
    'baseUrl' => defined('UNPAYWALL_BASE_URL') ? (string) UNPAYWALL_BASE_URL : '',
    'email' => muginGetUnpaywallEmail($domain),
];
$translationSources = muginGetDomainTranslationSources($domain);
$translationSourcesConfigured = muginHasDomainTranslationSourcesConfig($domain);

$elicitKeyRaw = $_GET['elicitKey'] ?? null;
$elicitKey = is_string($elicitKeyRaw) ? trim($elicitKeyRaw) : '';
$elicitUnlocked = muginIsElicitUnlocked($elicitKey !== '' ? $elicitKey : null);
if (muginIsElicitUnlockConfigured()) {
    // When gating is configured, Elicit availability is controlled entirely by
    // the unlock check: add it when unlocked, remove it otherwise. This ignores
    // the domain's translation_sources for the 'elicit' entry only.
    if (!$translationSourcesConfigured) {
        $translationSources = ['pubmed', 'semanticScholar', 'openAlex'];
        $translationSourcesConfigured = true;
    }
    $translationSources = array_values(
        array_filter($translationSources, static fn($source) => $source !== 'elicit')
    );
    if ($elicitUnlocked) {
        $translationSources[] = 'elicit';
    }
}
$semanticSourceLimits = [
    'semanticScholar' => muginGetSemanticSourceLimit('semanticScholar', 400),
    'openAlex' => muginGetSemanticSourceLimit('openAlex', 100),
    'elicit' => muginGetSemanticSourceLimit('elicit', 100),
    'pubmedBestMatch' => muginGetSemanticSourceLimit('pubmedBestMatch', 400),
    'pubmedBestMatchPubmedOnly' => muginGetSemanticSourceLimit(
        'pubmedBestMatchPubmedOnly',
        muginGetSemanticSourceLimit('pubmedBestMatch', 400)
    ),
    'pubmedBestMatchMultiSource' => muginGetSemanticSourceLimit(
        'pubmedBestMatchMultiSource',
        muginGetSemanticSourceLimit('pubmedBestMatch', 400)
    ),
];
$semanticRescueConfig = defined('MUGIN_SEMANTIC_RESCUE_CONFIG') && is_array(MUGIN_SEMANTIC_RESCUE_CONFIG)
    ? MUGIN_SEMANTIC_RESCUE_CONFIG
    : [];
$semanticLlmRerankConfig = defined('MUGIN_SEMANTIC_LLM_RERANK_CONFIG') && is_array(MUGIN_SEMANTIC_LLM_RERANK_CONFIG)
    ? MUGIN_SEMANTIC_LLM_RERANK_CONFIG
    : [];
// Model + reasoningEffort come from MUGIN_LLM_TASK_MODELS[provider]['finalRerank'] only.
if (function_exists('muginGetOpenAiTaskSettings')) {
    $finalRerankTask = muginGetOpenAiTaskSettings('finalRerank');
    $semanticLlmRerankConfig['model'] = (string) ($finalRerankTask['model'] ?? '');
    $semanticLlmRerankConfig['reasoningEffort'] = (string) ($finalRerankTask['reasoningEffort'] ?? 'none');
}
$finalRerankProvider = strtolower(trim((string) ($semanticLlmRerankConfig['provider'] ?? 'llm')));
$semanticLlmRerankConfig['provider'] = $finalRerankProvider === 'jina' ? 'jina' : 'llm';
if ($semanticLlmRerankConfig['provider'] === 'jina') {
    $jinaRerankConfig = defined('MUGIN_JINA_RERANK_CONFIG') && is_array(MUGIN_JINA_RERANK_CONFIG)
        ? MUGIN_JINA_RERANK_CONFIG
        : [];
    $jinaTopN = is_numeric($jinaRerankConfig['topN'] ?? null) ? (int) $jinaRerankConfig['topN'] : 100;
    $semanticLlmRerankConfig['topN'] = max(2, min(200, $jinaTopN));
    $jinaModel = trim((string) ($jinaRerankConfig['model'] ?? 'jina-reranker-v3.5'));
    if ($jinaModel !== '') {
        $semanticLlmRerankConfig['model'] = $jinaModel;
    }
}
$openAlexBatchLookupConcurrency = defined('MUGIN_OPENALEX_BATCH_LOOKUP_CONCURRENCY')
    ? max(1, min(5, (int) MUGIN_OPENALEX_BATCH_LOOKUP_CONCURRENCY))
    : 2;
$rerankConfig = defined('MUGIN_RERANK_CONFIG') && is_array(MUGIN_RERANK_CONFIG)
    ? MUGIN_RERANK_CONFIG
    : [];
$rerankProfileConfig = defined('MUGIN_RERANK_PROFILE_CONFIG') && is_array(MUGIN_RERANK_PROFILE_CONFIG)
    ? MUGIN_RERANK_PROFILE_CONFIG
    : [];

// Telemetry configuration (frontend-safe subset).
// retentionDays is intentionally excluded — it's a server-side concern only.
$telemetryConfigRaw = defined('MUGIN_TELEMETRY_CONFIG') && is_array(MUGIN_TELEMETRY_CONFIG)
    ? MUGIN_TELEMETRY_CONFIG
    : [];
$telemetryConfig = [
    'enabled' => !empty($telemetryConfigRaw['enabled']),
    'logOverHitThreshold' => isset($telemetryConfigRaw['logOverHitThreshold'])
        ? (int) $telemetryConfigRaw['logOverHitThreshold']
        : 100000,
    'logLowOverlapThreshold' => isset($telemetryConfigRaw['logLowOverlapThreshold'])
        ? (float) $telemetryConfigRaw['logLowOverlapThreshold']
        : 0.10,
    'logLowConfidenceThreshold' => isset($telemetryConfigRaw['logLowConfidenceThreshold'])
        ? (float) $telemetryConfigRaw['logLowConfidenceThreshold']
        : 0.6,
    'sourceProbeRanges' => isset($telemetryConfigRaw['sourceProbeRanges']) && is_array($telemetryConfigRaw['sourceProbeRanges'])
        ? $telemetryConfigRaw['sourceProbeRanges']
        : [],
];

$paraphraseChipConfigRaw = defined('MUGIN_PARAPHRASE_CHIP_CONFIG') && is_array(MUGIN_PARAPHRASE_CHIP_CONFIG)
    ? MUGIN_PARAPHRASE_CHIP_CONFIG
    : [];
$paraphraseChipConfig = [
    'enabled' => !empty($paraphraseChipConfigRaw['enabled']),
    'showSuggestions' => array_key_exists('showSuggestions', $paraphraseChipConfigRaw)
        ? (bool) $paraphraseChipConfigRaw['showSuggestions']
        : true,
    'showEarly' => !empty($paraphraseChipConfigRaw['showEarly']),
    'showPendingLoader' => array_key_exists('showPendingLoader', $paraphraseChipConfigRaw)
        ? (bool) $paraphraseChipConfigRaw['showPendingLoader']
        : true,
    'preflightEnabled' => !empty($paraphraseChipConfigRaw['preflightEnabled']),
    'preflightDebounceMs' => isset($paraphraseChipConfigRaw['preflightDebounceMs'])
        && is_numeric($paraphraseChipConfigRaw['preflightDebounceMs'])
        ? max(200, (int) $paraphraseChipConfigRaw['preflightDebounceMs'])
        : 1000,
    'preflightMinInputLength' => isset($paraphraseChipConfigRaw['preflightMinInputLength'])
        && is_numeric($paraphraseChipConfigRaw['preflightMinInputLength'])
        ? max(4, (int) $paraphraseChipConfigRaw['preflightMinInputLength'])
        : 12,
];

$meshObserveOnly = defined('MUGIN_MESH_VALIDATION_OBSERVE_ONLY')
    ? (bool) MUGIN_MESH_VALIDATION_OBSERVE_ONLY
    : false;

$openAiTaskModels = function_exists('muginGetOpenAiTaskModelsForFrontend')
    ? muginGetOpenAiTaskModelsForFrontend()
    : [];

$domainTheme = [];
if ($domain !== '' && isset($themeByDomain[$domain]) && is_array($themeByDomain[$domain])) {
    $domainTheme = $themeByDomain[$domain];
}
$domainTheme = array_merge($domainTheme, muginGetDomainThemeOverrides($domain));
$domainClassOverrides = muginGetDomainClassOverrides($domain);
if (!empty($globalClassOverrides)) {
    $domainClassOverrides = array_merge($globalClassOverrides, $domainClassOverrides);
}

// Global gate flag: true when MUGIN_ELICIT_UNLOCK is configured and the
// current caller is not unlocked. Used by the frontend to strip 'elicit'
// from availableTranslationSourceKeys regardless of domain config or the
// ?databases URL fallback list (legacy aliases: ?semanticsources / ?translationsources).
$elicitGated = muginIsElicitUnlockConfigured() && !$elicitUnlocked;

$response = [
    'globalTheme' => $globalTheme,
    'themeByDomain' => $themeByDomain,
    'domain' => $domain,
    'domainTheme' => $domainTheme,
    'globalClassOverrides' => $globalClassOverrides,
    'domainClassOverrides' => $domainClassOverrides,
    'unpaywall' => $unpaywall,
    'translationSources' => $translationSources,
    'translationSourcesConfigured' => $translationSourcesConfigured,
    'elicitUnlocked' => $elicitUnlocked,
    'elicitGated' => $elicitGated,
    'semanticSourceLimits' => $semanticSourceLimits,
    'openAlexBatchLookupConcurrency' => $openAlexBatchLookupConcurrency,
    'semanticRescueConfig' => $semanticRescueConfig,
    'semanticLlmRerankConfig' => $semanticLlmRerankConfig,
    'rerankConfig' => $rerankConfig,
    'rerankProfileConfig' => $rerankProfileConfig,
    'telemetryConfig' => $telemetryConfig,
    'paraphraseChipConfig' => $paraphraseChipConfig,
    'meshValidationObserveOnly' => $meshObserveOnly,
    'openAiTaskModels' => $openAiTaskModels,
];

// Opt-in diagnostic for the Elicit unlock feature. Visit:
//   <api>/ThemeConfig.php?domain=<domain>&elicitDiag=1
// to see which client IP and configured IPs the backend sees. This never
// exposes the configured unlock code, only IP/patterns + an elicitUnlocked flag.
if (!empty($_GET['elicitDiag']) && defined('MUGIN_ENABLE_ELICIT_DIAGNOSTICS') && MUGIN_ENABLE_ELICIT_DIAGNOSTICS === true) {
    $configuredIps = [];
    $hasCode = false;
    $trustForwardedFor = false;
    if (defined('MUGIN_ELICIT_UNLOCK') && is_array(MUGIN_ELICIT_UNLOCK)) {
        $cfg = MUGIN_ELICIT_UNLOCK;
        $configuredIps = isset($cfg['ips']) && is_array($cfg['ips']) ? array_values($cfg['ips']) : [];
        $hasCode = !empty(muginGetElicitUnlockCodes());
        $trustForwardedFor = !empty($cfg['trust_forwarded_for']);
    }
    $response['elicitDiag'] = [
        'clientIp' => muginGetClientIp(),
        'remoteAddr' => $_SERVER['REMOTE_ADDR'] ?? '',
        'xForwardedFor' => $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '',
        'trustForwardedFor' => $trustForwardedFor,
        'configuredIps' => $configuredIps,
        'hasConfiguredCode' => $hasCode,
        'codeSent' => $elicitKey !== '',
        'elicitUnlocked' => $elicitUnlocked,
    ];
}

echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
