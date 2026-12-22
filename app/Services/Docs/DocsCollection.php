<?php

declare(strict_types = 1);

namespace App\Services\Docs;

use App\DTO\Docs\DocsPage;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * One documentation set: the hand-written pages under `<directory>/<NN-section>/<slug>.md`, served below
 * the URL `path`. Navigation is derived from the files' front matter; there is no central nav file.
 */
class DocsCollection
{
    private const string SLUG_PATTERN = '/^[a-z0-9-]+$/';

    private const string SECTION_FOLDER_PATTERN = '/^(\d+)-/';

    /** @var Collection<int, DocsPage>|null */
    private ?Collection $pages = null;

    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly string $path,
        private readonly string $directory,
        public readonly ?string $description = null,
    ) {}

    public function url(): string
    {
        return url($this->path);
    }

    public function pageUrl(DocsPage | string $page): string
    {
        return url($this->path . '/' . ($page instanceof DocsPage ? $page->slug : $page));
    }

    public function markdownUrl(DocsPage | string $page): string
    {
        return $this->pageUrl($page) . '.md';
    }

    /**
     * Changes whenever a page file is added, removed or saved, without parsing any page.
     */
    public function fingerprint(): string
    {
        if (!is_dir($this->directory)) {
            return '';
        }

        $files = (new Finder())->files()->in($this->directory)->depth('== 1')->name('*.md')->sortByName();

        return hash('sha256', collect($files)->map(fn(SplFileInfo $file): string => $file->getRelativePathname() . ':' . $file->getMTime())->implode('|'));
    }

    /**
     * @return Collection<int, DocsPage>
     */
    public function pages(): Collection
    {
        if ($this->pages instanceof Collection) {
            return $this->pages;
        }

        if (!is_dir($this->directory)) {
            return $this->pages = collect();
        }

        $files = (new Finder())->files()->in($this->directory)->depth('== 1')->name('*.md');

        $pages = collect($files)
            ->map(fn(SplFileInfo $file): DocsPage => $this->parse($file))
            ->sortBy([
                ['sectionPosition', 'asc'],
                ['order', 'asc'],
                ['title', 'asc'],
            ])
            ->values();

        $this->guardUniqueSlugs($pages);
        $this->guardUniqueSectionPrefixes($pages);
        $this->guardConsistentSections($pages);
        $this->guardContiguousGroups($pages);

        return $this->pages = $pages;
    }

    public function find(string $slug): ?DocsPage
    {
        return $this->pages()->first(fn(DocsPage $page): bool => $page->slug === $slug);
    }

    public function findOrFail(string $slug): DocsPage
    {
        return $this->find($slug) ?? throw new HttpException(Response::HTTP_NOT_FOUND, "Docs page [{$slug}] not found in collection [{$this->key}].");
    }

    public function firstOrFail(): DocsPage
    {
        return $this->pages()->first() ?? throw new HttpException(Response::HTTP_NOT_FOUND, "Docs collection [{$this->key}] has no pages.");
    }

    /**
     * Each section lists plain page links and, for pages sharing a `group`, one submenu entry
     * placed where the group's first page sits.
     *
     * @return list<array{section: string, pages: list<array{slug: string, title: string, url: string}|array{group: string, pages: list<array{slug: string, title: string, url: string}>}>}>
     */
    public function navigation(): array
    {
        $sections = $this->pages()
            ->groupBy('sectionPosition')
            ->map(fn(Collection $pages): array => [
                'section' => $pages->first()->section,
                'pages'   => $this->entries($pages),
            ])
            ->all();

        return array_values($sections);
    }

    /**
     * @return array{previous: array{slug: string, title: string, url: string}|null, next: array{slug: string, title: string, url: string}|null}
     */
    public function neighbours(DocsPage $current): array
    {
        $pages = $this->pages();
        $index = $pages->search(fn(DocsPage $page): bool => $page->slug === $current->slug);

        $link = fn(?DocsPage $page): ?array => $page instanceof DocsPage ? $this->link($page) : null;

        return [
            'previous' => $index === false ? null : $link($pages->get($index - 1)),
            'next'     => $index === false ? null : $link($pages->get($index + 1)),
        ];
    }

    /**
     * @param Collection<int, DocsPage> $pages
     *
     * @return list<array{slug: string, title: string, url: string}|array{group: string, pages: list<array{slug: string, title: string, url: string}>}>
     */
    private function entries(Collection $pages): array
    {
        $entries = [];

        foreach ($pages->chunkWhile(fn(DocsPage $next, int $key, Collection $chunk): bool => $next->group === $chunk->last()?->group) as $chunk) {
            $group = $chunk->first()?->group;

            if (is_null($group)) {
                foreach ($chunk as $page) {
                    $entries[] = $this->link($page);
                }

                continue;
            }

            $entries[] = ['group' => $group, 'pages' => array_values($chunk->map(fn(DocsPage $page): array => $this->link($page))->all())];
        }

        return $entries;
    }

    /**
     * @return array{slug: string, title: string, url: string}
     */
    private function link(DocsPage $page): array
    {
        return ['slug' => $page->slug, 'title' => $page->title, 'url' => $this->pageUrl($page)];
    }

    private function parse(SplFileInfo $file): DocsPage
    {
        $relative = $file->getRelativePathname();
        $slug     = $file->getFilenameWithoutExtension();

        throw_unless(preg_match(self::SLUG_PATTERN, $slug) === 1, InvalidArgumentException::class, "Docs page [{$relative}]: slug must match [a-z0-9-]+.");

        throw_unless(preg_match(self::SECTION_FOLDER_PATTERN, dirname($relative), $folder) === 1, InvalidArgumentException::class, "Docs page [{$relative}]: section folder needs a numeric prefix like [01-name].");

        [$meta, $body] = $this->splitFrontMatter($relative, $file->getContents());

        $title   = $meta['title'] ?? '';
        $section = $meta['section'] ?? '';
        $order   = filter_var($meta['order'] ?? null, FILTER_VALIDATE_INT);

        throw_if($title === '', InvalidArgumentException::class, "Docs page [{$relative}]: front matter [title] is required.");
        throw_if($section === '', InvalidArgumentException::class, "Docs page [{$relative}]: front matter [section] is required.");
        throw_if($order === false, InvalidArgumentException::class, "Docs page [{$relative}]: front matter [order] must be an integer.");

        return new DocsPage(
            slug: $slug,
            title: $title,
            section: $section,
            sectionPosition: (int) $folder[1],
            order: $order,
            description: ($meta['description'] ?? '') === '' ? null : $meta['description'],
            path: $relative,
            body: str_replace('{{ app_url }}', rtrim((string) config('app.url'), '/'), $body),
            group: ($meta['group'] ?? '') === '' ? null : $meta['group'],
        );
    }

    /**
     * @return array{0: array<string, string>, 1: string}
     * @throws Throwable
     */
    private function splitFrontMatter(string $relative, string $contents): array
    {
        $matched = preg_match('/\A---\R(.*?)\R---[ \t]*(?:\R|\z)(.*)\z/s', $contents, $parts);

        throw_unless($matched === 1, InvalidArgumentException::class, "Docs page [{$relative}]: front matter block is missing.");

        $meta = [];

        foreach (preg_split('/\R/', $parts[1]) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }

            throw_unless(str_contains($line, ':'), InvalidArgumentException::class, "Docs page [{$relative}]: invalid front matter line [{$line}].");

            [$key, $value] = explode(':', $line, 2);

            $meta[trim($key)] = $this->unquote(trim($value));
        }

        return [$meta, ltrim($parts[2], "\r\n")];
    }

    private function unquote(string $value): string
    {
        if (strlen($value) >= 2 && in_array($value[0], ['"', "'"], true) && $value[-1] === $value[0]) {
            return substr($value, 1, -1);
        }

        return $value;
    }

    /**
     * @param Collection<int, DocsPage> $pages
     */
    private function guardUniqueSlugs(Collection $pages): void
    {
        $duplicate = $pages->groupBy('slug')->first(fn(Collection $group): bool => $group->count() > 1);

        throw_if($duplicate instanceof Collection, InvalidArgumentException::class, sprintf('Docs slug [%s] is used by more than one page: %s.', $duplicate?->first()->slug, $duplicate?->pluck('path')->implode(', ')));
    }

    /**
     * @param Collection<int, DocsPage> $pages
     */
    private function guardUniqueSectionPrefixes(Collection $pages): void
    {
        $clash = $pages->groupBy('sectionPosition')
            ->map(fn(Collection $group): Collection => $group->map(fn(DocsPage $page): string => dirname($page->path))->unique()->values())
            ->first(fn(Collection $folders): bool => $folders->count() > 1);

        throw_if($clash instanceof Collection, InvalidArgumentException::class, sprintf('Docs section folders [%s] share one numeric prefix; give each section folder its own number.', $clash?->implode(', ')));
    }

    /**
     * @param Collection<int, DocsPage> $pages
     */
    private function guardContiguousGroups(Collection $pages): void
    {
        foreach ($pages->groupBy('sectionPosition') as $sectionPages) {
            $closed   = [];
            $previous = null;

            foreach ($sectionPages as $page) {
                if ($page->group !== $previous && !is_null($previous)) {
                    $closed[] = $previous;
                }

                throw_if(!is_null($page->group) && in_array($page->group, $closed, true), InvalidArgumentException::class, sprintf('Docs group [%s] in section [%s] must be contiguous: another page sits between its pages (%s).', $page->group, $page->section, $page->path));

                $previous = $page->group;
            }
        }
    }

    /**
     * @param Collection<int, DocsPage> $pages
     */
    private function guardConsistentSections(Collection $pages): void
    {
        $mixed = $pages->groupBy('sectionPosition')->first(fn(Collection $group): bool => $group->pluck('section')->unique()->count() > 1);

        throw_if($mixed instanceof Collection, InvalidArgumentException::class, sprintf('Docs pages in one section folder must share one [section] label: %s.', $mixed?->pluck('path')->implode(', ')));
    }
}
