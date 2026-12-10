{{-- Search the admin (owner, 2026-11-30): every page, and the settings inside
     them, by name. Opens from the box at the top of the sidebar, Ctrl+K / ⌘K
     anywhere, or / when no field has the cursor. A setting result lands on
     the setting itself — the page scrolls to it and lights it up
     (resources/js/app.js, "#find="). --}}
<div x-data="adminSearch(@js(\App\Support\AdminNav::searchIndex(auth()->user())))"
     @admin-search.window="show()"
     @keydown.window.ctrl.k.prevent="show()"
     @keydown.window.meta.k.prevent="show()"
     @keydown.window.slash="if (! open && ! $event.target.closest('input, textarea, select, [contenteditable]')) { $event.preventDefault(); show() }"
     x-show="open" x-cloak
     class="fixed inset-0 z-[70] flex items-start justify-center p-4 pt-[12vh]"
     role="dialog" aria-modal="true" aria-label="Search the admin">
    <div class="mx-palette-backdrop absolute inset-0 bg-ink-900/50" @click="close()" aria-hidden="true"></div>

    <div class="mx-palette-panel relative w-full max-w-xl overflow-hidden rounded-2xl bg-white shadow-2xl" @keydown.escape.prevent.stop="close()">
        <div class="flex items-center gap-3 border-b border-ink-100 px-4">
            <svg class="h-5 w-5 shrink-0 text-ink-700/50" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/></svg>
            <label for="admin-search-input" class="sr-only">Search pages and settings</label>
            <input id="admin-search-input" x-ref="q" x-model="q" @input="index = 0" type="text" autocomplete="off" spellcheck="false"
                   placeholder="Search pages and settings… e.g. “abandoned SMS”, “steadfast”, “logo”"
                   class="h-14 w-full border-0 bg-transparent text-[15px] outline-none focus:ring-0"
                   @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                   @keydown.enter.prevent="go(results[index])"
                   role="combobox" aria-controls="admin-search-results" :aria-activedescendant="results.length ? 'admin-search-' + index : null" aria-expanded="true">
            <kbd class="shrink-0 rounded border border-ink-200 px-1.5 text-[10px] text-ink-700/50">Esc</kbd>
        </div>

        <ul id="admin-search-results" role="listbox" class="max-h-[60vh] overflow-y-auto p-2" x-ref="list">
            <template x-for="(r, i) in results" :key="r.url + r.label">
                <li role="option" :id="'admin-search-' + i" :aria-selected="i === index">
                    <a :href="r.url" @click.prevent="go(r)" @mousemove="index = i"
                       class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm"
                       :class="i === index ? 'bg-gold-50 text-ink-900' : 'text-ink-700'">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-md"
                              :class="r.kind === 'setting' ? 'bg-ink-100 text-ink-700' : 'bg-gold-100 text-gold-800'">
                            <svg x-show="r.kind !== 'setting'" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                            <svg x-show="r.kind === 'setting'" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"/></svg>
                        </span>
                        <span class="min-w-0 flex-1 truncate font-medium" x-text="r.label"></span>
                        <span class="shrink-0 text-xs text-ink-700/50" x-text="r.where"></span>
                    </a>
                </li>
            </template>
            <li x-show="q.trim() !== '' && results.length === 0" class="px-3 py-8 text-center text-sm text-ink-700/60">
                Nothing matches “<span x-text="q"></span>” — try another word, like “sms”, “courier” or “coupon”.
            </li>
        </ul>

        <div class="flex items-center gap-4 border-t border-ink-100 px-4 py-2 text-[11px] text-ink-700/50">
            <span><kbd class="rounded border border-ink-200 px-1">↑</kbd> <kbd class="rounded border border-ink-200 px-1">↓</kbd> to move</span>
            <span><kbd class="rounded border border-ink-200 px-1">Enter</kbd> to open</span>
            <span class="ml-auto">Pages and settings</span>
        </div>
    </div>
</div>
