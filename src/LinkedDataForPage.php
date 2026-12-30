<?php

namespace Leobard\KirbyLinkedData;

use Kirby\Cms\App;
use Kirby\Cms\Blueprint;
use Kirby\Cms\Page;
use Kirby\Content\Content;
use Kirby\Content\Field;
use Kirby\Toolkit\Str;

/**
 * Renders JSON-LD structured data for a page, based on
 * `rdftype` (blueprint-level) and `rdfproperty` (field-level)
 * annotations added to the page's blueprint.
 *
 * Scope of the rendered graph (see README "Scope: graph steps"):
 * - Pages linked by a mapped `pages` field are described too, at any depth.
 * - `$graphSteps` is the path of links followed from the starting page to the current one.
 *   A field annotated with `rdfincludewhengraphsteps` is only rendered if that path is
 *   exactly the annotated one, see isExcluded().
 * - Every resource is described at most once per document (`$visited`),
 *   further occurrences are node references `{"@id": …}`. This also stops
 *   endless recursion on cycles like page → mainEntity → app → mainEntityOfPage → page.
 */
class LinkedDataForPage
{
    /**
     * The JSON-LD context. schema.org is currently the only vocabulary, so its terms
     * are used without the `schema:` prefix (see term()).
     */
    public const string CONTEXT = 'https://schema.org';

    /**
     * Field types whose values are text in a natural language. If such a field is
     * translatable, its value is rendered as language-tagged string
     * `{"@value": …, "@language": …}`. Same list as the translatable native types
     * of the kirby-lingohub plugin.
     */
    public const array TEXT_FIELD_TYPES = ['text', 'textarea', 'writer', 'markdown', 'list', 'tags'];

    /**
     * Flags for json_encode() of the JSON-LD document.
     * JSON_HEX_TAG escapes "<" so that a "</script>" inside string content does not
     * close the <script> tag too early.
     */
    public const int JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;

    /**
     * Cache for RDF-relevant blueprint data per App and template, see blueprintDataCache().
     * Keyed weakly by App, so that a new Kirby instance (e.g. in tests) starts empty.
     *
     * @var \WeakMap<App, array<string, array{rdftype: mixed, fields: array}>>|null
     */
    private static ?\WeakMap $blueprintData = null;

    /**
     * Cache for the content of the page per language code, see contentCache().
     *
     * @var array<string, Content>
     */
    private array $content = [];

    /**
     * The blueprint of the page (cached by Page::blueprint()).
     */
    public Blueprint $blueprint {
        get => $this->page->blueprint();
    }

    /**
     * @param Page $page the page for which linked data should be created
     */
    public function __construct(public readonly Page $page) {}

    /**
     * Returns the JSON-LD document of the page, ready for json_encode(),
     * or an empty array if the page has no `rdftype` (content or blueprint, see rdfType()).
     *
     * @param list<array{uri: string, property: string|list<string>}> $graphSteps the steps already
     *        taken before this page, one per followed link: `uri` is the `@id` of the visited node,
     *        `property` the property followed from it. Normally empty: this page is the start.
     * @param array<string, array<string, mixed>> $extra statements contributed by the caller,
     *        per resource URI: `@id` => [property => value]. They are added whenever that
     *        resource is described (not when it is only referenced), e.g. the reviews a page
     *        shows: `['https://example.com/app#software' => ['review' => [...]]]`.
     */
    public function generateJsonLD(array $graphSteps = [], array $extra = []): array
    {
        // the @ids described in this document so far, as keys; shared by all recursive toNode() calls
        $visited = [];
        $node = $this->toNode($graphSteps, $visited, $extra);
        return $node === [] ? [] : ['@context' => self::CONTEXT, ...$node];
    }

    /**
     * Returns the JSON-LD document encoded as string, see generateJsonLD() and encode().
     */
    public function generateJsonLDString(array $graphSteps = [], array $extra = []): string
    {
        $jsonLD = $this->generateJsonLD($graphSteps, $extra);
        return $jsonLD === [] ? '' : self::encode($jsonLD);
    }

    /**
     * Encodes a JSON-LD document with JSON_FLAGS.
     *
     * Floats (prices, ratings) are written with the shortest exact representation
     * (`serialize_precision` -1, PHP's default): with a php.ini setting of 17, 4.8 would
     * otherwise come out as 4.7999999999999998. The setting is restored afterwards.
     */
    public static function encode(array $jsonLD): string
    {
        $precision = ini_set('serialize_precision', '-1');
        try {
            return json_encode($jsonLD, self::JSON_FLAGS);
        } finally {
            if ($precision !== false) {
                ini_set('serialize_precision', $precision);
            }
        }
    }

