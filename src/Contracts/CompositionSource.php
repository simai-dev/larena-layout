<?php

declare(strict_types=1);

namespace Larena\Layout\Contracts;

/**
 * One kind of data source a block with data reads from, behind the Framework's source port
 * (`simai.composition.source-port`, Sources\SourcePort): a site's storages first; trees, files and a package's
 * program later. A kind answers the bindings whose `owner` is its owner(); the ids of its sources carry its prefix
 * (owns()), because the editor asks for a source's fields by the id alone. One owner may have several kinds (a
 * storage's lists and its trees), each owning its own ids.
 *
 * Every answer is the actor's. A source the actor may not choose is not among its sources and has no fields; data is
 * read as the actor reads it in the source (a record hidden from them never reaches them through a block).
 */
interface CompositionSource
{
    /** The `owner` of the bindings this kind answers (`larena/storage`). */
    public function owner(): string;

    /** Whether a source id is one of this kind's. */
    public function owns(string $source): bool;

    /**
     * The sources the actor may choose: each `{id, label, shapes, presets?}` — the Framework's data shapes it gives and,
     * when it has them, presets `{id, shape, mapping}`, a ready mapping of the shape's fields to the source's fields.
     * The port holds each entry to the Framework's rules and leaves out one that breaks them.
     *
     * @return list<array<string, mixed>>
     */
    public function sources(string $actor): array;

    /**
     * The fields of one of the actor's sources, each `{key, label, type?}`; null when it is not one of them.
     *
     * @return list<array<string, mixed>>|null
     */
    public function fields(string $actor, string $source): ?array;

    /**
     * The data of a binding in a shape, read as the actor reads the source: `ready` with the data, `empty` when nothing
     * matches, `unavailable` when it cannot be read now or is not the actor's. The port checks the data against the
     * shape; a kind never throws for a reader's request.
     *
     * @param array<string, mixed> $settings the binding's settings (the node's `simai.composition:data` entry)
     * @param array{preview?: bool, locale?: ?string, current_record?: ?string, node?: array<string, string>, page?: ?string} $context
     *        `preview`: an editor is choosing (the source must be one of the actor's sources), else a page is drawn for
     *        its reader; the page's language, its record, its address's parameters and the page being drawn (a menu
     *        marks where the reader stands by it)
     * @return array<string, mixed> `{state: ready | empty | unavailable, data}`
     */
    public function read(string $actor, string $source, string $shape, array $settings, array $context = []): array;
}
