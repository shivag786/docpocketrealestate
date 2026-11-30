/**
 * Downline report — member picker.
 *
 * Searches over the tree search endpoint. Picking a suggestion submits the GET
 * form with that member, so the page reloads on their levels; pressing Enter
 * submits the typed text instead, which filters the member list on the page.
 * The network is never rendered into a select element
 * (docs/04_UI_UX_SPECIFICATION.md).
 */

const MIN_QUERY_LENGTH = 2;
const DEBOUNCE_MS = 300;

function initDownlinePicker(form) {
    const searchInput = form.querySelector('[data-downline-search]');
    const resultsBox = form.querySelector('[data-downline-results]');
    const memberInput = form.querySelector('[data-downline-member]');

    if (!searchInput || !resultsBox || !memberInput) return;

    let debounceTimer = null;
    let inFlight = null;

    const hideResults = () => {
        resultsBox.classList.add('d-none');
        resultsBox.innerHTML = '';
    };

    // Picking a suggestion opens that member's report straight away.
    const choose = (member) => {
        memberInput.value = member.id;
        searchInput.disabled = true; // keep the typed text out of the URL
        hideResults();
        form.submit();
    };

    // Enter / the Search button filter the member list by the typed text.
    form.addEventListener('submit', () => {
        if (!searchInput.disabled) memberInput.value = '';
        memberInput.disabled = memberInput.value === '';
    });

    const render = (members) => {
        resultsBox.innerHTML = '';

        if (members.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'list-group-item text-muted small';
            empty.textContent = 'No members found.';
            resultsBox.appendChild(empty);
            resultsBox.classList.remove('d-none');
            return;
        }

        members.forEach((member) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center';

            const left = document.createElement('span');
            const code = document.createElement('strong');
            code.textContent = member.member_code;
            const name = document.createElement('span');
            name.className = 'ms-2';
            name.textContent = member.name;
            const mobile = document.createElement('div');
            mobile.className = 'small text-muted';
            mobile.textContent = member.mobile ?? '';
            left.append(code, name, mobile);

            const badge = document.createElement('span');
            badge.className = `badge ${member.status === 'active' ? 'text-bg-success' : 'text-bg-secondary'}`;
            badge.textContent = member.status_label;

            item.append(left, badge);
            item.addEventListener('click', () => choose(member));
            resultsBox.appendChild(item);
        });

        resultsBox.classList.remove('d-none');
    };

    const search = async (term) => {
        // Abort a superseded lookup so a slow response cannot overwrite a newer one.
        inFlight?.abort();
        inFlight = new AbortController();

        window.App.setLoading(resultsBox, true);

        try {
            const { data } = await window.App.request(
                `${form.dataset.searchUrl}?${new URLSearchParams({ q: term })}`,
                { signal: inFlight.signal },
            );
            render(data ?? []);
        } catch (error) {
            if (error.name === 'AbortError') return;
            window.App.notify(error.message, 'danger');
            hideResults();
        } finally {
            window.App.setLoading(resultsBox, false);
        }
    };

    searchInput.addEventListener('input', () => {
        const term = searchInput.value.trim();

        clearTimeout(debounceTimer);

        if (term.length < MIN_QUERY_LENGTH) {
            hideResults();
            return;
        }

        debounceTimer = setTimeout(() => search(term), DEBOUNCE_MS);
    });

    searchInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') clearTimeout(debounceTimer);
        if (event.key === 'Escape') hideResults();
    });

    document.addEventListener('click', (event) => {
        if (!form.contains(event.target)) hideResults();
    });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-downline-picker]').forEach(initDownlinePicker);
});
