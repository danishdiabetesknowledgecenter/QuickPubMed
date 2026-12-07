<?php
/**
 * Configuration file for Mugin Scholar backend
 *
 * INSTRUCTIONS:
 * 1. Copy this file and rename to 'config.php'
 * 2. Insert your API keys below
 * 3. Upload config.php to your web server
 *
 * IMPORTANT: config.php should NEVER be committed to git!
 */

// ============ OpenAI Configuration ============
// Optional domain override file:
// data/content/<domain>/domain-config.json -> openai.api_key / openai.org_id / openai.api_url
// Missing values automatically fall back to this backend config.
define('OPENAI_API_KEY', 'sk-INSERT-YOUR-API-KEY-HERE');
define('OPENAI_ORG_ID', '');
// Responses API. Model ids are set in MUGIN_LLM_TASK_MODELS below.
define('OPENAI_API_URL', 'https://api.openai.com/v1/responses');

// ============ LLM Provider Switch (OpenAI ↔ Requesty) ============
// Hard exclusive switch for all Responses LLM calls. No silent fallback:
// when 'requesty', OPENAI_* / domain OpenAI credentials are never used.
// Note: openai-responses/* models still run inference on OpenAI upstream;
// EU router only keeps Requesty's own processing in the EU.
define('MUGIN_LLM_PROVIDER', 'openai'); // openai | requesty
define('REQUESTY_API_KEY', 'REPLACE_ME');
define('REQUESTY_API_URL', 'https://router.eu.requesty.ai/v1/responses');
define('REQUESTY_HTTP_REFERER', 'https://mugin.dk'); // optional analytics
define('REQUESTY_APP_TITLE', 'Mugin Scholar');       // optional -> X-Title

// ============ NLM/PubMed Configuration ============
// Optional domain override file:
// data/content/<domain>/domain-config.json -> nlm.api_key / nlm.email
// Missing values automatically fall back to this backend config.
define('NLM_API_KEY', 'INSERT-YOUR-NLM-API-KEY-HERE');
define('NLM_EMAIL', 'your-email@example.com');
define('NLM_BASE_URL', 'https://eutils.ncbi.nlm.nih.gov/entrez/eutils');

// ============ Semantic Scholar Configuration ============
// Optional but recommended to avoid strict public rate limits.
// Apply for key: https://www.semanticscholar.org/product/api#api-key-form
define('SEMANTIC_SCHOLAR_API_KEY', '');

// ============ OpenAlex Configuration ============
// Optional domain override file:
// data/content/<domain>/domain-config.json -> openalex.api_key / openalex.email
// Missing values automatically fall back to this backend config.
// OpenAlex retired the polite pool in February 2026. mailto is ignored and does
// not raise the quota. The API key is what production requests are billed and
// rate-limited on. Search stays on search.semantic.
// https://help.openalex.org/api/authentication/
define('OPENALEX_API_KEY', '');
define('OPENALEX_EMAIL', '');

// ============ Elicit Configuration ============
// Requires an API key from https://docs.elicit.com/
define('ELICIT_API_KEY', '');

// ============ Elicit Unlock (optional) ============
// If configured, the Elicit source is added to the available semantic sources
// returned by ThemeConfig.php when EITHER of the following is true:
//   - the request's client IP matches one of the listed IPs/CIDR ranges
//   - the frontend sends a matching "elicitKey" query parameter
// When not configured (constant not defined, or both lists empty), Elicit
// availability is controlled solely by the normal domain translation_sources.
// Frontend can deliver the code via:
//   - URL parameter: ?elicitKey=YOUR-SECRET (stored in localStorage afterwards)
//   - A small "Unlock" button in the search UI that prompts for the code
// Set 'trust_forwarded_for' => true only when running behind a trusted proxy
// that correctly sets the X-Forwarded-For header.
define('MUGIN_ELICIT_UNLOCK', [
    'ips' => [
        // '192.168.1.0/24',
        // '127.0.0.1',
    ],
    // 'code' may be either a single string (single shared code) or an array of
    // strings (multiple codes, any of which unlocks Elicit). Empty / whitespace
    // entries are ignored. Examples:
    //   'code' => 'some-long-random-secret',
    //   'code' => ['code-for-site-a', 'code-for-site-b'],
    'code' => '',
    'trust_forwarded_for' => false,
]);
// Keep diagnostics disabled in production. When true,
// ThemeConfig.php?elicitDiag=1 exposes IP/debug metadata for local troubleshooting.
define('MUGIN_ENABLE_ELICIT_DIAGNOSTICS', false);

// ============ Unpaywall Configuration ============
// Optional domain override file:
// data/content/<domain>/domain-config.json -> unpaywall.email
// Missing values automatically fall back to this backend config.
define('UNPAYWALL_BASE_URL', 'https://api.unpaywall.org/v2');
define('UNPAYWALL_EMAIL', 'your-unpaywall-email@example.com');

// ============ NLM Proxy Response Cache ============
// Short-lived cache for stable PubMed summary/fetch proxy responses.
// Set to 0 to disable, or use ['default' => 900, 'esummary' => 900, 'efetch' => 900].
define('MUGIN_NLM_RESPONSE_CACHE_TTL_SECONDS', [
    'esummary' => 900,
    'efetch' => 900,
]);
// Disk cap for data/cache/nlm-response. Entries older than the TTL are removed
// on write; this limits how much fresh PubMed XML can accumulate.
define('MUGIN_NLM_RESPONSE_CACHE_MAX_BYTES', 33554432); // 32 MiB

// ============ OpenAlex Work Lookup Cache ============
// Short-lived cache for DOI/OpenAlex ID metadata lookups.
// Shared by OpenAlexWorkLookup.php and the unified public-search hydration path
// under data/cache/openalex-work (no separate runtime openalex-work cache).
define('MUGIN_OPENALEX_WORK_CACHE_TTL_SECONDS', [
    'positive' => 3600,
    'negative' => 600,
]);
define('MUGIN_OPENALEX_BATCH_LOOKUP_CONCURRENCY', 2);

// ============ Filesystem cache housekeeping (no cron) ============
// data/cache is swept in bounded passes on cache writes. Files older than that
// cache's TTL are removed. nlm-response is also capped by
// MUGIN_NLM_RESPONSE_CACHE_MAX_BYTES. Lazy-delete still removes expired entries
// on read. MUGIN_FILE_CACHE_MAX_AGE_SECONDS is only the fallback when a caller
// does not pass a TTL.
// data/runtime is swept in bounded passes on search and rate-limit traffic:
// expired cache files, orphan temp files, stale locks, old rate-limit files,
// and logs past retention. Live cache files are also trimmed to
// searchCacheMaxFilesPerNamespace.
define('MUGIN_FILE_CACHE_MAX_FILES', 2000);
define('MUGIN_FILE_CACHE_MAX_AGE_SECONDS', 172800); // 2 days
define('MUGIN_IP_RATE_LIMIT_FILE_MAX_AGE_SECONDS', 604800); // 7 days

