<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

class FeaturesController
{
    use AuthorizesRequests;

    public function flash(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:success,error,info,warning'],
        ]);

        $messages = [
            'success' => 'Password updated successfully!',
            'error'   => 'Something went wrong!',
            'info'    => 'Info message',
            'warning' => 'Warning message',
        ];

        Inertia::flash('toast', [
            'type'    => $data['type'],
            'message' => $messages[$data['type']],
        ]);

        return back();
    }

    public function infiniteScroll(): Response
    {
        return Inertia::render('features/infinite-scroll', [
            'users' => Inertia::scroll(
                User::with('permissions')->orderByDesc('id')->paginate(10)
            ),
        ]);
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $request->file('file')->storeAs(
            'csvs',
            $request->file('file')->getClientOriginalName(),
            ['disk' => 'local']
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'CSV import started.']);

        return back();
    }

    public function pdf(): Response
    {
        return Inertia::render('features/pdf', [
            'users' => User::orderBy('name')->limit(20)->get(['id', 'name', 'email', 'created_at']),
        ]);
    }

    public function downloadPdf(): PdfBuilder
    {
        $users = User::orderBy('name')->get(['id', 'name', 'email', 'email_verified_at', 'created_at']);

        return Pdf::view('pdf.users', ['users' => $users])
            ->download('users-report.pdf');
    }
}
