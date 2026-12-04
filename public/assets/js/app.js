(function () {
    'use strict';

    /* Mobile public navigation */
    const navToggle = document.querySelector('[data-nav-toggle]');
    const nav = document.querySelector('[data-nav]');
    function closeNav() {
        if (!nav || !navToggle) return;
        nav.classList.remove('open');
        navToggle.setAttribute('aria-expanded', 'false');
    }
    if (navToggle && nav) {
        navToggle.addEventListener('click', function () {
            const isOpen = nav.classList.toggle('open');
            navToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
        nav.addEventListener('click', function (event) {
            if (event.target.closest('a')) closeNav();
        });
    }

    /* Admin off-canvas sidebar */
    const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
    const sidebar = document.querySelector('[data-sidebar]');
    const scrim = document.querySelector('[data-sidebar-scrim]');
    const mobileSidebar = window.matchMedia('(max-width: 860px)');
    function syncSidebarAccess() {
        if (!sidebar) return;
        const hidden = mobileSidebar.matches && !sidebar.classList.contains('open');
        sidebar.toggleAttribute('inert', hidden);
    }
    function closeSidebar(returnFocus) {
        if (!sidebar) return;
        sidebar.classList.remove('open');
        if (scrim) scrim.hidden = true;
        if (sidebarToggle) sidebarToggle.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
        syncSidebarAccess();
        if (returnFocus && sidebarToggle) sidebarToggle.focus();
    }
    if (sidebarToggle && sidebar) {
        syncSidebarAccess();
        sidebarToggle.addEventListener('click', function () {
            const isOpen = sidebar.classList.toggle('open');
            if (scrim) scrim.hidden = !isOpen;
            sidebarToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            document.body.style.overflow = isOpen ? 'hidden' : '';
            syncSidebarAccess();
            if (isOpen) {
                const firstLink = sidebar.querySelector('a');
                if (firstLink) firstLink.focus();
            }
        });
        sidebar.addEventListener('click', function (event) {
            if (event.target.closest('a')) closeSidebar(false);
        });
        mobileSidebar.addEventListener('change', function () {
            closeSidebar(false);
        });
    }
    if (scrim) scrim.addEventListener('click', function () { closeSidebar(true); });
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        closeNav();
        if (sidebar && sidebar.classList.contains('open')) closeSidebar(true);
    });

    /* Dismissible alerts */
    document.querySelectorAll('[data-dismiss]').forEach(function (button) {
        button.addEventListener('click', function () {
            const alert = button.closest('.alert');
            if (alert) alert.remove();
        });
    });

    /* Normalize identity inputs so duplicates are compared consistently */
    document.querySelectorAll('input[name="first_name"], input[name="middle_name"], input[name="last_name"]').forEach(function (input) {
        var capitalize = function () {
            var start = input.selectionStart;
            var end = input.selectionEnd;
            var formatted = input.value.replace(/(^|[\s\x27-])([^\s\x27-])/g, function (match, prefix, letter) {
                return prefix + letter.toUpperCase();
            });
            if (input.value !== formatted) {
                input.value = formatted;
                if (start !== null && input.setSelectionRange) input.setSelectionRange(start, end);
            }
        };
        input.addEventListener('input', capitalize);
        capitalize();
    });
    document.querySelectorAll('input[type="email"]').forEach(function (input) {
        input.addEventListener('blur', function () {
            input.value = input.value.trim().toLowerCase();
        });
    });
    document.querySelectorAll('input[name="school_id"]').forEach(function (input) {
        input.addEventListener('blur', function () {
            input.value = input.value.trim();
        });
    });

    /* Conditional education-level fields */
    const levelSelect = document.querySelector('[data-education-level]');
    const gradeOptionsByLevel = {
        'Kindergarten': ['Kinder 1', 'Kinder 2'],
        'Elementary': ['Grade 6'],
        'High School': ['1st Year', '2nd Year', '3rd Year', '4th Year'],
        'Junior High School': ['Grade 10'],
        'Senior High School': ['Grade 12']
    };
    function syncGradeOptions(level) {
        const select = document.querySelector('select[name="grade_level"]');
        if (!select) return;
        const allowed = gradeOptionsByLevel[level];
        if (!allowed) return;
        const previous = select.value;
        Array.from(select.options).forEach(function (option) {
            if (!allowed.includes(option.value)) option.remove();
        });
        allowed.forEach(function (value) {
            if (!Array.from(select.options).some(function (option) { return option.value === value; })) {
                select.add(new Option(value, value));
            }
        });
        if (allowed.length > 0) {
            select.value = allowed.includes(previous) ? previous : allowed[0];
        }
    }
    function refreshLevelFields() {
        if (!levelSelect) return;
        const level = levelSelect.value;
        syncGradeOptions(level);
        document.querySelectorAll('[data-level-field]').forEach(function (field) {
            const levels = (field.getAttribute('data-levels') || '').split('|').filter(Boolean);
            const visible = levels.includes(level);
            field.classList.toggle('hidden', !visible);
            field.querySelectorAll('input, select, textarea').forEach(function (input) {
                input.disabled = !visible;
                if (input.hasAttribute('data-required-when-visible')) {
                    input.required = visible;
                }
            });
        });
    }
    if (levelSelect) {
        levelSelect.addEventListener('change', refreshLevelFields);
        refreshLevelFields();
    }

    /* Cascading global location selector */
    document.querySelectorAll('[data-location-selector]').forEach(function (root) {
        const apiBase = root.getAttribute('data-api-base') || '';
        const country = root.querySelector('[data-location-country]');
        const state = root.querySelector('[data-location-state]');
        const stateText = root.querySelector('[data-location-state-text]');
        const city = root.querySelector('[data-location-city]');
        const cityText = root.querySelector('[data-location-city-text]');
        const zip = root.querySelector('[data-location-zip]');
        const zipHint = root.querySelector('[data-location-zip-hint]');
        if (!country || !state || !city) return;

        let stateRequest = 0;
        let cityRequest = 0;

        function setOptions(select, items, placeholder) {
            select.innerHTML = '';
            select.add(new Option(placeholder, ''));
            items.forEach(function (item) {
                select.add(new Option(item, item));
            });
        }

        function setVisible(element, visible) {
            if (element) element.classList.toggle('hidden', !visible);
        }

        function applyPostal(postal) {
            if (!zip) return;
            if (!postal) {
                if (zip) zip.value = '';
                zip.disabled = false;
                zip.placeholder = 'Postal code';
                if (zipHint) zipHint.textContent = 'Select a country to see the postal code format.';
                return;
            }
            const uses = postal.has_postal !== false && postal.has_postal !== 0;
            zip.disabled = !uses;
            if (!uses) zip.value = '';
            zip.placeholder = uses ? (postal.postal_format || 'Postal code') : 'Not used in this country';
            if (zipHint) {
                zipHint.textContent = uses
                    ? (postal.postal_format ? 'Format: ' + postal.postal_format : 'Optional.')
                    : 'This country does not use postal codes.';
            }
        }

        function resetCity(placeholder) {
            setOptions(city, [], placeholder || 'Select city / municipality');
            city.disabled = true;
            city.required = false;
            setVisible(city, true);
            setVisible(cityText, false);
            if (cityText) {
                cityText.disabled = true;
                cityText.value = '';
            }
        }

        async function fetchJson(path) {
            const response = await fetch(apiBase + path, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            if (!response.ok) throw new Error('lookup failed');
            return response.json();
        }

        async function loadCities(stateName) {
            const request = ++cityRequest;
            if (!stateName) {
                resetCity(country.value ? 'Select a state first' : 'Select a country first');
                return;
            }
            city.innerHTML = '';
            city.add(new Option('Loading…', ''));
            city.disabled = true;
            try {
                const data = await fetchJson('/cities.php?country=' + encodeURIComponent(country.value) + '&state=' + encodeURIComponent(stateName));
                if (request !== cityRequest || !data.ok) return;
                if (data.postal) applyPostal(data.postal);
                if (data.has_cities) {
                    setOptions(city, data.cities, 'Select city / municipality');
                    city.disabled = false;
                    city.required = true;
                    setVisible(city, true);
                    setVisible(cityText, false);
                    if (cityText) {
                        cityText.disabled = true;
                        cityText.value = '';
                    }
                } else {
                    city.disabled = true;
                    city.required = false;
                    setVisible(city, false);
                    setVisible(cityText, true);
                    if (cityText) cityText.disabled = false;
                }
            } catch (error) {
                if (request === cityRequest) resetCity('Select city / municipality');
            }
        }

        async function loadStates(selectedState) {
            const request = ++stateRequest;
            ++cityRequest;
            if (!country.value) {
                state.innerHTML = '';
                state.add(new Option('Select a country first', ''));
                state.disabled = true;
                state.required = false;
                setVisible(state, true);
                setVisible(stateText, false);
                if (stateText) {
                    stateText.disabled = true;
                    stateText.value = '';
                }
                resetCity('Select a country first');
                applyPostal(null);
                return;
            }

            state.innerHTML = '';
            state.add(new Option('Loading…', ''));
            state.disabled = true;
            try {
                const data = await fetchJson('/states.php?country=' + encodeURIComponent(country.value));
                if (request !== stateRequest || !data.ok) return;
                applyPostal(data.country);
                if (data.has_states) {
                    setOptions(state, data.states, 'Select state / province / region');
                    state.disabled = false;
                    state.required = true;
                    setVisible(state, true);
                    setVisible(stateText, false);
                    if (stateText) {
                        stateText.disabled = true;
                        stateText.value = '';
                    }
                    if (selectedState) {
                        state.value = selectedState;
                    }
                    if (state.value) {
                        loadCities(state.value);
                    } else {
                        resetCity('Select a state first');
                    }
                } else {
                    state.disabled = true;
                    state.required = false;
                    setVisible(state, false);
                    setVisible(stateText, true);
                    if (stateText) {
                        stateText.disabled = false;
                        stateText.value = selectedState || '';
                    }
                    city.disabled = true;
                    city.required = false;
                    setVisible(city, false);
                    setVisible(cityText, true);
                    if (cityText) cityText.disabled = false;
                }
            } catch (error) {
                if (request === stateRequest) resetCity('Select city / municipality');
            }
        }

        country.addEventListener('change', function () {
            if (zip) zip.value = '';
            loadStates('');
        });

        state.addEventListener('change', function () {
            if (!state.value) {
                resetCity(country.value ? 'Select a state first' : 'Select a country first');
                return;
            }
            loadCities(state.value);
        });
    });

    /* Flag + calling-code prefix for mobile number fields */
    document.querySelectorAll('[data-phone-picker]').forEach(function (picker) {
        const toggle = picker.querySelector('[data-phone-toggle]');
        const menu = picker.querySelector('[data-phone-menu]');
        const search = picker.querySelector('[data-phone-search]');
        const hidden = picker.querySelector('[data-phone-country]');
        const flagEl = picker.querySelector('[data-phone-flag]');
        const dialEl = picker.querySelector('[data-phone-dial]');
        const number = picker.querySelector('input[name="contact_number"]');
        if (!toggle || !menu || !hidden) return;

        const options = Array.prototype.slice.call(picker.querySelectorAll('.phone-option'));

        function filterMenu(term) {
            const needle = term.trim().toLowerCase();
            options.forEach(function (option) {
                option.hidden = needle !== '' && option.textContent.toLowerCase().indexOf(needle) === -1;
            });
        }

        function openMenu() {
            menu.hidden = false;
            toggle.setAttribute('aria-expanded', 'true');
            if (search) {
                search.value = '';
                filterMenu('');
                search.focus();
            }
            const selected = picker.querySelector('.phone-option[aria-selected="true"]');
            if (selected && selected.scrollIntoView) {
                selected.scrollIntoView({ block: 'nearest' });
            }
        }

        function closeMenu() {
            menu.hidden = true;
            toggle.setAttribute('aria-expanded', 'false');
        }

        toggle.addEventListener('click', function () {
            if (menu.hidden) {
                openMenu();
            } else {
                closeMenu();
            }
        });

        document.addEventListener('click', function (event) {
            if (!picker.contains(event.target)) closeMenu();
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !menu.hidden) closeMenu();
        });

        if (search) {
            search.addEventListener('input', function () {
                filterMenu(search.value);
            });
        }

        options.forEach(function (option) {
            const button = option.querySelector('button');
            if (!button) return;
            button.addEventListener('click', function () {
                options.forEach(function (item) {
                    item.setAttribute('aria-selected', 'false');
                });
                option.setAttribute('aria-selected', 'true');
                hidden.value = button.getAttribute('data-iso');
                if (flagEl) {
                    const flagUrl = button.getAttribute('data-flag-img');
                    if (flagUrl) {
                        let img = flagEl.querySelector('img');
                        if (!img) {
                            flagEl.textContent = '';
                            img = document.createElement('img');
                            img.className = 'phone-flag-img';
                            img.width = 20;
                            img.height = 15;
                            img.alt = '';
                            flagEl.appendChild(img);
                        }
                        img.src = flagUrl;
                    } else {
                        flagEl.textContent = button.getAttribute('data-flag-emoji') || '';
                    }
                }
                if (dialEl) dialEl.textContent = '+' + button.getAttribute('data-dial');
                closeMenu();
                if (number) number.focus();
            });
        });
    });

    /* Show / hide password */
    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            const target = document.getElementById(button.getAttribute('data-toggle-password'));
            if (!target) return;
            const showing = target.type === 'text';
            target.type = showing ? 'password' : 'text';
            button.textContent = showing ? 'Show' : 'Hide';
            button.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
        });
    });

    /* Confirmation prompts */
    document.querySelectorAll('[data-confirm]').forEach(function (element) {
        element.addEventListener(element.tagName === 'A' ? 'click' : 'submit', function (event) {
            if (!window.confirm(element.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });

    /* Filter selects submit on change */
    document.querySelectorAll('[data-auto-submit]').forEach(function (select) {
        select.addEventListener('change', function () {
            const form = select.closest('form');
            if (form) form.submit();
        });
    });

    /* Image preview for uploads */
    document.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
        input.addEventListener('change', function () {
            const target = document.querySelector(input.getAttribute('data-preview'));
            if (!target || !input.files || !input.files[0]) return;
            const file = input.files[0];
            if (!/^image\/(jpeg|png)$/.test(file.type)) return;
            const url = URL.createObjectURL(file);
            const image = target.tagName === 'IMG' ? target : target.querySelector('img');
            if (image) {
                target.style.backgroundImage = '';
                image.src = url;
            } else {
                target.style.backgroundImage = 'url(' + url + ')';
                target.innerHTML = '';
            }
        });
    });

    /* Chat: polling, photo attachments, clickable links, edit + delete */
    const chat = document.querySelector('[data-chat]');
    if (chat) {
        const api = chat.getAttribute('data-api');
        const accountId = chat.getAttribute('data-account');
        const thread = chat.querySelector('[data-chat-thread]');
        const form = chat.querySelector('[data-chat-form]');
        const textarea = form ? form.querySelector('textarea[name="body"]') : null;
        const submitButton = form ? form.querySelector('button[type="submit"]') : null;
        const status = chat.querySelector('[data-chat-status]');
        const attachmentInput = form ? form.querySelector('[data-chat-attachment]') : null;
        const attachmentChip = chat.querySelector('[data-chat-attachment-preview]');
        const attachmentName = chat.querySelector('[data-chat-attachment-name]');
        const attachmentClear = chat.querySelector('[data-chat-attachment-clear]');
        const csrfInput = form ? form.querySelector('input[name="csrf_token"]') : null;
        const csrf = csrfInput ? csrfInput.value : '';
        let lastId = parseInt(chat.getAttribute('data-last') || '0', 10) || 0;

        function setStatus(message, isError) {
            if (!status) return;
            status.textContent = message || '';
            status.style.color = isError ? 'var(--red)' : '';
        }

        function scrollToBottom() {
            if (thread) thread.scrollTop = thread.scrollHeight;
        }
        scrollToBottom();

        function linkifyInto(element, text) {
            const pattern = /https?:\/\/[^\s<>"']+/gi;
            let lastIndex = 0;
            let match;
            while ((match = pattern.exec(text)) !== null) {
                let url = match[0];
                let trail = '';
                while (url !== '' && '.,;:!?)]}\''.indexOf(url.charAt(url.length - 1)) !== -1) {
                    trail = url.charAt(url.length - 1) + trail;
                    url = url.slice(0, -1);
                }
                if (!/^https?:\/\/.+/i.test(url)) continue;
                if (match.index > lastIndex) {
                    element.appendChild(document.createTextNode(text.slice(lastIndex, match.index)));
                }
                const link = document.createElement('a');
                link.href = url;
                link.textContent = url;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                element.appendChild(link);
                if (trail !== '') element.appendChild(document.createTextNode(trail));
                lastIndex = match.index + match[0].length;
            }
            if (lastIndex < text.length) {
                element.appendChild(document.createTextNode(text.slice(lastIndex)));
            }
        }

        function renderBubble(wrapper, message) {
            wrapper.innerHTML = '';
            wrapper.classList.toggle('is-mine', !!message.is_mine);
            wrapper.classList.toggle('is-theirs', !message.is_mine);
            wrapper.classList.toggle('is-deleted', !!message.deleted);
            wrapper.setAttribute('data-message-id', message.id);
            wrapper.setAttribute('data-body', message.body || '');

            if (message.deleted) {
                const deletedText = document.createElement('span');
                deletedText.className = 'bubble-text bubble-deleted';
                deletedText.textContent = 'This message was deleted.';
                wrapper.appendChild(deletedText);
                return;
            }

            if (message.attachment) {
                const link = document.createElement('a');
                link.className = 'bubble-attachment';
                link.href = message.attachment;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                const image = document.createElement('img');
                image.src = message.attachment;
                image.alt = 'Photo attachment';
                image.loading = 'lazy';
                link.appendChild(image);
                wrapper.appendChild(link);
            }

            if (message.body) {
                const text = document.createElement('span');
                text.className = 'bubble-text';
                linkifyInto(text, message.body);
                wrapper.appendChild(text);
            }

            const time = document.createElement('span');
            time.className = 'bubble-time';
            time.textContent = message.time + (message.edited ? ' · edited' : '');
            wrapper.appendChild(time);

            if (message.is_mine) {
                const actions = document.createElement('div');
                actions.className = 'bubble-actions';
                const edit = document.createElement('button');
                edit.type = 'button';
                edit.className = 'bubble-action';
                edit.setAttribute('data-chat-edit', '');
                edit.textContent = 'Edit';
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'bubble-action';
                remove.setAttribute('data-chat-delete', '');
                remove.textContent = 'Delete';
                actions.appendChild(edit);
                actions.appendChild(remove);
                wrapper.appendChild(actions);
            }
        }

        function bubbleElement(message) {
            const wrapper = document.createElement('div');
            wrapper.className = 'bubble';
            renderBubble(wrapper, message);
            return wrapper;
        }

        function findBubble(id) {
            return thread ? thread.querySelector('.bubble[data-message-id="' + String(id).replace(/"/g, '') + '"]') : null;
        }

        function upsertMessage(message) {
            if (!thread || !message) return false;
            const existing = findBubble(message.id);
            if (existing) {
                if (existing.querySelector('[data-chat-editbox]')) return false;
                renderBubble(existing, message);
            } else {
                const empty = thread.querySelector('.chat-empty');
                if (empty) empty.remove();
                thread.appendChild(bubbleElement(message));
            }
            const id = parseInt(message.id, 10);
            if (id > lastId) lastId = id;
            return !existing;
        }

        async function postAction(fields) {
            const data = new FormData();
            if (csrf) data.append('csrf_token', csrf);
            data.append('account_id', accountId);
            Object.keys(fields).forEach(function (key) {
                data.append(key, fields[key]);
            });
            const response = await fetch(api, {
                method: 'POST',
                body: data,
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            let payload = null;
            try {
                payload = await response.json();
            } catch (error) {
                payload = null;
            }
            if (!response.ok || !payload || !payload.ok) {
                throw new Error((payload && (payload.message || payload.error)) || 'The action could not be completed.');
            }
            return payload;
        }

        async function poll() {
            if (document.hidden) return;
            try {
                const response = await fetch(api + '?account_id=' + encodeURIComponent(accountId) + '&after=' + lastId, {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                });
                if (!response.ok) return;
                const data = await response.json();
                if (!data || !data.ok) return;
                let added = false;
                (data.changes || []).forEach(function (message) {
                    if (upsertMessage(message)) added = true;
                });
                (data.messages || []).forEach(function (message) {
                    if (upsertMessage(message)) added = true;
                });
                if (added) scrollToBottom();
                setStatus('');
            } catch (error) {
                setStatus('Connection lost. Retrying…', true);
            }
        }

        setInterval(poll, 5000);

        if (thread) {
            thread.addEventListener('click', function (event) {
                const editButton = event.target.closest('[data-chat-edit]');
                if (editButton) {
                    startEdit(editButton.closest('.bubble'));
                    return;
                }
                const deleteButton = event.target.closest('[data-chat-delete]');
                if (deleteButton) {
                    deleteMessage(deleteButton.closest('.bubble'));
                }
            });
        }

        function startEdit(bubble) {
            if (!bubble || bubble.classList.contains('is-deleted') || bubble.querySelector('[data-chat-editbox]')) return;
            const original = bubble.getAttribute('data-body') || '';
            const hidden = [];
            Array.prototype.forEach.call(bubble.children, function (child) {
                if (!child.hidden) {
                    child.hidden = true;
                    hidden.push(child);
                }
            });

            const box = document.createElement('div');
            box.className = 'bubble-edit';
            box.setAttribute('data-chat-editbox', '');

            const area = document.createElement('textarea');
            area.value = original;
            area.maxLength = 2000;
            area.rows = 2;
            area.setAttribute('aria-label', 'Edit message');

            const buttons = document.createElement('div');
            buttons.className = 'bubble-edit-actions';

            const cancel = document.createElement('button');
            cancel.type = 'button';
            cancel.className = 'btn btn-ghost btn-sm';
            cancel.textContent = 'Cancel';
            cancel.addEventListener('click', function () {
                box.remove();
                hidden.forEach(function (child) { child.hidden = false; });
                scrollToBottom();
            });

            const save = document.createElement('button');
            save.type = 'button';
            save.className = 'btn btn-primary btn-sm';
            save.textContent = 'Save';
            save.addEventListener('click', async function () {
                const body = area.value.trim();
                if (body === '') {
                    setStatus('A message needs some text. Delete it instead.', true);
                    return;
                }
                save.disabled = true;
                cancel.disabled = true;
                try {
                    const data = await postAction({ action: 'edit', id: bubble.getAttribute('data-message-id'), body: body });
                    renderBubble(bubble, data.message);
                    setStatus('');
                    scrollToBottom();
                } catch (error) {
                    setStatus(error.message, true);
                    save.disabled = false;
                    cancel.disabled = false;
                }
            });

            buttons.appendChild(cancel);
            buttons.appendChild(save);
            box.appendChild(area);
            box.appendChild(buttons);
            bubble.appendChild(box);
            area.focus();
            area.setSelectionRange(original.length, original.length);
        }

        async function deleteMessage(bubble) {
            if (!bubble || bubble.classList.contains('is-deleted')) return;
            if (!window.confirm('Delete this message? The other person will see that you deleted a message.')) return;
            try {
                const data = await postAction({ action: 'delete', id: bubble.getAttribute('data-message-id') });
                renderBubble(bubble, data.message);
                setStatus('');
            } catch (error) {
                setStatus(error.message, true);
            }
        }

        function clearAttachment() {
            if (attachmentInput) attachmentInput.value = '';
            if (attachmentChip) attachmentChip.hidden = true;
            if (attachmentName) attachmentName.textContent = '';
        }

        if (attachmentInput) {
            attachmentInput.addEventListener('change', function () {
                const file = attachmentInput.files && attachmentInput.files[0];
                if (!file) {
                    clearAttachment();
                    return;
                }
                if (!/^image\/(jpeg|png)$/.test(file.type)) {
                    clearAttachment();
                    setStatus('Attachments must be a JPG or PNG photo.', true);
                    return;
                }
                if (file.size > 2 * 1024 * 1024) {
                    clearAttachment();
                    setStatus('The photo must not be larger than 2 MB.', true);
                    return;
                }
                if (attachmentChip) attachmentChip.hidden = false;
                if (attachmentName) attachmentName.textContent = file.name;
                setStatus('');
            });
        }

        if (attachmentClear) {
            attachmentClear.addEventListener('click', clearAttachment);
        }

        if (form && textarea) {
            textarea.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' && !event.shiftKey) {
                    event.preventDefault();
                    form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true }));
                }
            });

            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                const body = textarea.value.trim();
                const file = attachmentInput && attachmentInput.files ? attachmentInput.files[0] : null;
                if (body === '' && !file) {
                    setStatus('Type a message or attach a photo first.', true);
                    return;
                }
                if (submitButton) submitButton.disabled = true;
                try {
                    const response = await fetch(api, {
                        method: 'POST',
                        body: new FormData(form),
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin'
                    });
                    const data = await response.json();
                    if (!response.ok || !data.ok) {
                        setStatus(data.message || data.error || 'The message could not be sent.', true);
                        return;
                    }
                    upsertMessage(data.message);
                    scrollToBottom();
                    textarea.value = '';
                    textarea.style.height = '';
                    clearAttachment();
                    setStatus('');
                    textarea.focus();
                } catch (error) {
                    setStatus('The message could not be sent. Check your connection.', true);
                } finally {
                    if (submitButton) submitButton.disabled = false;
                }
            });
        }
    }

    /* Auto-grow chat textarea */
    document.querySelectorAll('[data-chat-form] textarea').forEach(function (textarea) {
        textarea.addEventListener('input', function () {
            textarea.style.height = 'auto';
            textarea.style.height = Math.min(textarea.scrollHeight, 140) + 'px';
        });
    });

    /* Preview modal (admin View buttons) */
    const modalOverlay = document.querySelector('[data-modal-overlay]');
    if (modalOverlay) {
        const modalTitle = modalOverlay.querySelector('[data-modal-title]');
        const modalMeta = modalOverlay.querySelector('[data-modal-meta]');
        const modalBody = modalOverlay.querySelector('[data-modal-body]');
        const modalImage = modalOverlay.querySelector('[data-modal-image]');

        function closeModal() {
            modalOverlay.hidden = true;
            document.body.style.overflow = '';
        }

        document.querySelectorAll('[data-modal-view]').forEach(function (button) {
            button.addEventListener('click', function () {
                if (modalTitle) modalTitle.textContent = button.getAttribute('data-title') || '';
                if (modalMeta) modalMeta.textContent = button.getAttribute('data-meta') || '';
                if (modalBody) modalBody.textContent = button.getAttribute('data-body') || '';
                if (modalImage) {
                    const src = button.getAttribute('data-image');
                    if (src) {
                        modalImage.src = src;
                        modalImage.hidden = false;
                    } else {
                        modalImage.hidden = true;
                        modalImage.removeAttribute('src');
                    }
                }
                modalOverlay.hidden = false;
                document.body.style.overflow = 'hidden';
                const closeButton = modalOverlay.querySelector('[data-modal-close]');
                if (closeButton) closeButton.focus();
            });
        });

        modalOverlay.querySelectorAll('[data-modal-close]').forEach(function (button) {
            button.addEventListener('click', closeModal);
        });
        modalOverlay.addEventListener('click', function (event) {
            if (event.target === modalOverlay) closeModal();
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !modalOverlay.hidden) closeModal();
        });
    }
})();
