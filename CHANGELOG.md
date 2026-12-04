# Changelog

## Unreleased

- Оформление сайта (модель сайта, блок 7): настройки сайта `site.appearance.color` с палитрой `site.appearance.palette` (CSS-переменные, которые дал генератор темы Framework), `font` (sans/serif Framework), `scheme` (как в системе/светлая/тёмная — для посетителя без своего выбора), `corners` (шаг скругления Framework 0–4) — `Appearance\SiteAppearance`; видны посетителям после «Опубликовать». `SiteAppearance::boot()` — скрипт до первой отрисовки: только токены `--sf-*` с простыми значениями цвета, `data-sf-font`, класс схемы. Тексты ru/en `appearance`.
- Шаблон документации как у Docara, на тех же компонентах SIMAI Framework (вопрос владельца 04.12; `docs/project-management/docara-on-larena/docara-look-gap.md`). Статья: шапка `sf-header-site` (место логотипа — текст и картинки области «шапка», её меню — строка `sf-menu`, справа поиск, `sf-language` только с языками, на которых страница написана, кнопка настроек чтения и «Войти»); дерево `sf-menu` `documentation-tree` колонкой 18rem слева (открыта ветка текущей страницы, остальные свёрнуты; без скрипта — список ссылок); статья — основная колонка; «На этой странице» колонкой 12rem справа от xl, ниже — кнопкой над статьёй (`sf-contents` sheet); `sf-pager` карточками «Предыдущая / Следующая» (без скрипта — ссылки `rel=prev/next`). Настройки чтения `sf-settings`: тема (как в системе / светлая / тёмная — `SF.Loader.setTheme`), размер шрифта (`SF.displaySettings`, 100/125/150), режим чтения (дерево и оглавление уходят, хранится в браузере). Каталог — та же шапка с поиском по всем документациям. Нужен Root с `documentation.header` и `documentation.languages` (SitePageShell, site-page). Подписи ru и en.
- Оглавление статьи документации «На этой странице» (показ В1): шаблон `larena-docs-article` рисует справа `sf-contents` Framework (layout auto: колонка на широком экране, кнопка на узком) из `documentation.contents` — [{id, text, level}] разделов страницы с их якорями, которые кладёт приложение; ссылки работают и без скрипта; при одном разделе и меньше оглавления нет. Тексты `site.documentation.contents` ru/en.
- Шапка документации (`larena-docs-article`, `larena-docs-catalog`) показывает читателя справа (показ В1, R1): гостю — «Войти» на вход сайта с возвратом на эту страницу, вошедшему — имя и «Выйти» (POST на выход сайта с токеном сессии). Данные — `documentation.reader` от приложения (Root `SiteReaderAccount`); без них шапка как раньше. Новый шаблон `site/documentation/reader.blade.php`, тексты ru/en `site.documentation.reader.*`, только готовые классы и `sf-button` Framework.

## Snapshot catalog candidate — 2026-09-17

- Add optional authorized digest-keyset history for PDO and file compiled snapshots, without changing activation or rollback interfaces.
- Validate retained payload integrity before returning summaries; never expose rendered HTML or dependency data in catalog results.

## Unreleased