// ============ Semantic Source Limits ============
// Frontend-safe values exposed to the widget via ThemeConfig.php
define('MUGIN_SEMANTIC_SOURCE_LIMITS', [
    'semanticScholar' => 400,
    'openAlex' => 50,
    // Elicit's per-request result cap depends on plan: Pro = 300, Scale = 500,
    // Enterprise = 10000. Raise this up to your plan's cap if desired.
    'elicit' => 100,
    'pubmedBestMatch' => 400,
    // Optional PubMed-specific limits. The full retrieved pool is reranked,
    // so these stay at the relevant head of a PubMed relevance list.
    'pubmedBestMatchPubmedOnly' => 400,
    'pubmedBestMatchMultiSource' => 400,
]);

// ============ Unified Search Engine (feature flag) ============
// When true, the public API (public-api/v1/search.php) uses the full PHP port
// of the website widget's hybrid quality-signal rerank engine (backend/app/
// semantic-quality-lib.php: publication-type classification, iCite + OpenAlex
// Authority enrichment, the full MUGIN_RERANK_CONFIG hybrid formula, and
// DOI-only post-validation) instead of the legacy RRF-only engine. This makes
// the public API's ranking match the website widget's ranking, including all
// MUGIN_RERANK_CONFIG / MUGIN_RERANK_PROFILE_CONFIG tuning below.
//
// Default true (Fase 3). Flip back to false anytime; no data migration.
// Recommended parity checklist before production rollout:
//   node scripts/capture-js-baseline.js
//   php scripts/rerank-parity-harness.php
//   node scripts/compare-rerank-parity.js
//   php scripts/rule-engine-smoke-test.php
define('MUGIN_UNIFIED_SEARCH_ENGINE_ENABLED', true);

// Optional DOI-only post-validation rules (Phase 4), only applied when the
// unified engine above is enabled, and only to candidates without a PMID
// (PMID-backed candidates already went through PubMed's own MeSH-based hard
// filters). Same rule shape as src/utils/semanticRuleEngine.js. Empty by
// default (no-op).
define('MUGIN_SEMANTIC_POST_VALIDATION_RULES', [
    // 'activeRules' => [
    //     [
    //         'id' => 'guideline',
    //         'matchStrategy' => 'any',
    //         'textScopes' => ['candidateTitle'],
    //         'requireAnyTextSignals' => ['guideline', 'consensus statement', 'recommendation'],
    //     ],
    // ],
]);

