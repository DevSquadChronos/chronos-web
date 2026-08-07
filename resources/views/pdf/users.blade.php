<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Users Report</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: sans-serif; font-size: 12px; color: #111; padding: 2rem; }
        h1 { font-size: 18px; font-weight: 700; margin-bottom: 0.25rem; }
        .subtitle { color: #6b7280; font-size: 11px; margin-bottom: 1.5rem; }
        table { width: 100%; border-collapse: collapse; }
        thead tr { background-color: #f3f4f6; }
        th { text-align: left; padding: 8px 12px; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; color: #374151; border-bottom: 1px solid #e5e7eb; }
        td { padding: 8px 12px; border-bottom: 1px solid #e5e7eb; color: #374151; }
        tbody tr:last-child td { border-bottom: none; }
        .footer { margin-top: 2rem; font-size: 10px; color: #9ca3af; text-align: right; }
    </style>
</head>
<body>
    <h1>Users Report</h1>
    <p class="subtitle">Generated on {{ now()->format('F j, Y') }} — {{ $users->count() }} users</p>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Name</th>
                <th>Email</th>
                <th>Verified</th>
                <th>Joined</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($users as $user)
                <tr>
                    <td>{{ $user->id }}</td>
                    <td>{{ $user->name }}</td>
                    <td>{{ $user->email }}</td>
                    <td>{{ $user->email_verified_at ? 'Yes' : 'No' }}</td>
                    <td>{{ $user->created_at->format('M j, Y') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="footer">{{ config('app.name') }}</p>
</body>
</html>
