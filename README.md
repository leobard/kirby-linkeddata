# Kirby LinkedData for SEO

Do you want to give search engines and AIs the data they need with minimal effort?

Kirby LinkedData for SEO is a plugin that maps fields from your pages (blueprints) to schema.org or any other RDF-based markup. 
- It prints the data as JSON-LD block in a snippet. 
- Search engines, AIs, and human readers can pick it up from there and use it.
- Fields are mapped to equivalent RDF properties, blueprints to their RDF class. (*🆑 not yet, see [issue#1: Support RDF namespaces](https://github.com/leobard/kirby-linkeddata/issues/1)*)
- Use the AI skill "[schemaorg-that-blueprint](skills/schemaorg-that-blueprint.md)" to get AI support when annotating blueprints. 
- Complex mappings can be done in PHP code by letting a [Page model](https://getkirby.com/docs/guide/templates/page-models) implement  [interface PageMoreLinkedData](src/PageMoreLinkedData.php).

> [!NOTE]
> This plugin is in an early state and does what it should. You can help extending it! There are already some ideas for useful features, see [issues](https://github.com/leobard/kirby-linkeddata/issues).

# Example

Here is the JSON-LD using [Schema.org](https://schema.org) vocabulary rendered by the starterkit example for Mægazine Inc.

```jsonld
{
    "@context": "https://schema.org",
    "@type": "Organization",
    "@id": "https://www.example.com/about",
    "address": "Mægazine Inc. Sesamestreet 1 Gotham City USA",
    "email": "mail@maegazine.com",
    "telephone": "+49 1234 5678"
}
```

# Getting started


## 1. Install the plugin
```
composer require leobard/kirby-linkeddata
```

## 2. Annotate your blueprints
Add these annotations to your blueprint:
- `rdftype` to state that pages created with the blueprint are also instances of a RDF class.
  A single page can override it with a content field `rdftype` (e.g. `Rdftype: schema:Organization`
  in its content file): if set, it is read first and replaces the blueprint's `rdftype`.
  This also gives a type to pages whose blueprint has none.
- `rdfproperty` to state that the value of a field is also the object of a RDF statement with this property. 

For [the starterkit about.yml blueprint](https://github.com/getkirby/starterkit/blob/main/site/blueprints/pages/about.yml), it works like this:

```yaml
# about.yml 

# on top-level: the blueprint of about.yml is intended for organizations like "Mægazine Inc." .
# The corresponding RDF type is https://schema.org/Organization
rdftype: schema:Organization

# The fields of the blueprint are mapped to RDF properties. 
...
fields:
  address:
    label: Address
    type: writer
    inline: true
    rdfproperty: schema:address
  email:
    label: Email
    type: email
    rdfproperty: schema:email
  phone:
    label: Phone
    type: tel
    rdfproperty: schema:telephone
```

Hint: Use the AI skill "[schemaorg-that-blueprint](skills/schemaorg-that-blueprint.md)" to get AI support when annotating blueprints.

Hint: add multiple values for rdfproperty to create multiple statements with each property + the same value.
```yaml
  phone:
    label: Phone
    type: tel
    rdfproperty: 
      # Creating two statements with different properties from one value.
      # Appears like a duplicate, but can useful like a fax machine + phone on the same line.
      - schema:telephone
      - schema:faxNumber
```

## 3. Call the snippet from your page template
Open your page template and call `snippet('linkeddata/forpage');`.

For [the starterkit about.php template](https://github.com/getkirby/starterkit/blob/main/site/templates/about.php), it works like this:
```php
  </div>
</aside>
<?php snippet('linkeddata/forpage') ?>
<?php snippet('footer') ?>
```

## 4. Optional: filter, languages and computed statements

### Filter by graph steps
A page links to other pages (`pages` fields), which link to more pages. Linked pages with an `rdftype`
are described in the same JSON-LD, at any depth. By default all their mapped fields are included.

While following links, the plugin remembers the path from the starting page as *graph steps*, one per
followed link:

- `uri`: the `@id` of the visited node
- `property`: the property that was followed from this node

To include a field only on a certain path, annotate it with `rdfincludewhengraphsteps`. Use it for
statements that belong only on the resource's own page, e.g. its rating:

```yaml
fields:
  rating:
    rdfproperty: schema:aggregateRating
    # only when this resource is the mainEntity of the starting page
    rdfincludewhengraphsteps:
      - property: schema:mainEntity
```

- The listed steps must equal the **whole path**: same order and same length.
- In each listed step, `uri` and `property` are both optional. Those that are set must match.
- The starting page has an empty path, so the field above is not included when the resource itself is
  the starting page. An empty list (`rdfincludewhengraphsteps: []`) includes a field only there.
- On a `pages` field, the annotation decides whether the link is included and followed at all.

`generateJsonLD($graphSteps)` optionally takes steps that were already taken before the page. Computed
statements in page models can apply the same rule with `LinkedDataForPage::isExcluded()`.

**No endless recursion:** each resource is described at most once per document. When a resource that
was already described is linked again (e.g. page → `mainEntity` → app → `mainEntityOfPage` → page),
it is rendered as a node reference `{"@id": …}`.

### Languages
On a multi-language site, the value of a translatable text field (`text`, `textarea`, `writer`,
`markdown`, `list`, `tags`; Kirby's `translate` defaults to `true`) is rendered as a language-tagged string
`{"@value": "…", "@language": "de"}`. The language is the one the value actually comes from: when
Kirby falls back to the default language for a missing translation, the tag says so. Fields with
`translate: false` and all other field types (e.g. `url`) are plain strings.

HTML in `writer` and `textarea` fields is reduced to plain text (`LinkedDataForPage::plainText()`).

### Statements from PHP

- **Page model**:  Add a page model and let it implement interface PageMoreLinkedData to add computed statements to a node generated for a page.

- **Statements from the caller**: `generateJsonLD(extra: $extra)` adds `$extra[@id]` (property => value)
  to that resource whenever it is described, e.g. the reviews a page shows:
  `[$appId => ['review' => [$review1, $review2]]]`.
  Snippet: `snippet('linkeddata/forpage', ['extra' => [...]])`.

## 5. Validate it
- If it is schema.org, validate it using [validator.schema.org](https://validator.schema.org/).
- If it is RDF, see if the [easyrdf.org/converter](https://www.easyrdf.org/converter) parses it.


# Questions and Answers

## Will using this increase my ranking in results generated by AIs and Search engines? SEO/GEO...
Yes.

This plugin generates [JSON-LD](https://en.wikipedia.org/wiki/JSON-LD) which is a serialization of [RDF](https://en.wikipedia.org/wiki/Resource_Description_Framework). 

The W3C, where all major search engines are agreeing on standards, calls these standards "[Linked Data](https://www.w3.org/wiki/LinkedData)". 

All major search engines read linked data and use it in their search results. Most contemporary LLM based AI systems also use it.

This plugin creates data that is good for Search Engine Optimization (SEO) and AI Optimization.

## When should I use "Kirby-SEO" and when "Kirby LinkedData"?

[Kirby SEO by Tobias Möritz](https://plugins.getkirby.com/tobimori/seo) is an all-in-one toolkit for implementing SEO & Meta best practices in your Kirby site. Use it to get a customizable, turnkey SEO solution in seconds.
- use it for production sites
- use it when you don't have blueprints
- use it for sitemap

[Kirby LinkedData for SEO](https://github.com/leobard/kirby-linkeddata) to maps fields from your pages (blueprints) to schema.org or any other RDF-based markup. As the mappings are part of the definitions in the blueprints, they add semantic meaning to your fields for interoperability with other systems. Like the `help` property of a field suggested by Kirby for documentation, the `rdfproperty` points to a documentation of the field based on W3C Standards. This plugin adds a mapping. Once defined, this mapping can be reused for importing data, instructing AI systems to write code for importing from external sources and do all kinds of useful things we can think of. It opens the door to hacking more features on top.
- use it when you want to experiment with the idea of linked data
- use it when you want to map fields and classes declaratively in your blueprints
- use it when you want minimal code and dependencies
- use it when you are ok with an early alpha version

> [!TIP]
> You can use both plugins in parallel. Just know what you are doing: the OpenGraph data, Title-Data, sitemap are great from "Kirby SEO". The JSON-LD for schema.org may be nicer for you with "Kirby LinkedData for SEO".

## Why is this called "LinkedData" and "SEO"?

"LinkedData" is a term that in itself describes what this is about: there is data published on websites, it links to more data on this or other websites. It is used by many as a more human readable synonym for what first had been published as the Resource Description Framework (RDF) and grown large by the Semantic Web initiative and community.

"SEO" is in the description because webmasters currently know the term "SEO" more and want to do it. They usually don't know that they need to publish "Linked Data" to achieve it.

## Do I need blueprints?

Yes, to use this plugin, you need to define blueprints for your pages in `site/blueprints/pages`. 

The concept of this plugin is to express mappings declaratively in the YAML text.

If you use pages without blueprints, this plugin is not for you, see [this discussion on discord on 2026-09-27](https://discord.com/channels/525634039965679616/1553764086360309931/1553806628019773503).

## What is "RDF" and why do I need to for SEO with Schema.org and artificial intelligence (AI)?

The [Resource Description Framework](https://en.wikipedia.org/wiki/Resource_Description_Framework) is the W3C standard to publish data on the web so that both humans and machines can read it and use it. It is open to be used by anyone ... and golly, both humans and machines love it.

**You need RDF for SEO.**

**You are already using RDF in so many ways.**

**But there is more.**

- RDF led to RDF Site Summary (RSS) which enabled the blogging / microblogging / social media thing where you follow streams of stuff.
- RDF is the [data model used by Schema.org](https://schema.org/docs/datamodel.html). 
- RDF is the [data model used by W3C ActivityPub Protocol](https://www.w3.org/TR/activitypub/). It is the data format of the [Fediverse](https://en.wikipedia.org/wiki/Fediverse). Social Media software like Wordpress support its. Social Network Software like [Mastodon](https://en.wikipedia.org/wiki/Mastodon_(social_network)) or [Friendica](https://en.wikipedia.org/wiki/Friendica) use it.
- RDF can be written in many serialization formats such as JSON-LD, turtle, RDF/XML, microdata, RDF-A. You can implement content negotiation - when a client asks for this serialization format, return not HTML but this.
- RDF is read by search engines and AI companies crawling the web to gather data to include in their answers.
- RDF can be indexed as-is in graph databases and queried using the W3C standard SPARQL.
- RDF can be read by you to build your own applications.
- RDF + SPARQL can be the REST APIs of your page. RDF stated in 1998: "call the URI to get the data, just use content negotiation to tell the web server which serialization to return". Can you guess, where REST got inspired? You can build import/export modules for Kirby based on the `rdftype` and `rdfproperty` mappings. 
- RDF and ontologies is one of the tech stacks that enterprise knowledge management experts use when they integrate a multitude of enterprise applications into modern data mesh.

If you are working in any of above fields and are interested to get all these great things running in your Kirby site, get in touch with the RDF/ LinkedData/ SemanticWeb community. Leobard is having fun there since 2003 and may be able to connect you to others.

## What is the URI / ID used in the RDF statements? By what do we identify the real world thing in comparison to the web page?
kirby-linkeddata uses by default the `$page->url()` for identifying the resource. This is simple and in practice it "**just works (tm)**".

The RDF resource id from the starterkit example is `https://www.example.com/about`.

To override it, give the page a `rdfcanonicalurl` content field or define a `rdfcanonicalurl()` method in its page model (returning a string or a Field). If it yields a non-empty value, that is used as `@id`; otherwise the plugin falls back to `$page->url()`.

Formally this is "**not cool**". 

Yeah, "not cool" or "uncool" are W3C terms used by multiple people there (TimBl started the tradition). Who would have thought. The author of this plugin, Leobard, was the initiator and one of the authors of the W3C Interest Group Note "[Cool URIs for the Semantic Web](https://www.w3.org/TR/cooluris/)".

The **URLs of this plugin are currently in a state defined as uncool according to W3C**. The URI for the web document and the URI identifying the resource should be different. 

In the starterkit example, the **example.org/about** page describing Mægazine Inc in HTML **should** have a different URL that the identifier used in the RDF Resource representation, in the `@id` of the JSON-LD. Then it would qualify as **cool** based on the IG note I have published in 2008. But I don't know yet how I should mint the resource URIs yet. Add a suffix? Add a parameter like activitypub does? I need to think this through. Then I would need to implement a redirect pointing from the resource-URI to the document-URI. This probably needs some feedback from others. 

If you want to help this plugin to reach the level of coolness I defined as W3C, you are highly welcome. Demand coolness and start a ticket. Suggest a cool URL scheme. **Together, we can make this cool**.

See [issue#4: Make the URLs cool, implement content-negotiation](https://github.com/leobard/kirby-linkeddata/issues/4)

# Development

## Tests
PHPUnit tests are in `tests/` (in-memory Kirby site, no files needed). Run them from the plugin folder
with `vendor/bin/phpunit` after installing PHPUnit, e.g. `composer require --dev phpunit/phpunit:^11`.
Inside a Kirby site, `tests/bootstrap.php` uses the site's Kirby when the plugin has no own vendor folder.

## Representation of RDF in PHP: JSON-LD as array
This plugin intentionally currently uses a minimalistic RDF representation: the RDF graph is represented using a PHP `array` object that is later converted to JSON-LD using `json_encode()`. 

It does currently intentionally does not use external libraries such as [EasyRdf](https://github.com/easyrdf/easyrdf) to keep the required dependencies minimal. 

# Authors and License
Developed by [Leo "Leobard" Sauermann](https://www.leobard.net).

[Licensed using MIT](LICENSE.md).
