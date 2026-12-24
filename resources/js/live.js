// Live updates (Part 5). Each message only says "this changed"; the page then asks
// the server for its new content, with the user's normal login and permissions.
// If the Reverb server is down, nothing breaks: the pages just stop updating by themselves.
const live = window.Echo;

// 1. The navbar indicator: is the live connection working?
const indicator = document.querySelector('[data-live-status]');

if (live && indicator) {
    const label = indicator.querySelector('[data-live-label]');

    const show = (pusherState) => {
        // Pusher's states: initialized, connecting, connected, unavailable, failed, disconnected.
        const state = pusherState === 'connected' ? 'connected'
            : ['initialized', 'connecting'].includes(pusherState) ? 'connecting'
            : 'offline';

        indicator.dataset.state = state; // the CSS colours the dot from this
        if (state === 'offline') {
            // "Paused" on screen, where the top bar has little room; the full words for screen readers.
            const hidden = document.createElement('span');
            hidden.className = 'visually-hidden';
            hidden.textContent = 'Live updates ';
            label.replaceChildren(hidden, 'Paused');
        } else {
            label.textContent = state === 'connected' ? 'Live' : 'Connecting...';
        }
        indicator.title = state === 'offline' ? 'Live updates paused. Refresh the page to see the latest changes.' : '';
    };

    const connection = live.connector.pusher.connection;
    indicator.hidden = false;
    show(connection.state);
    connection.bind('state_change', ({ current }) => show(current));
}

// A short green ring around a panel that just changed (switched off for people who prefer less motion).
const highlight = (element) => {
    if (!element) {
        return;
    }
    element.classList.remove('just-updated');
    void element.offsetWidth; // restart the animation if it is already running
    element.classList.add('just-updated');
};

// Swap a part's HTML, but keep what the person had ticked, chosen or typed in it,
// wherever the same box is still there and can still be used.
const swapKeepingInput = (part, html) => {
    const kept = new Map();
    part.querySelectorAll('input, textarea').forEach((field) => {
        if (!field.name || field.type === 'hidden') {
            return;
        }
        if (field.type === 'checkbox' || field.type === 'radio') {
            if (field.checked) {
                kept.set(`${field.name}=${field.value}`, true);
            }
        } else if (field.value !== '') {
            kept.set(field.name, field.value);
        }
    });

    part.innerHTML = html;

    part.querySelectorAll('input, textarea').forEach((field) => {
        if (!field.name || field.type === 'hidden' || field.disabled) {
            return;
        }
        if (field.type === 'checkbox' || field.type === 'radio') {
            if (kept.has(`${field.name}=${field.value}`)) {
                field.checked = true;
            }
        } else if (kept.has(field.name)) {
            field.value = kept.get(field.name);
        }
    });
};

// 2. Navbar counts: the Verification link (government officers) and the Incidents link
//    (department officers). The server sends the exact numbers, so a badge can never drift.
const setBadge = (link, count, hiddenWords) => {
    let badge = link.querySelector('[data-waiting-count]');

    if (count === 0) {
        badge?.remove();
        return;
    }
    if (!badge) {
        badge = document.createElement('span');
        badge.className = 'badge rounded-pill text-bg-warning ms-1';
        badge.dataset.waitingCount = '';
        link.append(badge);
    }

    const hidden = document.createElement('span');
    hidden.className = 'visually-hidden';
    hidden.textContent = hiddenWords;
    badge.replaceChildren(String(count), hidden);
};

const verificationLink = document.querySelector('[data-live-verification]');

if (live && verificationLink) {
    live.private('verification')
        .listen('.report.created', (event) => setBadge(verificationLink, event.waiting, ' waiting'))
        .listen('.status.changed', (event) => setBadge(verificationLink, event.waiting, ' waiting'));
}

const departmentLink = document.querySelector('[data-live-department]');

