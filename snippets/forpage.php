<?php
/**
 * Prints the JSON-LD of $page as <script type="application/ld+json">.
 *
 * Optional snippet data:
 * - $extra: statements contributed per resource URI, see LinkedDataForPage::generateJsonLD()
 */
use Leobard\KirbyLinkedData\LinkedDataForPage;

$jsonLD = (new LinkedDataForPage($page))->generateJsonLDString(extra: $extra ?? []);
// empty: the blueprint defines no rdftype
if ($jsonLD === '')
    return;
?>
<script type="application/ld+json"><?= $jsonLD ?></script>