// ============ Rerank Configuration ============
// Frontend-safe values exposed to the widget via ThemeConfig.php
// Current model:
// - RRF is the main ranking signal
// - overlap across multiple sources gets an explicit bonus
// - PMID records get an explicit bonus
// - native source scores are only used as tie-breakers
// rrfK controls how quickly the RRF rank contribution falls as rank gets lower.
// Lower values make top ranks matter more. Higher values flatten the rank effect.
// 60 is a common, safe default and is usually a sensible value to keep unless you
// deliberately want a more aggressive or flatter fusion curve.
// Practical guidance:
// - sourceWeights, pmidBonus and overlapBonusPerExtraSource are the most natural values to tune
// - rrfK can be tuned, but should usually be changed with care
// - rankScale and scoreScale are more technical calibration values and should usually be left alone
// - fallbackSourceWeight is mostly a safety fallback and should rarely need changing
define('MUGIN_RERANK_CONFIG', [
    'sourceWeights' => [
        // Per-source weight applied to the RRF contribution, and also to the score tie-breaker.
        // This is a normal place to tune source preferences.
        'pubmed' => 1.0,
        'semanticScholar' => 0.92,
        'openAlex' => 0.88,
        'elicit' => 0.9,
    ],
    // Extra score added when a candidate has a PMID.
    // This is a normal value to tune.
    'pmidBonus' => 10,
    // RRF damping parameter. Lower = stronger emphasis on very high ranks. Higher = flatter fusion.
    // Advanced parameter: change with care.
    'rrfK' => 60,
    // Global scale for the RRF part of the score.
    // Technical calibration value: usually best left unchanged.
    'rankScale' => 100,
    // Scale for source-native score normalization; used only as tie-breaker.
    // Technical calibration value: usually best left unchanged.
    'scoreScale' => 20,
    // Fallback weight if a source appears without an explicit weight above.
    // Safety fallback: rarely needs changing.
    'fallbackSourceWeight' => 0.8,
    // Extra score added for each additional source that contains the same record.
    // This is a normal value to tune.
    'overlapBonusPerExtraSource' => 35,
    // ---------- Hybrid quality signals (Phase 1+) ----------
    // All defaults below are NEUTRAL so an unchanged installation behaves 1:1 like before.
    // Tuning these values opts in to the new signals. For reference, a top-ranked
    // multi-source candidate typically scores ~200-300, so additive bonuses of 5-15 are
    // a soft nudge, 20-40 a clear lift, and >50 risks dominating the RRF fusion.
    //
    // Hybrid formula:
    //   combinedScore = (baseScore + additiveQualityBonus) * qualityMultiplier
    //   additiveQualityBonus = pubTypeBonus + recencyBonus + oaBonus + clinicalBonus
    //                        + translationPotentialBonus + topicOverlapBonus
    //   qualityMultiplier  = citationImpactMultiplier * authorityMultiplier
    //                      * recencyMultiplier * retractionMultiplier * dataQualityMultiplier

    // Additive bonus per publication type. Keys match OpenAlex `type`/`type_crossref`
    // and Semantic Scholar `publicationTypes` (normalized to lowercase). Max value
    // across matched types is used (not sum) so overlapping labels don't double-count.
    //
    //   []                                           no effect (default, recommended baseline)
    //   conservative evidence-based profile:
    //     ['review' => 5, 'systematic-review' => 12, 'meta-analysis' => 12,
    //      'randomized-controlled-trial' => 10, 'guideline' => 10]
    //   moderate evidence-based profile:
    //     ['review' => 10, 'systematic-review' => 25, 'meta-analysis' => 25,
    //      'randomized-controlled-trial' => 18, 'guideline' => 20, 'clinical-trial' => 12]
    //   aggressive evidence hierarchy:
    //     ['systematic-review' => 40, 'meta-analysis' => 40, 'guideline' => 35,
    //      'randomized-controlled-trial' => 25, 'review' => 15,
    //      'editorial' => -10, 'letter' => -15]
    'pubTypeWeights' => [],
    // Exponential recency decay. halfLife in years is how fast the bonus decays.
    // null or 0 disables recency. Typical ranges:
    //   3     strong recency bias (fast-moving fields: AI, genomics)
    //   5-7   typical for clinical biomedicine
    //   10-15 slow-moving fields (pharmacology, physiology)
    //   null  disabled (default)
    'recencyHalfLifeYears' => null,
    // Max additive recency bonus for current-year papers (decays towards 0 with age).
    // Suggested sizing: 50-75% of your largest pubTypeWeight so pubType dominates.
    //   0       disabled (default)
    //   5-10    conservative nudge
    //   15-20   moderate
    //   25-35   aggressive (matches overlapBonus scale)
    'recencyBonusMax' => 0,
    // Optional tiered recency curve (piecewise linear, global).
    // Use this when you want a plateau for recent papers, smooth decay in the middle,
    // and a non-zero floor so older seminal research is not treated as irrelevant.
    // Format: ordered pairs [maxAge, multiplier]. The first point defines the plateau
    // (full multiplier up to that age); between points the multiplier is linearly
    // interpolated; after the last point the multiplier is constant (floor).
    // The final bonus = recencyBonusMax * multiplier(age).
    //   recencyCurveEnabled = false   disabled (default). Falls back to exponential halfLife model.
    //   recencyCurveEnabled = true    uses recencyCurve below.
    // Recommended global default (0-5 full, 5-10 decays to 60%, 10-25 decays to 25%, >25 floors at 25%):
    //   [[5, 1.0], [10, 0.6], [25, 0.25]]
    // Tuning hints:
    //   - For fast-moving fields tighten to e.g. [[3, 1.0], [7, 0.5], [15, 0.15]]
    //   - For slow-moving fields relax to e.g. [[7, 1.0], [15, 0.7], [40, 0.35]]
    'recencyCurveEnabled' => false,
    'recencyCurve' => [
        [5, 1.0],
        [10, 0.6],
        [25, 0.25],
    ],
    // Additive bonus applied when `isOpenAccess=true`. This is a readability nudge,
    // not a quality signal — keep small.
    //   0    disabled (default; use if you have institutional full-text access)
    //   2-3  soft nudge
    //   4-6  moderate
    //   >10  not recommended (risks dominating relevance)
    'oaBonus' => 0,
    // Multiplier clamp for citation impact (cascade: RCR -> NIH percentile -> FWCI
    // -> field-normalized citation ratio -> influentialCitationCount -> citedByCount).
    // The multiplier is log-dampened so common values land near 1.0; the clamp caps extreme scores.
    //   [1.0, 1.0]   disabled (default). Reference examples at RCR=3.0 or FWCI=3.0:
    //   [0.95, 1.10] very conservative; top record gets ~1.10x
    //   [0.9, 1.20]  moderate; typical production setting
    //   [0.85, 1.30] aggressive; can noticeably reorder — validate with regression checklist
    'citationImpactClamp' => [1.0, 1.0],
    // Per-signal weights inside the citation impact cascade above. RCR/FWCI are
    // field-normalized and should usually be strongest. Raw citedByCount should
    // stay weak because older papers naturally accumulate more citations.
    'citationImpactSignalWeights' => [
        'rcr' => 0.5,
        'fwci' => 0.5,
        'nihPercentile' => 0,
        'fieldNormalizedCitationRatio' => 0,
        'influentialCitationCount' => 0.15,
        'citedByCount' => 0.08,
    ],
    // Small additive bonus from iCite APT (approximate potential to translate).
    // Kept separate from clinicalBonus because it is a translational-potential
    // signal, not direct proof of clinical applicability.
    'translationPotentialBonusMax' => 0,
    'translationPotentialAptScale' => 10,
    // How retracted papers are handled.
    //   'none'    no effect (default; NOT recommended for clinical tools)
    //   'penalty' multiplies combinedScore by retractionPenalty; paper still visible
    //   'filter'  drops retracted candidates before sorting; never shown to users
    //             (recommended for clinician-facing apps like Mugin Scholar)
    'retractionAction' => 'none',
    // Multiplier applied when retractionAction='penalty'. Only used in 'penalty' mode.
    //   1.0  neutral (default)
    //   0.5  halves the score; visible but clearly demoted
    //   0.2  strong demotion; typically bottom of results
    //   0.1  practically hidden (used in tests)
    'retractionPenalty' => 1.0,
    // Additive bonus for clinically relevant records (requires NIH iCite enrichment).
    // Only PMIDs get iCite data; DOI-only candidates ignore this bonus.
    //   0      disabled (default)
    //   5-8    conservative clinical nudge
    //   10-15  moderate (recommended for clinical apps)
    //   20+    aggressive; clinical papers visibly dominate
    'clinicalBonus' => 0,
    // Secondary trigger for clinicalBonus when `isClinical=false` but the paper has
    // clinical citations. Value = minimum `cited_by_clin` count to qualify.
    //   1000000 effectively disabled (default)
    //   2-5     captures "rank-adjacent" clinical studies (typical tuning)
    //   10+     strict: only papers cited by many clinical works
    'clinicalCitedByThreshold' => 1000000,
    // Additive bonus multiplied by query-topic overlap ratio (0..1). Signal strength
    // depends on how specific the query is. Vague queries produce many weak matches;
    // specific queries produce few strong matches.
    //   0       disabled (default)
    //   10      conservative (vague queries dominate)
    //   20-25   moderate (balanced)
    //   35-40   aggressive (topical relevance strongly rewarded)
    'topicOverlapBonus' => 0,
    // Clamp for authority multiplier (author h-index and journal mean citedness).
    // WARNING: h-index favors senior researchers and large fields, can cement
    // Matthew effects in ranking. Keep disabled unless you have a specific reason.
    //   [1.0, 1.0]   disabled (default; recommended)
    //   [0.98, 1.05] very conservative; max 5% lift to high-authority records
    //   [0.95, 1.10] standard "if you must"; max 10% lift
    //   >[0.9, 1.15] not recommended; risks overriding actual relevance
    'authorityClamp' => [1.0, 1.0],
    // ---------- Data quality (downgrade, not filter) ----------
    // Per-field multipliers applied to combinedScore when a record has incomplete
    // metadata. Records without a title are always dropped (cannot be rendered);
    // all other missing fields downgrade instead of exclude.
    //
    //   missingAbstract      0.80 strong downgrade (abstract entirely missing)
    //   shortAbstract        0.90 abstract shorter than abstractMinLength.short
    //   veryShortAbstract    0.95 abstract between short and veryShort thresholds
    //   missingAuthor        0.95 no author name from any source
    //   missingYear          0.90 no publication year resolved
    //
    // All values must be in (0.0, 1.0]. Value 1.0 = disabled (default).
    // Combined multiplicatively: missing abstract + missing author = 0.80 * 0.95 = 0.76.
    // Recommended profiles:
    //   conservative: ['missingAbstract' => 0.90, 'shortAbstract' => 0.95, 'missingAuthor' => 0.98, 'missingYear' => 0.95]
    //   moderate:     ['missingAbstract' => 0.80, 'shortAbstract' => 0.90, 'veryShortAbstract' => 0.95, 'missingAuthor' => 0.95, 'missingYear' => 0.90]
    //   aggressive:   ['missingAbstract' => 0.70, 'shortAbstract' => 0.85, 'veryShortAbstract' => 0.92, 'missingAuthor' => 0.90, 'missingYear' => 0.85]
    'dataQualityPenalties' => [
        'missingAbstract' => 1.0,
        'shortAbstract' => 1.0,
        'veryShortAbstract' => 1.0,
        'missingAuthor' => 1.0,
        'missingYear' => 1.0,
    ],
    // Abstract length thresholds (in characters). Used only when dataQualityPenalties
    // has non-neutral values.
    'abstractMinLength' => [
        'short' => 100,
        'veryShort' => 250,
    ],
    // ---------- Publication-type tier scoring (M1B: classifier-based) ----------
    // Per-tier additive bonus applied after the classifier assigns a canonical tier.
    // Tier names come from src/utils/pubTypeClassifier.js. The `excluded` tier
    // causes records to be dropped entirely before sorting (similar to retraction filter).
    // An empty map ([]) means classifier runs but no tier bonus is applied — safe default.
    //
    // Conservative:
    //   ['guideline_verified' => 30, 'guideline_candidate' => 15,
    //    'systematic_review_or_meta' => 20, 'randomized_controlled_trial' => 12,
    //    'editorial_or_letter' => -5]
    // Moderate:
    //   ['guideline_verified' => 40, 'guideline_candidate' => 20,
    //    'systematic_review_or_meta' => 30, 'randomized_controlled_trial' => 18,
    //    'clinical_trial' => 10, 'review' => 8,
    //    'book_chapter' => -5, 'dissertation' => -10, 'editorial_or_letter' => -10]
    // Aggressive:
    //   ['guideline_verified' => 60, 'guideline_candidate' => 30,
    //    'systematic_review_or_meta' => 45, 'randomized_controlled_trial' => 25,
    //    'clinical_trial' => 15, 'review' => 10,
    //    'book_chapter' => -15, 'dissertation' => -15, 'editorial_or_letter' => -20]
    'pubTypeTiers' => [],
    // Curated list of trusted publishers/organisations whose non-PubMed guidelines
    // and reports should be promoted to the `guideline_verified` or `report_verified` tier.
    // Actual data lives in data/content/shared/limits.json under `guidelinePublisherAllowList`
    // and can be overridden per-domain under `rerank.guidelinePublisherAllowList`.
    // Leave this array empty when the allow-list is managed entirely via limits.json.
    'guidelinePublisherAllowList' => [],
]);

