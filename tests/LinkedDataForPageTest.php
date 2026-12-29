<?php

use Kirby\Cms\App;
use Kirby\Cms\Page;
use Leobard\KirbyLinkedData\LinkedDataForPage;
use Leobard\KirbyLinkedData\PageMoreLinkedData;
use PHPUnit\Framework\TestCase;

/**
 * Page model of the template `app`: adds a computed statement, like offers calculated in PHP.
 */
final class LinkedDataTestAppPage extends Page implements PageMoreLinkedData
{
	/** Adds an offer that carries the graph steps the page was reached by. */
	public function moreLinkedData(array &$node, array $graphSteps = [], array &$visited = []): void
	{
		$node['offers'] = ['@type' => 'Offer', 'price' => 1, 'graphSteps' => $graphSteps];
	}
}

/**
 * Tests of LinkedDataForPage against an in-memory, two-language (de default, en) Kirby site:
 *
 * - `landing`: schema:WebPage whose mainEntity is `app`
 * - `app`:     schema:SoftwareApplication
 *              pointing back to `landing` (mainEntityOfPage, a cycle)
 *              and to the named Organization `org`; its `review` is only included
 *              when reached as mainEntity of the starting page
 * - `app2`:    like `app`, but without an English translation (language fallback)
 * - `org`:     schema:Organization
 * - `plain`:   a page without rdftype
 * - `plain-typed`: `plain` blueprint, but schema:Product set in the content field `rdftype`
 * - `corp`:    `org` blueprint, its content field `rdftype` overrides it to schema:Corporation
 *
 * Diagnostics: the rendered JSON-LD is put into the assertion messages (see .junie/guidelines.md).
 */
final class LinkedDataForPageTest extends TestCase
{
	private const string LANDING = 'https://example.com/landing';
	private const string APP     = 'https://example.com/app#software';
	private const string APP2    = 'https://example.com/app2#software';
	private const string ORG     = 'https://example.com/#org';

	private App $kirby;

