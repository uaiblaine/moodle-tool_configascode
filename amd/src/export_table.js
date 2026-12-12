// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * The export page's table: per setting initial, forced or left out, alone or in batches, with filters and counters.
 *
 * The choices live in the page until "Preview the files" posts them as one JSON field holding only the marked rows,
 * each with its key, its kind and whether it keeps the deployed file's value. The server builds both files from the
 * source again; no value travels back. A site has thousands of settings, so rows are drawn only for open sections.
 *
 * @module     tool_configascode/export_table
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import Pending from 'core/pending';
import {getStrings} from 'core/str';

/** Above this many rows the sections start collapsed, and a search or a choice filter opens none by itself. */
const MANY_ROWS = 200;

/** The kinds of a row, in the order of its control. */
const KINDS = ['leaveout', 'initial', 'forced'];

/** Strings this module writes, every one of them read as plain text. */
const STRING_KEYS = [
    'export_badge_changed',
    'export_badge_forcedcount',
    'export_badge_incommon',
    'export_badge_initialcount',
    'export_badge_review',
    'export_choice_forced',
    'export_choice_initial',
    'export_choice_leaveout',
    'export_choicegroup',
    'export_done_forced',
    'export_done_initial',
    'export_done_leaveout',
    'export_done_loadfiles',
    'export_done_startempty',
    'export_firstdifference',
    'export_handwritten',
    'export_inbothfiles',
    'export_incommon_help',
    'export_infile',
    'export_keep',
    'export_keptall',
    'export_lostrefused',
    'export_newtab',
    'export_opensetting',
    'export_plugin_disabled',
    'export_plugin_enabled',
    'export_plugin_noinitial',
    'export_refusal_bootstrap',
    'export_refusal_ownplugin',
    'export_refusal_path',
    'export_refusal_pluginname',
    'export_refusal_secret',
    'export_refusal_settingname',
    'export_refusal_storedfile',
    'export_refusal_theme',
    'export_review_access',
    'export_review_markup',
    'export_review_outbound',
    'export_sectioncounts',
    'export_selected',
    'export_selectedhidden',
    'export_selecthint',
    'export_selectrow',
    'export_selectsection',
    'export_setting_noinitial',
    'export_shown',
    'export_skipped',
    'export_totals',
    'export_value_empty',
    'export_value_notinsource',
    'export_value_notshown',
    'export_value_size',
    'export_value_sizelines',
    'export_value_unknown',
    'export_wholeinpreview',
];

/** The refusal codes of presetshelper and the string saying why each row is not shown. */
const REFUSALS = {
    bootstrap: 'export_refusal_bootstrap',
    ownplugin: 'export_refusal_ownplugin',
    path: 'export_refusal_path',
    pluginname: 'export_refusal_pluginname',
    secret: 'export_refusal_secret',
    settingname: 'export_refusal_settingname',
    storedfile: 'export_refusal_storedfile',
    theme: 'export_refusal_theme',
};

/** The review codes of presetshelper and the string saying why each one asks for a look. */
const REVIEWS = {
    access: 'export_review_access',
    markup: 'export_review_markup',
    outbound: 'export_review_outbound',
};

/** The class of each choice's button. */
const BUTTONS = {leaveout: 'btn-outline-secondary', initial: 'btn-outline-info', forced: 'btn-outline-primary'};

const strings = {};
const rows = [];
let sections = [];
let data = null;
let root = null;
let footer = null;
let drawn = 0;

const state = {
    view: 'changed',
    search: '',
    category: '',
    choice: '',
    selected: new Set(),
    marks: new Map(),
    keep: new Set(),
    collapsed: new Set(),
    closed: new Set(),
    usefiles: true,
    undo: null,
    last: null,
    dirty: false,
    submitting: false,
};

/** The message of a batch, by kind. */
const DONE = {initial: 'export_done_initial', forced: 'export_done_forced', leaveout: 'export_done_leaveout'};

/**
 * A string, its placeholders filled as core fills them ({$a} and {$a->name}).
 *
 * @param {string} key The string id.
 * @param {*} a The value of {$a}: a scalar or an object.
 * @returns {string}
 */
