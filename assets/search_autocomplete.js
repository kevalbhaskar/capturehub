/**
 * CaptureHub Universal Search Autocomplete Component (v2.2.1)
 * Provides self-contained live letter query-based keyword suggestions dropdown list for search inputs.
 */

function ensureAutocompleteStyles() {
    if (!document.querySelector('link[href*="Material+Symbols"]')) {
        const fontLink = document.createElement('link');
        fontLink.rel = 'stylesheet';
        fontLink.href = 'https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap';
        document.head.appendChild(fontLink);
    }

    if (document.getElementById('ch-autocomplete-core-styles')) return;
    const style = document.createElement('style');
    style.id = 'ch-autocomplete-core-styles';
    style.textContent = `
        .search-magnifier-icon,
        .sugg-icon,
        .sugg-empty-icon {
            font-family: 'Material Symbols Outlined' !important;
            font-weight: normal !important;
            font-style: normal !important;
            line-height: 1 !important;
            letter-spacing: normal !important;
            text-transform: none !important;
            white-space: nowrap !important;
            word-wrap: normal !important;
            direction: ltr !important;
            -webkit-font-feature-settings: 'liga' !important;
            font-feature-settings: 'liga' !important;
            -webkit-font-smoothing: antialiased !important;
            text-rendering: optimizeLegibility !important;
        }
        .search-bar-wrap {
            position: relative;
            z-index: 50;
        }
        .simple-search-form,
        .normal-search-form {
            position: relative !important;
            display: flex !important;
            align-items: center !important;
            flex: 1 !important;
            max-width: 680px !important;
            gap: 10px !important;
        }
        .search-input-wrap {
            position: relative !important;
            flex: 1 1 auto !important;
            min-width: 0 !important;
            width: 100% !important;
            display: flex !important;
            align-items: center !important;
        }
        .simple-search-input,
        .normal-search-input {
            width: 100% !important;
            flex: 1 1 100% !important;
            min-width: 0 !important;
            height: 46px !important;
            padding: 0 40px 0 42px !important;
            font-size: 14px !important;
            font-weight: 500 !important;
            border-radius: 10px !important;
            background: var(--bg-page, #f8fafc) !important;
            border: 1.5px solid var(--border-color, #e2e8f0) !important;
            color: var(--text-main, #0f172a) !important;
            outline: none !important;
            transition: border-color 0.2s, box-shadow 0.2s, background 0.2s !important;
            box-sizing: border-box !important;
        }
        .simple-search-input:focus,
        .normal-search-input:focus {
            border-color: #0f172a !important;
            box-shadow: 0 0 0 3px rgba(15, 23, 42, 0.08) !important;
            background: #ffffff !important;
        }
        html.dark-theme .simple-search-input,
        html.dark-theme .normal-search-input {
            background: #18181b !important;
            border-color: #27272a !important;
            color: #f4f4f5 !important;
        }
        html.dark-theme .simple-search-input:focus,
        html.dark-theme .normal-search-input:focus {
            border-color: #f4f4f5 !important;
            box-shadow: 0 0 0 3px rgba(244, 244, 245, 0.12) !important;
            background: #141416 !important;
        }
        .search-magnifier-icon {
            position: absolute !important;
            left: 13px !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            color: #94a3b8 !important;
            font-size: 19px !important;
            pointer-events: none !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            z-index: 3 !important;
            line-height: 1 !important;
        }
        .search-clear-btn {
            position: absolute !important;
            right: 12px !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            width: 22px !important;
            height: 22px !important;
            border-radius: 50% !important;
            background: #e2e8f0 !important;
            color: #475569 !important;
            border: none !important;
            font-size: 15px !important;
            font-weight: 700 !important;
            line-height: 1 !important;
            cursor: pointer !important;
            display: none;
            align-items: center !important;
            justify-content: center !important;
            z-index: 10 !important;
            padding: 0 !important;
            transition: all 0.15s ease !important;
        }
        .search-clear-btn.visible {
            display: flex !important;
        }
        .search-clear-btn:hover {
            background: #cbd5e1 !important;
            color: #0f172a !important;
            transform: translateY(-50%) scale(1.08) !important;
        }
        html.dark-theme .search-clear-btn {
            background: #27272a !important;
            color: #a1a1aa !important;
        }
        html.dark-theme .search-clear-btn:hover {
            background: #3f3f46 !important;
            color: #ffffff !important;
        }
        .search-suggestions-dropdown {
            position: absolute !important;
            top: calc(100% + 8px) !important;
            left: 0 !important;
            right: 0 !important;
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
            background: #ffffff !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 12px !important;
            box-shadow: 0 20px 48px -6px rgba(0, 0, 0, 0.18), 0 0 0 1px rgba(0, 0, 0, 0.05) !important;
            z-index: 99999 !important;
            max-height: 320px !important;
            overflow-y: auto !important;
            display: none;
            padding: 0 !important;
            box-sizing: border-box !important;
            animation: chDropFade 0.16s ease-out !important;
        }
        .search-suggestions-dropdown.active {
            display: block !important;
        }
        @keyframes chDropFade {
            from { opacity: 0; transform: translateY(-4px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .search-suggestions-header {
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            padding: 8px 16px 6px !important;
            font-size: 11px !important;
            font-weight: 800 !important;
            text-transform: uppercase !important;
            letter-spacing: 0.6px !important;
            color: #64748b !important;
            background: #f8fafc !important;
            border-bottom: 1px solid #f1f5f9 !important;
            border-top-left-radius: 11px !important;
            border-top-right-radius: 11px !important;
        }
        .search-suggestions-header .sugg-count {
            font-weight: 700 !important;
            font-size: 10.5px !important;
            background: #e2e8f0 !important;
            color: #334155 !important;
            padding: 2px 7px !important;
            border-radius: 6px !important;
        }
        .suggestion-item {
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            padding: 10px 16px !important;
            font-size: 13.5px !important;
            color: #1e293b !important;
            cursor: pointer !important;
            transition: background 0.12s ease, color 0.12s ease !important;
            border-bottom: 1px solid #f8fafc !important;
            gap: 10px !important;
        }
        .suggestion-item:last-child {
            border-bottom: none !important;
            border-bottom-left-radius: 11px !important;
            border-bottom-right-radius: 11px !important;
        }
        .suggestion-item:hover,
        .suggestion-item.selected {
            background: #f1f5f9 !important;
            color: #0f172a !important;
        }
        .suggestion-left {
            display: flex !important;
            align-items: center !important;
            gap: 10px !important;
            min-width: 0 !important;
            flex: 1 !important;
            overflow: hidden !important;
        }
        .sugg-icon {
            font-size: 18px !important;
            color: #64748b !important;
            flex-shrink: 0 !important;
            line-height: 1 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
        }
        .suggestion-label {
            font-weight: 500 !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            white-space: nowrap !important;
        }
        .suggestion-badge {
            font-size: 10px !important;
            font-weight: 800 !important;
            text-transform: uppercase !important;
            padding: 3px 8px !important;
            border-radius: 6px !important;
            background: #f1f5f9 !important;
            color: #64748b !important;
            border: 1px solid #e2e8f0 !important;
            letter-spacing: 0.5px !important;
            white-space: nowrap !important;
            flex-shrink: 0 !important;
        }
        .badge-service { background: #eff6ff !important; color: #1d4ed8 !important; border-color: #bfdbfe !important; }
        .badge-category { background: #fdf4ff !important; color: #a21caf !important; border-color: #f5d0fe !important; }
        .badge-provider { background: #f0fdf4 !important; color: #15803d !important; border-color: #bbf7d0 !important; }
        .badge-customer { background: #fff7ed !important; color: #c2410c !important; border-color: #fed7aa !important; }
        .badge-bookingid { background: #f5f3ff !important; color: #6d28d9 !important; border-color: #ddd6fe !important; }
        .badge-status { background: #ecfeff !important; color: #0e7490 !important; border-color: #a5f3fc !important; }
        .badge-city, .badge-location { background: #fefce8 !important; color: #a16207 !important; border-color: #fef08a !important; }
        .badge-email { background: #f8fafc !important; color: #475569 !important; border-color: #e2e8f0 !important; }
        .badge-profession { background: #f0fdfa !important; color: #0f766e !important; border-color: #99f6e4 !important; }
        .badge-role { background: #f1f5f9 !important; color: #334155 !important; border-color: #cbd5e1 !important; }
        .suggestion-empty {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 10px !important;
            padding: 20px 16px !important;
            font-size: 13.5px !important;
            color: #64748b !important;
            text-align: center !important;
        }
        .sugg-empty-icon {
            font-size: 20px !important;
            color: #94a3b8 !important;
        }
        .search-highlight {
            background: #fef08a !important;
            color: #854d0e !important;
            font-weight: 700 !important;
            border-radius: 3px !important;
            padding: 0 2px !important;
        }
        /* DARK THEME */
        html.dark-theme .search-suggestions-dropdown {
            background: #18181b !important;
            border-color: #27272a !important;
            box-shadow: 0 20px 48px -6px rgba(0, 0, 0, 0.7), 0 0 0 1px rgba(255, 255, 255, 0.05) !important;
        }
        html.dark-theme .search-suggestions-header {
            background: #202023 !important;
            border-bottom-color: #27272a !important;
            color: #a1a1aa !important;
        }
        html.dark-theme .search-suggestions-header .sugg-count {
            background: #27272a !important;
            color: #d4d4d8 !important;
        }
        html.dark-theme .suggestion-item {
            color: #f4f4f5 !important;
            border-bottom-color: #202023 !important;
        }
        html.dark-theme .suggestion-item:hover,
        html.dark-theme .suggestion-item.selected {
            background: #27272a !important;
            color: #ffffff !important;
        }
        html.dark-theme .sugg-icon {
            color: #a1a1aa !important;
        }
        html.dark-theme .badge-service { background: #1e293b !important; color: #93c5fd !important; border-color: #1d4ed8 !important; }
        html.dark-theme .badge-category { background: #2e1065 !important; color: #e879f9 !important; border-color: #7e22ce !important; }
        html.dark-theme .badge-provider { background: #052e16 !important; color: #86efac !important; border-color: #15803d !important; }
        html.dark-theme .badge-customer { background: #431407 !important; color: #fdba74 !important; border-color: #c2410c !important; }
        html.dark-theme .badge-bookingid { background: #2e1065 !important; color: #c4b5fd !important; border-color: #6d28d9 !important; }
        html.dark-theme .badge-status { background: #083344 !important; color: #67e8f9 !important; border-color: #0e7490 !important; }
        html.dark-theme .badge-city, html.dark-theme .badge-location { background: #422006 !important; color: #fde047 !important; border-color: #a16207 !important; }
        html.dark-theme .badge-email { background: #27272a !important; color: #d4d4d8 !important; border-color: #3f3f46 !important; }
        html.dark-theme .badge-profession { background: #042f2e !important; color: #5eead4 !important; border-color: #115e59 !important; }
        html.dark-theme .badge-role { background: #27272a !important; color: #e4e4e7 !important; border-color: #3f3f46 !important; }
        html.dark-theme .suggestion-empty {
            color: #a1a1aa !important;
        }
        html.dark-theme .sugg-empty-icon {
            color: #71717a !important;
        }
        html.dark-theme .search-highlight {
            background: #854d0e !important;
            color: #fef08a !important;
        }
        @media (max-width: 768px) {
            .simple-search-input, .normal-search-input {
                font-size: 16px !important;
            }
            .search-suggestions-dropdown {
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
                left: 0 !important;
                right: 0 !important;
            }
            .suggestion-item {
                padding: 12px 14px !important;
            }
        }
    `;
    document.head.appendChild(style);
}