    /**
     * Returns the blueprint-level `rdftype` and the field definitions of the page.
     *
     * Results are cached in self::$blueprintData as parsing a blueprint takes time.
     * Rendering multiple pages is thus faster.
     *
     * @return array{rdftype: mixed, fields: array<string, array>}
     */
    private function blueprintDataCache(): array
    {
        self::$blueprintData ??= new \WeakMap();
        $kirby    = $this->page->kirby();
        $template = $this->page->intendedTemplate()->name();

        if (isset(self::$blueprintData[$kirby][$template])) {
            return self::$blueprintData[$kirby][$template];
        }

        $blueprint = $this->blueprint;
        $data = ['rdftype' => $blueprint->rdftype(), 'fields' => $blueprint->fields()];

        // Do not share a fallback blueprint (`pages/default`): a page can hold one that was read
        // before the App had registered all blueprints
        if ($blueprint->name() === 'pages/' . $template) {
            // a WeakMap throws on nested writes to a missing key, so create the entry first
            self::$blueprintData[$kirby] ??= [];
            self::$blueprintData[$kirby][$template] = $data;
        }
        return $data;
    }

    /**
     * Returns the blueprint definition of one field, or an empty array if the blueprint lacks it.
     * Shared by all pages of the template, see blueprintDataCache(). For page models that pass a field
     * to fieldToJsonLDValue() themselves.
     *
     * @param string $name lowercase field name
     */
    public function fieldBlueprint(string $name): array
    {
        return $this->blueprintDataCache()['fields'][$name] ?? [];
    }

    /**
     * Returns the content of the page in the current language.
     *
     * Cached in $this->content, because every Page::content() call checks the content file on
     * disk. The cache only lives as long as this object.
     */
    private function contentCache(): Content
    {
        $language = $this->page->kirby()->language()?->code() ?? '';
        return $this->content[$language] ??= $this->page->content();
    }

    /**
     * Returns the RDF class of the page, e.g. `schema:Organization`, or null if it has none.
     *
     * The page's content field `rdftype` is read first and, if set, overrides the
     * blueprint-level `rdftype`. This lets single pages of a generic blueprint state a
     * more specific class. The field needs no `rdfproperty` and need not be declared in
     * the blueprint: it is never rendered as a statement of its own.
     */
    public function rdfType(): ?string
    {
        // content first: a page-level type overrides the blueprint's type
        $field = $this->contentCache()->get('rdftype');
        if ($field->isNotEmpty()) {
            return trim($field->value());
        }

        $type = $this->blueprintDataCache()['rdftype'];
        return empty($type) ? null : $type;
    }

    /**
     * Returns the page as JSON-LD node object (`@type`, `@id` and one entry per
     * field with an `rdfproperty`), or an empty array without `rdftype`
     * (neither in the content nor in the blueprint, see rdfType()).
     *
     * Registers the node's `@id` in `$visited` before descending into linked pages,
     * so that a cycle back to this node ends in a node reference.
     *
     * assumes JSON-LD @context" is LinkedDataForPage::CONTEXT https://schema.org
     *
     * @param list<array{uri: string, property: string|list<string>}> $graphSteps path to this page, see generateJsonLD()
     * @param array<string, true> $visited @ids already described in this document (keys)
     * @param array<string, array<string, mixed>> $extra caller statements, see generateJsonLD()
     */
    public function toNode(array $graphSteps = [], array &$visited = [], array $extra = []): array
    {
        $type = $this->rdfType();
        if ($type === null) {
            return [];
        }

        // the URI of the rdfs:Resource that is going to be described by statements. See README
        $id = $this->resourceUri();
        $visited[$id] = true;

        $node = ['@type' => self::term($type), '@id' => $id];

        $content = $this->contentCache();
        foreach ($this->blueprintDataCache()['fields'] as $name => $fieldBlueprint) {
            if (!isset($fieldBlueprint['rdfproperty']) || self::isExcluded($fieldBlueprint, $graphSteps)) {
                continue;
            }
            $field = $content->get($name);
            if ($field->isNotEmpty()) {
                // null = no value left (e.g. all referenced pages deleted): omit the property
                $value = $this->fieldToJsonLDValue($field, $fieldBlueprint, $graphSteps, $visited, $extra);
                if ($value !== null) {
                    // on this node: set the property to the value
	                $rdfproperty = $fieldBlueprint['rdfproperty'];
	                if (is_array($rdfproperty)) {
		                foreach ($rdfproperty as $p) {
			                $node = self::addValue($node, self::term($p), $value);
		                }
	                } else {
		                $node = self::addValue($node, self::term($rdfproperty), $value);
	                }
                }
            }
        }

        // statements computed by the page model
	    if ($this->page instanceof PageMoreLinkedData) {
		    /** @var PageMoreLinkedData $page */
		    $this->page->moreLinkedData($node, $graphSteps, $visited);
	    }

        // statements contributed by the caller for this resource
        foreach ($extra[$id] ?? [] as $property => $value) {
            $node = self::addValue($node, self::term($property), $value);
        }

        return $node;
    }

