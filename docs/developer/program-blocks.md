# Program blocks

A program block is a block of a page that a package brings: a product card, a list of news, questions and answers.
The package declares it in `blocks.yaml`; Layout keeps the one registry of them (`Larena\Layout\Blocks\BlockRegistry`),
checks every declaration against the pinned SIMAI Framework and draws the block on the public site. Architecture:
larena-specs `docs/architecture/larena-page-assembly.md` §6.5.

## Declaring

`blocks.yaml` in the package root:

```yaml
blocks:
  shop.product-card:                 # <package>.<name>; the namespace is the package's name (larena/shop → shop)
    version: 1.0.0                   # the block's own version: a data field, never part of a name
    category: smart
    mode: leaf                       # leaf, or composite with slots
    profiles: [ui-layout]
    data_schema: { type: object, additionalProperties: false, properties: {} }
    props_schema:
      type: object
      additionalProperties: false    # props are closed
      properties:
        limit: { type: integer, minimum: 1, maximum: 50 }
    presentation: { views: [default], presets: [], modifiers: [] }
    slots: {}
    renderer: { kind: custom-element, name: sf-list-feed }   # a ready SIMAI Framework element
    assets: []
    capabilities: [html]
    catalogue: { group: data, label_key: shop.block.product_card }
    data_bindings: { item: { shapes: [item] } }
    server: Larena\Shop\Site\ProductCardBlock               # optional, Larena only
words:
  ru: { shop.block.product_card: Карточка товара }
  en: { shop.block.product_card: Product card }
```

Every key of a block but `server` is a field of the Framework's type manifest: the block is held to
`composition-type-manifest.v1.schema.json` of the pinned delivery (`resources/structured-content`, a byte copy named in
`tests/Fixtures/structured-content-conformance/PIN.json`). `schema` and `schema_version` are added by Layout.

Larena's rules on top of the schema:

| Rule | Problem code |
|---|---|
| The type is `<namespace>.<name>`, the namespace is the package's, not a built-in type's (`layout`, `content`, `element`, `form`…) | `type_not_in_namespace`, `namespace_reserved`, `declared_twice` |
| The view is a ready Framework element: `renderer.kind: custom-element`, an `sf-*` tag. No JavaScript renderer of a package's own, no site block (`composed`) | `renderer_not_framework_element`, `composed_not_a_package_block` |
| The catalogue names a group (`text, media, elements, layout, page-parts, marketing, data, forms` or the namespace) and a word | `catalogue_group_unknown`, `catalogue_word_missing` |
| Every word the block names is in the namespace and has an English text in `words` | `word_not_in_namespace`, `word_missing`, `word_invalid` |
| Data bindings and runtime states name the Framework's data shapes (`data.shapes` of the delivery's `composition-blocks.v1.json`: `item, cards, gallery, section_title, menu, pagination`) | `data_shape_unknown` |
| Data and props schemas use only the JSON Schema the Framework's renderer reads; props are closed and printable as attributes (no `on…`, `class`, `style`, `id`, `is`, `slot`) | `…_keyword_unsupported`, `props_schema_open`, `prop_name_not_an_attribute` |
| Variants are valid nodes of the type | `variant_invalid` |
| `server` names a class implementing `Larena\Layout\Contracts\BlockServerRenderer` | `server_invalid` |

A block that breaks a rule is left out; the file's other blocks stay. `BlockRegistry::problems()` lists what was left
out (`package:type:code`). A package's mistake never stops a page or the application.

## Seeing them: «Библиотека → Блоки»

`Larena\Layout\Blocks\BlockLibrary` reads the registry for the admin, nothing more: `rows($locale)` gives every block
a page may hold — the built-in types first, then the packages' blocks — with its name (the editor's word), catalogue
group (none for a type the catalogue does not offer), package (empty for a built-in type), form of data (`none`,
`record`, `list` or `tree`, the largest of its bindings' data shapes: a shape with a list is a list, a list whose items
hold `children` a tree), view (the `sf-*` tag; empty for a built-in type) and server class; `problems()` gives
`problems()` of the registry taken apart (`package`, `type`, `code`, `detail`). The admin draws them (larena/admin,
`/admin/library/blocks`).

## Registering

Where Layout is installed, the package registers its file when the registry is made (as metrics are registered):

