/*
 * Usabilidad del ERP (ajustes RH 2026-12-18).
 *
 * 1. Buscador en desplegables: al abrir cualquier <select> se muestra una lista con buscador.
 *    El <select> original se queda en la página y recibe el valor con los eventos `input` y
 *    `change`, así que formularios normales, Livewire (wire:model) y validaciones siguen igual.
 *    No aplica a selects múltiples, a los que ya usan Choices.js, a pantallas táctiles ni a
 *    los que tengan `data-native`.
 *
 * 2. Confirmaciones: un formulario, botón o enlace con `data-confirm="Mensaje"` pide
 *    confirmación antes de enviarse. Opcionales: `data-confirm-title` y `data-confirm-ok`.
 */
(function () {
    'use strict';

    var normalize = function (text) {
        return (text || '').toString().normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    };

    var escapeHtml = function (text) {
        return (text || '').replace(/[&<>"']/g, function (char) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char];
        });
    };

    // Contenedor que conserva el foco: dentro de un modal de Bootstrap, el foco no puede salir de él.
    var hostFor = function (element) {
        return element.closest('.modal, .offcanvas, dialog') || document.body;
    };

    /* ------------------------------------------------------------------ */
    /* 1. Buscador en desplegables                                         */
    /* ------------------------------------------------------------------ */

    var touchOnly = window.matchMedia && window.matchMedia('(hover: none) and (pointer: coarse)').matches;
    var state = null; // { select, panel, input, list, options, active }

    var eligible = function (select) {
        return select instanceof HTMLSelectElement
            && !select.multiple
            && !select.disabled
            && !(select.size > 1)
            && !select.hasAttribute('data-native')
            && !select.classList.contains('choices__input')
            && !select.closest('.choices');
    };

    var collectOptions = function (select) {
        var items = [];
        Array.prototype.forEach.call(select.children, function (child) {
            if (child.tagName === 'OPTGROUP') {
                items.push({ group: child.label });
                Array.prototype.forEach.call(child.children, function (option) {
                    items.push({ option: option, group: child.label });
                });
            } else if (child.tagName === 'OPTION') {
                items.push({ option: child });
            }
        });
        return items.filter(function (item) { return !item.option || !item.option.hidden; });
    };

    var highlight = function (text, query) {
        if (!query) return escapeHtml(text);
        var index = normalize(text).indexOf(query);
        if (index < 0) return escapeHtml(text);
        return escapeHtml(text.slice(0, index)) + '<mark>' + escapeHtml(text.slice(index, index + query.length)) + '</mark>'
            + escapeHtml(text.slice(index + query.length));
    };

    var render = function () {
        var query = normalize(state.input.value);
        var visible = [];
        var html = '';
        var pendingGroup = null;

        state.items.forEach(function (item) {
            if (!item.option) {
                pendingGroup = item.group;
                return;
            }
            var text = item.option.textContent.trim();
            if (query && normalize(text).indexOf(query) === -1 && normalize(item.group).indexOf(query) === -1) return;
            if (pendingGroup !== null && item.group === pendingGroup) {
                html += '<li class="erp-typeahead__group" role="presentation">' + escapeHtml(pendingGroup) + '</li>';
                pendingGroup = null;
            }
            var index = visible.length;
            visible.push(item.option);
            html += '<li class="erp-typeahead__option" role="option" id="erp-typeahead-option-' + index + '" data-index="' + index + '"'
                + ' aria-selected="' + (item.option.selected ? 'true' : 'false') + '"'
                + (item.option.disabled ? ' aria-disabled="true"' : '') + '>'
                + (text === '' ? '&nbsp;' : highlight(text, query)) + '</li>';
        });

        state.list.innerHTML = html || '<li class="erp-typeahead__empty">Sin resultados</li>';
        state.visible = visible;
        var selected = visible.findIndex(function (option) { return option.selected; });
        setActive(query ? firstEnabled(0, 1) : (selected >= 0 ? selected : firstEnabled(0, 1)));
    };

    var firstEnabled = function (from, step) {
        for (var i = from; i >= 0 && i < state.visible.length; i += step) {
            if (!state.visible[i].disabled) return i;
        }
        return -1;
    };

    var setActive = function (index) {
        state.active = index;
        Array.prototype.forEach.call(state.list.querySelectorAll('.erp-typeahead__option'), function (li) {
            var isActive = Number(li.dataset.index) === index;
            li.classList.toggle('is-active', isActive);
            if (isActive) li.scrollIntoView({ block: 'nearest' });
        });
        state.input.setAttribute('aria-activedescendant', index >= 0 ? 'erp-typeahead-option-' + index : '');
    };

    var position = function () {
        if (!state) return;
        var rect = state.select.getBoundingClientRect();
        var panel = state.panel;
        panel.style.width = Math.max(rect.width, 220) + 'px';
        panel.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - panel.offsetWidth - 8)) + 'px';
        var below = window.innerHeight - rect.bottom;
        if (below < 220 && rect.top > below) {
            panel.style.top = '';
            panel.style.bottom = (window.innerHeight - rect.top + 2) + 'px';
        } else {
            panel.style.bottom = '';
            panel.style.top = (rect.bottom + 2) + 'px';
        }
    };

    var close = function (refocus) {
        if (!state) return;
        var select = state.select;
        state.panel.remove();
        state = null;
        document.removeEventListener('mousedown', onOutside, true);
        window.removeEventListener('resize', position);
        document.removeEventListener('scroll', onScroll, true);
        if (refocus) select.focus({ preventScroll: true });
    };

    var choose = function (option) {
        if (!option || option.disabled) return;
        var select = state.select;
        var changed = select.value !== option.value || !option.selected;
        option.selected = true;
        close(true);
        if (changed) {
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
    };

    var onOutside = function (event) {
        if (state && !state.panel.contains(event.target) && event.target !== state.select) close(false);
    };

    var onScroll = function (event) {
        if (state && !state.panel.contains(event.target)) position();
    };

    var open = function (select, initialQuery) {
        close(false);
        var panel = document.createElement('div');
        panel.className = 'erp-typeahead';
        panel.innerHTML = '<input type="search" class="form-control erp-typeahead__search" autocomplete="off" '
            + 'role="combobox" aria-expanded="true" aria-autocomplete="list" placeholder="Escribe para buscar…">'
            + '<ul class="erp-typeahead__list" role="listbox"></ul>';
        hostFor(select).appendChild(panel);

        var label = select.labels && select.labels[0] ? select.labels[0].textContent.trim() : '';
        var input = panel.querySelector('input');
        var list = panel.querySelector('ul');
        if (label) input.setAttribute('aria-label', 'Buscar en ' + label);
        list.id = 'erp-typeahead-list';
        input.setAttribute('aria-controls', list.id);

        state = { select: select, panel: panel, input: input, list: list, items: collectOptions(select), visible: [], active: -1 };
        input.value = initialQuery || '';
        render();
        position();
        input.focus({ preventScroll: true });

        input.addEventListener('input', render);
        input.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                var step = event.key === 'ArrowDown' ? 1 : -1;
                var next = firstEnabled(state.active + step, step);
                if (next >= 0) setActive(next);
            } else if (event.key === 'Enter') {
                event.preventDefault();
                choose(state.visible[state.active]);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation(); // No cierra el modal de Bootstrap que lo contiene.
                close(true);
            } else if (event.key === 'Tab') {
                close(true);
            }
        });
        list.addEventListener('mousedown', function (event) { event.preventDefault(); });
        list.addEventListener('click', function (event) {
            var li = event.target.closest('.erp-typeahead__option');
            if (li) choose(state.visible[Number(li.dataset.index)]);
        });

        document.addEventListener('mousedown', onOutside, true);
        window.addEventListener('resize', position);
        document.addEventListener('scroll', onScroll, true);
    };

    if (!touchOnly) {
        document.addEventListener('mousedown', function (event) {
            var select = event.target;
            if (event.button !== 0 || !eligible(select)) return;
            event.preventDefault();
            if (state && state.select === select) {
                close(true);
                return;
            }
            select.focus({ preventScroll: true });
            open(select, '');
        });

        document.addEventListener('keydown', function (event) {
            var select = event.target;
            if (!eligible(select) || event.ctrlKey || event.metaKey) return;
            var opens = event.key === 'Enter' || event.key === ' ' || event.key === 'F4' || (event.altKey && event.key === 'ArrowDown');
            var typed = event.key.length === 1 && event.key !== ' ' && !event.altKey;
            if (!opens && !typed) return;
            event.preventDefault();
            open(select, typed ? event.key : '');
        });
    }

    // Si Livewire vuelve a pintar el componente mientras la lista está abierta, se cierra.
    document.addEventListener('livewire:navigating', function () { close(false); });

    /* ------------------------------------------------------------------ */
    /* 2. Confirmaciones                                                   */
    /* ------------------------------------------------------------------ */

    var askConfirmation = function (element, onAccept) {
        var dialog = document.createElement('dialog');
        dialog.className = 'erp-confirm';
        dialog.setAttribute('aria-labelledby', 'erp-confirm-title');
        dialog.innerHTML = '<div class="erp-confirm__body">'
            + '<div class="erp-confirm__title" id="erp-confirm-title"></div>'
            + '<p class="erp-confirm__message"></p></div>'
            + '<div class="erp-confirm__footer">'
            + '<button type="button" class="btn btn-light" data-action="cancel">Cancelar</button>'
            + '<button type="button" class="btn btn-primary" data-action="accept"></button></div>';
        dialog.querySelector('.erp-confirm__title').textContent = element.dataset.confirmTitle || 'Confirmar';
        dialog.querySelector('.erp-confirm__message').textContent = element.dataset.confirm;
        dialog.querySelector('[data-action="accept"]').textContent = element.dataset.confirmOk || 'Confirmar';
        hostFor(element).appendChild(dialog);

        var accepted = false;
        dialog.addEventListener('click', function (event) {
            var action = event.target.closest('[data-action]');
            if (action) {
                accepted = action.dataset.action === 'accept';
                dialog.close();
            }
        });
        // Esc cierra solo este diálogo, no el modal de Bootstrap de atrás.
        dialog.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') event.stopPropagation();
        });
        dialog.addEventListener('close', function () {
            dialog.remove();
            if (accepted) onAccept();
        });
        dialog.showModal();
        dialog.querySelector('[data-action="accept"]').focus();
    };

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) return;
        if (form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        var submitter = event.submitter;
        askConfirmation(form, function () {
            form.dataset.confirmed = '1';
            if (submitter && submitter.form === form) {
                form.requestSubmit(submitter);
            } else {
                form.requestSubmit();
            }
        });
    }, true);

    document.addEventListener('click', function (event) {
        var element = event.target.closest('button[data-confirm], a[data-confirm]');
        if (!element || element.form && element.type === 'submit' && element.form.dataset.confirm) return;
        if (element.dataset.confirmed === '1') {
            delete element.dataset.confirmed;
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        askConfirmation(element, function () {
            element.dataset.confirmed = '1';
            element.click();
        });
    }, true);
})();