// Optional frontend-selectable rerank profiles.
// These profiles change only the deterministic rerank weights. They do not change
// retrieval sources, hard filters, post-validation, fallback policy, or LLM final rerank.
define('MUGIN_RERANK_PROFILE_CONFIG', [
    'enabled' => true,
    'defaultProfileId' => 'balanced',
    'profiles' => [
        [
            'id' => 'balanced',
            'labelKey' => 'rerankProfileBalanced',
            'descriptionKey' => 'rerankProfileBalancedDescription',
            'overrides' => [
                'sourceWeights' => [
                    'pubmed' => 1.0,
                    'semanticScholar' => 0.92,
                    'openAlex' => 0.88,
                    'elicit' => 0.9,
                ],
                'pmidBonus' => 8,
                'overlapBonusPerExtraSource' => 35,
                'pubTypeWeights' => [
                    'systematic-review' => 18,
                    'meta-analysis' => 18,
                    'guideline' => 18,
                    'randomized-controlled-trial' => 14,
                    'review' => 8,
                    'clinical-trial' => 8,
                    'editorial' => 0,
                    'letter' => 0,
                ],
                'recencyHalfLifeYears' => null,
                'recencyBonusMax' => 10,
                'recencyCurveEnabled' => true,
                'recencyCurve' => [[5, 1.0], [10, 0.6], [25, 0.25]],
                'oaBonus' => 3,
                'citationImpactClamp' => [0.95, 1.10],
                'citationImpactSignalWeights' => [
                    'rcr' => 0.45,
                    'fwci' => 0.45,
                    'nihPercentile' => 0.08,
                    'fieldNormalizedCitationRatio' => 0.08,
                    'influentialCitationCount' => 0.12,
                    'citedByCount' => 0.04,
                ],
                'translationPotentialBonusMax' => 3,
                'retractionAction' => 'filter',
                'retractionPenalty' => 1.0,
                'clinicalBonus' => 8,
                'clinicalCitedByThreshold' => 5,
                'topicOverlapBonus' => 20,
                'authorityClamp' => [1.0, 1.0],
                'dataQualityPenalties' => [
                    'missingAbstract' => 0.90,
                    'shortAbstract' => 0.95,
                    'veryShortAbstract' => 0.98,
                    'missingAuthor' => 0.98,
                    'missingYear' => 0.95,
                ],
                'abstractMinLength' => [
                    'short' => 100,
                    'veryShort' => 250,
                ],
            ],
        ],
        [
            'id' => 'highest-evidence',
            'labelKey' => 'rerankProfileHighestEvidence',
            'descriptionKey' => 'rerankProfileHighestEvidenceDescription',
            'overrides' => [
                'sourceWeights' => [
                    'pubmed' => 1.0,
                    'semanticScholar' => 0.92,
                    'openAlex' => 0.88,
                    'elicit' => 1.05,
                ],
                'pmidBonus' => 5,
                'overlapBonusPerExtraSource' => 35,
                'pubTypeWeights' => [
                    'systematic-review' => 55,
                    'meta-analysis' => 55,
                    'guideline' => 40,
                    'randomized-controlled-trial' => 32,
                    'review' => 15,
                    'clinical-trial' => 12,
                    'editorial' => 0,
                    'letter' => 0,
                ],
                'recencyHalfLifeYears' => null,
                'recencyBonusMax' => 12,
                'recencyCurveEnabled' => true,
                'recencyCurve' => [[5, 1.0], [10, 0.6], [25, 0.25]],
                'oaBonus' => 3,
                'citationImpactClamp' => [0.9, 1.20],
                'citationImpactSignalWeights' => [
                    'rcr' => 0.55,
                    'fwci' => 0.55,
                    'nihPercentile' => 0.12,
                    'fieldNormalizedCitationRatio' => 0.10,
                    'influentialCitationCount' => 0.12,
                    'citedByCount' => 0.03,
                ],
                'translationPotentialBonusMax' => 4,
                'retractionAction' => 'filter',
                'retractionPenalty' => 1.0,
                'clinicalBonus' => 12,
                'clinicalCitedByThreshold' => 5,
                'topicOverlapBonus' => 30,
                'authorityClamp' => [0.98, 1.05],
                'dataQualityPenalties' => [
                    'missingAbstract' => 0.85,
                    'shortAbstract' => 0.92,
                    'veryShortAbstract' => 0.96,
                    'missingAuthor' => 0.97,
                    'missingYear' => 0.92,
                ],
                'abstractMinLength' => [
                    'short' => 100,
                    'veryShort' => 250,
                ],
            ],
        ],
        [
            'id' => 'clinical-practice',
            'labelKey' => 'rerankProfileClinicalPractice',
            'descriptionKey' => 'rerankProfileClinicalPracticeDescription',
            'overrides' => [
                'sourceWeights' => [
                    'pubmed' => 1.08,
                    'semanticScholar' => 0.92,
                    'openAlex' => 0.88,
                    'elicit' => 1.0,
                ],
                'pmidBonus' => 12,
                'overlapBonusPerExtraSource' => 35,
                'pubTypeWeights' => [
                    'systematic-review' => 35,
                    'meta-analysis' => 35,
                    'guideline' => 45,
                    'randomized-controlled-trial' => 28,
                    'review' => 12,
                    'clinical-trial' => 18,
                    'editorial' => 0,
                    'letter' => 0,
                ],
                'recencyHalfLifeYears' => null,
                'recencyBonusMax' => 10,
                'recencyCurveEnabled' => true,
                'recencyCurve' => [[5, 1.0], [10, 0.6], [25, 0.25]],
                'oaBonus' => 2,
                'citationImpactClamp' => [0.9, 1.15],
                'citationImpactSignalWeights' => [
                    'rcr' => 0.45,
                    'fwci' => 0.35,
                    'nihPercentile' => 0.08,
                    'fieldNormalizedCitationRatio' => 0.08,
                    'influentialCitationCount' => 0.10,
                    'citedByCount' => 0.03,
                ],
                'translationPotentialBonusMax' => 8,
                'retractionAction' => 'filter',
                'retractionPenalty' => 1.0,
                'clinicalBonus' => 20,
                'clinicalCitedByThreshold' => 2,
                'topicOverlapBonus' => 25,
                'authorityClamp' => [1.0, 1.0],
                'dataQualityPenalties' => [
                    'missingAbstract' => 0.85,
                    'shortAbstract' => 0.92,
                    'veryShortAbstract' => 0.96,
                    'missingAuthor' => 0.97,
                    'missingYear' => 0.92,
                ],
                'abstractMinLength' => [
                    'short' => 100,
                    'veryShort' => 250,
                ],
            ],
        ],
        [
            'id' => 'newest-research',
            'labelKey' => 'rerankProfileNewestResearch',
            'descriptionKey' => 'rerankProfileNewestResearchDescription',
            'overrides' => [
                'sourceWeights' => [
                    'pubmed' => 0.95,
                    'semanticScholar' => 0.95,
                    'openAlex' => 0.95,
                    'elicit' => 1.05,
                ],
                'pmidBonus' => 3,
                'overlapBonusPerExtraSource' => 30,
                'pubTypeWeights' => [
                    'systematic-review' => 10,
                    'meta-analysis' => 10,
                    'guideline' => 6,
                    'randomized-controlled-trial' => 12,
                    'review' => 4,
                    'clinical-trial' => 6,
                    'editorial' => 0,
                    'letter' => 0,
                ],
                'recencyHalfLifeYears' => null,
                'recencyBonusMax' => 45,
                'recencyCurveEnabled' => true,
                'recencyCurve' => [[2, 1.0], [5, 0.4], [10, 0.08], [15, 0.0]],
                'recencyMultiplierCurve' => [[5, 1.0], [10, 0.82], [15, 0.65], [25, 0.50]],
                'oaBonus' => 3,
                'citationImpactClamp' => [0.95, 1.05],
                'citationImpactSignalWeights' => [
                    'rcr' => 0.20,
                    'fwci' => 0.20,
                    'nihPercentile' => 0.04,
                    'fieldNormalizedCitationRatio' => 0.04,
                    'influentialCitationCount' => 0.06,
                    'citedByCount' => 0.01,
                ],
                'translationPotentialBonusMax' => 2,
                'retractionAction' => 'filter',
                'retractionPenalty' => 1.0,
                'clinicalBonus' => 4,
                'clinicalCitedByThreshold' => 20,
                'topicOverlapBonus' => 25,
                'authorityClamp' => [1.0, 1.0],
                'dataQualityPenalties' => [
                    'missingAbstract' => 0.90,
                    'shortAbstract' => 0.95,
                    'veryShortAbstract' => 0.98,
                    'missingAuthor' => 0.98,
                    'missingYear' => 0.95,
                ],
                'abstractMinLength' => [
                    'short' => 100,
                    'veryShort' => 250,
                ],
            ],
        ],
        [
            'id' => 'broad-mapping',
            'labelKey' => 'rerankProfileBroadMapping',
            'descriptionKey' => 'rerankProfileBroadMappingDescription',
            'overrides' => [
                'sourceWeights' => [
                    'pubmed' => 1.0,
                    'semanticScholar' => 0.92,
                    'openAlex' => 0.9,
                    'elicit' => 0.9,
                ],
                'pmidBonus' => 5,
                'overlapBonusPerExtraSource' => 25,
                'pubTypeWeights' => [
                    'systematic-review' => 5,
                    'meta-analysis' => 5,
                    'guideline' => 5,
                    'randomized-controlled-trial' => 5,
                    'review' => 3,
                    'clinical-trial' => 3,
                    'editorial' => 0,
                    'letter' => 0,
                ],
                'recencyHalfLifeYears' => null,
                'recencyBonusMax' => 3,
                'recencyCurveEnabled' => true,
                'recencyCurve' => [[5, 1.0], [10, 0.6], [25, 0.25]],
                'oaBonus' => 0,
                'citationImpactClamp' => [1.0, 1.0],
                'retractionAction' => 'filter',
                'retractionPenalty' => 1.0,
                'clinicalBonus' => 0,
                'clinicalCitedByThreshold' => 1000000,
                'topicOverlapBonus' => 12,
                'authorityClamp' => [1.0, 1.0],
                'dataQualityPenalties' => [
                    'missingAbstract' => 0.95,
                    'shortAbstract' => 0.98,
                    'veryShortAbstract' => 0.99,
                    'missingAuthor' => 0.99,
                    'missingYear' => 0.97,
                ],
                'abstractMinLength' => [
                    'short' => 100,
                    'veryShort' => 250,
                ],
            ],
        ],
    ],
]);

