<?php

declare(strict_types=1);

require __DIR__ . '/../tests/bootstrap.php';

$tests = [
    __DIR__ . '/../tests/Unit/AdminLayoutRecipeTest.php',
    __DIR__ . '/../tests/Unit/LayoutContractTest.php',
    __DIR__ . '/../tests/Unit/LayoutFailsClosedTest.php',
    __DIR__ . '/../tests/Unit/InMemoryLayoutRuntimeTest.php',
    __DIR__ . '/../tests/Unit/InMemoryPageBuilderRuntimeTest.php',
    __DIR__ . '/../tests/Unit/PageCompositionRuntimeTest.php',
    __DIR__ . '/../tests/Unit/FrameworkCompositionProjectorTest.php',
    __DIR__ . '/../tests/Unit/FrameworkRecipeCompilerTest.php',
    __DIR__ . '/../tests/Unit/PageAssemblyDescriptorTest.php',
    __DIR__ . '/../tests/Unit/StorageListBindingTest.php',
    __DIR__ . '/../tests/Unit/StorageListPageBlocksTest.php',
    __DIR__ . '/../tests/Unit/PageContentBlocksTest.php',
    __DIR__ . '/../tests/Unit/LayoutArtifactNormalizerTest.php',
    __DIR__ . '/../tests/Unit/LayoutArtifactResolverTest.php',
    __DIR__ . '/../tests/Unit/LayoutArtifactInputResolverTest.php',
    __DIR__ . '/../tests/Unit/RegionInheritanceResolverTest.php',
    __DIR__ . '/../tests/Unit/ArtifactRegionInheritanceModesTest.php',
    __DIR__ . '/../tests/Unit/ArtifactRegionPlacementProjectorTest.php',
    __DIR__ . '/../tests/Unit/InheritedArtifactRecipeTest.php',
    __DIR__ . '/../tests/Unit/RegionsScopeProjectionTest.php',
    __DIR__ . '/../tests/Unit/PdoCompiledPageSnapshotStoreTest.php',
    __DIR__ . '/../tests/Unit/CompiledPageSnapshotCatalogTest.php',
    __DIR__ . '/../tests/Unit/FrameworkCanonicalJsonTest.php',
    __DIR__ . '/../tests/Unit/PackageLayoutArtifactCatalogTest.php',
    __DIR__ . '/../tests/Unit/FrameworkNodeRecipeResolverTest.php',
    __DIR__ . '/../tests/Unit/PageRenderPlanTest.php',
    __DIR__ . '/../tests/Unit/StructuredContentKitTest.php',
    __DIR__ . '/../tests/Unit/StructuredContentConformanceTest.php',
    __DIR__ . '/../tests/Unit/DocumentHtmlTest.php',
    __DIR__ . '/../tests/Unit/EditorPageRendererTest.php',
    __DIR__ . '/../tests/Unit/TableLookTest.php',
    __DIR__ . '/../tests/Unit/ProgramBlocksTest.php',
    __DIR__ . '/../tests/Unit/BlockLibraryTest.php',
    __DIR__ . '/../tests/Unit/SourcePortTest.php',
    __DIR__ . '/../tests/Unit/InheritedPageAssemblyTest.php',
    __DIR__ . '/../tests/Unit/LayoutBlocksComparerTest.php',
    __DIR__ . '/../tests/Integration/PageDescriptorPersistenceTest.php',
    __DIR__ . '/../tests/Integration/LayoutArtifactPersistenceTest.php',
    __DIR__ . '/../tests/Integration/FrameworkRecipeSnapshotPersistenceTest.php',
    __DIR__ . '/../tests/Feature/LayoutServiceProviderMigrationTest.php',
    __DIR__ . '/../tests/Feature/LayoutServiceProviderBindingTest.php',
];

foreach ($tests as $test) {
    require $test;
}

echo "Larena Layout unit tests passed.\n";