- Documentation article: the crumbs are the Framework's `sf-breadcrumbs` (a numbered list before); the search has one trigger, the «Поиск по документации» button with mod+k and / (the icon twin showed beside it, the width classes not being on the site).
- The documentation templates' views moved from `site/docs/` to `site/documentation/` (and their strings from `site.docs.*` to `site.documentation.*`): the distribution build leaves out every `docs` folder, so 1.7.25 shipped without them and a page on these templates failed with «View [site.docs.article] not found».
- The documentation search is the Framework's search window `sf-search` (port `simai.search-port` 1.2.0, pair ui-a2bff293ba2a) with a host in the page that asks the site's search as JSON: inside a documentation one list of that documentation (`area`), on the metadocumentation every documentation the reader may read as scopes, each hit in the group of the one it is from; snippets go as plain text, «Все результаты» leads to the full results page, a query shorter than two characters is refused with `site.docs.short`, a failed search answers `unavailable`. Without script a plain form to the results page. Triggers: a wide «Поиск» button (`md` and up) and an icon button, shortcut mod+k and /.
- Two documentation templates (Docara on Larena, stage «Э3», vision §3, §10; temporary view until the Framework's documentation components): `larena-docs-article` («Документация: статья») draws the documentation's own menu at the start, the crumbs, a search in this documentation only, the page's own part and «назад / вперёд»; `larena-docs-catalog` («Документация: каталог») draws the page's own part, a search over every documentation the reader may read and a card for each documentation. Each has the header, side column and footer areas, chosen by the setting `layout.template` as any template, and reads `$documentation` from the application (Root's SitePageDocumentation); without it the article is the side-column template. The search window answers as one types from the site's search as JSON (`/search?format=json&area=…`), Enter opens the full results page, and without script it is a plain form. `SiteTemplateCatalog::DOCS_ARTICLE`, `DOCS_CATALOG`, `DOCS`.
- Structured content drawn on a server (owner decision 2026-11-01: the shared PHP renderer of SIMAI Framework structured content lives in Larena, in Layout). `StructuredContent\Renderer::render($document, content: $page)` validates and draws a Composition Document (`simai.composition.document`, profile `structured-content`) as the Framework's `SF.Composition.render` does: the same HTML for every built-in content type, the same assets, the same diagnostics; `StructuredContent\Validator::validate()` is `SF.Composition.validate`. `content.html` is cleaned by the html@1 subset (`RichTextSubset`, the Framework's html-subset.mjs), a file size reads in the Document's language through ICU (`FileSize`, ext-intl suggested). Built-in registry only: content.diagram and content.math report `renderer_unavailable`, as does a ui-layout `layout.scope`, whose routing stays the Framework's. The Framework's conformance kit 1.0.0 (ui-source 1fcaa1e0d980, 259 cases) is copied into `tests/Fixtures/structured-content-conformance` with `PIN.json` (revision and sha256 of every file and of `resources/structured-content/built-in-types.json`, the Framework's built-in type manifests at that revision); `StructuredContentKitTest` holds the copy and the comparison rule (normalization.json), `StructuredContentConformanceTest` passes every case. Guide: `docs/developer/structured-content-renderer.md`.
- A site page's blocks in its record (larena-specs `docs/architecture/2026-10-29-sites-work-plan.md`, step 1.5; owner decision q-4ede0beabe): `Runtime\PageContentBlockValidator` implements Property's `PropertyContentBlockValidator` for content@1 values. A block type is a block component a page assembly may hold (`PageDescriptorComponentRegistry::hasBlock()`, the host's registry through `PageAssemblyDescriptorNormalizer::components()`); version 1 only (`layout_block_version_unknown`); params follow the assembly's props rules (`PageAssemblyDescriptorNormalizer::props()`, `layout_block_param_invalid:<param>`, `layout_block_params_invalid`); `larena.list` carries its binding's `target` (required, `StorageListBindingQuery::TARGET_PATTERN`) and `query` (`StorageListBindingQuery::normalize()`) as params. An unknown type is Property's `property_content_block_unknown:<type>`. `LayoutServiceProvider` extends the container's `PropertyTypeRegistry` with it (`withContentBlocks`) where Property is installed: `larena/property` is suggested and a development requirement, so Property stays independent of Layout. `Runtime\PageAssemblyContentBlocks::fromAssembly(?array $assembly)` converts a page assembly's content region (`region.main`) to the content@1 list `{type, version: 1, params}` in page order, a list block's binding folded into its params; what content@1 cannot carry (a view, preset or modifiers, other bindings, a list without one `storage_list` binding, list props named `target`/`query`) is refused with `layout_content_block_*:<block id>`. Test `tests/Unit/PageContentBlocksTest.php`.
- Add the `storage_list` page binding (block `larena.list`): a live list of published storage records with a validated query, a host save-time `PageBindingValidator`, and request-time resolution outside the page projection.
- Project layout.regions artifacts into Framework regions, derive layout.scope endpoints from routes and pass product port bindings to the Recipe runtime.

### Added

- Add a versioned `LayoutArtifactStore` and query catalog for reusable page, section and block JSON artifacts.
- Add immutable revision-pinned placement links with many-parent lookup, publication and restoration.
- Project recursively nested artifacts through UI-owned named-slot manifests to Framework Composition Recipe 1.0.1.
- Verify artifact persistence and reinstall on SQLite and disposable MySQL 8.4.
- Read immutable system artifacts through a traversal-safe package catalog and
  resolve database overrides over that catalog.
- Add a no-I/O PHP adapter for the node-only Framework Recipe profile with
  cross-language canonical JSON and Framework node identities.

- Add the Minimal CMS site descriptor and deterministic normalized render plan.
- Reject unknown pages, regions, Smart Component identifiers and binding sources before rendering.
- Preserve an enclosing database transaction while persisting page descriptors through a savepoint.
- Add the canonical Page Assembly v1 normalizer and a compatibility adapter for accepted legacy page descriptors.
- Persist only canonical Page Assembly descriptors, retain immutable revision history and support optimistic-concurrency rollback without reviving the legacy runtime model.
- Compile one approved article scenario through the pinned Simai Framework Composition Recipe runtime.
- Store complete compiled page snapshots, switch them with revision comparison and roll back without changing database schemas.

### Documentation

- Record the accepted Minimal CMS v1 composition ownership and renderer-independent render-plan boundary.
- Document the stable component/view/preset/modifier composition contract used by backend page assembly.
- Explain the boundary between the authored Page Assembly, Framework Recipe and active compiled page snapshot.

### Non-claims

- No runtime behavior, public contract or package version changes are introduced by the B0 preparation.