function str(key, a) {
    let text = strings[key] || key;
    if (a !== null && typeof a === 'object') {
        Object.keys(a).forEach((name) => {
            text = text.split('{$a->' + name + '}').join(String(a[name]));
        });
        return text;
    }
    return a === undefined ? text : text.split('{$a}').join(String(a));
}

/**
 * The rows of this export: a row only the deployed files know is part of it while their choices are in use.
 *
 * @returns {Array}
 */
function active() {
    return rows.filter((r) => r.insource || state.usefiles);
}

/**
 * @param {Object} r A row.
 * @returns {string} The row's kind.
 */
function markOf(r) {
    return state.marks.get(r.i) || 'leaveout';
}

/**
 * @param {Object} r A row.
 * @returns {boolean} Whether the rules refuse the row.
 */
function locked(r) {
    return r.refusal !== null;
}

/**
 * @param {Object} r A row.
 * @returns {?Object} What the deployed files say of the row, while their choices are in use.
 */
function filed(r) {
    return state.usefiles ? r.deployed : null;
}

/**
 * @param {Object} r A row.
 * @returns {boolean} Whether the source's value differs from the deployed file's.
 */
function differs(r) {
    return r.type === 'setting' && r.insource && filed(r) !== null && filed(r).differs;
}

/**
 * @param {Object} r A row.
 * @returns {boolean} Whether the source changed the setting from core's default (or disables the plugin).
 */
function changed(r) {
    return r.changed || (r.type === 'plugin' && r.insource);
}

/**
 * @param {Object} r A row.
 * @returns {boolean} Whether "Changed or marked" lists the row for itself.
 */
function notable(r) {
    return changed(r) || markOf(r) !== 'leaveout' || filed(r) !== null || r.incommon;
}

/**
 * Whether "Changed or marked" lists the row: a setting and the flags stored beside it are listed together, so a flag
 * is never shown away from its setting, nor hidden while its setting is shown.
 *
 * @param {Object} r A row.
 * @returns {boolean}
 */
function listedAsChanged(r) {
    const setting = r.owner === null ? r : r.owner;
    return notable(setting) || setting.companions.some(notable);
}

/**
 * Starts from the deployed files' choices, or from nothing after "Start empty".
 */
function loadChoices() {
    state.marks.clear();
    state.keep.clear();
    state.selected.clear();
    if (state.usefiles) {
        rows.forEach((r) => {
            if (!locked(r) && r.choice !== 'leaveout') {
                state.marks.set(r.i, r.choice);
            }
        });
    }
}

/**
 * Whether a row is listed under the current filters.
 *
 * @param {Object} r A row.
 * @returns {boolean}
 */
function matches(r) {
    if (state.category && r.cat !== state.category) {
        return false;
    }
    // A choice filter lists every row with that choice, changed from the default or not.
    if (!state.choice && state.view === 'changed' && !listedAsChanged(r)) {
        return false;
    }
    if (state.search) {
        const haystack = (r.label + ' ' + r.display + ' ' + r.section).toLowerCase();
        if (!state.search.toLowerCase().split(/\s+/).filter((w) => w !== '').every((word) => haystack.includes(word))) {
            return false;
        }
    }
    switch (state.choice) {
        case 'initial':
        case 'forced':
            return markOf(r) === state.choice;
        case 'leaveout':
            return !locked(r) && markOf(r) === 'leaveout';
        case 'locked':
            return locked(r);
        case 'review':
            return r.review.length > 0;
        case 'selected':
            return state.selected.has(r.i);
        case 'differs':
            return differs(r);
        default:
            return true;
    }
}

/**
 * The state of a checkbox that selects a list of rows.
 *
 * @param {Array} list The rows.
 * @returns {Object} disabled, checked and mixed.
 */
function checkState(list) {
    const can = list.filter((r) => !locked(r));
    const on = can.filter((r) => state.selected.has(r.i)).length;
    return {disabled: can.length === 0, checked: can.length > 0 && on === can.length, mixed: on > 0 && on < can.length};
}

/**
 * A value's template context with every key the value template reads. Each key is always given: Mustache looks a
 * missing one up in the contexts around, so a value nested in a row would show the row's.
 *
 * @param {Object} keys The keys that are not blank.
 * @returns {Object}
 */
