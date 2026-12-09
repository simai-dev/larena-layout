# Structured content on a server

Owner decision 2026-11-01: SIMAI Framework structured content (a Composition Document,
`simai.composition.document`, profile `structured-content`, with `content.*` nodes) is drawn on a server by
Larena, here in Layout. Static Docara has no PHP renderer; dynamic Docara is built on Larena.

```php
use Larena\Layout\StructuredContent\Renderer;

$document = json_decode($json, false);           // objects, not arrays: {} and [] stay apart
$page = (new Renderer())->render($document);      // a layout with a content.outlet: render($layout, content: $page)
$page->html;         // '' when the Document is invalid
$page->assets;       // the Framework assets the drawn types need, sorted
$page->diagnostics;  // [{code, path, message}]
```

`Validator::validate($document)` alone gives what validation finds.

## The contract

The Framework's conformance kit is the contract. A page drawn here and a page drawn by the Framework's
JS renderer are the same page. The kit lives in `tests/Fixtures/structured-content-conformance`. `PIN.json` names
the ui-source revision it was copied from and the sha256 of every file. That revision is the one the Framework
delivery Larena pins was built from (larena/ui `resources/sf/runtime-lock.json`, `ui.source_revision`); `PIN.json`
names the delivery too.

The type manifests are the delivery's own contract files, copied byte for byte into `resources/structured-content`:
`composition-types.v1.json` (the manifests) and `composition-blocks.v1.json` (the parameter sets). `PIN.json` holds
their sha256, which is the delivery file's. `TypeRegistry::fromContracts($directory)` reads the same two files from
any directory, a delivery's `distr/core/contracts` included; Layout itself has no path to an installed delivery.

- `StructuredContentKitTest` keeps the copies as pinned, and checks the PHP reading of the kit's comparison rule
  (`tests/Support/ConformanceHtml.php`) against `normalization.json`. With `SIMAI_UI_ROOT` set it also holds the two
  contract files to the delivery's;
- `StructuredContentConformanceTest` runs every case. Each case is checked for validity, HTML under the comparison
  rule, the diagnostics as a multiset of (code, path), and the assets as a set;
- `EditorPageRendererTest` holds the layout types (`layout.page`, `layout.section`, `layout.area`,
  `layout.columns`, `layout.container`, `layout.grid`, `layout.spacer`), the embedded mode and media references.
  TEMPORARY: the Framework ships no conformance kit for the `ui-layout` profile (its kit 4.0.0 does not carry
  that profile either), so these are Layout's own cases, written from the Framework's code and its own tests; they
  are removed when a kit of the layout profile appears in the Framework's delivery. The copies of the delivery's
  contract files in `resources/structured-content` are TEMPORARY too: removed when Root hands Layout the path to
  the manifests of the installed delivery (an open method for the delivery root in larena/ui).

To move to a new pair, copy `contracts/conformance/structured-content` from ui-source at the pair's source
revision, copy the two contract files from the delivery, rewrite `PIN.json`, and make the cases pass. A case that
looks wrong is a question for the Framework, not a place to diverge.

## A page of the block editor

```php
$page = (new Renderer())->render($document, embedded: true, media: $addresses);
```

- `embedded`: the host's page holds the main landmark, so `layout.page` and a main `layout.region` are plain
  elements marked `data-sf-composition-landmark="main"`. The Renderer never writes `html`, `head` or `body`.
- Layout parameters (`width`, `columns`, `gap`, `padding_*`, `background`, `align`, `hidden`, a value or a value
  per screen `{xs: 1, md: 2}`) become the Framework's utility classes, as the manifests declare them
  (`x-simai-utility`). No style attribute is written, and no class comes from a Document.
- `media` (`MediaAddresses`): a picture's `src` or a file's `href` stored as `media:<id>` is drawn from the address
  the host gives for the reader. With none the block keeps its place (`data-sf-media-unresolved`) and
  `media_unresolved` is reported; the page is drawn all the same.
- `$page->notices`: what was left out on purpose (a preserved `content.foreign` block, an author's own class).

`DocumentHtml::of($array, embedded: true, media: $addresses)` takes a stored Document (a PHP array) and gives the
HTML only when the Document was drawn whole.

## What is not here

- The smart element and form types (`element.*`, `form.*`) print smart elements held to the elements' own
  manifests; that printer is not here. They draw nothing and report `renderer_unavailable`.
- A block's own modifiers (classes an author adds, the extension `simai.composition:modifiers`) are never printed:
  the Framework checks each against its utility rules, which a server does not have. Each is a notice.
- Registered types (`content.diagram`, `content.math`) are drawn by a host. Here they draw nothing and report
  `renderer_unavailable` at `node:<id>`; their assets are still named.
- A ui-layout `layout.scope`: its ports and routes are the Framework's. It is not validated or drawn here.
- File sizes use ICU (`ext-intl`) for the locale's digits and grouping. Without it they read as plain numbers.

## What is temporary, and the one guard of a publication

- The three required parents (`content.list-item` in `content.list`, `content.tab` in `content.tabs`, `content.step`
  in `content.steps`) are a copy of Layout's own in `TypeRegistry`: the Framework does not give them as data.
  TEMPORARY, removed when the Framework publishes the parents in its contract.
- An author's own classes (`simai.composition:modifiers`) are never printed on a server: a class that cannot be
  checked against the delivery's rules is left out and reported as a notice (`modifier_rules_unavailable`), as a
  browser without the rules leaves it out. The page is drawn without it. The delivery does carry the utility
  rules as data (`distr/rule/rule.json`; not declared public, the fallback is `distr/core/css/utility.full.css`),
  so printing the classes that pass them is the next batch, together with the open path to the delivery.
- A host cannot take a type out of the block editor's catalogue today, so a person can put a block on a page that
  a server does not print (`element.*`, `form.*`, `layout.scope`, a diagram, a formula). The refusal at
  publication is the only guard: `DocumentHtml::notShown()` names such blocks, the host's publication check
  refuses the publication (and a rollback) with the block's name, and the draft stays. Nothing else keeps such a
  page from the site; a host that publishes past that check gets a page that is not drawn at all.