// ============ PubMed Lexical Rescue Configuration ============
// Frontend-safe values exposed to the widget via ThemeConfig.php
define('MUGIN_SEMANTIC_RESCUE_CONFIG', [
    'mode' => 'configurable_default_sparse',
    'minMergedCandidates' => 25,
    'minSourceCandidates' => 12,
    'searchLimit' => 80,
    'maxCandidates' => 20,
    'minLexicalScore' => 3,
]);

// ============ Semantic LLM Final Rerank Configuration ============
// Operational knobs only. Model + reasoningEffort live in MUGIN_LLM_TASK_MODELS
// under the 'finalRerank' task key. Default ON for the first results page of
// semantic searches; set 'enabled' => false to disable explicitly.
define('MUGIN_SEMANTIC_LLM_RERANK_CONFIG', [
    'enabled' => true,
    // llm keeps the Requesty/OpenAI final rerank. jina sends the window to Jina.
    'provider' => 'llm', // llm | jina
    'topN' => 25,
    'chatTopN' => 25,
    'decisionsTopN' => 25,
    'promoteMinConfidence' => 0.75,
    'promoteCutoffScore' => 8,
    // How far a decisions score of 1 or 10 can multiply combinedScore. Clamped to 0.95.
    'decisionScoreWeight' => 0.7,
    'maxOutputTokens' => 400,
    // Cache LLM permutations by request payload so UnifiedSearch and the public
    // API reuse the same order for identical candidate sets (0 disables cache).
    'cacheTtlSeconds' => 1800,
]);