function blankValue(keys) {
    return Object.assign({
        empty: false,
        notshown: false,
        'short': false,
        'long': false,
        text: '',
        excerpt: '',
        meta: '',
        url: null,
        inpreview: false,
    }, keys);
}

/**
 * How long a value is, in words.
 *
 * @param {Object} view The value as the server sent it.
 * @returns {string}
 */
function sizeText(view) {
    return view.lines > 1
        ? str('export_value_sizelines', {length: view.length.toLocaleString(), lines: view.lines.toLocaleString()})
        : str('export_value_size', {length: view.length.toLocaleString()});
}

/**
 * The template context of one value.
 *
 * @param {?Object} view The value as the server sent it: text, truncated, length, lines.
 * @param {string} missing The string for a missing value.
 * @param {Object} source For the source's value only: url, the settings page that shows it, when there is one. A long
 *     value of the source without it is said to be whole in the preview, which holds neither defaults nor file values.
 * @returns {Object}
 */
function valueContext(view, missing, source = null) {
    if (view === null) {
        return blankValue({notshown: true, text: str(missing)});
    }
    if (view.text === '' && !view.truncated) {
        return blankValue({empty: true, text: str('export_value_empty')});
    }
    if (!view.truncated) {
        return blankValue({'short': true, text: view.text});
    }
    const url = source === null ? null : source.url;
    return blankValue({
        'long': true,
        excerpt: view.text + '…',
        meta: sizeText(view),
        url: url,
        inpreview: source !== null && url === null,
    });
}

/**
 * The settings page of a row, offered only when the source is this site: the page shows the site's value.
 *
 * @param {Object} r A row.
 * @returns {?string}
 */
function settingUrl(r) {
    if (!data.fromsite || !r.page || r.type !== 'setting') {
        return null;
    }
    return data.settingsurl + '?section=' + encodeURIComponent(r.page) + '#admin-' + encodeURIComponent(r.name);
}

/**
 * What the row's cell says of the deployed files.
 *
 * @param {Object} r A row.
 * @returns {?Object}
 */
function infileContext(r) {
    const entry = filed(r);
    if (entry === null || locked(r)) {
        return null;
    }
    // Every key is given, so none is looked up in the row around.
    const context = {
        text: str('export_infile', {file: data.files[entry.kind]}),
        value: null,
        difference: null,
        haskeep: false,
        keep: false,
    };
    if (r.type === 'plugin') {
        return r.insource ? null
            : Object.assign(context, {value: blankValue({'short': true, text: str('export_plugin_disabled')})});
    }
    if (!r.insource) {
        return Object.assign(context, {value: valueContext(entry.value, 'export_value_notshown')});
    }
    if (!entry.differs) {
        return null;
    }
    context.haskeep = markOf(r) !== 'leaveout';
    context.keep = state.keep.has(r.i);
    // A file value short enough is shown whole, even beside a long source value.
    if (entry.difference && entry.value.truncated) {
        context.difference = {
            meta: sizeText(entry.value),
            first: str('export_firstdifference', entry.difference.offset.toLocaleString()),
            excerpt: entry.difference.file,
        };
    } else {
        context.value = valueContext(entry.value, 'export_value_notshown');
    }
    return context;
}

/**
 * The template context of one row.
 *
 * @param {Object} r A row.
 * @returns {Object}
 */
