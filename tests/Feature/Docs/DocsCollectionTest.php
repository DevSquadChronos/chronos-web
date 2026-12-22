<?php

declare(strict_types = 1);

use App\DTO\Docs\DocsPage;
use App\Services\Docs\DocsCollection;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->docsDirectory = sys_get_temp_dir() . '/docs-collection-' . uniqid();
    File::makeDirectory($this->docsDirectory);

    $this->writePage = function (string $path, string $contents): void {
        File::ensureDirectoryExists(dirname("{$this->docsDirectory}/{$path}"));
        File::put("{$this->docsDirectory}/{$path}", $contents);
    };

    $this->makeCollection = fn(string $directory): DocsCollection => new DocsCollection(key: 'test', title: 'Test docs', path: 'docs/test', directory: $directory);

    $this->frontMatter = fn(string $title, string $section, int $order): string => "---\ntitle: {$title}\nsection: {$section}\norder: {$order}\n---\n\nBody of {$title}.\n";
});

afterEach(function (): void {
    File::deleteDirectory($this->docsDirectory);
});

test('sections follow the numeric folder prefix and pages follow order then title', function (): void {
    ($this->writePage)('10-reference/users.md', ($this->frontMatter)('Users', 'Reference', 1));
    ($this->writePage)('02-auth/keys.md', ($this->frontMatter)('Keys', 'Authentication', 2));
    ($this->writePage)('02-auth/tokens.md', ($this->frontMatter)('Tokens', 'Authentication', 1));
    ($this->writePage)('02-auth/basics.md', ($this->frontMatter)('Basics', 'Authentication', 1));
    ($this->writePage)('01-start/intro.md', ($this->frontMatter)('Intro', 'Getting Started', 1));

    expect((($this->makeCollection)($this->docsDirectory))->navigation())->toBe([
        ['section' => 'Getting Started', 'pages' => [['slug' => 'intro', 'title' => 'Intro', 'url' => url('docs/test/intro')]]],
        ['section' => 'Authentication', 'pages' => [
            ['slug' => 'basics', 'title' => 'Basics', 'url' => url('docs/test/basics')],
            ['slug' => 'tokens', 'title' => 'Tokens', 'url' => url('docs/test/tokens')],
            ['slug' => 'keys', 'title' => 'Keys', 'url' => url('docs/test/keys')],
        ]],
        ['section' => 'Reference', 'pages' => [['slug' => 'users', 'title' => 'Users', 'url' => url('docs/test/users')]]],
    ]);
});

test('pages sharing a group become one submenu placed at the first member', function (): void {
    $page = fn(string $title, int $order, ?string $group = null): string => "---\ntitle: {$title}\nsection: API\norder: {$order}\n" . ($group === null ? '' : "group: {$group}\n") . "---\n\nBody.\n";

    ($this->writePage)('01-api/users.md', $page('Users', 1));
    ($this->writePage)('01-api/list-projects.md', $page('List projects', 2, 'Projects'));
    ($this->writePage)('01-api/create-project.md', $page('Create project', 3, 'Projects'));
    ($this->writePage)('01-api/tasks.md', $page('Tasks', 4));

    $docs = ($this->makeCollection)($this->docsDirectory);

    expect($docs->navigation())->toBe([
        ['section' => 'API', 'pages' => [
            ['slug' => 'users', 'title' => 'Users', 'url' => url('docs/test/users')],
            ['group' => 'Projects', 'pages' => [
                ['slug' => 'list-projects', 'title' => 'List projects', 'url' => url('docs/test/list-projects')],
                ['slug' => 'create-project', 'title' => 'Create project', 'url' => url('docs/test/create-project')],
            ]],
            ['slug' => 'tasks', 'title' => 'Tasks', 'url' => url('docs/test/tasks')],
        ]],
    ])->and($docs->find('list-projects')->group)->toBe('Projects')
        ->and($docs->find('users')->group)->toBeNull()
        ->and($docs->neighbours($docs->find('list-projects')))->toBe([
            'previous' => ['slug' => 'users', 'title' => 'Users', 'url' => url('docs/test/users')],
            'next'     => ['slug' => 'create-project', 'title' => 'Create project', 'url' => url('docs/test/create-project')],
        ]);
});

test('a group split by another page throws', function (): void {
    foreach ([['a', 1, "group: G\n"], ['b', 2, ''], ['c', 3, "group: G\n"]] as [$slug, $order, $group]) {
        ($this->writePage)("01-api/{$slug}.md", "---\ntitle: {$slug}\nsection: API\norder: {$order}\n{$group}---\n\nBody.\n");
    }

    expect(fn() => (($this->makeCollection)($this->docsDirectory))->pages())
        ->toThrow(InvalidArgumentException::class, 'Docs group [G] in section [API] must be contiguous');
});

test('page exposes parsed front matter and the markdown body', function (): void {
    ($this->writePage)('01-start/intro.md', "---\ntitle: \"Intro: the start\"\nsection: Getting Started\norder: 3\ndescription: A lead.\n---\n\nHello.\n");

    $page = (($this->makeCollection)($this->docsDirectory))->find('intro');

    expect($page)->toBeInstanceOf(DocsPage::class)
        ->title->toBe('Intro: the start')
        ->section->toBe('Getting Started')
        ->order->toBe(3)
        ->description->toBe('A lead.')
        ->body->toBe("Hello.\n");
});

