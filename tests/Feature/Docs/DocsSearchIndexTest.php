<?php

declare(strict_types = 1);

use App\Http\Controllers\Docs\DocsSearchIndexController;
use App\Services\Docs\DocsRegistry;
use App\Services\Docs\MarkdownRenderer;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir() . '/docs-search-' . uniqid();

    File::ensureDirectoryExists("{$this->root}/system/01-setup");
    File::put("{$this->root}/system/01-setup/projects.md", <<<'MD'
        ---
        title: Projects
        section: Setup
        order: 1
        ---

        Intro about projects.

        ## Create a project

        Pick a name.

        ### Choose a color

        Colors help <strong>scanning</strong>.

        ## Archive a project

        Archived projects stop tracking.
        MD);

    $this->entries = fn(): array => json_decode(
        (new DocsSearchIndexController())('system', new DocsRegistry([
            'system' => ['title' => 'System', 'path' => 'docs', 'directory' => "{$this->root}/system"],
        ]), app(MarkdownRenderer::class))->getContent(),
        true,
    );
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
        ->and($entries[0])->toMatchArray(['section' => 'Setup', 'page' => 'Projects', 'heading' => null, 'subheading' => null, 'text' => 'Intro about projects.']);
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

test('the index is cached until a page file changes', function (): void {
    $first = ($this->entries)();

    File::put("{$this->root}/system/01-setup/projects.md", str_replace('Pick a name.', 'Pick a title.', File::get("{$this->root}/system/01-setup/projects.md")));
    touch("{$this->root}/system/01-setup/projects.md", time() + 10);

    $second = ($this->entries)();

    expect(collect($first)->firstWhere('id', 'projects#create-a-project')['text'])->toBe('Pick a name.')
        ->and(collect($second)->firstWhere('id', 'projects#create-a-project')['text'])->toBe('Pick a title.');
});