function rowContext(r) {
    const isLocked = locked(r);
    const label = r.label || r.name || r.plugin;
    const plugin = r.type === 'plugin';
    let value;
    let def = null;
    if (isLocked) {
        value = null;
        def = blankValue({notshown: true, text: str('export_value_notshown')});
    } else if (plugin) {
        value = blankValue({'short': true, text: str(r.insource ? 'export_plugin_disabled' : 'export_plugin_enabled')});
    } else {
        value = valueContext(r.value, 'export_value_notinsource', {url: settingUrl(r)});
        def = valueContext(r.default, 'export_value_unknown');
    }
    return {
        i: r.i,
        label: label,
        display: r.display,
        companion: r.owner !== null,
        selected: state.selected.has(r.i),
        locked: isLocked,
        reason: isLocked ? str(REFUSALS[r.refusal] || 'export_value_notshown') : '',
        handwritten: r.handwritten ? str('export_handwritten') : '',
        lost: r.lostfrom.length ? str('export_lostrefused', r.lostfrom.map((kind) => data.files[kind]).join(', ')) : '',
        inboth: r.inboth ? str('export_inbothfiles', data.files) : '',
        changed: changed(r) && state.view === 'all' && !isLocked,
        review: r.review.map((code) => str(REVIEWS[code] || 'export_badge_review')).join(' '),
        incommon: r.incommon && state.usefiles,
        selectlabel: str('export_selectrow', label),
        choicelabel: str('export_choicegroup', label),
        value: value,
        'default': def,
        infile: infileContext(r),
        options: KINDS.map((kind) => ({
            value: kind,
            text: str('export_choice_' + kind),
            btnclass: BUTTONS[kind],
            checked: markOf(r) === kind,
            disabled: !r.kinds.includes(kind),
            title: kind === 'initial' && r.kinds.length && !r.kinds.includes(kind)
                ? str(plugin ? 'export_plugin_noinitial' : 'export_setting_noinitial') : '',
        })),
    };
}

/**
 * The element of the page with a data-region.
 *
 * @param {string} name The region.
 * @param {Element} within Where to look.
 * @returns {?Element}
 */
function region(name, within = root) {
    return within.querySelector('[data-region="' + name + '"]');
}

/**
 * Whether a search or a choice filter opens the listed sections by itself: only when few enough rows are listed to
 * draw them all.
 *
 * @param {number} listed How many rows are listed.
 * @returns {boolean}
 */
function opensByItself(listed) {
    return (state.search !== '' || state.choice !== '') && listed <= MANY_ROWS;
}

/**
 * The sections closed by hand under the current list: while a filter opens them by itself they are kept apart, so
 * that dropping the filter leaves the sections as they were.
 *
 * @returns {Set}
 */
function closedSections() {
    return opensByItself(active().filter(matches).length) ? state.closed : state.collapsed;
}

/**
 * Draws the table: a header row per section with listed rows, the rows of the open ones.
 *
 * @returns {Promise}
 */
async function renderTable() {
    const pending = new Pending('tool_configascode/export_table:render');
    const order = ++drawn;
    const focused = document.activeElement;
    const focusKey = focused && focused.dataset && focused.dataset.action
        ? [focused.dataset.action, focused.dataset.row, focused.dataset.section, focused.value].join('|') : null;

    const visible = active().filter(matches);
    const closed = opensByItself(visible.length) ? state.closed : state.collapsed;
    const context = {
        labels: {
            changed: str('export_badge_changed'),
            review: str('export_badge_review'),
            incommon: str('export_badge_incommon'),
            incommontitle: str('export_incommon_help'),
            keep: str('export_keep'),
            opensetting: str('export_opensetting'),
            newtab: str('export_newtab'),
            inpreview: str('export_wholeinpreview'),
        },
        sections: [],
    };
    sections.forEach((section, s) => {
        const list = visible.filter((r) => r.s === s);
        if (list.length === 0) {
            return;
        }
        const all = active().filter((r) => r.s === s);
        const initial = all.filter((r) => markOf(r) === 'initial').length;
        const forced = all.filter((r) => markOf(r) === 'forced').length;
        const open = !closed.has(s);
        context.sections.push({
            index: s,
            title: section.title,
            open: open,
            selectlabel: str('export_selectsection', section.title),
            hasinitial: initial > 0,
            initialtext: str('export_badge_initialcount', initial),
            hasforced: forced > 0,
            forcedtext: str('export_badge_forcedcount', forced),
            countstext: str('export_sectioncounts', {listed: list.length, total: all.length}),
            rows: open ? list.map(rowContext) : [],
        });
    });
    context.hassections = context.sections.length > 0;

    const {html, js} = await Templates.renderForPromise('tool_configascode/export_table_rows', context);
    if (order !== drawn) {
        pending.resolve();
        return;
    }
    const container = region('table');
    Templates.replaceNodeContents(container, html, js);

    container.querySelectorAll('[data-action="selectsection"]').forEach((box) => {
        const st = checkState(visible.filter((r) => r.s === Number(box.dataset.section)));
        box.checked = st.checked;
        box.indeterminate = st.mixed;
        box.disabled = st.disabled;
    });
    const master = container.querySelector('[data-action="selectall"]');
    const st = checkState(visible);
    master.checked = st.checked;
    master.indeterminate = st.mixed;
    master.disabled = st.disabled;
    region('shown').textContent = str('export_shown', {listed: visible.length, total: active().length});

    if (focusKey) {
        const again = [...container.querySelectorAll('[data-action]')].find((el) => focusKey ===
            [el.dataset.action, el.dataset.row, el.dataset.section, el.value].join('|'));
        if (again) {
            again.focus({preventScroll: true});
        }
    }
    pending.resolve();
}

