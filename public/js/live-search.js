(() => {
    "use strict";

    const DEBOUNCE_MS = 300;
    let timer = null;
    let controller = null;

    const replaceFromResponse = (selector, sourceDocument, options = {}) => {
        const current = document.querySelector(selector);
        const incoming = sourceDocument.querySelector(selector);
        if (!current) return;

        // Some views intentionally omit their footer when there are no results.
        // Keep the existing wrapper so a later search can restore it, but hide it
        // rather than leaving a blank, padded pagination region on the page.
        if (!incoming) {
            current.replaceChildren();
            if (options.hideWhenMissing) {
                current.hidden = true;
                current.setAttribute("aria-hidden", "true");
            }
            return;
        }

        current.replaceChildren(
            ...Array.from(incoming.childNodes, (node) => node.cloneNode(true))
        );
        current.hidden = incoming.hidden;
        if (incoming.hidden || incoming.getAttribute("aria-hidden") === "true") {
            current.setAttribute("aria-hidden", "true");
        } else {
            current.removeAttribute("aria-hidden");
        }
    };

    const search = async (control) => {
        const form = control.matches("form") ? control : control.closest("form");
        if (!form || form.dataset.liveSearchServer !== "true") return;

        const url = new URL(form.getAttribute("action") || window.location.href, window.location.origin);
        url.search = "";
        for (const [key, value] of new FormData(form).entries()) {
            if (typeof value === "string" && value !== "") url.searchParams.set(key, value);
        }
        url.searchParams.delete("page");

        if (controller) controller.abort();
        controller = new AbortController();
        const activeController = controller;
        const status = form.querySelector("[data-live-search-status]");
        const targetSelector = control.dataset?.liveSearchTarget
            || form.dataset.liveSearchTarget
            || form.querySelector("[data-live-search-target]")?.dataset.liveSearchTarget;
        const resultTarget = targetSelector ? document.querySelector(targetSelector) : null;

        if (status) {
            status.textContent = "Updating results…";
            status.hidden = false;
        }
        if (resultTarget) resultTarget.setAttribute("aria-busy", "true");

        try {
            const response = await fetch(url.toString(), {
                method: "GET",
                headers: { "X-Requested-With": "XMLHttpRequest" },
                signal: activeController.signal,
            });
            if (!response.ok) throw new Error(`Live filter request failed: ${response.status}`);

            const html = await response.text();
            if (activeController.signal.aborted) return;
            const incoming = new DOMParser().parseFromString(html, "text/html");

            if (targetSelector) replaceFromResponse(targetSelector, incoming);

            // Synchronize optional regions as well as the result container.
            // If a response omits a footer (for example, because zero records
            // matched), hide the old footer; restore it automatically when a
            // later response includes results and pagination again.
            [
                ".members__footer",
                ".loan-list__footer",
                ".ledger-page__footer",
                ".activity-logs__footer",
            ].forEach((selector) => replaceFromResponse(selector, incoming, { hideWhenMissing: true }));

            [
                ".loan-list__summary",
                ".ledger-page__summary-grid",
            ].forEach((selector) => replaceFromResponse(selector, incoming, { hideWhenMissing: true }));

            // Keep filter controls in sync with the URL without losing focus or scroll position.
            window.history.replaceState({}, "", url.toString());
            if (status && controller === activeController) status.textContent = "Results updated.";
        } catch (error) {
            if (error.name !== "AbortError") {
                console.error("Live filtering failed.", error);
                if (status && controller === activeController) {
                    status.textContent = "Could not update results. Please try again.";
                    status.hidden = false;
                }
            }
        } finally {
            if (controller === activeController) {
                if (resultTarget) resultTarget.removeAttribute("aria-busy");
            }
        }
    };

    const queue = (control) => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => search(control), DEBOUNCE_MS);
    };

    const initializeLiveSearch = () => {
        document.querySelectorAll("form[data-live-search-server='true']").forEach((form) => {
            form.addEventListener("submit", (event) => {
                // AJAX-enabled forms update in place; no submit button is required.
                event.preventDefault();
                window.clearTimeout(timer);
                search(form);
            });

            form.querySelectorAll("input[data-live-search]").forEach((input) => {
                input.addEventListener("input", () => queue(input));
                input.addEventListener("keydown", (event) => {
                    if (event.key !== "Escape") return;
                    window.clearTimeout(timer);
                    input.value = "";
                    queue(input);
                });
            });

            form.querySelectorAll("select, input[type='date'], input[type='datetime-local']").forEach((control) => {
                control.addEventListener("change", () => queue(control));
            });
        });
    };

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", initializeLiveSearch, { once: true });
    } else {
        initializeLiveSearch();
    }
})();
