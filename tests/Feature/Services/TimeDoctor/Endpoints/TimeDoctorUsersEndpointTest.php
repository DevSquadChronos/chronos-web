<?php

declare(strict_types = 1);

use App\Services\TimeDoctor\DTO\TimeDoctorUser;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** @return list<array<string, mixed>> */
function tdUsers(int $count, int $offset = 0): array
{
    return array_map(
        fn(int $i) => ['id' => "u{$i}", 'email' => "u{$i}@example.com", 'name' => "User {$i}", 'active' => true, 'deletedAt' => null],
        range($offset + 1, $offset + $count),
    );
}

it('paginates users across three pages lazily', function (): void {
    Http::fake([
        'td.test/api/1.0/users*' => Http::sequence()
            ->push(['data' => tdUsers(200)])
            ->push(['data' => tdUsers(200, 200)])
            ->push(['data' => tdUsers(5, 400)]),
    ]);

    $pages = TimeDoctor::users()->list('tok', 'c1');

    Http::assertNothingSent();

    $sizes = $pages->map(fn(array $page) => count($page))->all();

    expect($sizes)->toBe([200, 200, 5]);

    Http::assertSentCount(3);

    foreach ([0, 200, 400] as $offset) {
        Http::assertSent(fn(Request $r) => (int) ($r->data()['page'] ?? -1) === $offset
            && (int) $r['limit'] === 200
            && $r['company'] === 'c1'
            && $r['token'] === 'tok');
    }
});

it('starts at offset zero so the first row is never skipped', function (): void {
    Http::fake(['td.test/api/1.0/users*' => Http::response(['data' => tdUsers(1)])]);

    $users = TimeDoctor::users()->list('tok', 'c1')->all();

    expect($users)->toHaveCount(1)->and($users[0])->toHaveCount(1);

    Http::assertSentCount(1);
    Http::assertSent(fn(Request $r) => (int) ($r->data()['page'] ?? -1) === 0);
});

it('follows paging.next as the next row offset and stops when it is null', function (): void {
    Http::fake([
        'td.test/api/1.0/users*' => Http::sequence()
            ->push(['data' => tdUsers(200), 'paging' => ['cur' => 0, 'limit' => 200, 'next' => 200]])
            ->push(['data' => tdUsers(200, 200), 'paging' => ['cur' => 200, 'limit' => 200, 'next' => 400]])
            ->push(['data' => tdUsers(3, 400), 'paging' => ['cur' => 400, 'limit' => 200, 'next' => null]]),
    ]);

    $sizes = TimeDoctor::users()->list('tok', 'c1')->map(fn(array $page) => count($page))->all();

    expect($sizes)->toBe([200, 200, 3]);

    Http::assertSentCount(3);

    foreach ([0, 200, 400] as $offset) {
        Http::assertSent(fn(Request $r) => (int) ($r->data()['page'] ?? -1) === $offset);
    }
});

it('does not loop when paging.next fails to advance', function (): void {
    Http::fake(['td.test/api/1.0/users*' => Http::response([
        'data'   => tdUsers(2),
        'paging' => ['cur' => 0, 'limit' => 200, 'next' => 0],
    ])]);

    expect(TimeDoctor::users()->list('tok', 'c1')->all())->toHaveCount(1);

    Http::assertSentCount(1);
});

it('maps user fields', function (): void {
    Http::fake(['td.test/api/1.0/users*' => Http::sequence()
        ->push(['data' => [['id' => 7, 'name' => ' Ann ', 'active' => false, 'deletedAt' => '2026-01-02T03:04:05Z']]])]);

    $users = TimeDoctor::users()->list('tok', 'c1')->first();

    expect($users[0])->toBeInstanceOf(TimeDoctorUser::class)
        ->and($users[0]->id)->toBe('7')
        ->and($users[0]->email)->toBeNull()
        ->and($users[0]->name)->toBe(' Ann ')
        ->and($users[0]->active)->toBeFalse()
        ->and($users[0]->deletedAt?->toIso8601ZuluString())->toBe('2026-01-02T03:04:05Z');
});

it('stops after an empty first page', function (): void {
    Http::fake(['td.test/api/1.0/users*' => Http::response(['data' => []])]);

    expect(TimeDoctor::users()->list('tok', 'c1')->all())->toBe([[]]);
});