/**
 * Updates everything outside the table: banners, counters, filters, the footer.
 */
function renderSummary() {
    const loaded = region('loaded');
    const empty = region('empty');
    if (loaded && empty) {
        loaded.hidden = !state.usefiles;
        empty.hidden = state.usefiles;
    }
    const list = active();
    const count = {
        initial: list.filter((r) => markOf(r) === 'initial').length,
        forced: list.filter((r) => markOf(r) === 'forced').length,
        leaveout: list.filter((r) => !locked(r) && markOf(r) === 'leaveout').length,
        locked: list.filter(locked).length,
    };
    Object.keys(count).forEach((key) => {
        region('count-' + key).textContent = count[key].toLocaleString();
    });
    root.querySelectorAll('[data-action="counter"]').forEach((button) => {
        button.setAttribute('aria-pressed', String(state.choice === button.dataset.counter));
    });
    root.querySelectorAll('[data-action="view"]').forEach((button) => {
        const pressed = !state.choice && state.view === button.dataset.view;
        button.setAttribute('aria-pressed', String(pressed));
        // Bootstrap paints the chosen button of a group by this class, not by aria-pressed.
        button.classList.toggle('active', pressed);
    });
    region('choicefilter').value = state.choice;
    region('category').value = state.category;

    const selected = state.selected.size;
    const listed = new Set(list.filter(matches).map((r) => r.i));
    const hidden = [...state.selected].filter((i) => !listed.has(i)).length;
    const selcount = region('selcount', footer);
    selcount.textContent = selected
        ? str('export_selected', selected) + (hidden ? ' ' + str('export_selectedhidden', hidden) : '')
        : str('export_selecthint');
    footer.querySelector('[data-action="showselected"]').hidden = hidden === 0;
    footer.querySelector('[data-action="clearselection"]').hidden = selected === 0;
    footer.querySelectorAll('[data-action="batch"]').forEach((button) => {
        button.hidden = selected === 0;
    });
    region('totals', footer).textContent = str('export_totals', {initial: count.initial, forced: count.forced});
    footer.querySelector('[data-action="preview"]').disabled = count.initial + count.forced === 0;
}

/**
 * Draws the page again.
 *
 * @returns {Promise}
 */
function render() {
    renderSummary();
    return renderTable();
}

/**
 * Keeps the choices before a batch or a new start, for its undo.
 */
function remember() {
    state.undo = {
        marks: new Map(state.marks),
        selected: new Set(state.selected),
        keep: new Set(state.keep),
        usefiles: state.usefiles,
    };
}

/**
 * Says what a batch or a new start did, with its undo.
 *
 * @param {string} text The message.
 */
function say(text) {
    region('undotext', footer).textContent = text;
    region('undo', footer).hidden = false;
}

/**
 * Drops the pending undo: a change made by hand after it would be reverted with it.
 */
function forget() {
    state.undo = null;
    region('undo', footer).hidden = true;
}

/**
 * Marks the selected rows.
 *
 * @param {string} kind The kind.
 */
function batch(kind) {
    remember();
    let done = 0;
    let skipped = 0;
    state.selected.forEach((i) => {
        const r = rows[i];
        if (!r.kinds.includes(kind)) {
            skipped++;
            return;
        }
        if (kind === 'leaveout') {
            state.marks.delete(i);
        } else {
            state.marks.set(i, kind);
        }
        done++;
    });
    state.selected.clear();
    if (state.choice === 'selected') {
        state.choice = '';
    }
    state.dirty = true;
    say(str(DONE[kind], done) + (skipped ? ' ' + str('export_skipped', skipped) : ''));
}