    /**
     * Returns the URI identifying the described resource of the page (the JSON-LD `@id`).
     *
     * Uses `$page->rdfcanonicalurl()` if it yields a non-empty value, otherwise
     * falls back to `$page->url()`. Through Kirby's magic `__call`, this resolves
     * either to a method of the page model (returning a string or a Field) or,
     * if no such method exists, to the content field `rdfcanonicalurl`.
     * Both a Field (via __toString()) and null cast cleanly to string.
     */
    public function resourceUri(): string
    {
        $canonical = trim((string) $this->page->rdfcanonicalurl());
        return $canonical !== '' ? $canonical : $this->page->url();
    }

    /**
     * Returns the JSON-LD value of the $field, depending on the `type`
     * defined in the $fieldBlueprint:
     *
     * - pages: the referenced pages, see linkedPageToJsonLD(). Following them appends
     *   a step (this node, the field's `rdfproperty`) to the graph steps. A single
     *   page is returned as the node itself (in JSON-LD equivalent to a
     *   one-element array), no remaining page as null.
     * - writer, textarea: may contain HTML, which is reduced to text, see plainText().
     * - any other type: the field value as string.
     *
     * Text of a translatable text field becomes a language-tagged string, see literal().
     *
     * @param list<array{uri: string, property: string|list<string>}> $graphSteps path to the page the field belongs to
     */
    public function fieldToJsonLDValue(
        Field $field,
        array $fieldBlueprint,
        array $graphSteps = [],
        array &$visited = [],
        array $extra = []
    ): array|string|null {
        return match ($fieldBlueprint['type'] ?? 'text') {
            // a regular closure (not fn) so that $visited is shared by reference
            'pages'  => self::unwrapSingle(
                // toPages() skips references to pages that no longer exist;
                // values() maps each referenced page through the closure into a plain list
                $field->toPages()->values(
                    function (Page $page) use ($graphSteps, $fieldBlueprint, &$visited, $extra) {
                        // the path to the linked page: one step further, from this node via this field
                        $steps = [...$graphSteps, $this->graphStep($fieldBlueprint)];
                        return $this->linkedPageToJsonLD($page, $steps, $visited, $extra);
                    }
                )
            ),
            'writer', 'textarea' => $this->literal($field, $fieldBlueprint, self::plainText($field->value())),
            default  => $this->literal($field, $fieldBlueprint, $field->value()),
        };
    }

    /**
     * Returns the JSON-LD value for a linked page: its node, or a node reference
     * `{"@id": …}` if the page has no `rdftype` or was already described in this
     * document (`$visited`).
     *
     * @param list<array{uri: string, property: string|list<string>}> $graphSteps path to the
     *        linked page, including the step that leads to it
     */
    public function linkedPageToJsonLD(Page $page, array $graphSteps, array &$visited, array $extra = []): array
    {
        $linked = new self($page);
        $id     = $linked->resourceUri();

        if (isset($visited[$id])) {
            return ['@id' => $id];
        }

        return $linked->toNode($graphSteps, $visited, $extra) ?: ['@id' => $id];
    }

