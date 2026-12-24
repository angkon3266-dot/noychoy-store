@extends('layouts.admin')
@section('title', $guide->exists ? 'Edit guide' : 'New guide')
@section('heading', $guide->exists ? 'Edit guide' : 'New guide')

@section('flash')
    @include('admin.partials.form-errors')
@endsection

@section('content')
<form method="POST" action="{{ $guide->exists ? route('admin.guides.update', $guide) : route('admin.guides.store') }}" class="max-w-5xl">
    @csrf
    @if($guide->exists) @method('PUT') @endif

    <div class="grid lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 card p-5 space-y-4">
            <div><label class="label" for="g-title">Title *</label><input id="g-title" name="title" value="{{ old('title', $guide->title) }}" class="input" required maxlength="150"></div>
            <div>
                <label class="label" for="g-summary">Short answer</label>
                <textarea id="g-summary" name="summary" rows="3" maxlength="300" class="input">{{ old('summary', $guide->summary) }}</textarea>
                <p class="text-xs text-ink-700/50 mt-1">Answer the title's question in one or two sentences. Shown under the title, and what Google and AI assistants tend to quote.</p>
            </div>
            <div>
                <label class="label" for="g-body">Content (HTML)</label>
                <textarea id="g-body" name="body" rows="22" class="input font-mono text-xs">{{ old('body', $guide->body) }}</textarea>
                <p class="text-xs text-ink-700/50 mt-1">
                    <code>&lt;h2&gt;</code> for headings, <code>&lt;p&gt;</code> for paragraphs.
                    <code>[price-table]</code> shows the category's pieces at today's prices;
                    <code>[ring-sizes]</code> shows your ring size chart.
                </p>
            </div>
        </div>

        <div class="card p-5 h-fit space-y-4">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', $guide->is_published))> Live on the site</label>
            <div>
                <label class="label" for="g-category">Category</label>
                <select id="g-category" name="category_id" class="input">
                    <option value="">None</option>
                    @foreach($categories as $c)
                        <option value="{{ $c->id }}" @selected(old('category_id', $guide->category_id) == $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-ink-700/50 mt-1">Its pieces show under the guide, and its page links here.</p>
            </div>
            <div>
                <label class="label" for="g-slug">Web address</label>
                <input id="g-slug" name="slug" value="{{ old('slug', $guide->slug) }}" class="input" placeholder="made from the title">
                <p class="text-xs text-ink-700/50 mt-1">Leave it alone once the guide is live, or old links break.</p>
            </div>
            <div><label class="label" for="g-position">Sort position</label><input id="g-position" name="position" type="number" min="0" value="{{ old('position', $guide->position ?? 0) }}" class="input"></div>
            <div><label class="label" for="g-mt">SEO title</label><input id="g-mt" name="meta_title" value="{{ old('meta_title', $guide->meta_title) }}" class="input"></div>
            <div><label class="label" for="g-md">SEO description</label><textarea id="g-md" name="meta_description" rows="3" class="input">{{ old('meta_description', $guide->meta_description) }}</textarea></div>

            <button class="btn-primary w-full">{{ $guide->exists ? 'Save guide' : 'Create guide' }}</button>
            @if($guide->exists)<a href="{{ $guide->url() }}" target="_blank" class="block text-center text-sm text-gold-700 hover:underline">View guide ↗</a>@endif
            <a href="{{ route('admin.guides.index') }}" class="block text-center text-sm text-ink-700/60 hover:underline">Back to guides</a>
        </div>
    </div>
</form>
@endsection
