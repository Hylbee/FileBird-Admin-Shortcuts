/**
 * Sélectionne automatiquement un dossier FileBird dans la médiathèque.
 *
 * FileBird affiche son arbre en React. Le script attend que le dossier soit
 * rendu, déplie ses parents si nécessaire puis clique dessus. Il fonctionne
 * aussi avec les anciennes versions de FileBird qui utilisent .fb-tree-title-inside.
 */
(function () {
	'use strict';

	var config = window.fbasMediaFolder || {};
	var folderId = parseInt(config.folderId, 10);

	if (!folderId || window.fbasMediaFolderStarted) {
		return;
	}

	window.fbasMediaFolderStarted = true;

	var ancestors = Array.isArray(config.ancestors) ? config.ancestors.map(Number).filter(Boolean) : [];
	var maxWait = parseInt(config.maxWait, 10) || 15000;
	var startedAt = Date.now();

	function timeLeft() {
		return maxWait - (Date.now() - startedAt);
	}

	function sleep(ms) {
		return new Promise(function (resolve) {
			window.setTimeout(resolve, ms);
		});
	}

	function cssEscape(value) {
		if (window.CSS && typeof window.CSS.escape === 'function') {
			return window.CSS.escape(String(value));
		}

		return String(value).replace(/([^\w-])/g, '\\$1');
	}

	function findTreeItem(id) {
		var item = document.querySelector('[role="treeitem"][data-id="' + cssEscape(id) + '"]');

		if (item) {
			return item;
		}

		var legacy = document.querySelector('[data-id="' + cssEscape(id) + '"]');

		if (!legacy) {
			return null;
		}

		return legacy.closest('[role="treeitem"]') || legacy;
	}

	function isSelected(item) {
		if (!item) {
			return false;
		}

		if (item.getAttribute('aria-selected') === 'true' || item.getAttribute('data-selected') === 'true') {
			return true;
		}

		if (item.classList.contains('fb-tree-treenode-selected')) {
			return true;
		}

		return !!item.querySelector('.fb-tree-node-selected');
	}

	function clickItem(item) {
		var clickable = item.querySelector('.fb-tree-node-content-wrapper')
			|| item.querySelector('.fb-tree-title-inside')
			|| item;

		clickable.click();
	}

	function waitForItem(id, timeout) {
		var limit = Math.min(timeout, Math.max(0, timeLeft()));

		return new Promise(function (resolve) {
			var endsAt = Date.now() + limit;

			(function check() {
				var item = findTreeItem(id);

				if (item || Date.now() >= endsAt) {
					resolve(item);
					return;
				}

				window.setTimeout(check, 150);
			})();
		});
	}

	/**
	 * Parcourt la liste virtualisée de FileBird pour trouver une ligne non rendue.
	 */
	function scrollToFind(id) {
		var scroller = document.querySelector('.fb-tree-list-holder')
			|| document.querySelector('.fb-tree-list')
			|| document.querySelector('.fb-tree');

		if (!scroller) {
			return Promise.resolve(null);
		}

		var originalTop = scroller.scrollTop;
		var step = Math.max(120, Math.floor((scroller.clientHeight || 300) * 0.7));
		var maxSteps = 80;
		var attempt = 0;

		scroller.scrollTop = 0;

		return sleep(120).then(function search() {
			var item = findTreeItem(id);

			if (item) {
				return item;
			}

			if (
				attempt >= maxSteps
				|| timeLeft() <= 0
				|| scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 2
			) {
				scroller.scrollTop = originalTop;
				return null;
			}

			attempt++;
			scroller.scrollTop = Math.min(scroller.scrollTop + step, scroller.scrollHeight);

			return sleep(90).then(search);
		});
	}

	function locateItem(id, timeout) {
		return waitForItem(id, timeout).then(function (item) {
			if (item) {
				return item;
			}

			return scrollToFind(id);
		});
	}

	function expandAncestors() {
		var index = 0;

		function next() {
			if (index >= ancestors.length || timeLeft() <= 0) {
				return Promise.resolve();
			}

			var ancestorId = ancestors[index++];

			return locateItem(ancestorId, 2500).then(function (item) {
				if (!item) {
					return next();
				}

				var switcher = item.querySelector('.fb-tree-switcher');
				var expanded = item.getAttribute('aria-expanded');
				var isClosed = expanded === 'false'
					|| (switcher && (
						switcher.classList.contains('fb-tree-switcher_close')
						|| switcher.getAttribute('aria-expanded') === 'false'
					));

				if (isClosed && switcher) {
					switcher.click();
					return sleep(350).then(next);
				}

				return next();
			});
		}

		return next();
	}

	function cleanUrl() {
		if (!window.history || typeof window.history.replaceState !== 'function') {
			return;
		}

		try {
			var url = new URL(window.location.href);

			url.searchParams.delete('fbv_folder');
			url.searchParams.delete('fbv');

			window.history.replaceState(window.history.state, '', url.toString());
		} catch (error) {
			// Le nettoyage de l’URL est purement cosmétique.
		}
	}

	function selectFolder() {
		// Laisser à FileBird le temps de monter son arbre React.
		sleep(350)
			.then(expandAncestors)
			.then(function () {
				return locateItem(folderId, 2500);
			})
			.then(function (item) {
				if (!item) {
					return waitForItem(folderId, 4000);
				}

				return item;
			})
			.then(function (item) {
				if (!item) {
					if (window.console && typeof window.console.warn === 'function') {
						window.console.warn('[FileBird Admin Shortcuts] Dossier introuvable dans l’arbre : ' + folderId);
					}

					return;
				}

				if (isSelected(item)) {
					cleanUrl();
					return;
				}

				var attempt = 0;
				var clicked = false;

				function clickNext() {
					var current = findTreeItem(folderId);

					if (!current || attempt >= 3) {
						if (clicked) {
							cleanUrl();
						}

						return;
					}

					attempt++;
					clicked = true;
					clickItem(current);

					return sleep(500).then(function () {
						var updated = findTreeItem(folderId);

						if (isSelected(updated)) {
							cleanUrl();
							return;
						}

						return clickNext();
					});
				}

				return clickNext();
			})
			.catch(function (error) {
				if (window.console && typeof window.console.error === 'function') {
					window.console.error('[FileBird Admin Shortcuts]', error);
				}
			});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', selectFolder);
	} else {
		selectFolder();
	}
})();