```php
if (class_exists(\Larena\Layout\Blocks\BlockRegistry::class)) {
    $this->app->afterResolving(\Larena\Layout\Blocks\BlockRegistry::class,
        static fn ($blocks) => $blocks->declare('larena/shop', __DIR__.'/../../blocks.yaml'));
}
```

Layout's provider gives one `BlockRegistry` and binds `DocumentHtml` and `Renderer` over it, so the site page that
shows an editor document draws the declared blocks with no change in Root.

## Drawing on the server

- Without `server`, a block is drawn as the Framework's renderer draws a custom element in a browser:
  `<sf-tag prop="value">slots</sf-tag>`, every value escaped; the element comes to life in the browser.
- With `server`, Layout calls the owner's class (made by the container) with a `ServerBlock`: type, node id, element,
  data, props, the drawn slots, the page's language, embedded or not. The answer must be one element of the declared
  tag (`block_render_invalid` otherwise); an exception is `block_render_failed` and is not told on the page; `null` is
  `renderer_unavailable`. Each refuses the page whole, as any block a server cannot draw: a page is drawn whole or not
  at all, and the publication check (`DocumentHtml::notShown()`) names the block by its word.
- Each such refusal is logged once at error level, `layout_program_block_not_drawn`, with `block`, `package`,
  `renderer` (the class) and `reason`: `server_unavailable`, `failed` (plus `failure`: the exception's class only),
  `empty`, `wrong_element`. Nothing of the page, the node or the exception's message is written.

The node is checked against the block's manifest (data, props, slots) before any drawing.

## Data of a block

A host that draws a page with data hands the renderer a reader (`DocumentHtml::of(..., data: $reader)`;
`SourcePort::drawing($actor, $context)` is that reader over the source port). For each binding of a node to a target
its manifest declares in `data_bindings` (a runtime binding, owner `section`, is the browser's), the reader gets the
binding, its settings (the node's `simai.composition:data` entry for the target) and the shape (the settings' own, else
the first the target takes) and answers `{state, data}`. The server class finds the data in `ServerBlock::$bindings`
and the state in `ServerBlock::$states` by target: `ready`, `empty` (a list shape's empty list, else null) or `error`
(no data: the source failed, the reader threw or answered another state). A source never refuses the page. Root reads
as the page's visitor (published records, public fields).

One owner may have several kinds of source, each owning its own ids (a storage's lists `storage:…` and its trees
`menu:…`): a binding finds its kind by its owner and its source id, the first kind added that owns the id.

Before a page's document is saved, `SourcePort::refusals($author, $document, $current)` says which bindings the author
may not keep: a source not among the author's `sources()`, a shape the source does not give, a binding or settings of
the wrong form. A binding the page already held unchanged is the author's to keep.

What «unchanged» means: the same node id, the same binding (owner, source, target) and the same settings, found in any
of the page's documents the host passes as `$current`. Where the node stands is not part of it, on purpose: an editor
who may not choose that source may still move the block on the page or copy it to another language of the same page.
Neither widens what is shown: the query is the binding with its settings, the same as before, and the page reads it as
its visitor. Copying the block to another page, changing its source or its settings, or a new node id is asked. Root
asks it for every write of a page document, whoever writes it (Storage's `CompositionWriteCheck`: the page editor, the
record card, the administration API), and again before a publication for the person who publishes, with what the site
already shows as kept.

Behind a caching proxy: the blocks' data is read as the visitor for everyone and varies by nothing. A page's own lists
(Root's list blocks and menus) are read as the request's reader, so Root answers a signed-in person `Cache-Control:
private, no-store` with `Vary: Cookie`, and a visitor's copy of a page with such lists `Vary: Cookie`: a shared cache
keeps it for requests without the session cookie only. A proxy that ignores `Vary` must not cache requests that carry
the session cookie.

## What is not here yet

- Sources other than a storage's lists and trees (files, program, static): `StorageSource` answers the lists; a host adds
  more kinds with `SourcePort::add()` (Root adds the site's trees as `menu` sources, owner `larena/storage`).
- The editor's catalogue: `BlockRegistry::manifests()` and `words()` are what a host hands `sf-editor` (`types`,
  `words`); the editor page does not pass them yet.
- A check that the `sf-*` tag exists in the installed delivery: Layout has no path to the delivery; the tag is held to
  the name rule only.
