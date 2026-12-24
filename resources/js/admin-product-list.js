/**
 * Admin → Products: everything on the list happens in place.
 *
 * Deleting one product used to send the owner back to an unfiltered page 1 at
 * the top of the screen, and every bulk action and filter was a full page load
 * (owner, 2026-12-24: "I will just delete and it will be deleted, and whatever
 * I do it won't refresh and stay still").
 *
 * Nothing here has its own idea of what a row looks like. The server answers
 * with the same page it always did, and only the rows that changed are lifted
 * out of it — so scroll, filters, ticked boxes, open quick-edit panels and
 * half-typed prices on every other row are left exactly as they were.
 */
import { toast } from './admin-ajax';

const LIST = '[data-product-list]';
const ROW = '[data-product-row]';
const SIGNED_OUT = 'You have been signed out. Reload the page and sign in again.';
const FAILED = "That didn't go through. Please try again.";

const rowsIn = (table) => Array.from(table.querySelectorAll(ROW));
const idOf = (row) => row.dataset.productRow;

/** Links and actions as this browser sees the site, whatever scheme they were printed with. */
function local(href) {
    const url = new URL(href, window.location.href);

    return window.location.origin + url.pathname + url.search;
}

const here = () => local(window.location.href);

function headers(accept) {
    return { 'X-Requested-With': 'XMLHttpRequest', Accept: accept };
}

/** Fetch a page of the list (or post something that redirects back to one). */
async function fetchList(url, options = {}) {
    const res = await fetch(url, { credentials: 'same-origin', headers: headers('text/html'), ...options });
    const doc = new DOMParser().parseFromString(await res.text(), 'text/html');

    if (!res.ok || !doc.querySelector(LIST)) {
        // A 200 without the list on it is the sign-in page.
        throw new Error(res.ok || [401, 419].includes(res.status) ? SIGNED_OUT : FAILED);
    }

    return doc;
}

/** Only our own messages are fit to show; "Failed to fetch" is not. */
const readable = (error) => ([SIGNED_OUT, FAILED].includes(error?.message) ? error.message : FAILED);