function initSearchAutocomplete(config) {
    ensureAutocompleteStyles();

    const input = typeof config.input === 'string' ? document.querySelector(config.input) : config.input;
    if (!input) return;

    const form = input.closest('form');
    const getSuggestions = typeof config.getSuggestions === 'function' 
        ? config.getSuggestions 
        : () => (config.suggestions || []);

    const liveFilterSelector = config.liveFilterSelector || null;

    // Ensure input container has position: relative and search-input-wrap class
    let wrap = input.parentElement;
    if (!wrap.classList.contains('search-input-wrap')) {
        wrap.classList.add('search-input-wrap');
    }

    // Add magnifier icon if not present
    let magIcon = wrap.querySelector('.search-magnifier-icon');
    if (!magIcon) {
        magIcon = document.createElement('span');
        magIcon.className = 'search-magnifier-icon material-symbols-outlined';
        magIcon.textContent = 'search';
        wrap.insertBefore(magIcon, input);
    }

    // Create clear button if not already present
    let clearBtn = wrap.querySelector('.search-clear-btn');
    if (!clearBtn) {
        clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'search-clear-btn';
        clearBtn.title = 'Clear search';
        clearBtn.setAttribute('aria-label', 'Clear search');
        clearBtn.innerHTML = '&times;';
        wrap.appendChild(clearBtn);
    }

    function toggleClearBtn() {
        if (input.value && input.value.trim().length > 0) {
            clearBtn.classList.add('visible');
        } else {
            clearBtn.classList.remove('visible');
        }
    }

    clearBtn.addEventListener('click', function(e) {
        e.preventDefault();
        input.value = '';
        toggleClearBtn();
        closeDropdown();
        input.focus();

        // If live filtering enabled, reset visible items
        if (liveFilterSelector) {
            applyLiveFilter('');
        }

        // If user already submitted search (e.g. ?search= is in URL), redirect to clean URL or submit
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.has('search') && urlParams.get('search') !== '') {
            if (form) {
                const actionUrl = form.getAttribute('action') || window.location.pathname;
                window.location.href = actionUrl;
            }
        }
    });

    // Create dropdown container
    let dropdown = wrap.querySelector('.search-suggestions-dropdown');
    if (!dropdown) {
        dropdown = document.createElement('div');
        dropdown.className = 'search-suggestions-dropdown';
        wrap.appendChild(dropdown);
    }

    let activeIndex = -1;
    let currentMatches = [];

    // Icon map for various entities
    const ENTITY_ICONS = {
        'Category': 'category',
        'Service': 'photo_camera',
        'Customer': 'person',
        'Provider': 'badge',
        'User': 'person',
        'Role': 'admin_panel_settings',
        'Status': 'flag',
        'Booking ID': 'tag',
        'City': 'location_on',
        'Location': 'location_on',
        'Email': 'mail',
        'Profession': 'work',
        'Price': 'payments',
        'Default': 'search'
    };

    // Helper: Escape HTML
    function escapeHtml(str) {
        return (str || '').replace(/[&<>"']/g, m => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        }[m]));
    }

    // Helper: Highlight matching letters
    function highlightMatch(text, query) {
        if (!query) return escapeHtml(text);
        const qLower = query.toLowerCase();
        const tLower = text.toLowerCase();
        const idx = tLower.indexOf(qLower);
        if (idx === -1) return escapeHtml(text);
        const before = escapeHtml(text.substring(0, idx));
        const match = escapeHtml(text.substring(idx, idx + query.length));
        const after = escapeHtml(text.substring(idx + query.length));
        return `${before}<mark class="search-highlight">${match}</mark>${after}`;
    }

    // Helper: Close dropdown safely
    function closeDropdown() {
        dropdown.innerHTML = '';
        dropdown.classList.remove('active');
        activeIndex = -1;
        currentMatches = [];
    }

    // Live letter query matching & rendering
    function renderSuggestions(query) {
        toggleClearBtn();
        const rawQuery = (query || '').trim();
        const q = rawQuery.toLowerCase();

        if (!q) {
            closeDropdown();
            return;
        }

        const allItems = getSuggestions();
        const seen = new Set();
        const scoredMatches = [];

        for (const item of allItems) {
            const label = typeof item === 'object' ? item.label : item;
            const type = typeof item === 'object' ? item.type : '';
            const value = typeof item === 'object' ? item.value : item;

            if (!label || typeof label !== 'string') continue;

            const key = label.toLowerCase().trim();
            if (seen.has(key)) continue;

            let score = -1;
            if (key.startsWith(q)) {
                score = 1; // Highest priority: exact prefix match
            } else {
                const words = key.split(/[\s\-_]+/);
                if (words.some(w => w.startsWith(q))) {
                    score = 2; // Second priority: word prefix match
                } else if (key.includes(q)) {
                    score = 3; // Third priority: substring match
                }
            }

            if (score > 0) {
                seen.add(key);
                scoredMatches.push({
                    label,
                    type: type || '',
                    value: value || label,
                    score
                });
            }
        }

        // Sort matches by relevance score, then length, then alphabetical
        scoredMatches.sort((a, b) => {
            if (a.score !== b.score) return a.score - b.score;
            if (a.label.length !== b.label.length) return a.label.length - b.label.length;
            return a.label.localeCompare(b.label);
        });

        currentMatches = scoredMatches.slice(0, 8);

        if (currentMatches.length === 0) {
            if (rawQuery.length >= 2) {
                dropdown.innerHTML = `
                    <div class="suggestion-empty">
                        <span class="material-symbols-outlined sugg-empty-icon">search_off</span>
                        <span>No query suggestions for "<strong>${escapeHtml(rawQuery)}</strong>"</span>
                    </div>
                `;
                dropdown.classList.add('active');
            } else {
                closeDropdown();
            }
            activeIndex = -1;
            return;
        }

        let html = `
            <div class="search-suggestions-header">
                <span>Suggestions</span>
                <span class="sugg-count">${currentMatches.length} matching</span>
            </div>
        `;

        currentMatches.forEach((match, idx) => {
            const iconName = ENTITY_ICONS[match.type] || ENTITY_ICONS['Default'];
            const badgeHtml = match.type ? `<span class="suggestion-badge badge-${escapeHtml(match.type.toLowerCase().replace(/[^a-z0-9]/g, ''))}">${escapeHtml(match.type)}</span>` : '';
            
            html += `
                <div class="suggestion-item" data-index="${idx}" role="option">
                    <div class="suggestion-left">
                        <span class="material-symbols-outlined sugg-icon">${iconName}</span>
                        <span class="suggestion-label">${highlightMatch(match.label, rawQuery)}</span>
                    </div>
                    ${badgeHtml}
                </div>
            `;
        });

        dropdown.innerHTML = html;
        dropdown.classList.add('active');
        activeIndex = -1;

        // Bind click / mousedown events on items
        dropdown.querySelectorAll('.suggestion-item').forEach(el => {
            el.addEventListener('mousedown', function(e) {
                e.preventDefault(); // Prevent input blur before selection
                const index = parseInt(this.getAttribute('data-index'), 10);
                selectItem(index);
            });
            el.addEventListener('mouseenter', function() {
                const index = parseInt(this.getAttribute('data-index'), 10);
                activeIndex = index;
                updateActiveItem(dropdown.querySelectorAll('.suggestion-item'));
            });
        });
    }

    // Select suggestion item
    function selectItem(index) {
        if (index < 0 || index >= currentMatches.length) return;
        const selected = currentMatches[index];
        input.value = selected.value;
        toggleClearBtn();
        closeDropdown();

        if (typeof config.onSelect === 'function') {
            config.onSelect(selected);
        } else if (form) {
            form.submit();
        }
    }

    // Keyboard navigation
    input.addEventListener('keydown', function(e) {
        if (!dropdown.classList.contains('active') || currentMatches.length === 0) {
            if (e.key === 'Escape') {
                closeDropdown();
            }
            return;
        }

        const items = dropdown.querySelectorAll('.suggestion-item');

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            activeIndex = (activeIndex + 1) % currentMatches.length;
            updateActiveItem(items);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            activeIndex = (activeIndex - 1 + currentMatches.length) % currentMatches.length;
            updateActiveItem(items);
        } else if (e.key === 'Enter') {
            if (activeIndex >= 0 && activeIndex < currentMatches.length) {
                e.preventDefault();
                selectItem(activeIndex);
            }
        } else if (e.key === 'Escape') {
            closeDropdown();
        } else if (e.key === 'Tab') {
            closeDropdown();
        }
    });

    function updateActiveItem(items) {
        items.forEach((item, idx) => {
            if (idx === activeIndex) {
                item.classList.add('selected');
                item.scrollIntoView({ block: 'nearest' });
            } else {
                item.classList.remove('selected');
            }
        });
    }

    // Live in-page DOM filter (optional)
    function applyLiveFilter(queryStr) {
        if (!liveFilterSelector) return;
        const q = (queryStr || '').trim().toLowerCase();
        const targets = document.querySelectorAll(liveFilterSelector);
        targets.forEach(el => {
            if (!q) {
                el.style.display = '';
            } else {
                const text = (el.textContent || '').toLowerCase();
                el.style.display = text.includes(q) ? '' : 'none';
            }
        });
    }

    // Live letter input listener
    input.addEventListener('input', function() {
        renderSuggestions(this.value);
        if (liveFilterSelector) {
            applyLiveFilter(this.value);
        }
    });

    // Re-open on focus if input has value
    input.addEventListener('focus', function() {
        toggleClearBtn();
        if (this.value.trim()) {
            renderSuggestions(this.value);
        }
    });

    // Close on click outside
    document.addEventListener('click', function(e) {
        if (!wrap.contains(e.target)) {
            closeDropdown();
        }
    });

    // Initial check for clear button on load
    toggleClearBtn();
}