	/**
	 * Builds the fixture site; current language is the default `de`.
	 */
	protected function setUp(): void
	{
		$this->kirby = new App([
			'roots'     => ['index' => sys_get_temp_dir() . '/kirby-linkeddata-tests'],
			'urls'      => ['index' => 'https://example.com'],
			'languages' => [
				['code' => 'de', 'name' => 'Deutsch', 'default' => true],
				['code' => 'en', 'name' => 'English'],
			],
			'pageModels' => ['app' => LinkedDataTestAppPage::class],
			'blueprints' => [
				'pages/webpage' => [
					'rdftype' => 'schema:WebPage',
					'fields'  => [
						'rdfcanonicalurl' => ['type' => 'url', 'translate' => false],
						'mainentity'      => ['type' => 'pages', 'translate' => false, 'rdfproperty' => 'schema:mainEntity'],
					],
				],
				'pages/app' => [
					'rdftype' => 'schema:SoftwareApplication',
					'fields'  => [
						'rdfcanonicalurl' => ['type' => 'url', 'translate' => false],
						'name'            => ['type' => 'text', 'translate' => false, 'rdfproperty' => 'schema:name'],
						'description'     => ['type' => 'textarea', 'rdfproperty' => 'schema:description'],
						'url'             => ['type' => 'url', 'rdfproperty' => 'schema:url'],
						'landing'         => ['type' => 'pages', 'translate' => false, 'rdfproperty' => 'schema:mainEntityOfPage'],
						'publisher'       => ['type' => 'pages', 'translate' => false, 'rdfproperty' => 'schema:publisher'],
						'review'          => ['type' => 'text', 'rdfproperty' => 'schema:review', 'rdfincludewhengraphsteps' => [['property' => 'schema:mainEntity']]],
					],
				],
				'pages/org' => [
					'rdftype' => 'schema:Organization',
					'fields'  => [
						'rdfcanonicalurl' => ['type' => 'url', 'translate' => false],
						'name'            => ['type' => 'text', 'translate' => false, 'rdfproperty' => 'schema:name'],
					],
				],
				'pages/plain' => [
					'fields' => ['name' => ['type' => 'text', 'rdfproperty' => 'schema:name']],
				],
			],
			'site' => [
				'children' => [
					[
						'slug'         => 'landing',
						'template'     => 'webpage',
						'translations' => [
							['code' => 'de', 'content' => ['rdfcanonicalurl' => self::LANDING, 'mainentity' => '- app']],
						],
					],
					[
						'slug'         => 'app',
						'template'     => 'app',
						'translations' => [
							['code' => 'de', 'content' => [
								'rdfcanonicalurl' => self::APP,
								'name'            => 'Example App',
								'description'     => 'Beschreibung',
								'url'             => 'https://example.com/landing/de',
								'landing'         => '- landing',
								'publisher'       => '- org',
								'review'          => 'Toll',
							]],
							['code' => 'en', 'content' => [
								'description' => 'Description',
								'url'         => 'https://example.com/landing/en',
							]],
						],
					],
					[
						'slug'         => 'app2',
						'template'     => 'app',
						'translations' => [
							['code' => 'de', 'content' => [
								'rdfcanonicalurl' => self::APP2,
								'name'            => 'Second App',
								'description'     => 'Nur deutsch',
							]],
						],
					],
					[
						'slug'         => 'org',
						'template'     => 'org',
						'translations' => [
							['code' => 'de', 'content' => ['rdfcanonicalurl' => self::ORG, 'name' => 'Example Inc.']],
						],
					],
					[
						'slug'         => 'plain',
						'template'     => 'plain',
						'translations' => [['code' => 'de', 'content' => ['name' => 'No type']]],
					],
					[
						// blueprint without rdftype, the type comes from the content
						'slug'         => 'plain-typed',
						'template'     => 'plain',
						'translations' => [['code' => 'de', 'content' => ['name' => 'Typed', 'rdftype' => 'schema:Product']]],
					],
					[
						// the content rdftype overrides the blueprint's schema:Organization
						'slug'         => 'corp',
						'template'     => 'org',
						'translations' => [['code' => 'de', 'content' => ['name' => 'Corp Inc.', 'rdftype' => 'schema:Corporation']]],
					],
				],
			],
		]);
		// Writing a non-default translation (en of `app`) reads the page's blueprint while the
		// App is still being constructed, before the fixture blueprints above are registered,
		// so the page caches `pages/default`. purge() drops that cached blueprint.
		foreach ($this->kirby->site()->index() as $page) {
			$page->purge();
		}
		$this->kirby->setCurrentLanguage('de');
	}

	/**
	 * Renders the JSON-LD document of the page `$id` with the given steps/extra.
	 */
	private function render(string $id, array $graphSteps = [], array $extra = []): array
	{
		return (new LinkedDataForPage($this->kirby->page($id)))->generateJsonLD($graphSteps, $extra);
	}

	/**
	 * JSON of a rendered document, for assertion messages.
	 */
	private static function dump(array $jsonLD): string
	{
		return "\n" . json_encode($jsonLD, LinkedDataForPage::JSON_FLAGS);
	}

	public function testPageWithoutRdftypeRendersNothing(): void
	{
		$this->assertSame([], $this->render('plain'), 'a blueprint without rdftype yields an empty document');
	}

	/**
	 * A content field `rdftype` gives a page a type its blueprint lacks.
	 */
	public function testContentRdftypeTypesPageWithoutBlueprintRdftype(): void
	{
		$doc = $this->render('plain-typed');
		$this->assertSame('Product', $doc['@type'] ?? null, 'type is read from the content: ' . self::dump($doc));
		$this->assertSame('Typed', $doc['name'] ?? null, 'mapped fields are rendered: ' . self::dump($doc));
		$this->assertArrayNotHasKey('rdftype', $doc, 'the rdftype field is no statement: ' . self::dump($doc));
	}

	/**
	 * A content field `rdftype` overrides the blueprint-level `rdftype`.
	 */
	public function testContentRdftypeOverridesBlueprintRdftype(): void
	{
		$doc = $this->render('corp');
		$this->assertSame('Corporation', $doc['@type'] ?? null, 'content rdftype wins over the blueprint: ' . self::dump($doc));
	}