document.addEventListener('alpine:init', () => {
    window.Alpine.data('productList', (index) => {
        let root = null;
        let shown = here();
        let latest = 0;
        // One request at a time, in the order they were clicked. Two answers
        // crossing would let the older page put a deleted row back.
        let queue = Promise.resolve();
        const inTurn = (job) => (queue = queue.then(job, job));

        const table = () => root.querySelector(LIST);

        return {
            sel: [],
            catIds: [],
            tagText: '',
            allIds: [],
            loading: false,

            init() {
                root = this.$root;
                this.sync();
                this._back = () => {
                    if (here() === shown) return;
                    this.fillFilters();
                    this.show(here(), false);
                };
                window.addEventListener('popstate', this._back);
            },

            destroy() {
                window.removeEventListener('popstate', this._back);
            },

            toggleAll(e) {
                this.sel = e.target.checked ? [...this.allIds] : [];
            },

            /** A product no longer on the list must not stay ticked, unseen. */
            sync() {
                this.allIds = rowsIn(table()).map((row) => Number(idOf(row)));
                this.sel = this.sel.filter((id) => this.allIds.includes(Number(id)));
            },

            // ── What was clicked ────────────────────────────────────────────

            onSubmit(e) {
                // Already handled by the row's own editor, or answered Cancel.
                if (e.defaultPrevented) return;

                const form = e.target;
                if (form.hasAttribute('data-list-filters')) {
                    e.preventDefault();
                    const query = new URLSearchParams(new FormData(form));
                    Array.from(query.entries()).forEach(([key, value]) => { if (!value) query.delete(key); });
                    this.show(local(index) + (query.size ? '?' + query : ''));
                } else if (form.dataset.rowAction === 'delete') {
                    e.preventDefault();
                    this.remove(form);
                } else if (form.dataset.rowAction === 'duplicate') {
                    e.preventDefault();
                    this.duplicate(form);
                }
            },

            onClick(e) {
                const link = e.target.closest('[data-list-pages] a[href]');
                if (!link || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;

                e.preventDefault();
                this.show(local(link.getAttribute('href'))).then(() => window.scrollTo({ top: 0 }));
            },

            // ── Actions ─────────────────────────────────────────────────────

            remove(form) {
                const id = idOf(form.closest(ROW));

                return this.post(form.getAttribute('action'), new FormData(form), [id], true, 'Product deleted.');
            },

            duplicate(form) {
                const row = form.closest(ROW);
                const button = form.querySelector('button');
                button.disabled = true;

                return inTurn(async () => {
                    try {
                        const res = await fetch(local(form.getAttribute('action')), {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: headers('application/json'),
                            body: new FormData(form),
                        });
                        if (!res.ok) throw new Error([401, 419].includes(res.status) ? SIGNED_OUT : FAILED);
                        const data = await res.json();

                        // The copy is the newest product, so the plain list has
                        // its row whatever this one is filtered or sorted by.
                        const fresh = await fetchList(local(index)).catch(() => null);
                        const copy = fresh && rowsIn(fresh).find((r) => idOf(r) === String(data.id));
                        if (copy && row.isConnected) row.after(document.importNode(copy, true));

                        this.sync();
                        toast(data.message);
                    } catch (error) {
                        toast(readable(error), 'error', 6000);
                    } finally {
                        button.disabled = false;
                    }
                });
            },

            run(action) {
                const n = this.sel.length;
                const tag = '\u201C' + this.tagText.trim() + '\u201D';
                if (!n) return;
                if (action === 'delete' && !confirm(`Delete ${n} product(s)? This cannot be undone.`)) return;
                if (action === 'category' && !this.catIds.length) { alert('Pick at least one category first.'); return; }
                if (action === 'category' && !confirm(`This will REPLACE the categories of ${n} product(s) with the ${this.catIds.length} selected. Continue?`)) return;
                if (action === 'generate_serials' && !confirm(`Renumber the ${n} selected product(s) as ID 1–${n}, oldest first? Their current IDs will be replaced.`)) return;
                if (action.startsWith('tag_') && !this.tagText.trim()) { alert('Type a tag first, e.g. gift'); return; }
                if (action === 'tag_replace' && !confirm(`This will REPLACE every tag on ${n} product(s) with ${tag}. Continue?`)) return;
                if (action === 'tag_remove' && !confirm(`Remove ${tag} from ${n} product(s)?`)) return;

                const form = this.$refs.bulk;
                this.$refs.act.value = action;

                // The one action whose whole point is to open another page.
                if (action === 'purchase_order') { form.submit(); return; }

                // getAttribute: the form has a field called "action", which
                // shadows form.action.
                this.post(form.getAttribute('action'), new FormData(form), this.sel.map(String), action === 'delete', 'Saved.');
            },

            /** Post, then bring the touched rows (and only those) up to date. */
            post(url, body, ids, removing, fallback) {
                const touched = new Set(ids);
                const hide = (on) => rowsIn(table())
                    .filter((row) => touched.has(idOf(row)))
                    .forEach((row) => { row.style.display = on ? 'none' : ''; });

                // Gone the moment it is confirmed; put back if the server refuses.
                if (removing) hide(true);

                return inTurn(async () => {
                    try {
                        const doc = await fetchList(local(url), { method: 'POST', body });
                        this.patch(doc, touched);
                        this.report(doc, fallback);
                    } catch (error) {
                        toast(readable(error), 'error', 6000);
                    } finally {
                        if (removing) hide(false);
                    }

                    // Emptied the last page: step back to the one before it.
                    const page = Number(new URL(here()).searchParams.get('page'));
                    if (page > 1 && !rowsIn(table()).length) {
                        const url = new URL(here());
                        url.searchParams.set('page', page - 1);
                        this.show(url.href);
                    }
                });
            },

            report(doc, fallback) {
                const flash = doc.getElementById('admin-flash');
                const message = Array.from(flash?.children ?? [])
                    .map((el) => el.textContent.trim().replace(/\s+/g, ' ')).filter(Boolean).join(' ');
                const failed = !!flash?.querySelector('.bg-red-50');
                const long = failed || !!flash?.querySelector('.bg-amber-50');

                toast(message || fallback, failed ? 'error' : 'success', long ? 8000 : undefined);
            },

            // ── Painting ────────────────────────────────────────────────────

            /**
             * Bring the touched rows up to date from `doc`, and let the next
             * products in where some have gone. Every other row stays, even one
             * the filter would no longer pick — a fresh draft copy under a
             * "Published" filter must not vanish because something else was
             * deleted.
             */
            patch(doc, touched) {
                const list = table();
                const current = new Map(rowsIn(list).map((row) => [idOf(row), row]));
                const listed = new Set();
                let after = list.tHead;

                rowsIn(doc.querySelector(LIST)).forEach((fresh) => {
                    const id = idOf(fresh);
                    const row = current.get(id);
                    listed.add(id);

                    if (row && !touched.has(id)) { after = row; return; }

                    const node = document.importNode(fresh, true);
                    if (row) row.replaceWith(node); else after.after(node);
                    after = node;
                });

                current.forEach((row, id) => { if (touched.has(id) && !listed.has(id)) row.remove(); });
                this.paintRest(doc);
            },

            /** Another set of products altogether: a filter, a sort, a page. */
            show(url, push = true) {
                const turn = ++latest;
                this.loading = true;

                return inTurn(async () => {
                    if (turn !== latest) return;
                    try {
                        const doc = await fetchList(url);
                        // A newer choice was made while this one loaded.
                        if (turn !== latest) return;

                        rowsIn(table()).forEach((row) => row.remove());
                        rowsIn(doc.querySelector(LIST)).forEach((row) => table().append(document.importNode(row, true)));
                        this.sel = [];
                        shown = url;
                        if (push && url !== here()) window.history.pushState({}, '', url);
                        this.paintRest(doc);
                    } catch (error) {
                        // The plain navigation this replaced is always right.
                        window.location.href = url;
                    } finally {
                        if (turn === latest) this.loading = false;
                    }
                });
            },

            /** What sits around the rows: empty note, pages, export, tag lists. */
            paintRest(doc) {
                table().querySelectorAll('[data-product-empty]').forEach((el) => el.remove());
                doc.querySelectorAll('[data-product-empty]').forEach((el) => table().append(document.importNode(el, true)));

                ['[data-list-pages]', '#bulkTags', '[data-list-filters] select[name="tag"]'].forEach((part) => {
                    const from = doc.querySelector(part);
                    const to = root.querySelector(part);
                    if (from && to && from.innerHTML !== to.innerHTML) to.innerHTML = from.innerHTML;
                });

                const link = doc.querySelector('[data-list-export]');
                if (link) root.querySelector('[data-list-export]').setAttribute('href', link.getAttribute('href'));

                this.sync();
            },

            /** Browser Back: the boxes follow the address, not the other way. */
            fillFilters() {
                const query = new URL(window.location.href).searchParams;
                root.querySelectorAll('[data-list-filters] [name]').forEach((field) => {
                    field.value = query.get(field.name) ?? (field.name === 'per_page' ? '20' : '');
                });
            },
        };
    });
});
