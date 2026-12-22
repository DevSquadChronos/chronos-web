<?php

declare(strict_types = 1);

use App\Actions\Classification\ClassifyUsage;
use App\Enums\UsageClassification;
use App\Enums\UsageKind;
use App\Models\Organization;

function classify(UsageKind $kind, ?string $identifier): UsageClassification
{
    return app(ClassifyUsage::class)->handle($kind, $identifier);
}

test('a predefined unproductive site counts as unproductive', function (): void {
    expect(classify(UsageKind::Website, 'facebook.com'))->toBe(UsageClassification::Unproductive);
});

test('a predefined productive site counts as productive', function (): void {
    expect(classify(UsageKind::Website, 'github.com'))->toBe(UsageClassification::Productive);
});

test('predefined applications are classified by their group', function (string $name, UsageClassification $expected): void {
    expect(classify(UsageKind::Application, $name))->toBe($expected);
})->with([
    'unproductive game launcher' => ['steam', UsageClassification::Unproductive],
    'unproductive music player'  => ['Spotify', UsageClassification::Unproductive],
    'productive editor'          => ['PhpStorm', UsageClassification::Productive],
    'productive chat'            => ['  slack  ', UsageClassification::Productive],
]);

test('an app outside both lists is neutral', function (): void {
    expect(classify(UsageKind::Application, 'Some Obscure Tool'))->toBe(UsageClassification::Neutral);
});

test('a site outside both lists is neutral', function (): void {
    expect(classify(UsageKind::Website, 'example-internal-wiki.test'))->toBe(UsageClassification::Neutral);
});

test('a missing or blank identifier is neutral', function (?string $identifier): void {
    expect(classify(UsageKind::Website, $identifier))->toBe(UsageClassification::Neutral)
        ->and(classify(UsageKind::Application, $identifier))->toBe(UsageClassification::Neutral);
})->with([null, '', '   ']);

test('the classification is the same in every workspace', function (): void {
    $firstOrganization  = Organization::factory()->create();
    $secondOrganization = Organization::factory()->create();

    $firstResult  = $firstOrganization->run(fn(): UsageClassification => classify(UsageKind::Website, 'instagram.com'));
    $secondResult = $secondOrganization->run(fn(): UsageClassification => classify(UsageKind::Website, 'instagram.com'));

    expect($firstResult)->toBe(UsageClassification::Unproductive)
        ->and($secondResult)->toBe($firstResult);
});

test('a subdomain inherits the classification of its domain', function (string $host, UsageClassification $expected): void {
    expect(classify(UsageKind::Website, $host))->toBe($expected);
})->with([
    'unproductive subdomain'        => ['m.facebook.com', UsageClassification::Unproductive],
    'unproductive deep subdomain'   => ['static.cdn.facebook.com', UsageClassification::Unproductive],
    'productive subdomain'          => ['gist.github.com', UsageClassification::Productive],
    'subdomain of an unlisted site' => ['blog.example-internal-wiki.test', UsageClassification::Neutral],
]);

test('the most specific listed domain wins across groups', function (string $host, UsageClassification $expected): void {
    expect(classify(UsageKind::Website, $host))->toBe($expected);
})->with([
    'productive subdomain of an unproductive domain (amazon)'   => ['aws.amazon.com', UsageClassification::Productive],
    'productive subdomain of an unproductive domain (facebook)' => ['developers.facebook.com', UsageClassification::Productive],
    'deeper host under the productive subdomain'                => ['console.aws.amazon.com', UsageClassification::Productive],
    'the parent domain without www stays unproductive'          => ['www.amazon.com', UsageClassification::Unproductive],
    'a sibling subdomain stays unproductive'                    => ['m.facebook.com', UsageClassification::Unproductive],
]);

test('a look-alike domain does not inherit the classification', function (string $host): void {
    expect(classify(UsageKind::Website, $host))->toBe(UsageClassification::Neutral);
})->with([
    'shared suffix without a dot' => 'notfacebook.com',
    'listed domain as a prefix'   => 'facebook.com.evil.test',
    'listed domain in a label'    => 'facebook-com.example.test',
]);

test('site spellings are normalized before matching', function (string $spelling): void {
    expect(classify(UsageKind::Website, $spelling))->toBe(UsageClassification::Unproductive);
})->with([
    'uppercase'      => 'FACEBOOK.COM',
    'www prefix'     => 'www.facebook.com',
    'scheme'         => 'https://facebook.com',
    'path and query' => 'https://www.facebook.com/some/page?ref=1#top',
    'port'           => 'facebook.com:8080',
    'trailing dot'   => 'facebook.com.',
    'padded'         => '  facebook.com  ',
    'unicode space'  => "\u{00A0}facebook.com\u{00A0}",
]);

test('a missing catalog fails loudly instead of classifying everything as neutral', function (string $group): void {
    config()->set("usage_classification.$group");

    classify(UsageKind::Website, 'example-internal-wiki.test');
})->with(['unproductive', 'productive'])->throws(InvalidArgumentException::class);

test('applications are matched by exact name, never by suffix', function (): void {
    expect(classify(UsageKind::Application, 'steam helper'))->toBe(UsageClassification::Neutral)
        ->and(classify(UsageKind::Application, 'not slack'))->toBe(UsageClassification::Neutral);
});

test('a site that is not a valid address is neutral', function (): void {
    expect(classify(UsageKind::Website, 'https://'))->toBe(UsageClassification::Neutral);
});
