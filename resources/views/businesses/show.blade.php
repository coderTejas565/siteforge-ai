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
        .error-box { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 0.75rem 1rem; border-radius: 6px; margin-bottom: 1.5rem; font-size: 0.9rem; }
        h1 { margin: 0 0 0.25rem; font-size: 1.5rem; }
        .meta { color: #475569; font-size: 0.95rem; margin-bottom: 1.5rem; }
        .section { margin-bottom: 1.5rem; }
        .section h2 { font-size: 1rem; margin: 0 0 0.5rem; color: #334155; }
        .muted { color: #64748b; font-size: 0.9rem; }
        ul.sources { list-style: none; padding: 0; margin: 0; }
        ul.sources li { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.6rem 0.75rem; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 0.5rem; }
        .source-main { display: flex; align-items: center; gap: 0.75rem; min-width: 0; overflow-wrap: anywhere; }
        .source-actions { display: flex; align-items: center; gap: 0.5rem; flex-shrink: 0; }
        .badge { display: inline-block; padding: 0.15rem 0.5rem; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; border-radius: 999px; background: #e2e8f0; color: #1e293b; }
        .badge-success { background: #dcfce7; color: #166534; }
        .badge-warning { background: #fef3c7; color: #92400e; }
        .upload-form { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center; padding: 1rem; border: 1px solid #e2e8f0; border-radius: 6px; background: #f8fafc; }
        .field-error { color: #b91c1c; font-size: 0.85rem; margin-top: 0.5rem; }
        .hint { color: #64748b; font-size: 0.85rem; margin-top: 0.5rem; }
        a { color: #0f172a; }
        .actions { margin-top: 1.5rem; }
        .btn { display: inline-block; padding: 0.55rem 1rem; border-radius: 6px; border: 0; background: #0f172a; color: #ffffff; text-decoration: none; font-size: 0.9rem; font-weight: 600; cursor: pointer; }
        .btn-sm { padding: 0.35rem 0.7rem; font-size: 0.8rem; }
    </style>
</head>
<body>
    <div class="container">
        @if (session('status'))
            <div class="status-box">{{ session('status') }}</div>
        @endif

        @error('pdf')
            <div class="error-box">{{ $message }}</div>
        @enderror

        @error('url_extraction')
            <div class="error-box">{{ $message }}</div>
        @enderror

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

        @php
            $urlSources = $business->sources->whereIn('type', ['website', 'social']);
            $pdfSources = $business->sources->where('type', 'pdf');
        @endphp

        <div class="section">
            <h2>Source URLs</h2>
            @if ($urlSources->isNotEmpty())
                <ul class="sources">
                    @foreach ($urlSources as $source)
                        @php($hasExtractedText = filled($source->extracted_text))
                        <li>
                            <div class="source-main">
                                <span class="badge">{{ $source->type }}</span>
                                <a href="{{ $source->source_url }}" target="_blank" rel="noopener noreferrer">
                                    {{ $source->source_url }}
                                </a>
                            </div>
                            <div class="source-actions">
                                @if ($source->type === 'website')
                                    <span class="badge {{ $hasExtractedText ? 'badge-success' : 'badge-warning' }}">
                                        {{ $hasExtractedText ? 'Extracted' : 'Not extracted' }}
                                    </span>
                                    <form method="POST" action="{{ route('businesses.sources.extract', [$business, $source]) }}" style="margin: 0;">
                                        @csrf
                                        <button type="submit" class="btn btn-sm">
                                            {{ $hasExtractedText ? 'Re-extract' : 'Extract Text' }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="muted" style="margin: 0;">No source URLs added.</p>
            @endif
        </div>

        <div class="section">
            <h2>PDF Sources</h2>
            @if ($pdfSources->isNotEmpty())
                <ul class="sources" style="margin-bottom: 1rem;">
                    @foreach ($pdfSources as $pdfSource)
                        @php($hasExtractedText = filled($pdfSource->extracted_text))
                        <li>
                            <div class="source-main">
                                <span class="badge">pdf</span>
                                <span>{{ basename((string) $pdfSource->file_path) }}</span>
                            </div>
                            <span class="badge {{ $hasExtractedText ? 'badge-success' : 'badge-warning' }}">
                                {{ $hasExtractedText ? 'Extracted' : 'No text extracted' }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="muted" style="margin: 0 0 1rem;">No PDF documents uploaded yet.</p>
            @endif

            <form class="upload-form" method="POST" action="{{ route('businesses.pdf.store', $business) }}" enctype="multipart/form-data">
                @csrf
                <input id="pdf" name="pdf" type="file" accept="application/pdf,.pdf" required aria-label="PDF document">
                <button type="submit" class="btn">Upload PDF</button>
            </form>
            <div class="hint">Upload a PDF document (max 10 MB) to extract business information.</div>
        </div>

        <div class="actions">
            <a href="{{ route('businesses.create') }}" class="btn">Create Another Business</a>
        </div>
    </div>
</body>
</html>