// ============ Jina final rerank ============
// Used only when MUGIN_SEMANTIC_LLM_RERANK_CONFIG provider is jina.
// The key stays server-side. topN is the candidate window for both relevance
// and best_match (2-200). A token estimate still drops the lowest-ranked tail.
define('JINA_API_KEY', '');
define('MUGIN_JINA_RERANK_CONFIG', [
    'model' => 'jina-reranker-v3.5',
    'topN' => 100,
]);

// ============ Telemetry Configuration ============
// Additive observability for LLM-backed query translation.
// Writes anonymized JSON Lines to data/runtime/mugin-telemetry-YYYY-MM-DD.jsonl
// via backend/api/TelemetryLog.php. No IP, no User-Agent, no raw free text.
// Toggle `enabled` to false to disable all telemetry (console + backend).
//
// Fields:
//  - retentionDays: JSONL files older than this are pruned on a probabilistic sweep.
//  - maxPayloadBytes: events larger than this are silently dropped server-side.
//  - logOverHitThreshold: source_hit_count is flagged when count >= this value.
//  - logLowOverlapThreshold: overlap_summary is flagged when overlapRatio < this.
//  - logLowConfidenceThreshold: semantic_intent_parsed is flagged below this.
//  - sourceProbeRanges: per-source sanity ranges used by source_probe_counts.
define('MUGIN_TELEMETRY_CONFIG', [
    'enabled' => false,
    'retentionDays' => 30,
    'maxPayloadBytes' => 4096,
    'logOverHitThreshold' => 100000,
    'logLowOverlapThreshold' => 0.10,
    'logLowConfidenceThreshold' => 0.6,
    'sourceProbeRanges' => [
        'pubmed' => ['min' => 20, 'max' => 100000],
        'openAlex' => ['min' => 50, 'max' => 1000000],
        'semanticScholar' => ['min' => 10, 'max' => 100000],
    ],
]);

// ============ Paraphrase Chip Configuration ============
// Opt-in UI chip displayed above search results that mirrors the LLM's
// understanding of the user's query ("Vi har forstået din søgning som:"),
// with a "Rediger" button. Leave disabled by default; flip to true to enable.
define('MUGIN_PARAPHRASE_CHIP_CONFIG', [
    'enabled' => false,
    // showSuggestions: when true, the chip displays the LLM's
    // meta.refinementSuggestions list below the low-confidence warning. Only
    // rendered when confidence is low and the LLM returned non-empty
    // suggestions. Harmless to leave on.
    'showSuggestions' => true,
    // showEarly: when true, the chip appears as soon as the semantic intent is
    // parsed (before database searches finish). Pulsing loader dot indicates
    // the search is still running. Recommended: leave false until confident
    // about chip timing; flip to true when ready.
    'showEarly' => false,
    // showPendingLoader: when true AND showEarly is true, show a pulsing dot
    // on the chip while background search is pending.
    'showPendingLoader' => true,
    // preflightEnabled: experimental. When true, a lightweight LLM call is
    // issued as the user pauses typing (~1s) to surface low-confidence hints
    // BEFORE the user clicks Search. Cached for the actual search click. Keep
    // disabled in most deployments unless operating with an LLM budget.
    'preflightEnabled' => false,
    'preflightDebounceMs' => 1000,
    'preflightMinInputLength' => 12,
]);

// ============ MeSH Validation Observe-Only Flag ============
// When true, validateAndEnhanceMeshTerms performs all its NLM/AI calls but
// returns the ORIGINAL query unchanged. Safety brake for the existing active
// MeSH flow. Keep false unless telemetry reports show degradation.
define('MUGIN_MESH_VALIDATION_OBSERVE_ONLY', false);

// PubMed free-text clause check against the first results.
// maxIterations 0 turns the check off and keeps the current string flow.
// 2 is the finished string plus at most one revised probe. The last probe
// can accept that revision, and its own revisedQuery is not applied.
// Each probe fetches sampleSize PubMed hits.
define('MUGIN_PUBMED_QUERY_REFINEMENT', [
    'maxIterations' => 2,
    'sampleSize' => 10,
]);

// ============ Public Search API Configuration ============
// External API clients. Keep real keys only in config.php, never in git.
define('MUGIN_API_CLIENTS', [
    'example-client' => [
        'api_key' => 'replace-with-production-api-key',
        'url_api_key' => 'replace-with-separate-low-privilege-test-key',
        'enabled' => false,
        // Model B: allow browser calls from arbitrary origins for this client.
        'allow_all_origins' => false,
        'allowed_origins' => [
            'https://app.example.com',
        ],
        'rate_limit_per_minute' => 60,
        'get_rate_limit_per_minute' => 15,
        'allow_primary_api_key_in_url' => false,
        // allowed_sources: which of pubmed/semanticScholar/openAlex/elicit this
        // client may query. DENY-ALL-BY-DEFAULT: omitting this key (or setting
        // it to []) allows ZERO sources — every client must explicitly opt in.
        // This is deliberate: it closes a gap where any API client with a
        // valid key could request Elicit even though Elicit access on the
        // website is gated behind MUGIN_ELICIT_UNLOCK. A client without an
        // Elicit license should simply omit 'elicit' from this list so those
        // requests are rejected (403) instead of silently billing your plan.
        'allowed_sources' => ['pubmed', 'semanticScholar', 'openAlex', 'elicit'],
        // source_api_keys: optional per-client API key overrides. If a source is
        // omitted (or its value is empty), the installation-wide default key is
        // used (OPENALEX_API_KEY / SEMANTIC_SCHOLAR_API_KEY / ELICIT_API_KEY in
        // this file). Useful when a client brings their own Elicit/OpenAlex/S2
        // subscription instead of consuming your shared quota. PubMed (NLM)
        // intentionally has no per-client override here since E-utilities keys
        // are configured per-domain (see muginGetNlmApiKey), not per-API-client.
        // 'source_api_keys' => [
        //     'openAlex' => '',
        //     'semanticScholar' => '',
        //     'elicit' => '',
        // ],
    ],
]);

