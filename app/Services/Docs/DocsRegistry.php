<?php

declare(strict_types = 1);

namespace App\Services\Docs;

use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The documentation collections declared in `config/docs.php`, in the order they are listed.
 */
class DocsRegistry
{
    public const string PATH_PATTERN = '/^[a-z0-9-]+(\/[a-z0-9-]+)*$/';

    /** @var Collection<string, DocsCollection>|null */
    private ?Collection $collections = null;

    /**
     * @param array<string, array{title: string, path: string, directory?: string, description?: string}>|null $definitions
     */
    public function __construct(private readonly ?array $definitions = null) {}

    /**
     * @return Collection<string, DocsCollection>
     */
    public function collections(): Collection
    {
        if ($this->collections instanceof Collection) {
            return $this->collections;
        }

        /** @var array<string, array{title?: string, path?: string, directory?: string, description?: string}> $definitions */
        $definitions = $this->definitions ?? config('docs.collections', []);

        $collections = new Collection();

        foreach ($definitions as $key => $definition) {
            $collections->put($key, $this->make($key, $definition));
        }

        $this->guardUniquePaths($collections);

        return $this->collections = $collections;
    }

    public function find(string $key): ?DocsCollection
    {
        return $this->collections()->get($key);
    }

    public function findOrFail(string $key): DocsCollection
    {
        return $this->find($key) ?? throw new HttpException(Response::HTTP_NOT_FOUND, "Docs collection [{$key}] not found.");
    }

    /**
     * @return list<array{key: string, title: string, url: string}>
     */
    public function links(): array
    {
        return array_values($this->collections()
            ->map(fn(DocsCollection $collection): array => ['key' => $collection->key, 'title' => $collection->title, 'url' => $collection->url()])
            ->all());
    }

    /**
     * @param array{title?: string, path?: string, directory?: string, description?: string} $definition
     */
    private function make(string $key, array $definition): DocsCollection
    {
        $title = $definition['title'] ?? '';
        $path  = trim($definition['path'] ?? '', '/');

        throw_unless(preg_match('/^[a-z0-9-]+$/', $key) === 1, InvalidArgumentException::class, "Docs collection [{$key}]: key must match [a-z0-9-]+.");
        throw_if($title === '', InvalidArgumentException::class, "Docs collection [{$key}]: [title] is required.");
        throw_unless(preg_match(self::PATH_PATTERN, $path) === 1, InvalidArgumentException::class, "Docs collection [{$key}]: [path] must be lowercase URL segments like [docs/api].");

        return new DocsCollection(
            key: $key,
            title: $title,
            path: $path,
            directory: $definition['directory'] ?? resource_path("docs/{$key}"),
            description: $definition['description'] ?? null,
        );
    }

    /**
     * @param Collection<string, DocsCollection> $collections
     */
    private function guardUniquePaths(Collection $collections): void
    {
        $duplicate = $collections->groupBy('path')->first(fn(Collection $group): bool => $group->count() > 1);

        throw_if($duplicate instanceof Collection, InvalidArgumentException::class, sprintf('Docs collections [%s] share the path [%s].', $duplicate?->pluck('key')->implode(', '), $duplicate?->first()->path));
    }
}
