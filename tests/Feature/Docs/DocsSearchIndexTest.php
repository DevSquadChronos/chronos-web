<?php

declare(strict_types = 1);

use App\Services\Docs\DocsRegistry;
use App\Services\Docs\DocsSearchIndex;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir() . '/docs-search-' . uniqid();

    File::ensureDirectoryExists("{$this->root}/system/01-setup");
    File::put("{$this->root}/system/01-setup/projects.md", <<<'MD'
        ---
        title: Projects
        section: Setup
        order: 1
        description: Set up and archive projects.
        ---

        Intro about projects.

        ## Create a project

        Pick a name.

        ### Choose a color

        Colors help <strong>scanning</strong>.

        ## Archive a project

        Archived projects stop tracking.

        ```bash
        chronos archive
        ```
        MD);

    $this->entries = fn(): array => app(DocsSearchIndex::class)->entries(new DocsRegistry([
        'system' => ['title' => 'System', 'path' => 'docs', 'directory' => "{$this->root}/system"],
    ])->findOrFail('system'));
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

test('a page is split into its intro and one entry per heading', function (): void {
    $entries = ($this->entries)();

    expect(collect($entries)->pluck('id')->all())->toBe([
        'projects',
        'projects#create-a-project',
        'projects#choose-a-color',
        'projects#archive-a-project',
    ])
        ->and($entries[0])->toMatchArray(['section' => 'Setup', 'page' => 'Projects', 'heading' => null, 'subheading' => null, 'text' => 'Set up and archive projects. Intro about projects.']);
});

test('a subsection entry carries the heading it sits under', function (): void {
    $entry = collect(($this->entries)())->firstWhere('id', 'projects#choose-a-color');

    expect($entry)->toMatchArray([
        'heading'    => 'Create a project',
        'subheading' => 'Choose a color',
        'text'       => 'Colors help scanning.',
    ])->and($entry['url'])->toEndWith('/docs/projects#choose-a-color');
});

test('a heading after a subsection goes back to no subsection', function (): void {
    $entry = collect(($this->entries)())->firstWhere('id', 'projects#archive-a-project');

    expect($entry['heading'])->toBe('Archive a project')->and($entry['subheading'])->toBeNull();
});

test('a code block is indexed without its language label and copy button', function (): void {
    $entry = collect(($this->entries)())->firstWhere('id', 'projects#archive-a-project');

    expect($entry['text'])->toBe('Archived projects stop tracking. chronos archive');
});

test('the index is cached until a page file changes', function (): void {
    $path          = "{$this->root}/system/01-setup/projects.md";
    $modifiedAt    = filemtime($path);
    $createProject = fn(array $entries): string => collect($entries)->firstWhere('id', 'projects#create-a-project')['text'];

    expect($createProject(($this->entries)()))->toBe('Pick a name.');

    File::put($path, str_replace('Pick a name.', 'Pick a title.', File::get($path)));
    touch($path, $modifiedAt);

    expect($createProject(($this->entries)()))->toBe('Pick a name.');

    touch($path, $modifiedAt + 10);

    expect($createProject(($this->entries)()))->toBe('Pick a title.');
});
