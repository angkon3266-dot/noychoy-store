{{-- Global media-picker modal — one per admin page, driven by $store.mediaLib. --}}
<script>window.MEDIA = {
    picker: @json(route('admin.media.picker')),
    upload: @json(route('admin.media.upload')),
    csrf: @json(csrf_token()),
};</script>

<div x-cloak x-show="$store.mediaLib.open" @keydown.escape.window="$store.mediaLib.close()"
     class="fixed inset-0 z-[70] flex items-center justify-center p-4" style="display:none">
    <div class="absolute inset-0 bg-black/50" @click="$store.mediaLib.close()"></div>

    <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-3xl max-h-[85vh] flex flex-col"
         @dragover.prevent="$store.mediaLib.dragOver = true" @dragenter.prevent="$store.mediaLib.dragOver = true"
         @dragleave.prevent="$store.mediaLib.dragOver = false"
         @drop.prevent="$store.mediaLib.tab='device'; $store.mediaLib.uploadFiles($event.dataTransfer.files)">
        {{-- Drag-and-drop overlay --}}
        <div x-show="$store.mediaLib.dragOver" x-cloak
             class="absolute inset-0 z-20 rounded-xl border-2 border-dashed border-gold-500 bg-gold-50/90 grid place-items-center pointer-events-none">
            <span class="text-gold-800 font-medium" x-text="'Drop ' + ($store.mediaLib.accept === 'image' ? 'image(s)' : $store.mediaLib.accept === 'video' ? 'video(s)' : 'files') + ' to upload'"></span>
        </div>
        <div class="flex items-center justify-between px-5 py-3 border-b border-ink-100">
            <h3 class="font-semibold" x-text="$store.mediaLib.accept === 'video' ? 'Select a video' : 'Select media'"></h3>
            <button type="button" @click="$store.mediaLib.close()" class="text-ink-700/50 hover:text-ink-900 text-xl leading-none">&times;</button>
        </div>

        {{-- Tabs --}}
        <div class="flex gap-1 px-5 pt-3">
            <button type="button" @click="$store.mediaLib.tab='library'"
                    :class="$store.mediaLib.tab==='library' ? 'bg-ink-900 text-white' : 'text-ink-700 hover:bg-ink-50'"
                    class="px-3 py-1.5 rounded-lg text-sm">Media library</button>
            <button type="button" @click="$store.mediaLib.tab='device'"
                    :class="$store.mediaLib.tab==='device' ? 'bg-ink-900 text-white' : 'text-ink-700 hover:bg-ink-50'"
                    class="px-3 py-1.5 rounded-lg text-sm">Upload from device</button>
        </div>

        {{-- Library tab --}}
        <div x-show="$store.mediaLib.tab==='library'" class="flex-1 min-h-0 flex flex-col p-5 pt-3">
            {{-- Pictures / videos filter. A field that only takes one kind still
                 lets you look at the other, but its tiles can't be picked. --}}
            <div class="flex flex-wrap items-center gap-1 mb-2 text-xs">
                <template x-for="k in [['all','All'],['image','Pictures'],['video','Videos']]" :key="k[0]">
                    <button type="button" @click="$store.mediaLib.setKind(k[0])"
                            :class="$store.mediaLib.kind===k[0] ? 'bg-gold-600 text-white border-gold-600' : 'border-ink-100 text-ink-700 hover:border-gold-400'"
                            class="px-2.5 py-1 rounded-full border" x-text="k[1]"></button>
                </template>
                <span x-show="$store.mediaLib.accept !== 'any'" class="ml-2 text-ink-700/50" x-text="'This spot takes ' + $store.mediaLib.acceptLabel + '.'"></span>
            </div>
            <div class="flex gap-2 mb-3">
                <input x-model="$store.mediaLib.q" @input.debounce.300ms="$store.mediaLib.load()"
                       placeholder="Search by product or file name…" class="input text-sm flex-1">
                <select x-model="$store.mediaLib.browseFolder" @change="$store.mediaLib.load()" class="input text-sm w-40">
                    <option value="">All folders</option>
                    <template x-for="f in $store.mediaLib.folders" :key="f"><option :value="f" x-text="f"></option></template>
                </select>
            </div>
            <div class="flex-1 overflow-y-auto">
                <p x-show="$store.mediaLib.loading" class="text-sm text-ink-700/50 py-6 text-center">Loading…</p>
                <p x-show="!$store.mediaLib.loading && $store.mediaLib.items.length===0" class="text-sm text-ink-700/50 py-6 text-center"
                   x-text="$store.mediaLib.kind === 'video' ? 'No videos found.' : $store.mediaLib.kind === 'image' ? 'No pictures found.' : 'Nothing found.'"></p>
                <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 gap-2">
                    <template x-for="m in $store.mediaLib.items" :key="m.path">
                        <button type="button" @click="$store.mediaLib.pick(m)"
                                :aria-disabled="!$store.mediaLib.canPick(m)"
                                :title="$store.mediaLib.canPick(m) ? m.name : 'This spot takes ' + $store.mediaLib.acceptLabel"
                                :class="!$store.mediaLib.canPick(m) ? 'border-ink-100 cursor-not-allowed' : ($store.mediaLib.isSelected(m.url) ? 'border-gold-500 ring-2 ring-gold-400' : 'border-ink-100 hover:border-gold-400 hover:ring-2 hover:ring-gold-200')"
                                class="group relative aspect-square rounded-lg overflow-hidden border bg-ink-900">
                            <template x-if="m.type !== 'video'"><img :src="m.url" loading="lazy" class="w-full h-full object-cover bg-white" alt=""></template>
                            {{-- Videos: first frame at rest, plays muted while hovered. --}}
                            <template x-if="m.type === 'video'">
                                <video :src="m.url + '#t=0.1'" class="w-full h-full object-cover" muted loop playsinline preload="metadata"
                                       @mouseenter="$el.play().catch(() => {})" @mouseleave="$el.pause()"></video>
                            </template>
                            <span x-show="m.type === 'video'" class="absolute top-1 left-1 bg-black/55 text-white text-[10px] rounded px-1.5 py-0.5 pointer-events-none">&#9654; Video</span>
                            <span x-show="!$store.mediaLib.canPick(m)" class="absolute inset-0 bg-white/40 pointer-events-none"></span>
                            {{-- Selection checkmark (multi mode) --}}
                            <span x-show="$store.mediaLib.multi && $store.mediaLib.isSelected(m.url)"
                                  class="absolute top-1 right-1 bg-gold-600 text-white rounded-full w-5 h-5 flex items-center justify-center text-xs leading-none">&check;</span>
                            <span class="absolute inset-x-0 bottom-0 bg-black/55 text-white text-[10px] px-1 py-0.5 truncate opacity-0 group-hover:opacity-100" x-text="m.name"></span>
                        </button>
                    </template>
                </div>
            </div>
        </div>

        {{-- Device tab --}}
        <div x-show="$store.mediaLib.tab==='device'" class="p-5 pt-4">
            <label class="block border-2 border-dashed border-ink-200 rounded-xl p-8 text-center cursor-pointer hover:border-gold-400">
                <span x-show="!$store.mediaLib.uploading" class="text-sm text-ink-700/70"
                      x-text="$store.mediaLib.accept === 'video' ? 'Click to choose a video from your computer (MP4, WebM or MOV)' : $store.mediaLib.accept === 'any' ? 'Click to choose a picture or a video from your computer' : ($store.mediaLib.multi ? 'Click to choose one or more images from your computer' : 'Click to choose an image from your computer')"></span>
                <span x-show="$store.mediaLib.uploading" class="text-sm text-gold-700">Uploading…</span>
                <input type="file" :accept="$store.mediaLib.fileAccept" class="hidden" :multiple="$store.mediaLib.multi"
                       :disabled="$store.mediaLib.uploading" @change="$store.mediaLib.uploadDevice($event)">
            </label>
            <p class="text-xs text-ink-700/50 mt-2" x-text="$store.mediaLib.multi ? 'Uploads are added to your library and to the selection below.' : 'It is added to your library and selected automatically.'"></p>
            <p x-show="$store.mediaLib.accept !== 'image'" class="text-xs text-ink-700/50 mt-1">Videos up to {{ upload_limit_mb() }} MB. Big files take a while: keep this window open until it’s done.</p>
        </div>

        {{-- Multi-select footer: confirm the whole selection at once. --}}
        <div x-show="$store.mediaLib.multi" x-cloak class="flex items-center justify-between gap-3 px-5 py-3 border-t border-ink-100">
            <span class="text-sm text-ink-700/60"><span x-text="$store.mediaLib.selected.length"></span> selected</span>
            <div class="flex gap-2">
                <button type="button" @click="$store.mediaLib.close()" class="px-3 py-1.5 rounded-lg text-sm text-ink-700 hover:bg-ink-50">Cancel</button>
                <button type="button" @click="$store.mediaLib.confirm()" :disabled="!$store.mediaLib.selected.length"
                        class="px-4 py-1.5 rounded-lg text-sm bg-gold-600 text-white disabled:opacity-40">
                    Add <span x-show="$store.mediaLib.selected.length" x-text="$store.mediaLib.selected.length"></span> selected
                </button>
            </div>
        </div>
    </div>
</div>