if (live && departmentLink) {
    const departmentId = departmentLink.dataset.liveDepartment;

    // Each message carries a count per department; this officer only needs their own.
    const update = (event) => {
        const count = event.department_waiting?.[departmentId];
        if (count !== undefined) {
            setBadge(departmentLink, count, ' need a team');
        }
    };

    live.private(`departments.${departmentId}`)
        .listen('.incident.routed', update)
        .listen('.status.changed', update);
}

// 3. The verification queue: say when new reports arrive, and mark reports another officer decided.
const queue = document.querySelector('[data-live-queue]');

if (live && queue) {
    const banner = queue.querySelector('[data-new-reports]');
    const bannerText = banner.querySelector('[data-new-reports-text]');
    let arrived = 0;

    live.private('verification')
        .listen('.report.created', () => {
            // A banner, not a new row: the list does not jump while an officer is reading it.
            arrived += 1;
            bannerText.textContent = `${arrived} new ${arrived === 1 ? 'report' : 'reports'} arrived.`;
            banner.hidden = false;
        })
        .listen('.status.changed', (event) => {
            const item = queue.querySelector(`[data-queue-item="${event.id}"]`);
            if (!item) {
                return; // not on this page of the queue
            }

            const note = document.createElement('p');
            note.className = 'queue-handled';
            note.textContent = `Handled by another officer: now ${event.label}.`;

            item.classList.add('is-handled');
            item.querySelector('[data-queue-action]')?.replaceWith(note);
        });
}

// 4. The report page: refresh the progress and history when the stage changes (FR-44).
const reportPage = document.querySelector('[data-live-incident]');

