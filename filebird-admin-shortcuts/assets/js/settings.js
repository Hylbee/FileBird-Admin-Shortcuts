/**
 * Ajout/suppression de lignes et champs dynamiques sur la page de réglages.
 */
(function () {
	'use strict';

	var tbody = document.getElementById('fbas-rows');
	var template = document.getElementById('fbas-row-template');
	var addButton = document.getElementById('fbas-add-row');

	if (!tbody || !template || !addButton) {
		return;
	}

	var settings = window.fbasSettings || {};
	var confirmMessage = settings.confirmRemove || 'Supprimer ce raccourci ?';
	var emptyText = settings.emptyText || 'Aucun raccourci pour le moment.';
	var iconPreviews = settings.iconPreviews || {};
	var nextIndex = 0;

	function updateRowType(row) {
		if (!row) {
			return;
		}

		var select = row.querySelector('.fbas-type-select');

		if (!select) {
			return;
		}

		var type = select.value;

		row.querySelectorAll('.fbas-target').forEach(function (target) {
			target.hidden = !target.classList.contains('fbas-target--' + type);
		});
	}

	function updateIconPreview(select) {
		var row = select.closest('tr');
		var preview = row ? row.querySelector('.fbas-icon-preview') : null;

		if (!preview) {
			return;
		}

		var icon = select.value || 'dashicons-lock';

		if (Object.prototype.hasOwnProperty.call(iconPreviews, icon)) {
			preview.innerHTML = iconPreviews[icon];
			return;
		}

		var safeIcon = icon.replace(/[^A-Za-z0-9_-]/g, '');

		if (0 !== safeIcon.indexOf('dashicons-')) {
			safeIcon = 'dashicons-lock';
		}

		var span = document.createElement('span');

		span.className = 'dashicons ' + safeIcon;
		span.setAttribute('aria-hidden', 'true');

		preview.innerHTML = '';
		preview.appendChild(span);
	}

	function removeEmptyRow() {
		var emptyRow = tbody.querySelector('.fbas-empty-row');

		if (emptyRow) {
			emptyRow.remove();
		}
	}

	function addEmptyRowIfNeeded() {
		if (tbody.querySelector('tr')) {
			return;
		}

		var row = document.createElement('tr');
		var cell = document.createElement('td');

		row.className = 'fbas-empty-row';
		cell.colSpan = 7;
		cell.textContent = emptyText;
		row.appendChild(cell);
		tbody.appendChild(row);
	}

	// Calculer le prochain index à partir des lignes existantes.
	tbody.querySelectorAll('input[name^="fbas_shortcuts["]').forEach(function (input) {
		var match = input.name.match(/^fbas_shortcuts\[(\d+)\]/);

		if (match) {
			nextIndex = Math.max(nextIndex, parseInt(match[1], 10) + 1);
		}
	});

	tbody.querySelectorAll('tr').forEach(updateRowType);
	tbody.querySelectorAll('.fbas-icon-select').forEach(updateIconPreview);

	addButton.addEventListener('click', function () {
		if (addButton.disabled) {
			return;
		}

		removeEmptyRow();

		var html = template.innerHTML.replace(/__INDEX__/g, String(nextIndex));
		nextIndex++;

		tbody.insertAdjacentHTML('beforeend', html);

		var row = tbody.lastElementChild;

		if (!row) {
			return;
		}

		updateRowType(row);

		var icon = row.querySelector('.fbas-icon-select');

		if (icon) {
			updateIconPreview(icon);
		}

		var label = row.querySelector('.fbas-label-input');

		if (label) {
			label.focus();
		}
	});

	tbody.addEventListener('click', function (event) {
		var button = event.target.closest('.fbas-remove-row');

		if (!button) {
			return;
		}

		event.preventDefault();

		if (!window.confirm(confirmMessage)) {
			return;
		}

		var row = button.closest('tr');

		if (row) {
			row.remove();
		}

		addEmptyRowIfNeeded();
	});

	tbody.addEventListener('change', function (event) {
		if (event.target.matches('.fbas-type-select')) {
			updateRowType(event.target.closest('tr'));
			return;
		}

		if (event.target.matches('.fbas-icon-select')) {
			updateIconPreview(event.target);
		}
	});
})();
