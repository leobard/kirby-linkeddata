<?php

namespace Leobard\KirbyLinkedData;

/**
 * Implement PageMoreLinkedData for a page so that LinkedDataForPage calls it when adding linked data.
 * Use this to programmatically generate linked data that cannot be expressed using configuration in blueprints.
 */
interface PageMoreLinkedData {


	/**
	 * Adds more linked data to the $node representation of this page in addition to what LinkedDataForPage::toNode() does.
	 *
	 * assumes JSON-LD @context" is LinkedDataForPage::CONTEXT https://schema.org
	 *
	 * @param array &$node RDF node of this page, already filled by LinkedDataForPage. Add the data to this node.
	 * @param list<array{uri: string, property: string|list<string>}> $graphSteps path of links followed from
	 *        the starting page to this page, see LinkedDataForPage::generateJsonLD(). Pass it to
	 *        LinkedDataForPage::isExcluded() to respect `rdfincludewhengraphsteps` of a field.
	 * @param array<string, true> $visited @ids already described in this document (keys)
	 */
	public function moreLinkedData(array &$node, array $graphSteps = [], array &$visited = []);
}