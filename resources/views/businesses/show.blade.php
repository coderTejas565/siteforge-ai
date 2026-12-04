<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $business->name }} - SiteForge AI</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; margin: 0; padding: 2rem 1rem; }
        .container { max-width: 680px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 2rem; }
        .status-box { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 0.75rem 1rem; border-radius: 6px; margin-bottom: 1.5rem; font-size: 0.9rem; }
        h1 { margin: 0 0 0.25rem; font-size: 1.5rem; }
        .meta { color: #475569; font-size: 0.95rem; margin-bottom: 1.5rem; }
        .section { margin-bottom: 1.5rem; }
        .section h2 { font-size: 1rem; margin: 0 0 0.5rem; color: #334155; }
        .muted { color: #64748b; font-size: 0.9rem; }
        ul.sources { list-style: none; padding: 0; margin: 0; }
        ul.sources li { display: flex; align-items: center; gap: 0.75rem; padding: 0.6rem 0.75rem; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 0.5rem; }
        .badge { display: inline-block; padding: 0.15rem 0.5rem; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; border-radius: 999px; background: #e2e8f0; color: #1e293b; }
        a { color: #0f172a; }
        .actions { margin-top: 1.5rem; }
        .btn { display: inline-block; padding: 0.55rem 1rem; border-radius: 6px; background: #0f172a; color: #ffffff; text-decoration: none; font-size: 0.9rem; font-weight: 600; }
    </style>
</head>
<body>
    <div class="container">
        @if (session('status'))
            <div class="status-box">{{ session('status') }}</div>
        @endif

        <h1>{{ $business->name }}</h1>
        <div class="meta">
            {{ $business->city }} &middot; <code>{{ $business->slug }}</code>
        </div>

        <div class="section">
            <h2>Description</h2>
            @if ($business->description)
                <p style="margin: 0; white-space: pre-line;">{{ $business->description }}</p>
            @else
                <p class="muted" style="margin: 0;">No description provided.</p>
            @endif
        </div>

        <div class="section">
            <h2>Source URLs</h2>
            @if ($business->sources->isNotEmpty())
                <ul class="sources">
                    @foreach ($business->sources as $source)
                        <li>
                            <span class="badge">{{ $source->type }}</span>
                            <a href="{{ $source->source_url }}" target="_blank" rel="noopener noreferrer">
                                {{ $source->source_url }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="muted" style="margin: 0;">No source URLs added.</p>
            @endif
        </div>

        <div class="actions">
            <a href="{{ route('businesses.create') }}" class="btn">Create Another Business</a>
        </div>
    </div>
</body>
</html>