if (live && reportPage) {
    const messageArea = document.querySelector('[data-live-message]');

    // A dismissible Bootstrap alert with the server's message, as plain text.
    const showMessage = (text, status) => {
        const box = document.createElement('div');
        box.className = `alert ${status === 'rejected' ? 'alert-warning' : 'alert-info'} alert-dismissible`;
        box.textContent = text;

        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn-close';
        close.dataset.bsDismiss = 'alert';
        close.setAttribute('aria-label', 'Close');
        box.append(close);

        messageArea.replaceChildren(box);
    };

    // "Fire Crew Colombo and Ambulance Colombo 1 have been sent to this incident."
    const teamsMessage = ({ action, teams }) => {
        const names = teams.length > 1 ? `${teams.slice(0, -1).join(', ')} and ${teams.at(-1)}` : teams[0];
        const verb = teams.length > 1 ? 'have' : 'has';

        return action === 'sent'
            ? `${names} ${verb} been sent to this incident.`
            : `${names} ${verb} finished at this incident.`;
    };

    // The message thread (FR-63). A new message replaces only the list, so a message being typed
    // keeps its words and its cursor, and someone reading older messages keeps their place.
    const updateThread = (html, announce) => {
        const part = reportPage.querySelector('[data-live-part="messages"]');
        if (!part || typeof html !== 'string') {
            return;
        }

        const fresh = document.createElement('div');
        fresh.innerHTML = html; // from the same Blade partial as the page, already escaped
        const oldList = part.querySelector('[data-thread], [data-thread-empty]');
        const newList = fresh.querySelector('[data-thread], [data-thread-empty]');
        const formChanged = Boolean(part.querySelector('[data-thread-form]')) !== Boolean(fresh.querySelector('[data-thread-form]'));

        // Closed, or no longer allowed: the whole panel changes.
        if (!oldList || !newList || formChanged) {
            swapKeepingInput(part, html);
            part.querySelectorAll('[data-thread]').forEach((thread) => { thread.scrollTop = thread.scrollHeight; });
            return;
        }

        const seen = new Set([...oldList.querySelectorAll('li[id]')].map((item) => item.id));
        const wasAtBottom = !oldList.matches('[data-thread]')
            || oldList.scrollHeight - oldList.scrollTop - oldList.clientHeight < 48;
        const scrollTop = oldList.scrollTop;

        oldList.replaceWith(newList);
        newList.scrollTop = wasAtBottom ? newList.scrollHeight : scrollTop;

        const added = [...newList.querySelectorAll('li[id]')].filter((item) => !seen.has(item.id));
        added.forEach(highlight);

        const sender = added.at(-1)?.querySelector('.thread-meta strong')?.textContent;
        const announcer = part.querySelector('[data-thread-announce]');
        if (announce && announcer && sender && sender !== 'You') {
            announcer.textContent = `New message from ${sender}.`;
        }
    };

    // changed: 'status' (a new stage), 'teams' (teams sent or released, FR-35), 'messages' (FR-63)
    // or 'shared' (shared with another department, FR-64). event: the live message, when needed.
    const refresh = async (changed, event = null) => {
        let parts;
        try {
            ({ data: parts } = await window.axios.get(reportPage.dataset.liveUrl));
        } catch {
            return; // logged out, or no longer allowed: keep the page as it is
        }

        // Swap every part the server sent: progress, history, teams, and the officers' panels
        // (an empty string removes a panel this person can no longer use, for example once closed).
        // The HTML comes from the same Blade partials as the page, already escaped by Blade.
        reportPage.querySelectorAll('[data-live-part]').forEach((part) => {
            const html = parts[part.dataset.livePart];
            if (typeof html === 'string' && part.dataset.livePart !== 'messages') {
                swapKeepingInput(part, html);
            }
        });
        updateThread(parts.messages, changed === 'messages');

        // A new message needs no other message: it shows in the thread itself.
        if (changed === 'messages') {
            return;
        }

        highlight(reportPage.querySelector(`[data-live-part="${changed === 'teams' ? 'teams' : 'progress'}"]`));

        if (changed === 'teams') {
            showMessage(teamsMessage(event), 'teams');
            return;
        }

        if (changed === 'shared') {
            showMessage(`This incident has been shared with ${event.department}.`, 'shared');
            return;
        }

        // Another officer decided while this officer had the decision panel open.
        const panel = reportPage.querySelector('[data-decision-panel]');
        if (panel && !parts.reviewable) {
            const note = document.createElement('p');
            note.className = 'mb-0';
            note.textContent = `Another officer has just decided this report. It is now ${parts.label}.`;
            panel.replaceChildren(panel.querySelector('.panel-title'), note);
        }

        // The old message, such as "Report sent. A government officer will check it soon", is out of date now.
        document.querySelectorAll('[data-flash]').forEach((flash) => flash.remove());
        showMessage(parts.message, parts.status);
    };

    live.private(`incidents.${reportPage.dataset.liveIncident}`)
        .listen('.status.changed', () => refresh('status'))
        .listen('.teams.changed', (event) => refresh('teams', event))
        .listen('.incident.shared', (event) => refresh('shared', event));

    // The thread has its own channel, which the civilian who reported it may not join (FR-63).
    if (reportPage.querySelector('[data-live-part="messages"]')) {
        live.private(`incidents.${reportPage.dataset.liveIncident}.thread`)
            .listen('.message.posted', () => refresh('messages'));
    }
}

// 5. A department's incident list (FR-34): new incidents arrive as a banner, and changes are marked.
const departmentList = document.querySelector('[data-live-department-list]');

if (live && departmentList) {
    const banner = departmentList.querySelector('[data-new-incidents]');
    const bannerText = banner.querySelector('[data-new-incidents-text]');
    let arrived = 0;

    live.private(`departments.${departmentList.dataset.liveDepartmentList}`)
        .listen('.incident.routed', () => {
            arrived += 1;
            bannerText.textContent = `${arrived} new ${arrived === 1 ? 'incident' : 'incidents'} sent to your department.`;
            banner.hidden = false;
        })
        .listen('.status.changed', (event) => {
            const item = departmentList.querySelector(`[data-incident-item="${event.id}"]`);
            if (!item) {
                return;
            }

            let note = item.querySelector('.queue-handled');
            if (!note) {
                note = document.createElement('p');
                note.className = 'queue-handled';
                item.append(note);
            }
            note.textContent = `Updated: now ${event.label}.`;
        });
}