test('neighbours cross section boundaries and stop at both ends', function (): void {
    ($this->writePage)('01-start/intro.md', ($this->frontMatter)('Intro', 'Getting Started', 1));
    ($this->writePage)('02-auth/keys.md', ($this->frontMatter)('Keys', 'Authentication', 1));
    ($this->writePage)('03-ref/users.md', ($this->frontMatter)('Users', 'Reference', 1));

    $docs = ($this->makeCollection)($this->docsDirectory);

    expect($docs->neighbours($docs->find('intro')))->toBe(['previous' => null, 'next' => ['slug' => 'keys', 'title' => 'Keys', 'url' => url('docs/test/keys')]])
        ->and($docs->neighbours($docs->find('keys')))->toBe(['previous' => ['slug' => 'intro', 'title' => 'Intro', 'url' => url('docs/test/intro')], 'next' => ['slug' => 'users', 'title' => 'Users', 'url' => url('docs/test/users')]])
        ->and($docs->neighbours($docs->find('users')))->toBe(['previous' => ['slug' => 'keys', 'title' => 'Keys', 'url' => url('docs/test/keys')], 'next' => null]);
});

test('find returns null for unknown slugs and files outside a section folder are not pages', function (): void {
    ($this->writePage)('README.md', '# Authoring');
    ($this->writePage)('01-start/intro.md', ($this->frontMatter)('Intro', 'Getting Started', 1));
    ($this->writePage)('01-start/deeper/nested.md', ($this->frontMatter)('Nested', 'Getting Started', 2));

    $docs = ($this->makeCollection)($this->docsDirectory);

    expect($docs->find('README'))->toBeNull()
        ->and($docs->find('nested'))->toBeNull()
        ->and($docs->find('../README'))->toBeNull()
        ->and($docs->pages())->toHaveCount(1);
});

test('a missing directory yields no pages', function (): void {
    expect((($this->makeCollection)($this->docsDirectory . '/missing'))->pages())->toBeEmpty();
});

test('invalid pages throw naming the offending file', function (array $files, string $message): void {
    foreach ($files as $path => $contents) {
        ($this->writePage)($path, $contents);
    }

    expect(fn() => (($this->makeCollection)($this->docsDirectory))->pages())
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no front matter'   => [['01-a/page.md' => "# Just markdown\n"], '01-a/page.md'],
    'missing title'     => [['01-a/page.md' => "---\nsection: A\norder: 1\n---\nBody"], 'front matter [title]'],
    'missing section'   => [['01-a/page.md' => "---\ntitle: T\norder: 1\n---\nBody"], 'front matter [section]'],
    'bad order'         => [['01-a/page.md' => "---\ntitle: T\nsection: A\norder: first\n---\nBody"], 'front matter [order]'],
    'bad slug'          => [['01-a/Bad_Slug.md' => "---\ntitle: T\nsection: A\norder: 1\n---\nBody"], '01-a/Bad_Slug.md'],
    'unprefixed folder' => [['intro/page.md' => "---\ntitle: T\nsection: A\norder: 1\n---\nBody"], 'intro/page.md'],
    'duplicate slug'    => [[
        '01-a/page.md' => "---\ntitle: T\nsection: A\norder: 1\n---\nBody",
        '02-b/page.md' => "---\ntitle: T\nsection: B\norder: 1\n---\nBody",
    ], 'Docs slug [page]'],
    'duplicate section prefix' => [[
        '02-auth/keys.md'     => "---\ntitle: Keys\nsection: Authentication\norder: 1\n---\nBody",
        '02-billing/plans.md' => "---\ntitle: Plans\nsection: Billing\norder: 1\n---\nBody",
    ], 'share one numeric prefix'],
    'mixed section labels' => [[
        '01-a/one.md' => "---\ntitle: One\nsection: A\norder: 1\n---\nBody",
        '01-a/two.md' => "---\ntitle: Two\nsection: B\norder: 2\n---\nBody",
    ], 'must share one [section] label'],
]);

test('the app url token in a page body is replaced with the configured APP_URL', function (): void {
    config(['app.url' => 'https://chronos.example.com/']);

    ($this->writePage)('01-start/intro.md', "---\ntitle: Intro\nsection: Getting Started\norder: 1\n---\n\ncurl {{ app_url }}/api/external/users\n");

    $page = (($this->makeCollection)($this->docsDirectory))->find('intro');

    expect($page->body)->toContain('curl https://chronos.example.com/api/external/users')
        ->not->toContain('{{ app_url }}');
});

test('blank lines in the front matter are ignored', function (): void {
    ($this->writePage)('01-start/intro.md', "---\ntitle: Intro\n\nsection: Start\norder: 1\n---\n\nBody.\n");

    expect((($this->makeCollection)($this->docsDirectory))->navigation())->toBe([
        ['section' => 'Start', 'pages' => [['slug' => 'intro', 'title' => 'Intro', 'url' => url('docs/test/intro')]]],
    ]);
});

test('a missing directory has an empty fingerprint', function (): void {
    expect((($this->makeCollection)("{$this->docsDirectory}/missing"))->fingerprint())->toBeEmpty();
});
