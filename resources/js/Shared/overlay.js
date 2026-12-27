import { useEffect, useRef } from 'react';
import { router } from '@inertiajs/react';

// The phone's Back button closes what is open over the page — the bag, the
// menu, the checkout pop-up — instead of leaving the page behind it, as in an
// app (27 Dec 2026).
//
// While anything is open the browser history holds one extra entry for the
// same page. Back lands on it, and the layer on top closes. Closing any other
// way takes the entry out again. A link followed from inside a layer must not
// leave that entry behind either, or Back would show the same page twice, so
// a visit made meanwhile replaces it (inertia.jsx asks overlayVisitReplaces).
//
// This module must be imported before createInertiaApp runs: its popstate
// listener has to come before Inertia's, which would re-render the page.

const stack = [];          // open layers, top last: { close }
let pushed = false;        // the extra entry is the current one
let base = '';             // the address it was opened on
let changed = false;       // a filter has changed that address since
let visits = 0;            // Inertia visits on their way
let skip = 0;              // popstates we caused ourselves
let lastLink = 0;
let timer = null;

function grow() {
    if (pushed) return;
    pushed = true;
    changed = false;
    base = window.location.href;
    window.history.pushState(window.history.state, '', base);
}

// The page stays still behind an open layer; the scrollbar's width is kept so
// nothing shifts sideways. One lock however many layers are open.
let unlockTo = null;

function lock() {
    if (unlockTo) return;
    const html = document.documentElement;
    const gap = window.innerWidth - html.clientWidth;
    unlockTo = [html.style.overflow, html.style.paddingRight];
    html.style.overflow = 'hidden';
    if (gap > 0) html.style.paddingRight = `${gap}px`;
}

function unlock() {
    if (!unlockTo) return;
    [document.documentElement.style.overflow, document.documentElement.style.paddingRight] = unlockTo;
    unlockTo = null;
}

// Everything is closed: take the extra entry out, unless a link is what closed
// it — then that page load or visit deals with it. And if the address has
// changed meanwhile, the entry is no copy any more but where she is: the
// thank-you page of the order just placed, or the shop as the filter sheet
// left it. Stepping back from those would undo them.
function settle() {
    clearTimeout(timer);
    timer = setTimeout(() => {
        if (stack.length || !pushed || visits > 0) return;
        if (window.location.href !== base) { pushed = false; return; }
        if (Date.now() - lastLink < 400) return;
        pushed = false;
        skip += 1;
        window.history.back();
    }, 40);
}

// A visit has landed while the extra entry was the current one.
function arrived() {
    if (!pushed || window.location.href === base) return;
    if (stack.length && window.location.pathname === new URL(base).pathname) {
        // The same page with other filters, under a sheet still open.
        changed = true;
        return;
    }
    pushed = false;
    stack.splice(0).reverse().forEach((layer) => layer.close());
}

if (typeof window !== 'undefined') {
    window.addEventListener('popstate', (e) => {
        if (skip > 0) {
            skip -= 1;
            e.stopImmediatePropagation();
            return;
        }
        if (!pushed) return;
        pushed = false;
        e.stopImmediatePropagation();
        stack.pop()?.close();
        if (changed) {
            // Filters were ticked in the sheet: Back closes it and keeps them.
            changed = false;
            skip += 1;
            window.history.forward();
            if (stack.length) pushed = true;
            return;
        }
        // Something was open beneath it: give that one its own Back.
        if (stack.length) grow();
    }, true);
    document.addEventListener('click', (e) => {
        const a = e.target.closest?.('a[href]');
        // One that leaves this page: not a new tab, a phone number or an #anchor.
        if (a && a.target !== '_blank' && /^https?:/.test(a.protocol) && !a.getAttribute('href').startsWith('#')) lastLink = Date.now();
    }, true);
    router.on('start', () => { visits += 1; });
    router.on('finish', () => {
        visits = Math.max(0, visits - 1);
        arrived();
        if (!stack.length) settle();
    });
    // Not enough alone: Inertia says nothing here for a visit that replaces.
    router.on('navigate', arrived);
}

/** True while the current history entry is only there for an open layer. */
export const overlayVisitReplaces = () => pushed;

/** Is anything open over the page? */
export const overlayOpen = () => stack.length > 0;

/**
 * Back button, Escape and the page's scroll for one layer.
 * `close` is called at most once per opening.
 */
export function useOverlay(open, close) {
    const latest = useRef(close);
    latest.current = close;

    useEffect(() => {
        if (!open) return undefined;
        const layer = { close: () => latest.current() };
        stack.push(layer);
        grow();

        // Only the layer on top answers Escape. Capture, so older layers that
        // listen on window themselves never hear it.
        const esc = (e) => {
            if (e.key !== 'Escape' || stack[stack.length - 1] !== layer) return;
            e.stopPropagation();
            latest.current();
        };
        window.addEventListener('keydown', esc, true);

        lock();

        return () => {
            window.removeEventListener('keydown', esc, true);
            const i = stack.indexOf(layer);
            if (i >= 0) stack.splice(i, 1);
            if (!stack.length) {
                unlock();
                settle();
            }
        };
    }, [open]);
}
