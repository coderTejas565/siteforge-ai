<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create Business - SiteForge AI</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; margin: 0; padding: 2rem 1rem; }
        .container { max-width: 680px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 2rem; }
        h1 { margin: 0 0 0.5rem; font-size: 1.5rem; }
        .subtitle { margin: 0 0 1.5rem; color: #475569; font-size: 0.95rem; }
        .field { margin-bottom: 1.25rem; }
        label { display: block; font-weight: 600; margin-bottom: 0.375rem; font-size: 0.9rem; }
        input[type="text"], input[type="url"], select, textarea {
            width: 100%; box-sizing: border-box; padding: 0.55rem 0.75rem;
            border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.95rem; background: #fff;
        }
        textarea { min-height: 96px; resize: vertical; }
        .error-box { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 0.75rem 1rem; border-radius: 6px; margin-bottom: 1.25rem; font-size: 0.9rem; }
        .field-error { color: #b91c1c; font-size: 0.85rem; margin-top: 0.25rem; }
        .sources-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem; }
        .source-row { display: grid; grid-template-columns: 140px 1fr auto; gap: 0.5rem; align-items: start; margin-bottom: 0.625rem; }
        .btn { display: inline-block; padding: 0.55rem 1rem; border-radius: 6px; border: 1px solid transparent; font-size: 0.9rem; font-weight: 600; cursor: pointer; }
        .btn-primary { background: #0f172a; color: #ffffff; }
        .btn-secondary { background: #f1f5f9; color: #0f172a; border-color: #cbd5e1; }
        .btn-remove { background: #fff; color: #b91c1c; border-color: #fecaca; padding: 0.55rem 0.75rem; }
        .hint { color: #64748b; font-size: 0.85rem; margin-top: 0.25rem; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Create Business</h1>
        <p class="subtitle">Enter your business details and any existing website or social URLs.</p>

        @if ($errors->any())
            <div class="error-box">
                <strong>Please fix the following errors:</strong>
                <ul style="margin: 0.5rem 0 0 1.25rem; padding: 0;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('businesses.store') }}">
            @csrf

            <div class="field">
                <label for="name">Business Name *</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" maxlength="255" required>
                @error('name')
                    <div class="field-error">{{ $message }}</div>
                @enderror
            </div>

            <div class="field">
                <label for="city">City *</label>
                <input id="city" name="city" type="text" value="{{ old('city') }}" maxlength="255" required>
                @error('city')
                    <div class="field-error">{{ $message }}</div>
                @enderror
            </div>

            <div class="field">
                <label for="description">Description</label>
                <textarea id="description" name="description" placeholder="Briefly describe what the business offers...">{{ old('description') }}</textarea>
                @error('description')
                    <div class="field-error">{{ $message }}</div>
                @enderror
            </div>

            @php
                $oldSources = old('sources');
                $sources = is_array($oldSources) && count($oldSources) > 0
                    ? $oldSources
                    : [0 => ['type' => 'website', 'url' => '']];
            @endphp

            <div class="field">
                <div class="sources-header">
                    <label style="margin: 0;">Source URLs (Optional)</label>
                    <button type="button" id="add-source" class="btn btn-secondary">+ Add URL</button>
                </div>

                <div id="sources-container">
                    @foreach ($sources as $index => $source)
                        @php($sourceItem = is_array($source) ? $source : [])
                        <div class="source-row" data-source-row>
                            <div>
                                <select name="sources[{{ $index }}][type]" aria-label="Source type">
                                    <option value="website" @selected(($sourceItem['type'] ?? 'website') === 'website')>Website</option>
                                    <option value="social" @selected(($sourceItem['type'] ?? '') === 'social')>Social</option>
                                </select>
                                @error("sources.{$index}.type")
                                    <div class="field-error">{{ $message }}</div>
                                @enderror
                            </div>
                            <div>
                                <input
                                    type="url"
                                    name="sources[{{ $index }}][url]"
                                    value="{{ $sourceItem['url'] ?? '' }}"
                                    placeholder="https://example.com"
                                    aria-label="Source URL"
                                >
                                @error("sources.{$index}.url")
                                    <div class="field-error">{{ $message }}</div>
                                @enderror
                            </div>
                            <button type="button" class="btn btn-remove" data-remove-source>Remove</button>
                        </div>
                    @endforeach
                </div>
                <div class="hint">Add links to an existing website or social media profile (e.g. Instagram, Facebook, LinkedIn).</div>
            </div>

            <button type="submit" class="btn btn-primary">Create Business</button>
        </form>
    </div>

    <script>
        (() => {
            const container = document.getElementById('sources-container');
            const addButton = document.getElementById('add-source');
            let nextIndex = {{ max(array_map('intval', array_keys($sources))) + 1 }};

            function createRow(index) {
                const row = document.createElement('div');
                row.className = 'source-row';
                row.setAttribute('data-source-row', '');
                row.innerHTML = `
                    <div>
                        <select name="sources[${index}][type]" aria-label="Source type">
                            <option value="website">Website</option>
                            <option value="social">Social</option>
                        </select>
                    </div>
                    <div>
                        <input type="url" name="sources[${index}][url]" placeholder="https://example.com" aria-label="Source URL">
                    </div>
                    <button type="button" class="btn btn-remove" data-remove-source>Remove</button>
                `;
                return row;
            }

            addButton.addEventListener('click', () => {
                container.appendChild(createRow(nextIndex++));
            });

            container.addEventListener('click', (event) => {
                const removeBtn = event.target.closest('[data-remove-source]');
                if (!removeBtn) return;

                const row = removeBtn.closest('[data-source-row]');
                if (container.querySelectorAll('[data-source-row]').length > 1) {
                    row.remove();
                } else {
                    row.querySelector('input[type="url"]').value = '';
                    row.querySelector('select').value = 'website';
                }
            });
        })();
    </script>
</body>
</html>