	public function testLinkedResourcesAreDescribedAtAnyDepth(): void
	{
		$doc = $this->render('landing');
		$app = $doc['mainEntity'] ?? null;

		$this->assertSame('WebPage', $doc['@type'], self::dump($doc));
		$this->assertSame(self::APP, $app['@id'] ?? null, 'mainEntity is described: ' . self::dump($doc));
		$this->assertArrayHasKey('description', $app, self::dump($doc));
		$this->assertSame('Example Inc.', $app['publisher']['name'] ?? null, 'two steps away is described too: ' . self::dump($doc));
	}

	public function testAnnotatedFieldIsIncludedOnlyOnTheExactPath(): void
	{
		$doc = $this->render('landing');
		$this->assertSame('Toll', $doc['mainEntity']['review']['@value'] ?? null, 'reached via mainEntity: ' . self::dump($doc));

		$doc = $this->render('app');
		$this->assertArrayNotHasKey('review', $doc, 'the starting page has an empty path: ' . self::dump($doc));

		$doc = $this->render('landing', [['uri' => 'https://example.com/', 'property' => 'about']]);
		$this->assertArrayNotHasKey('review', $doc['mainEntity'], 'one step before mainEntity makes the path too long: ' . self::dump($doc));
	}

	public function testPageModelReceivesTheGraphSteps(): void
	{
		$doc = $this->render('app');
		$this->assertSame([], $doc['offers']['graphSteps'], 'starting page: ' . self::dump($doc));

		$first = ['uri' => 'https://example.com/', 'property' => 'about'];
		$doc   = $this->render('landing', [$first]);
		$this->assertSame(
			[$first, ['uri' => self::LANDING, 'property' => 'mainEntity']],
			$doc['mainEntity']['offers']['graphSteps'],
			'the step is appended to the steps passed initially: ' . self::dump($doc)
		);
	}

	public function testCycleEndsInNodeReference(): void
	{
		$doc = $this->render('landing');

		$this->assertSame(['@id' => self::LANDING], $doc['mainEntity']['mainEntityOfPage'], 'the visited page is only referenced: ' . self::dump($doc));
	}

	public function testCycleFromTheOtherSide(): void
	{
		$doc = $this->render('app');

		$this->assertSame(self::APP, $doc['@id']);
		$this->assertSame(['@id' => self::APP], $doc['mainEntityOfPage']['mainEntity'] ?? null, 'back-link to the root is a reference: ' . self::dump($doc));
	}

	public function testTranslatableTextIsLanguageTagged(): void
	{
		$doc = $this->render('app');

		$this->assertSame(['@value' => 'Beschreibung', '@language' => 'de'], $doc['description'], self::dump($doc));
		$this->assertSame('Example App', $doc['name'], 'translate: false stays a plain string: ' . self::dump($doc));
		$this->assertSame('https://example.com/landing/de', $doc['url'], 'url fields are never language-tagged: ' . self::dump($doc));
	}

	public function testHtmlInTextareaIsReducedToPlainText(): void
	{
		$html  = "&ldquo;App<sup>®</sup><br/>spart\n Zeit&nbsp;&amp; Wege&rdquo;";
		$page  = $this->kirby->page('app');
		$field = new \Kirby\Content\Field($page, 'description', $html);
		$value = (new LinkedDataForPage($page))->fieldToJsonLDValue($field, ['type' => 'textarea']);

		$this->assertSame(['@value' => '“App® spart Zeit & Wege”', '@language' => 'de'], $value, self::dump((array)$value));
		$this->assertSame('', LinkedDataForPage::plainText(null), 'null is an empty text');
	}

	public function testLanguageOfTranslatedValue(): void
	{
		$this->kirby->setCurrentLanguage('en');
		$doc = $this->render('app');

		$this->assertSame(['@value' => 'Description', '@language' => 'en'], $doc['description'], self::dump($doc));
		$this->assertSame('https://example.com/landing/en', $doc['url'], self::dump($doc));
	}

