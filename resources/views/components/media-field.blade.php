@props([
    'name',
    'value' => '',
    'folder' => 'uploads',
    'label' => null,
    'help' => null,
    'accept' => 'image',   // 'image' or 'video'
])
{{--
    Reusable single-media field: choose from the device OR the media library.
    Backend: call resolve_media($request, '<name>', '<folder>') for a picture —
    it prefers an uploaded file (posted as `<name>`) and falls back to the
    picked/remote URL (posted as `<name>_url`). A video field posts the same
    three inputs; its controller stores the file as it is.
--}}
@php $isVideo = $accept === 'video'; @endphp
<div x-data="mediaField(@js($value), @js($folder), @js($accept))" class="space-y-1">
    @if($label)<label class="label">{{ $label }}</label>@endif
@if($isVideo)
    {{-- Video: a wide preview on top (first frame at rest, plays muted while
         the pointer is over it), the same two buttons underneath. --}}
    <div class="space-y-2"
         @dragover.prevent="over = true" @dragenter.prevent="over = true"
         @dragleave.prevent="over = false" @drop.prevent="onDrop($event)">
        <div class="relative w-full max-w-sm aspect-video rounded-lg overflow-hidden grid place-items-center transition"
             :class="over ? 'border-2 border-dashed border-gold-400 bg-gold-50/60' : (preview ? 'border border-ink-100 bg-ink-900' : 'border-2 border-dashed border-ink-100 bg-ink-50')">
            <template x-if="preview">
                <video :src="previewSrc" class="w-full h-full object-cover" muted loop playsinline preload="metadata"
                       @mouseenter="$el.play().catch(() => {})" @mouseleave="$el.pause()"></video>
            </template>
            <span x-show="preview" class="absolute bottom-1.5 left-1.5 bg-black/55 text-white text-[10px] rounded px-1.5 py-0.5 pointer-events-none">&#9654; Video</span>
            <template x-if="!preview"><span class="text-[11px] text-center text-ink-700/40 px-1" x-text="over ? 'Drop video' : 'No video'"></span></template>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="chooseDevice()" class="btn-outline text-xs py-1.5">Upload from device</button>
            <button type="button" @click="pickLibrary()" class="btn-outline text-xs py-1.5">Media library</button>
            <button type="button" x-show="preview" @click="clear()" class="text-xs text-red-600 hover:underline">Remove</button>
        </div>
        <p x-show="deviceName" x-text="deviceName + ' (uploads when you save)'" class="text-xs text-ink-700/60 truncate"></p>
        {{-- A video hosted elsewhere: paste its address instead. --}}
        <input x-show="!deviceName" x-model="value" @input="cleared = !value"
               class="input text-xs" placeholder="…or paste a link to an MP4 file">
        @if($help)<p class="text-[11px] text-ink-700/50">{{ $help }}</p>@endif
        {{ $slot }}
    </div>
@else
    <div class="flex items-start gap-3"
         @dragover.prevent="over = true" @dragenter.prevent="over = true"
         @dragleave.prevent="over = false" @drop.prevent="onDrop($event)">
        <div class="w-24 h-24 rounded-lg border-2 border-dashed overflow-hidden shrink-0 grid place-items-center transition"
             :class="over ? 'border-gold-400 bg-gold-50/60' : 'border-ink-100 bg-ink-50'">
            <template x-if="preview"><img :src="preview" class="w-full h-full object-cover pointer-events-none" alt=""></template>
            <template x-if="!preview"><span class="text-[11px] text-center text-ink-700/40 px-1" x-text="over ? 'Drop image' : 'No image'"></span></template>
        </div>
        <div class="min-w-0 space-y-2">
            <div class="flex flex-wrap gap-2">
                <button type="button" @click="chooseDevice()" class="btn-outline text-xs py-1.5">Upload from device</button>
                <button type="button" @click="pickLibrary()" class="btn-outline text-xs py-1.5">Media library</button>
                <button type="button" x-show="preview" @click="clear()" class="text-xs text-red-600 hover:underline">Remove</button>
            </div>
            <p x-show="deviceName" x-text="deviceName" class="text-xs text-ink-700/60 truncate"></p>
            @if($help)<p class="text-xs text-ink-700/50">{{ $help }}</p>@endif
            {{ $slot }}
        </div>
    </div>
@endif
    {{-- Device upload (multipart) — the backend reads this first. --}}
    <input type="file" name="{{ $name }}" accept="{{ $isVideo ? 'video/mp4,video/webm,video/quicktime,video/x-m4v' : 'image/*' }}" class="hidden" x-ref="file" @change="onDevice($event)">
    {{-- Library / remote pick — used when no file was uploaded. --}}
    <input type="hidden" name="{{ $name }}_url" :value="value">
    {{-- Set when the user explicitly removes the existing file. --}}
    <input type="hidden" name="{{ $name }}_cleared" :value="cleared ? 1 : 0">
</div>