    /**
     * Returns true if the statements of a field are left out on the path `$graphSteps`.
     *
     * A field without `rdfincludewhengraphsteps` is never excluded. Otherwise the annotation
     * lists the steps that must equal the whole path: same order and same length. In each
     * listed step `uri` and `property` are optional, an omitted one matches any value:
     *
     *     rdfincludewhengraphsteps:
     *       - property: schema:mainEntity
     *
     * An empty list matches the empty path, i.e. the field is only rendered on the starting page.
     * Public, so that page models adding computed statements can apply the same rule.
     *
     * @param list<array{uri: string, property: string|list<string>}> $graphSteps see generateJsonLD()
     */
    public static function isExcluded(array $fieldBlueprint, array $graphSteps): bool
    {
        $required = $fieldBlueprint['rdfincludewhengraphsteps'] ?? null;
        if ($required === null) {
            return false;
        }
        if (count($required) !== count($graphSteps)) {
            return true;
        }
        foreach ($required as $i => $requiredStep) {
            if (!self::stepMatches($requiredStep, $graphSteps[$i])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns true if a step taken fulfills one entry of `rdfincludewhengraphsteps`: the `uri`
     * and `property` set there must both match. If several properties were followed at once
     * (`rdfproperty` is a list), one of them is enough. The `schema:` prefix is optional.
     */
    private static function stepMatches(array $requiredStep, array $step): bool
    {
        if (isset($requiredStep['uri']) && $requiredStep['uri'] !== $step['uri']) {
            return false;
        }
        if (!isset($requiredStep['property'])) {
            return true;
        }
        $followed = array_map(self::term(...), (array) $step['property']);
        return in_array(self::term($requiredStep['property']), $followed, true);
    }

    /**
     * Returns the graph step taken when following the links of a field of this page.
     *
     * @return array{uri: string, property: string|list<string>} `property` is a list only if
     *         the field's `rdfproperty` is one
     */
    private function graphStep(array $fieldBlueprint): array
    {
        $property = $fieldBlueprint['rdfproperty'] ?? [];
        return [
            'uri'      => $this->resourceUri(),
            'property' => is_array($property) ? array_map(self::term(...), $property) : self::term($property),
        ];
    }

    /**
     * Returns the plain text of a value that may contain HTML: `<br>` becomes a space (so that
     * words do not stick together), other tags are removed (`portatour<sup>®</sup>` →
     * `portatour®`), entities are decoded and whitespace, including nbsp, is collapsed.
     * Public, so that page models can use it for computed statements.
     */
    public static function plainText(string|null $html): string
    {
        $text = Str::unhtml(preg_replace('/<br\s*\/?>/i', ' ', $html ?? ''));
        // \s alone does not match U+00A0, i.e. a decoded &nbsp;
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /**
     * Returns `$value` as JSON-LD literal: a language-tagged string
     * `{"@value": …, "@language": …}` for translatable text fields (see
     * TEXT_FIELD_TYPES; `translate` defaults to true in Kirby), else the plain string.
     */
    private function literal(Field $field, array $fieldBlueprint, string $value): array|string
    {
        $type         = $fieldBlueprint['type'] ?? 'text';
        $translatable = ($fieldBlueprint['translate'] ?? true) !== false;
        if (!$translatable || !in_array($type, self::TEXT_FIELD_TYPES, true)) {
            return $value;
        }
        $language = $this->valueLanguage($field->key());
        return $language === null ? $value : ['@value' => $value, '@language' => $language];
    }

    /**
     * Returns the code of the language the value of the field `$key` actually comes
     * from, or null on a single-language site.
     *
     * Kirby fills fields missing in the current translation (or a missing translation
     * file) with the default language (Kirby\Content\Version::content()), so the
     * current language code is only correct if the current translation itself
     * contains the field.
     */
    private function valueLanguage(string $key): string|null
    {
        $kirby = $this->page->kirby();
        if ($kirby->multilang() === false) {
            return null;
        }
        $current = $kirby->language();
        $default = $kirby->defaultLanguage();
        if ($current === null || $current->isDefault()) {
            return $default?->code();
        }
        // read() returns the raw fields of this translation only, without the fallback
        $fields = $this->page->version()->read($current->code()) ?? [];
        return array_key_exists(strtolower($key), array_change_key_case($fields))
            ? $current->code()
            : $default?->code();
    }

    /**
     * Adds `$value` to `$property` of `$node`: sets it if the property is new,
     * otherwise turns it into a list containing the old and the new value(s).
     */
    private static function addValue(array $node, string $property, mixed $value): array
    {
        if (!array_key_exists($property, $node)) {
            $node[$property] = $value;
            return $node;
        }
        $node[$property] = [...self::asList($node[$property]), ...self::asList($value)];
        return $node;
    }

    /**
     * Returns a JSON-LD value as list: a list stays as is, a single value (string,
     * node object or value object, i.e. an associative array) becomes a one-element list.
     */
    private static function asList(mixed $value): array
    {
        return is_array($value) && array_is_list($value) ? $value : [$value];
    }

    /**
     * Reduces a list of JSON-LD values: none → null, one → the value itself,
     * more → the list unchanged.
     */
    private static function unwrapSingle(array $values): array|null
    {
        return match (count($values)) {
            0       => null,
            1       => $values[0],
            default => $values,
        };
    }

    /**
     * Turns a blueprint annotation like `schema:SoftwareApplication` into the
     * schema.org term `SoftwareApplication`. Values without `schema:` prefix pass through
     * unchanged (unlike Str::after(), which would return an empty string).
     */
    private static function term(string $curie): string
    {
        return preg_replace('/^schema:/', '', $curie);
    }
}