	public function testLanguageOfFallbackValueIsTheDefaultLanguage(): void
	{
		$this->kirby->setCurrentLanguage('en');
		$doc = $this->render('app2');

		$this->assertSame(['@value' => 'Nur deutsch', '@language' => 'de'], $doc['description'], 'missing translation falls back to de: ' . self::dump($doc));
	}

	public function testExtraStatementsAreAddedToTheDescribedResource(): void
	{
		$review = ['@type' => 'Review', 'reviewBody' => 'Great'];
		$doc    = $this->render('app', [], [self::APP => ['review' => [$review]], self::APP2 => ['name' => 'unused']]);

		$this->assertSame([$review], $doc['review'] ?? null, 'extra is added even where the field is excluded: ' . self::dump($doc));
	}

	public function testExtraStatementsMergeWithExistingValues(): void
	{
		$review = ['@type' => 'Review', 'reviewBody' => 'Great'];
		$doc    = $this->render('landing', [], [self::APP => ['review' => $review]]);

		$this->assertSame([['@value' => 'Toll', '@language' => 'de'], $review], $doc['mainEntity']['review'], self::dump($doc));
	}

	public function testEncodeWritesShortestFloats(): void
	{
		$previous = ini_set('serialize_precision', '17');
		try {
			$json = LinkedDataForPage::encode(['ratingValue' => 4.8, 'price' => 82.95]);
		} finally {
			ini_set('serialize_precision', $previous);
		}
		$this->assertSame('{"ratingValue":4.8,"price":82.95}', str_replace([' ', "\n"], '', $json), 'php.ini serialize_precision 17 must not leak: ' . $json);
	}

	/**
	 * The listed steps must equal the whole path: same order, same length.
	 */
	public function testIsExcluded(): void
	{
		$about  = ['uri' => 'https://example.com/', 'property' => 'about'];
		$entity = ['uri' => self::LANDING, 'property' => 'mainEntity'];
		// [expected exclusion, rdfincludewhengraphsteps, graph steps, message]
		$cases = [
			[false, [['property' => 'schema:mainEntity']], [$entity], 'property only'],
			[false, [['property' => 'mainEntity']], [$entity], 'the schema: prefix is optional'],
			[true, [['property' => 'schema:mainEntity']], [$about], 'other property'],
			[false, [['uri' => self::LANDING]], [$entity], 'uri only'],
			[true, [['uri' => self::ORG]], [$entity], 'other uri'],
			[false, [['uri' => self::LANDING, 'property' => 'schema:mainEntity']], [$entity], 'uri and property'],
			[true, [['uri' => self::ORG, 'property' => 'schema:mainEntity']], [$entity], 'only the property matches'],
			[true, [['uri' => self::LANDING, 'property' => 'schema:about']], [$entity], 'only the uri matches'],
			[false, [['property' => 'schema:about'], ['property' => 'schema:mainEntity']], [$about, $entity], 'two steps'],
			[true, [['property' => 'schema:mainEntity'], ['property' => 'schema:about']], [$about, $entity], 'wrong order'],
			[true, [['property' => 'schema:mainEntity']], [$about, $entity], 'path is longer'],
			[true, [['property' => 'schema:about'], ['property' => 'schema:mainEntity']], [$entity], 'path is shorter'],
			[true, [['property' => 'schema:mainEntity']], [], 'starting page'],
			[false, [], [], 'an empty list means the starting page'],
			[true, [], [$entity], 'an empty list excludes linked pages'],
			[false, [['property' => 'schema:about']], [['uri' => self::LANDING, 'property' => ['mainEntity', 'about']]], 'one of several properties'],
		];
		foreach ($cases as [$expected, $required, $steps, $message]) {
			$this->assertSame($expected, LinkedDataForPage::isExcluded(['rdfincludewhengraphsteps' => $required], $steps), $message);
		}
		$this->assertFalse(LinkedDataForPage::isExcluded([], []), 'not annotated, starting page');
		$this->assertFalse(LinkedDataForPage::isExcluded([], [$about, $entity]), 'not annotated, linked page');
	}
}