define('MUGIN_PUBLIC_API', [
    'basePath' => '/v1',
    'docroot' => 'public-api',
    'defaultPageSize' => 25,
    'maxPageSize' => 100,
    'includeAbstractsByDefault' => true,
    'includeResolvedQueriesByDefault' => true,
    'includeDiagnosticsByDefault' => false,
    'getSearchEnabled' => true,
    'urlApiKeyEnabled' => false,
    'urlApiKeyMode' => 'configurable',
    'urlApiKeyDefaultDisabled' => true,
    'responseCachePolicy' => 'no-store',
    'searchResultCacheTtlSeconds' => 60,
    'hydrationCacheTtlSeconds' => 1800,
    'searchCacheMaxFilesPerNamespace' => 500,
    'searchCacheMinAgeSecondsBeforeEvict' => 60,
    'concurrentSearchLimit' => 10,
    'busyRetryAfterSeconds' => 120,
    'searchSlotTtlSeconds' => 900,
    'postRateLimit' => 60,
    'getRateLimit' => 15,
    'matchesWebOrderingByDefault' => false,
]);

define('MUGIN_PUBLIC_API_BASE_PATH', '/v1');
define('MUGIN_PUBLIC_API_DOCROOT', 'public-api');
define('MUGIN_PUBLIC_API_GET_SEARCH_ENABLED', true);
define('MUGIN_PUBLIC_API_URL_API_KEY_ENABLED', false);
define('MUGIN_PUBLIC_API_URL_API_KEY_MODE', 'configurable');
define('MUGIN_PUBLIC_API_URL_API_KEY_DEFAULT_DISABLED', true);
define('MUGIN_PUBLIC_API_RESPONSE_CACHE_POLICY', 'no-store');
define('MUGIN_PUBLIC_API_GET_RATE_LIMIT', 15);

// First-party backend/api IP rate limits (per client IP per minute).
// Generous defaults for office NAT; set a class to 0 to disable.
define('MUGIN_FIRST_PARTY_IP_RATE_LIMITS', [
    'unifiedSearch' => 30,
    'openaiProxy' => 60,
    'resourceCheck' => 60,
]);

// Max JSON body for Summarize/Translate/Rerank proxies. 0 uses the 32 MiB default.
define('MUGIN_OPENAI_PROXY_MAX_BODY_BYTES', 32 * 1024 * 1024);

// Allowlisted model ids for first-party Summarize/Translate/Rerank proxies.
// Unknown client-supplied models are mapped to a safe default (not rejected).
// Placeholders only. Set the real ids in config.php (Requesty ids may include a prefix and @region).
define('MUGIN_LLM_ALLOWED_MODELS', [
    'openai' => [
        'your-openai-model',
    ],
    'requesty' => [
        'your-requesty-model',
    ],
]);

// Per-task model + reasoning + text.verbosity (Responses API), per LLM provider.
// Active section follows MUGIN_LLM_PROVIDER. Exposed via ThemeConfig as openAiTaskModels.
// text.verbosity values: 'low' | 'medium' | 'high' (nested under text).
// Omit 'verbosity' for a task to keep prompt-file defaults (e.g. searchflow check vs align).
// 'reasoningEffort' must match the model family (the API rejects mismatches).
define('MUGIN_LLM_TASK_MODELS', [
    'openai' => [
        // Full-text article summarization (PDF/HTML).
        'summarizeArticle' => [
            'model' => 'your-openai-model',
            'reasoningEffort' => 'none',
            'verbosity' => 'medium',
        ],
        // Summarize one or more abstracts in search results.
        'summarizeAbstract' => [
            'model' => 'your-openai-model',
            'reasoningEffort' => 'none',
            'verbosity' => 'medium',
        ],
        // Translate titles and PubMed/semantic search strings.
        'translate' => [
            'model' => 'your-openai-model',
            'reasoningEffort' => 'none',
            'verbosity' => 'medium',
        ],
        // Structured semantic intent (JSON) before multi-source search.
        'semanticIntent' => [
            'model' => 'your-openai-model',
            'reasoningEffort' => 'none',
            'verbosity' => 'low',
        ],
        // MeSH optimization and repair of PubMed search strings (prompt/JS path).
        'mesh' => [
            'model' => 'your-openai-model',
            'reasoningEffort' => 'none',
            'verbosity' => 'medium',
        ],
        // Intent check/align: does the search string match the user's intent?
        'searchflow' => [
            'model' => 'your-openai-model',
            'reasoningEffort' => 'none',
        ],
        // LLM final rerank of semantic search results (first page).
        'finalRerank' => [
            'model' => 'your-openai-model',
            'reasoningEffort' => 'none',
        ],
    ],
    // ResponsesRequest knobs from backend/docs/external-apis/requesty-openapi.json
    // (ResponsesRequest + ResponsesReasoning + ResponsesText). null = omit from request.
    // Runtime-only (not configured here): input, stream, tools, tool_choice, include, metadata, user, text.format.
    'requesty' => [
        // Full-text article summarization (PDF/HTML).
        'summarizeArticle' => [
            'model' => 'your-requesty-model',
            'reasoningEffort' => 'none', // reasoning.effort (OpenAPI: low|medium|high; none/minimal also accepted)
            'reasoningSummary' => 'auto', // reasoning.summary: auto|concise|detailed
            'verbosity' => 'medium', // text.verbosity (OpenAI extension; Requesty text schema only lists format)
            'maxOutputTokens' => 4000, // max_output_tokens
            'temperature' => null, // 0..2
            'topP' => null, // 0..1
            'parallelToolCalls' => null, // bool
            'store' => null, // bool
            'truncation' => null, // string
            'instructions' => null, // string
        ],
        // Summarize one or more abstracts in search results.
        'summarizeAbstract' => [
            'model' => 'your-requesty-model',
            'reasoningEffort' => 'none',
            'reasoningSummary' => 'auto',
            'verbosity' => 'medium',
            'maxOutputTokens' => 4000,
            'temperature' => null,
            'topP' => null,
            'parallelToolCalls' => null,
            'store' => null,
            'truncation' => null,
            'instructions' => null,
        ],
        // Translate titles and PubMed/semantic search strings.
        'translate' => [
            'model' => 'your-requesty-model',
            'reasoningEffort' => 'none',
            'reasoningSummary' => 'auto',
            'verbosity' => 'medium',
            'maxOutputTokens' => 2048,
            'temperature' => null,
            'topP' => null,
            'parallelToolCalls' => null,
            'store' => null,
            'truncation' => null,
            'instructions' => null,
        ],
        // Structured semantic intent (JSON) before multi-source search.
        'semanticIntent' => [
            'model' => 'your-requesty-model',
            'reasoningEffort' => 'none',
            'reasoningSummary' => 'auto',
            'verbosity' => 'low',
            'maxOutputTokens' => 2048,
            'temperature' => null,
            'topP' => null,
            'parallelToolCalls' => null,
            'store' => null,
            'truncation' => null,
            'instructions' => null,
        ],
        // MeSH optimization and repair of PubMed search strings (prompt/JS path).
        'mesh' => [
            'model' => 'your-requesty-model',
            'reasoningEffort' => 'none',
            'reasoningSummary' => 'auto',
            'verbosity' => 'medium',
            'maxOutputTokens' => 2048,
            'temperature' => null,
            'topP' => null,
            'parallelToolCalls' => null,
            'store' => null,
            'truncation' => null,
            'instructions' => null,
        ],
        // Intent check/align: does the search string match the user's intent?
        'searchflow' => [
            'model' => 'your-requesty-model',
            'reasoningEffort' => 'none',
            'reasoningSummary' => 'auto',
            'maxOutputTokens' => 2048,
            'temperature' => null,
            'topP' => null,
            'parallelToolCalls' => null,
            'store' => null,
            'truncation' => null,
            'instructions' => null,
        ],
        // LLM final rerank of semantic search results (first page).
        // Switch by replacing model and fallbackModel. Leave the other pair in this comment.
        // Chat:      policy/mugin-gpt-small-latency / policy/mugin-gpt-small-fallback
        // Decisions: policy/mugin-gpt-decisions-latency / policy/mugin-gpt-decisions-fallback
        // Article counts live in MUGIN_SEMANTIC_LLM_RERANK_CONFIG as chatTopN and decisionsTopN.
        'finalRerank' => [
            'model' => 'your-requesty-model',
            // Optional. Tried once when the model request fails. Empty disables fallback.
            'fallbackModel' => '',
            'reasoningEffort' => 'none',
            'reasoningSummary' => 'auto',
            'maxOutputTokens' => 400,
            'temperature' => null,
            'topP' => null,
            'parallelToolCalls' => null,
            'store' => null,
            'truncation' => null,
            'instructions' => null,
        ],
    ],
]);

