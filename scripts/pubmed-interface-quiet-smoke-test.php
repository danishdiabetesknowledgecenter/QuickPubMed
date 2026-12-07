<?php
/**
 * The PubMed string shown in the form must not produce a PubMed warning.
 * Offline cases rewrite from PubMed's own problem lists. Live cases ask PubMed.
 */
require_once __DIR__ . '/../backend/app/public-search-lib.php';

function assertTrue($condition, $message) {
    if ($condition) {
        echo "PASS: {$message}\n";
        return;
    }
    echo "FAIL: {$message}\n";
    exit(1);
}

$expanded = muginPublicSearchRewritePubmedQueryForInterface(
    '"heart attack treatment options in older adults"[tiab] AND insulin[tiab]',
    [
        'phrasesNotFound' => [],
        'fieldsNotFound' => [],
        'phrasesIgnored' => [],
        'quotedPhrasesNotFound' => ['"heart attack treatment options in older adults"[tiab]'],
        'outputMessages' => [],
    ]
);
assertTrue(stripos($expanded, '"heart"[tiab]') !== false, 'an unindexed quoted phrase keeps heart as its own [tiab] term');
assertTrue(stripos($expanded, '"adults"[tiab]') !== false, 'an unindexed quoted phrase keeps adults as its own [tiab] term');
assertTrue(stripos($expanded, ' in[') === false && stripos($expanded, '"in"') === false, 'the PubMed stopword in is left out of the rewritten phrase');
assertTrue(stripos($expanded, 'insulin[tiab]') !== false, 'a neighbouring term stays in the rewritten string');

$withoutStopword = muginPublicSearchRewritePubmedQueryForInterface(
    'diabetes[tiab] AND the[tiab]',
    [
        'phrasesNotFound' => ['the'],
        'fieldsNotFound' => [],
        'phrasesIgnored' => [],
        'quotedPhrasesNotFound' => [],
        'outputMessages' => ['No items found.'],
    ]
);
assertTrue($withoutStopword === 'diabetes[tiab]', 'a term PubMed cannot search is removed and the dangling AND goes with it');

$tidyOperators = muginPublicSearchTidyPubmedBooleanSyntax('diabetes[tiab] AND (AND insulin[tiab])');
assertTrue(
    $tidyOperators === 'diabetes[tiab] AND (insulin[tiab])',
    'a stray AND inside parentheses is removed'
);

$withLimits = muginPublicSearchStripAppliedLimitClausesFromTopicQuery(
    '("knowledge graph"[tiab] OR "knowledge graphs"[tiab]) AND ("Information Storage and Retrieval"[mh] OR "information retrieval"[tiab]) AND (english[la] OR danish[la]) AND 2026[dp] AND ("Humans"[mh] OR human[tiab] OR patients[tiab]) AND ("western europe"[ad] OR denmark[ad])'
);
assertTrue(stripos($withLimits, 'knowledge graph') !== false, 'the topic stays when limit clauses are removed');
assertTrue(stripos($withLimits, 'Information Storage and Retrieval') !== false, 'the topic MeSH term stays when limit clauses are removed');
assertTrue(stripos($withLimits, '[la]') === false, 'language limits are not part of the topic string');
assertTrue(stripos($withLimits, '[dp]') === false, 'a year limit is not part of the topic string');
assertTrue(stripos($withLimits, '[ad]') === false, 'geography limits are not part of the topic string');
assertTrue(stripos($withLimits, 'Humans') === false, 'a humans limit block is not part of the topic string');

$patientTopic = muginPublicSearchStripAppliedLimitClausesFromTopicQuery('diabetes[tiab] AND patient[tiab]');
assertTrue($patientTopic === 'diabetes[tiab] AND patient[tiab]', 'a topic term about patients stays in the string');

$keptPhrase = muginPublicSearchRewritePubmedQueryForInterface(
    '"heart attack"[tiab]',
    [
        'phrasesNotFound' => [],
        'fieldsNotFound' => [],
        'phrasesIgnored' => [],
        'quotedPhrasesNotFound' => [],
        'outputMessages' => [],
    ]
);
assertTrue($keptPhrase === '"heart attack"[tiab]', 'a phrase PubMed did not flag is left quoted');

$configPath = __DIR__ . '/../backend/config/config.php';
$skipLive = getenv('MUGIN_SKIP_LIVE_SMOKES') === '1' || !is_file($configPath);
if ($skipLive) {
    echo "SKIP: live PubMed interface checks\n";
    echo "\nAll PubMed interface quiet smoke tests passed.\n";
    exit(0);
}

require_once $configPath;

$alreadyClean = muginPublicSearchQuietPubmedQueryForInterface('"heart attack"[tiab]');
assertTrue($alreadyClean === '"heart attack"[tiab]', 'a quoted phrase PubMed accepts is not rewritten');

$quietLong = muginPublicSearchQuietPubmedQueryForInterface('"heart attack treatment options in older adults"[tiab]');
$longProblems = muginPublicSearchProbePubmedInterfaceProblems($quietLong);
assertTrue(is_array($longProblems), 'the rewritten long phrase can be sent to PubMed');
assertTrue(
    muginPublicSearchPubmedInterfaceProblemsAreEmpty($longProblems),
    'the rewritten long phrase produces no PubMed warning or error: ' . $quietLong
);
assertTrue(stripos($quietLong, '"heart attack treatment options in older adults"') === false, 'the unindexed phrase is no longer quoted as one phrase');

$quietStopword = muginPublicSearchQuietPubmedQueryForInterface('diabetes[tiab] AND the[tiab]');
$stopwordProblems = muginPublicSearchProbePubmedInterfaceProblems($quietStopword);
assertTrue(
    is_array($stopwordProblems) && muginPublicSearchPubmedInterfaceProblemsAreEmpty($stopwordProblems),
    'a stopword term is gone from the string PubMed receives: ' . $quietStopword
);
assertTrue(stripos($quietStopword, 'the[tiab]') === false, 'the[tiab] is not in the quiet string');

echo "\nAll PubMed interface quiet smoke tests passed.\n";
