<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

describe('FeaturesController::flash', function () {
    test('guests cannot post flash', function () {
        post(route('flash.show'), ['type' => 'success'])
            ->assertRedirect(route('login'));
    });

    test('flash redirects back with valid type', function (string $type) {
        $user = User::factory()->create();

        actingAs($user)
            ->from(route('flash'))
            ->post(route('flash.show'), ['type' => $type])
            ->assertRedirect(route('flash'))
            ->assertInertiaFlash('toast.type', $type);
    })->with(['success', 'error', 'info', 'warning']);

    test('flash rejects missing type', function () {
        $user = User::factory()->create();

        actingAs($user)
            ->from(route('flash'))
            ->post(route('flash.show'), [])
            ->assertSessionHasErrors('type');
    });

    test('flash rejects invalid type', function () {
        $user = User::factory()->create();

        actingAs($user)
            ->from(route('flash'))
            ->post(route('flash.show'), ['type' => 'invalid'])
            ->assertSessionHasErrors('type');
    });
});

describe('FeaturesController::infiniteScroll', function () {
    test('guests cannot access infinite scroll page', function () {
        get(route('infinite-scroll'))
            ->assertRedirect(route('login'));
    });

    test('authenticated users can access infinite scroll page', function () {
        $user = User::factory()->create();

        actingAs($user)
            ->get(route('infinite-scroll'))
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('features/infinite-scroll')
                    ->has('users')
            );
    });
});

describe('FeaturesController::importCsv', function () {
    test('guests cannot import CSV', function () {
        post(route('csv.import'))
            ->assertRedirect(route('login'));
    });

    test('user can import a valid CSV file', function () {
        Storage::fake('local');
        $user = User::factory()->create();

        $file = UploadedFile::fake()->create('users.csv', 100, 'text/csv');

        actingAs($user)
            ->from(route('csv'))
            ->post(route('csv.import'), ['file' => $file])
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'success')
            ->assertInertiaFlash('toast.message', 'CSV import started.');

        Storage::disk('local')->assertExists('csvs/users.csv');
    });

    test('import rejects missing file', function () {
        $user = User::factory()->create();

        actingAs($user)
            ->from(route('csv'))
            ->post(route('csv.import'), [])
            ->assertSessionHasErrors('file');
    });

    test('import rejects non-CSV file', function () {
        $user = User::factory()->create();

        $file = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

        actingAs($user)
            ->from(route('csv'))
            ->post(route('csv.import'), ['file' => $file])
            ->assertSessionHasErrors('file');
    });

    test('import rejects files larger than 10MB', function () {
        $user = User::factory()->create();

        $file = UploadedFile::fake()->create('big.csv', 11000, 'text/csv'); // 11MB

        actingAs($user)
            ->from(route('csv'))
            ->post(route('csv.import'), ['file' => $file])
            ->assertSessionHasErrors('file');
    });
});

describe('FeaturesController::downloadPdf', function () {
    beforeEach(fn() => Spatie\LaravelPdf\Facades\Pdf::fake());

    test('guests cannot download PDF', function () {
        get(route('pdf.download'))
            ->assertRedirect(route('login'));
    });

    test('authenticated user can download PDF', function () {
        $user = User::factory()->create();

        actingAs($user)
            ->get(route('pdf.download'))
            ->assertOk();

        Spatie\LaravelPdf\Facades\Pdf::assertRespondedWithPdf(
            fn(Spatie\LaravelPdf\PdfBuilder $pdf) => $pdf->isDownload()
                && $pdf->downloadName === 'users-report.pdf'
        );
    });

    test('PDF uses correct view and passes users data', function () {
        $user = User::factory()->create(['name' => 'Test Person']);

        actingAs($user)->get(route('pdf.download'));

        Spatie\LaravelPdf\Facades\Pdf::assertRespondedWithPdf(
            fn(Spatie\LaravelPdf\PdfBuilder $pdf) => $pdf->viewName === 'pdf.users'
                && isset($pdf->viewData['users'])
        );
    });
});

describe('FeaturesController::pdf', function () {
    test('guests cannot access PDF page', function () {
        get(route('pdf'))
            ->assertRedirect(route('login'));
    });

    test('authenticated users can access PDF page', function () {
        $user = User::factory()->create();
        User::factory()->count(3)->create();

        actingAs($user)
            ->get(route('pdf'))
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('features/pdf')
                    ->has('users')
            );
    });

    test('pdf page limits users to 20', function () {
        $user = User::factory()->create();
        User::factory()->count(25)->create();

        actingAs($user)
            ->get(route('pdf'))
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->has('users', 20)
            );
    });

    test('pdf page users contain only expected fields', function () {
        $user = User::factory()->create();

        $response = actingAs($user)
            ->get(route('pdf'));

        $first = $response->inertiaProps('users.0');

        expect($first)->toHaveKeys(['id', 'name', 'email', 'created_at'])
            ->and($first)->not->toHaveKey('password')
            ->and($first)->not->toHaveKey('two_factor_secret');
    });
});