define('MUGIN_AUDIT', [
    'enabled' => true,
    'retentionDays' => 30,
]);

// ============ Frontend Class Overrides (Optional) ============
// Optional global fallback (applies to all domains):
// - mode "append": keep existing element classes and add these
// - mode "replace": remove base class and add these
// Domain-specific overrides can be set in:
// data/content/<domain>/domain-config.json -> class_overrides
define('MUGIN_CLASS_OVERRIDES_GLOBAL', [
    // 'mugin_pubmedLink' => [
    //     'mode' => 'append',
    //     'classes' => 'onHoverJS',
    // ],
    // 'mugin_pubmedLinkArrow' => [
    //     'mode' => 'append',
    //     'classes' => 'intext-arrow-link',
    // ],
]);

// ============ Theme Overrides (Frontend CSS variables) ============
// Optional domain override file:
// data/content/<domain>/domain-config.json -> theme_overrides
// Missing values automatically fall back to this backend config.
// Global overrides applied to all domains
define('MUGIN_THEME_GLOBAL_OVERRIDES', [
    // '--color-link' => '#004fa4',
]);

// Domain specific theme overrides are now expected in:
// data/content/<domain>/domain-config.json -> theme_overrides

// Allowed domains for CORS
// Supports wildcards: *.example.com matches sub.example.com and example.com
define('ALLOWED_DOMAINS', [
    '*.videncenterfordiabetes.dk',
    'videncenterfordiabetes.dk',
    '*.danishdiabetesknowledgecenter.dk',
    'danishdiabetesknowledgecenter.dk',
    '*.nempubmed.dk',
    'nempubmed.dk',
    '*.quickpubmed.dk',
    'quickpubmed.dk',
    'mugin.dk',
    '*.mugin.dk',
    'mugin.ai',
    '*.mugin.ai',
    'muginscholar.dk',
    '*.muginscholar.dk',
    '*.example.com',
    'example.com',
    'localhost',
    '127.0.0.1',
]);

// ============ Editor Authentication (No Database) ============
// Multi-user structure
// Generate hash with:
// php -r "echo password_hash('CHANGE-ME', PASSWORD_BCRYPT) . PHP_EOL;"
define('EDITOR_USERS', [
    'editor' => [
        'password_hash' => '$2y$10$REPLACE_WITH_BCRYPT_HASH',
        'allowed_domains' => ['diabetes', 'dementia'],
        'can_edit_limits' => true,
        'disabled' => false,
    ],
    'topics_only' => [
        'password_hash' => '$2y$10$REPLACE_WITH_BCRYPT_HASH',
        'allowed_domains' => ['diabetes'],
        'can_edit_limits' => false,
        'disabled' => false,
    ],
]);
// Session timeout in seconds (default: 30 minutes)
define('EDITOR_SESSION_TIMEOUT', 1800);
// Set to true in production (HTTPS required for editor endpoints)
define('EDITOR_REQUIRE_HTTPS', true);
// Public proxy addresses allowed to set X-Forwarded-Proto. Loopback and
// private connections are trusted without being listed.
define('EDITOR_TRUSTED_PROXIES', [
]);
// Cookie SameSite policy for editor session: 'Lax', 'Strict', or 'None'
// Use 'None' only when editor UI runs on a different origin than the API.
define('EDITOR_COOKIE_SAMESITE', 'None');
// Optional exact-origin allowlist for editor CORS (useful for localhost dev)
define('EDITOR_ALLOWED_ORIGINS', [
    'http://localhost:5173',
]);
// Optional allowlist for editable content domains
// If empty, domains are discovered from data/content/<domain>/topics.json
define('EDITOR_ALLOWED_CONTENT_DOMAINS', [
    'diabetes',
    'dementia',
    'concussion',
    'neurorehabilitation',
    'overweight',
    'sdnu',
    'skincancer',
]);
// Max accepted request body for editor endpoints (bytes)
define('EDITOR_MAX_REQUEST_BYTES', 2 * 1024 * 1024);
// Validation limits for nested topic/filter trees
define('EDITOR_MAX_TREE_DEPTH', 12);
define('EDITOR_MAX_TOTAL_NODES', 50000);
define('EDITOR_MAX_TEXT_LENGTH', 20000);
// Revision history and audit
define('EDITOR_MAX_REVISIONS', 25);
define('EDITOR_AUDIT_ENABLED', true);
define('EDITOR_AUDIT_RETENTION_DAYS', 30);

// Load helper functions
require_once dirname(__DIR__) . '/app/helpers.php';
