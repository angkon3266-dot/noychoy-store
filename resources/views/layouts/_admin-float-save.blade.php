{{--
    A Save button that floats (owner, 27 Dec 2026: "in the admin panel keep
    the save button floating on every setting where saving is required").

    One button for the whole panel instead of one written into each page. It
    stands in for a form's own Save whenever that button is off the screen,
    and pressing it presses that button, so validation, button names and any
    page script all behave exactly as if the owner had scrolled down to it.

    Which forms get it: a form in the page body that posts, has something to
    fill in, is tall enough to scroll past its button, and is not a delete.
    A page that already keeps its own Save on the screen (Appearance, the
    product form) never shows this one, because its button is never off the
    screen. A form opts out with data-no-float-save.
--}}
<div id="nc-float-save" hidden>
    <span data-hint hidden>Unsaved changes</span>
    <button type="button" class="btn-primary">
        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
        <span data-label>Save</span>
    </button>
</div>
<style>
    #nc-float-save {
        position: fixed; right: 1.5rem; bottom: calc(1.5rem + env(safe-area-inset-bottom, 0px)); z-index: 45;
        display: flex; align-items: center; gap: .6rem;
        animation: nc-float-save-in 180ms cubic-bezier(.2, .8, .2, 1);
    }
    #nc-float-save[hidden] { display: none; }
    #nc-float-save > button {
        display: inline-flex; align-items: center; gap: .5rem;
        border-radius: 999px; padding: .75rem 1.25rem;
        box-shadow: 0 10px 24px -8px rgb(0 0 0 / .4);
    }
    #nc-float-save [data-hint] {
        border-radius: 999px; background: #17283d; color: #fff;
        padding: .3rem .7rem; font-size: .72rem; font-weight: 600; white-space: nowrap;
        box-shadow: 0 6px 16px -8px rgb(0 0 0 / .4);
    }
    #nc-float-save [data-label] { max-width: 14rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    @keyframes nc-float-save-in { from { opacity: 0; transform: translateY(8px); } }
    @media (max-width: 640px) { #nc-float-save { right: 1rem; bottom: calc(1rem + env(safe-area-inset-bottom, 0px)); } }
    @media print { #nc-float-save { display: none !important; } }
</style>
<script>
    (() => {
        const bar = document.getElementById('nc-float-save');
        const main = document.querySelector('main');
        if (!bar || !main) return;
        const press = bar.querySelector('button');
        const label = bar.querySelector('[data-label]');
        const hint = bar.querySelector('[data-hint]');
        let edited = null;      // the form last typed in
        let target = null;      // { form, button } the floating button stands in for

        const onScreen = (el) => {
            const r = el.getBoundingClientRect();
            return r.width > 0 && r.height > 0 && r.bottom > 56 && r.top < window.innerHeight;
        };
        const drawn = (el) => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0; };

        /** The button that saves this form: its main one if it has several. */
        const saver = (form) => {
            const all = [...form.elements].filter((el) => (el.tagName === 'BUTTON' || el.tagName === 'INPUT') && el.type === 'submit' && !el.hasAttribute('formaction') && drawn(el));
            return all.filter((el) => el.classList.contains('btn-primary')).pop() || all.pop() || null;
        };

        /** Is this a form whose changes need saving? */
        const saves = (form) => {
            if (form.method !== 'post' || form.hasAttribute('data-no-float-save') || !main.contains(form)) return false;
            const verb = form.querySelector('input[name="_method"]')?.value?.toUpperCase();
            if (verb === 'DELETE') return false;
            const fields = [...form.elements].filter((el) => ['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName) && !['hidden', 'submit', 'button', 'reset'].includes(el.type));
            return fields.length > 0 && form.getBoundingClientRect().height >= 260;
        };

        const choose = () => {
            // A dialog or the media library is open: its own buttons are the ones that matter.
            if (document.querySelector('[aria-modal="true"]') && [...document.querySelectorAll('[aria-modal="true"]')].some(drawn)) return null;
            let best = null;
            for (const form of main.querySelectorAll('form')) {
                if (!saves(form)) continue;
                const r = form.getBoundingClientRect();
                const seen = Math.min(r.bottom, window.innerHeight) - Math.max(r.top, 56);
                if (seen <= 40) continue;
                const button = saver(form);
                if (!button || button.disabled) continue;
                // Any of its save buttons on the screen is enough: nothing to stand in for.
                if ([...form.elements].some((el) => (el.tagName === 'BUTTON' || el.tagName === 'INPUT') && el.type === 'submit' && onScreen(el))) continue;
                const score = seen + (form === edited ? 100000 : 0);
                if (!best || score > best.score) best = { form, button, score };
            }
            return best;
        };

        let queued = false;
        const refresh = () => {
            queued = false;
            target = choose();
            if (!target) { bar.hidden = true; return; }
            const text = (target.button.value || target.button.textContent || '').replace(/\s+/g, ' ').trim();
            label.textContent = text && text.length <= 34 ? text : 'Save';
            hint.hidden = !target.form.hasAttribute('data-nc-edited');
            bar.hidden = false;
        };
        const soon = () => { if (!queued) { queued = true; requestAnimationFrame(refresh); } };

        press.addEventListener('click', () => {
            if (!target) return;
            const { form, button } = target;
            try { form.requestSubmit(button); } catch (e) { form.requestSubmit ? form.requestSubmit() : form.submit(); }
        });
        const touched = (e) => {
            const form = e.target?.form;
            if (!form || !main.contains(form) || ['submit', 'button'].includes(e.target.type)) return;
            edited = form;
            form.setAttribute('data-nc-edited', '');
            soon();
        };
        document.addEventListener('input', touched, true);
        document.addEventListener('change', touched, true);
        document.addEventListener('submit', (e) => { e.target.removeAttribute?.('data-nc-edited'); }, true);
        window.addEventListener('scroll', soon, { passive: true, capture: true });
        window.addEventListener('resize', soon);
        // Tabs and folding sections change what is on the page without a scroll.
        document.addEventListener('click', () => setTimeout(soon, 60), true);
        new MutationObserver(soon).observe(main, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'class', 'hidden'] });
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => setTimeout(soon, 120)); else setTimeout(soon, 120);
        window.addEventListener('load', () => setTimeout(soon, 300));
    })();
</script>