/**
 * Selects or unselects rows; refused rows cannot be selected.
 *
 * @param {Array} list The rows.
 * @param {boolean} on Whether to select them.
 */
function select(list, on) {
    list.filter((r) => !locked(r)).forEach((r) => {
        if (on) {
            state.selected.add(r.i);
        } else {
            state.selected.delete(r.i);
        }
    });
}

/**
 * Clears the search, the category and the choice filter.
 */
function resetFilters() {
    state.search = '';
    state.category = '';
    state.choice = '';
    state.closed.clear();
    region('search').value = '';
}

/**
 * Posts the marked rows to the preview: key, kind and whether to keep the deployed file's value. Nothing else.
 */
function submitPreview() {
    const choices = [];
    active().forEach((r) => {
        const kind = markOf(r);
        if (kind === 'leaveout' || locked(r)) {
            return;
        }
        const choice = {key: r.key, kind: kind};
        if (state.keep.has(r.i) && differs(r)) {
            choice.keep = true;
        }
        choices.push(choice);
    });
    const form = region('previewform');
    form.querySelector('[name="choices"]').value = JSON.stringify(choices);
    form.querySelector('[name="usefiles"]').value = state.usefiles ? '1' : '0';
    state.submitting = true;
    form.submit();
}

/**
 * Flips one member of a set.
 *
 * @param {Set} set The set.
 * @param {*} member The member.
 * @param {boolean} on Whether it belongs.
 */
function toggle(set, member, on) {
    if (on) {
        set.add(member);
    } else {
        set.delete(member);
    }
}

/**
 * Lists the rows of one filter value, clearing the other filters.
 *
 * @param {string} choice The choice filter value.
 */
function showOnly(choice) {
    resetFilters();
    state.choice = choice;
}

/**
 * Selects the clicked row, or with shift the range of listed rows since the last click.
 *
 * @param {HTMLInputElement} t The checkbox.
 * @param {boolean} shift Whether shift was held.
 */
function selectRow(t, shift) {
    const i = Number(t.dataset.row);
    const order = [...region('table').querySelectorAll('[data-action="selectrow"]')].map((el) => Number(el.dataset.row));
    const from = order.indexOf(state.last);
    const to = order.indexOf(i);
    const range = shift && from >= 0 && to >= 0 ? order.slice(Math.min(from, to), Math.max(from, to) + 1) : [i];
    select(range.map((n) => rows[n]), t.checked);
    state.last = i;
}

/**
 * Starts from the deployed files' choices, or from none.
 *
 * @param {boolean} usefiles Whether to load the files' choices.
 */
function startFrom(usefiles) {
    remember();
    state.usefiles = usefiles;
    loadChoices();
    state.dirty = true;
    if (state.choice === 'differs') {
        state.choice = '';
    }
    say(str(usefiles ? 'export_done_loadfiles' : 'export_done_startempty'));
}

/**
 * Restores the state saved before the last batch or start; false when there is none.
 *
 * @returns {boolean}
 */
function undo() {
    if (!state.undo) {
        return false;
    }
    state.marks = state.undo.marks;
    state.selected = state.undo.selected;
    state.keep = state.undo.keep;
    state.usefiles = state.undo.usefiles;
    forget();
    return true;
}

/**
 * The click handlers, by data-action; one returning false leaves the page as it is.
 *
 * @type {Object<string, function(HTMLElement, Event): (boolean|undefined)>}
 */