// 6. Pages that refresh their own parts (Part 6): the department dashboard, the Teams page, the
//    responder dashboard, and the civilian dashboard and My reports page (Part 7).
//    The page says which channels and messages to listen for:
//      <div data-live-refresh="departments.3" data-live-events="teams.changed status.changed">
//    "notification" means the person's own alerts and updates, on their channel App.Models.User.{id}.
//    On a message, the browser fetches a fresh copy of the same page (with the user's normal login)
//    and swaps each data-live-part that changed. Forms are kept outside the parts, so a form someone
//    is filling in is never wiped.
const refreshArea = document.querySelector('[data-live-refresh]');

if (live && refreshArea) {
    const events = refreshArea.dataset.liveEvents.split(' ').filter(Boolean);
    const listening = new Set();
    let fetching = false;
    let again = false;

    const refreshParts = async () => {
        if (fetching) {
            again = true; // a burst of messages becomes one more fetch, not ten
            return;
        }
        fetching = true;

        try {
            const { data: html } = await window.axios.get(window.location.href, { responseType: 'text' });
            // DOMParser builds the page without running any script in it.
            const fresh = new DOMParser().parseFromString(html, 'text/html');

            refreshArea.querySelectorAll('[data-live-part]').forEach((part) => {
                const next = fresh.querySelector(`[data-live-part="${part.dataset.livePart}"]`);
                if (next && next.outerHTML !== part.outerHTML) {
                    part.replaceWith(next);
                    highlight(next.closest('.panel') ?? next.firstElementChild);
                }
            });

            // A responder's new job is a new incident to listen to.
            const freshArea = fresh.querySelector('[data-live-refresh]');
            if (freshArea) {
                listenTo(freshArea.dataset.liveRefresh);
            }
        } catch {
            // logged out, or no longer allowed: keep the page as it is
        }

        fetching = false;
        if (again) {
            again = false;
            refreshParts();
        }
    };

    const listenTo = (channelNames) => {
        channelNames.split(' ').filter(Boolean).forEach((name) => {
            if (listening.has(name)) {
                return;
            }
            listening.add(name);
            const channel = live.private(name);
            events.forEach((event) => (event === 'notification'
                ? channel.notification(refreshParts) // this person's own alerts and updates (Part 7)
                : channel.listen(`.${event}`, refreshParts)));
        });
    };

    listenTo(refreshArea.dataset.liveRefresh);
}

// 7. Alerts and updates for this person (FR-24, FR-29): the bell's count, and a bar at the top of
//    every page. Laravel sends a person's notifications on their own private channel,
//    App.Models.User.{id}, which only they may join (routes/channels.php). The message carries
//    only a title and one line; the full alert is on the Alerts page.
const bells = document.querySelectorAll('[data-live-bell]');
const alertBar = document.querySelector('[data-live-alert-bar]');

if (live && bells.length > 0) {
    live.private(`App.Models.User.${bells[0].dataset.liveBell}`).notification((note) => {
        bells.forEach((bell) => setBadge(bell, note.unread, ' unread'));

        // An open report page already shows its own update and its new messages (section 4).
        const openReport = document.querySelector(`[data-live-incident="${note.incident}"]`);
        if (!alertBar || (['update', 'message'].includes(note.kind) && openReport)) {
            return;
        }

        const icons = { alert: 'bi-exclamation-triangle-fill', message: 'bi-chat-text', announcement: 'bi-megaphone', shared: 'bi-share' };
        const icon = document.createElement('i');
        icon.className = `bi ${icons[note.kind] ?? 'bi-info-circle'}`;
        icon.setAttribute('aria-hidden', 'true');

        const title = document.createElement('strong');
        title.textContent = note.title; // textContent: never treated as HTML
        const line = document.createElement('span');
        line.textContent = note.line;
        const link = document.createElement('a');
        link.href = bells[0].href;
        link.textContent = 'See alerts';

        alertBar.className = `live-alert is-${note.kind}`;
        alertBar.replaceChildren(icon, title, line, link);
        alertBar.hidden = false;
    });
}
