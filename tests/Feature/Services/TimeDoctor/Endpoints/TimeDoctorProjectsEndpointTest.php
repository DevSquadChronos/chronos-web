<?php

declare(strict_types = 1);

use App\Services\TimeDoctor\DTO\TimeDoctorProject;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('sends all=true on every active project page and maps archived', function (): void {
    $rows = fn(int $n, int $offset) => array_map(
        fn(int $i) => ['id' => "p{$i}", 'name' => "P{$i}", 'slug' => 'Slug-' . $i, 'archived' => $i % 2 === 0],
        range($offset + 1, $offset + $n),
    );

    Http::fake(['td.test/api/1.0/projects*' => Http::sequence()
        ->push(['data' => $rows(200, 0)])
        ->push(['data' => $rows(2, 200)])
        ->push(['data' => []])]);

    $pages = TimeDoctor::projects()->list('tok', 'c1')->all();

    expect($pages)->toHaveCount(3)
        ->and($pages[0][0])->toBeInstanceOf(TimeDoctorProject::class)
        ->and($pages[0][0]->archived)->toBeFalse()
        ->and($pages[0][1]->archived)->toBeTrue()
        ->and($pages[0][0]->slug)->toBe('Slug-1');

    Http::assertSentCount(3);
    Http::assertSent(fn(Request $r) => ($r['all'] ?? null) === 'true' && !isset($r['deleted']));
});

it('fetches archived projects in a second pass because the default listing hides them', function (): void {
    Http::fake(['td.test/api/1.0/projects*' => function (Request $request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return Http::response(['data' => ($query['deleted'] ?? null) === 'true'
            ? [['id' => 'p9', 'name' => 'Old Thing', 'deleted' => true]]
            : [['id' => 'p1', 'name' => 'Live', 'deleted' => false]]]);
    }]);

    $projects = collect(TimeDoctor::projects()->list('tok', 'c1')->all())->flatten();

    expect($projects->pluck('name')->all())->toBe(['Live', 'Old Thing'])
        ->and($projects->pluck('archived')->all())->toBe([false, true]);

    Http::assertSentCount(2);
    Http::assertSent(fn(Request $r) => ($r['deleted'] ?? null) === 'true' && (int) $r['page'] === 0);
});

it('throws on a row without a name', function (): void {
    Http::fake(['*' => Http::response(['data' => [['id' => 'p1']]])]);

    expect(fn() => TimeDoctor::projects()->list('tok', 'c1')->all())->toThrow(TimeDoctorException::class);
});