const ACTIONS = {
    view: (t) => {
        state.view = t.dataset.view;
        state.choice = '';
    },
    counter: (t) => {
        state.choice = state.choice === t.dataset.counter ? '' : t.dataset.counter;
        state.closed.clear();
    },
    batch: (t) => batch(t.dataset.kind),
    togglesection: (t) => {
        const s = Number(t.dataset.section);
        const closed = closedSections();
        toggle(closed, s, !closed.has(s));
    },
    selectrow: (t, event) => selectRow(t, event.shiftKey),
    selectsection: (t) => select(active().filter(matches).filter((r) => r.s === Number(t.dataset.section)), t.checked),
    selectall: (t) => select(active().filter(matches), t.checked),
    keep: (t) => {
        forget();
        toggle(state.keep, Number(t.dataset.row), t.checked);
        state.dirty = true;
    },
    keepall: () => {
        remember();
        const kept = active().filter((r) => differs(r) && markOf(r) !== 'leaveout');
        kept.forEach((r) => state.keep.add(r.i));
        state.dirty = true;
        say(str('export_keptall', kept.length));
    },
    showdiffers: () => showOnly('differs'),
    startempty: () => startFrom(false),
    loadfiles: () => startFrom(true),
    expandall: () => {
        state.collapsed.clear();
        state.closed.clear();
    },
    collapseall: () => sections.forEach((section, s) => {
        state.collapsed.add(s);
        state.closed.add(s);
    }),
    clearselection: () => {
        state.selected.clear();
        if (state.choice === 'selected') {
            state.choice = '';
        }
    },
    showselected: () => showOnly('selected'),
    resetfilters: () => {
        resetFilters();
        state.view = 'all';
    },
    undo: () => undo(),
    preview: () => {
        submitPreview();
        return false;
    },
};

/**
 * Handles the clicks of the page, its action bar included.
 *
 * @param {Event} event The click.
 */
function onClick(event) {
    const t = event.target.closest('[data-action]');
    const action = t ? ACTIONS[t.dataset.action] : undefined;
    if (!action || action(t, event) === false) {
        return;
    }
    render();
}

/**
 * Handles the changes of the row controls and the filters.
 *
 * @param {Event} event The change.
 */
function onChange(event) {
    const t = event.target;
    if (t.dataset.action === 'choose') {
        const i = Number(t.dataset.row);
        if (!rows[i].kinds.includes(t.value)) {
            return;
        }
        forget();
        if (t.value === 'leaveout') {
            state.marks.delete(i);
        } else {
            state.marks.set(i, t.value);
        }
        state.dirty = true;
    } else if (t.dataset.region === 'category') {
        state.category = t.value;
    } else if (t.dataset.region === 'choicefilter') {
        state.choice = t.value;
        state.closed.clear();
    } else if (t.dataset.region === 'search') {
        state.search = t.value.trim();
        state.closed.clear();
    } else {
        return;
    }
    render();
}

/**
 * Starts the table.
 *
 * @param {string} rootid Id of the page's container.
 * @returns {Promise}
 */
export const init = async(rootid) => {
    const pending = new Pending('tool_configascode/export_table:init');
    root = document.getElementById(rootid);
    footer = region('tool_configascode-exportfooter');
    data = JSON.parse(region('tabledata').textContent);

    const loaded = await getStrings(STRING_KEYS.map((key) => ({key: key, component: 'tool_configascode'})));
    STRING_KEYS.forEach((key, n) => {
        strings[key] = loaded[n];
    });

    sections = data.sections;
    sections.forEach((section, s) => {
        section.rows.forEach((row) => {
            rows.push(Object.assign({}, row, {i: rows.length, s: s, cat: section.category, section: section.title}));
        });
    });
    // The server names a flag's setting by its key; each row holds the other instead.
    const byKey = new Map(rows.map((r) => [r.key, r]));
    rows.forEach((r) => {
        r.companions = [];
    });
    rows.forEach((r) => {
        r.owner = byKey.get(r.owner) || null;
        if (r.owner !== null) {
            r.owner.companions.push(r);
        }
    });

    state.usefiles = data.usefiles;
    if (data.marks === null) {
        loadChoices();
    } else {
        // Back from the preview: the choices posted, checked by the server.
        rows.forEach((r) => {
            const kind = data.marks[r.key];
            if (kind && r.kinds.includes(kind)) {
                state.marks.set(r.i, kind);
            }
            if (data.keep.includes(r.key)) {
                state.keep.add(r.i);
            }
        });
        state.dirty = true;
    }
    if (rows.length > MANY_ROWS) {
        sections.forEach((section, s) => state.collapsed.add(s));
    }

    root.addEventListener('click', onClick);
    root.addEventListener('change', onChange);
    region('search').addEventListener('input', onChange);
    window.addEventListener('beforeunload', (event) => {
        if (state.dirty && !state.submitting) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    await render();
    pending.resolve();
};
