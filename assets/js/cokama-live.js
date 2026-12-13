/**
 * Cokama live tables: poll a source and swap changed cells.
 *
 * Vanilla ES5, no jQuery, no build step. Each table element carries
 * data-cokama-live="source-id" and data-cokama-live-config JSON (restUrl,
 * interval, labels). Cells carry data-row and data-col, and wrap their text
 * in [data-cokama-live-value] so arrows can be drawn beside it.
 */
(function () {
	'use strict';

	var MAX_FAILURES = 5;
	var MAX_BACKOFF = 600;

	function extend(target, source) {
		for (var key in source) {
			if (Object.prototype.hasOwnProperty.call(source, key)) {
				target[key] = source[key];
			}
		}
		return target;
	}

	function readConfig(table) {
		var config = extend({}, window.cokamaLiveDefaults || {});
		var raw = table.getAttribute('data-cokama-live-config');
		if (raw) {
			try {
				config = extend(config, JSON.parse(raw));
			} catch (error) {
				config = config;
			}
		}
		config.interval = Math.max(15, parseInt(config.interval, 10) || 60);
		config.labels = extend(
			{
				updated: 'Last updated %s',
				error: 'Could not refresh this table.',
				stale: 'Showing the last good data.',
				up: 'Up',
				down: 'Down'
			},
			config.labels || {}
		);
		return config;
	}

	function valueNode(cell) {
		var value = cell.querySelector('[data-cokama-live-value]');
		if (value) {
			return value;
		}
		value = document.createElement('span');
		value.setAttribute('data-cokama-live-value', '');
		while (cell.firstChild) {
			value.appendChild(cell.firstChild);
		}
		cell.appendChild(value);
		return value;
	}

	function findUpdated(table) {
		var scope = table.parentNode || table;
		return scope.querySelector('[data-cokama-live-updated]');
	}

	function setStatus(table, text, className) {
		var updated = findUpdated(table);
		if (updated) {
			updated.textContent = text;
		}
		if (className) {
			table.className = table.className.replace(/\bis-(stale|error)\b/g, '').replace(/\s+/g, ' ') + ' ' + className;
		} else {
			table.className = table.className.replace(/\bis-(stale|error)\b/g, '').replace(/\s+/g, ' ');
		}
	}

	function numeric(value) {
		if (typeof value === 'number') {
			return value;
		}
		var parsed = parseFloat(String(value).replace(/[^0-9.\-]/g, ''));
		return isNaN(parsed) ? null : parsed;
	}

	function flash(cell) {
		cell.className = cell.className.replace(/\bis-changed\b/g, '').replace(/\s+/g, ' ');
		cell.className += ' is-changed';
		window.setTimeout(function () {
			cell.className = cell.className.replace(/\s*\bis-changed\b/g, '');
		}, 2000);
	}

	function arrow(cell, direction, labels) {
		var existing = cell.querySelector('[data-cokama-live-arrow]');
		if (existing) {
			cell.removeChild(existing);
		}
		var marker = document.createElement('span');
		marker.setAttribute('data-cokama-live-arrow', '');
		marker.setAttribute('aria-hidden', 'true');
		marker.className = 'cokama-live-arrow is-' + direction;
		marker.textContent = direction === 'up' ? '\u25B2' : '\u25BC';
		marker.setAttribute('title', direction === 'up' ? labels.up : labels.down);
		cell.appendChild(marker);
		cell.className = cell.className.replace(/\bis-(up|down)\b/g, '').replace(/\s+/g, ' ') + ' is-' + direction;
	}

	function updateTable(table, payload, config) {
		var columns = payload.columns || [];
		var rows = payload.rows || [];
		var numericColumns = {};

		columns.forEach(function (column, index) {
			numericColumns[index] = ['number', 'money', 'percent', 'duration'].indexOf(column.type) !== -1;
		});

		for (var rowIndex = 0; rowIndex < rows.length; rowIndex++) {
			var row = rows[rowIndex] || [];
			for (var colIndex = 0; colIndex < row.length; colIndex++) {
				var cell = row[colIndex] || {};
				var target = table.querySelector('td[data-row="' + rowIndex + '"][data-col="' + colIndex + '"]');
				if (!target) {
					continue;
				}
				var node = valueNode(target);
				var text = cell.f === undefined || cell.f === null ? '' : String(cell.f);
				var oldValue = numeric(node.getAttribute('data-value'));
				var newValue = numeric(cell.v);

				if (node.textContent !== text) {
					node.textContent = text;
					flash(target);
					if (numericColumns[colIndex] && oldValue !== null && newValue !== null && oldValue !== newValue) {
						arrow(target, newValue > oldValue ? 'up' : 'down', config.labels);
					}
				}
				if (newValue !== null) {
					node.setAttribute('data-value', String(newValue));
				} else {
					node.removeAttribute('data-value');
				}

				if (cell.link) {
					var link = target.querySelector('a');
					if (link) {
						link.setAttribute('href', cell.link);
					}
				}
			}
		}

		if (payload.stale) {
			setStatus(table, config.labels.stale, 'is-stale');
		} else {
			setStatus(table, config.labels.updated.replace('%s', payload.last_updated_text || ''), '');
		}
	}

	function start(table) {
		var id = table.getAttribute('data-cokama-live');
		if (!id) {
			return;
		}
		var config = readConfig(table);
		var failures = 0;
		var etag = null;
		var timer = null;
		var stopped = false;

		function schedule(seconds) {
			if (stopped) {
				return;
			}
			if (timer) {
				window.clearTimeout(timer);
			}
			timer = window.setTimeout(poll, seconds * 1000);
		}

		function fail() {
			failures++;
			if (failures >= MAX_FAILURES) {
				stopped = true;
				setStatus(table, config.labels.error, 'is-error');
				return;
			}
			schedule(Math.min(config.interval * Math.pow(2, failures), MAX_BACKOFF));
		}

		function poll() {
			if (document.hidden) {
				schedule(config.interval);
				return;
			}

			var url = config.restUrl + encodeURIComponent(id);
			var request = new XMLHttpRequest();
			request.open('GET', url, true);
			request.timeout = 15000;
			if (etag) {
				request.setRequestHeader('If-None-Match', etag);
			}
			request.onload = function () {
				if (request.status === 304) {
					failures = 0;
					schedule(config.interval);
					return;
				}
				if (request.status === 404) {
					stopped = true;
					setStatus(table, config.labels.error, 'is-error');
					return;
				}
				if (request.status < 200 || request.status >= 300) {
					fail();
					return;
				}
				try {
					var payload = JSON.parse(request.responseText);
					updateTable(table, payload, config);
					etag = request.getResponseHeader('ETag') || etag;
					failures = 0;
					schedule(config.interval);
				} catch (error) {
					fail();
				}
			};
			request.onerror = fail;
			request.ontimeout = fail;
			request.send();
		}

		document.addEventListener('visibilitychange', function () {
			if (!document.hidden && !stopped) {
				poll();
			}
		});

		schedule(config.interval);
	}

	function init() {
		var tables = document.querySelectorAll('table[data-cokama-live]');
		for (var index = 0; index < tables.length; index++) {
			start(tables[index]);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
