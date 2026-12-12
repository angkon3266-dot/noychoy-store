@extends('layouts.admin')
@section('title', 'Message templates')
@section('heading', 'Message templates')

@section('flash')
    @include('admin.partials.form-errors')
@endsection

@section('content')
{{-- Promotional message templates (owner, 2026-12-12). Used by the "Message"
     button on the customer list and the customer page: pick one, attach
     products / collections / links, then WhatsApp or SMS. --}}
<div class="mb-4 flex flex-wrap items-center gap-2">
    <a href="{{ route('admin.customers.index') }}" class="btn-outline py-2 text-sm">← All customers</a>
    <p class="text-sm text-ink-700/60">Write a message once, then send it to customers one at a time from the <strong>Message</strong> button on each customer row.</p>
</div>

<div class="grid lg:grid-cols-3 gap-6">
    <div class="space-y-6">
        <div class="card p-5 h-fit">
            <h2 class="font-semibold mb-3">New template</h2>
            <form action="{{ route('admin.customers.outreach.templates.store') }}" method="POST" class="space-y-3">
                @csrf
                <input name="name" value="{{ old('name') }}" class="input w-full" placeholder="Name, e.g. Eid collection" maxlength="80" required>
                <textarea name="body" rows="7" class="input w-full text-sm" maxlength="2000" required
                          placeholder="Hi {first_name}! Our Eid pieces are here 💛&#10;&#10;{link}">{{ old('body') }}</textarea>
                <button class="btn-primary w-full">Save template</button>
            </form>
        </div>

        <div class="card p-5 h-fit">
            <h2 class="font-semibold mb-2">Fill-ins</h2>
            <p class="text-xs text-ink-700/60 mb-3">Type these anywhere in a template; each is replaced for the customer you are messaging.</p>
            <dl class="space-y-2 text-sm">
                @foreach($placeholders as $tag => $meaning)
                    <div class="flex gap-3"><dt><code class="rounded bg-ink-50 px-1.5 py-0.5 text-xs">{{ $tag }}</code></dt><dd class="text-ink-700/70">{{ $meaning }}</dd></div>
                @endforeach
            </dl>
            <p class="mt-3 text-xs text-ink-700/50">One attachment puts just its link. Several put each name with its link on its own line. With no <code>{link}</code> in the text, attachments go at the end.</p>
        </div>
    </div>

    <div class="lg:col-span-2 space-y-4">
        @forelse($templates as $t)
            <div class="card p-5" x-data="{ edit: false }">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h3 class="font-semibold">{{ $t->name }}</h3>
                        <div class="text-xs text-ink-700/50">Sent {{ number_format($sent[$t->id] ?? 0) }} {{ Str::plural('time', $sent[$t->id] ?? 0) }}</div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="edit = !edit" class="btn-outline py-1 text-xs" x-text="edit ? 'Cancel' : 'Edit'">Edit</button>
                        <form action="{{ route('admin.customers.outreach.templates.destroy', $t) }}" method="POST" onsubmit="return confirm('Delete the template “{{ addslashes($t->name) }}”? Messages already sent stay in each customer’s history.')">
                            @csrf @method('DELETE')
                            <button class="rounded-lg border border-red-200 px-2.5 py-1 text-xs text-red-700 hover:bg-red-50">Delete</button>
                        </form>
                    </div>
                </div>
                <div x-show="!edit" class="mt-3 whitespace-pre-line rounded-lg bg-ink-50 p-3 text-sm text-ink-800">{{ $t->body }}</div>
                <form x-show="edit" x-cloak action="{{ route('admin.customers.outreach.templates.update', $t) }}" method="POST" class="mt-3 space-y-3">
                    @csrf @method('PUT')
                    <input name="name" value="{{ $t->name }}" class="input w-full" maxlength="80" required>
                    <textarea name="body" rows="7" class="input w-full text-sm" maxlength="2000" required>{{ $t->body }}</textarea>
                    <button class="btn-primary">Save changes</button>
                </form>
            </div>
        @empty
            <div class="card p-10 text-center text-sm text-ink-700/50">No templates yet — write the first one on the left.</div>
        @endforelse
    </div>
</div>
@endsection
