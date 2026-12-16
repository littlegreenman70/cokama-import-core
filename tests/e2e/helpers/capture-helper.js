/**
 * Shared capture-only helper for every plugin's screenshot script.
 *
 * The CSS hides Elementor's licence banner on capture pages only. The
 * assertion checks both the DOM text and computed backgrounds in the page and
 * any same-origin iframe, so a pink "Activate Your License" bar can never
 * slip into a screenshot.
 */
const LICENSE_HIDE_CSS = [
	'.elementor-license-banner',
	'#elementor-notice-bar',
	'.e-notice-bar',
	'[class*="elementor-license"]',
	'[id*="elementor-notice"]',
	'[class*="license-banner"]',
	'[id*="license-banner"]',
].join(',') + '{display:none!important;visibility:hidden!important;height:0!important;overflow:hidden!important}';

/**
 * Add the shared capture-only CSS (plus any page-specific extra CSS).
 *
 * @param {import('@playwright/test').Page} page Page or frame.
 * @param {string} extra Additional CSS rules.
 * @return {Promise<void>}
 */
async function addCaptureCss(page, extra = '') {
	await page.addStyleTag({ content: LICENSE_HIDE_CSS + (extra ? '\n' + extra : '') });
}

/**
 * Assert that no visible Elementor licence text or pink licence bar exists.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string} label Optional capture label for the log line.
 * @return {Promise<object>} Proof counters.
 */
async function assertNoLicenceBar(page, label = '') {
	const proof = await page.evaluate(() => {
		const docs = [document];
		Array.from(document.querySelectorAll('iframe')).forEach((frame) => {
			try {
				if (frame.contentDocument) {
					docs.push(frame.contentDocument);
				}
			} catch (error) {
				// Cross-origin iframe cannot be inspected; no licence bar belongs to it.
			}
		});
		const badText = [];
		const pink = [];
		let checkedElements = 0;
		let checkedTextNodes = 0;
		docs.forEach((doc) => {
			const win = doc.defaultView || window;
			const visible = (node) => {
				if (!node || !node.getBoundingClientRect) {
					return false;
				}
				const style = win.getComputedStyle(node);
				const box = node.getBoundingClientRect();
				return style.display !== 'none' && style.visibility !== 'hidden' && Number(style.opacity) !== 0 && box.width > 0 && box.height > 0;
			};
			const walker = doc.createTreeWalker(doc.body || doc.documentElement, NodeFilter.SHOW_TEXT);
			let node;
			while ((node = walker.nextNode())) {
				const text = (node.nodeValue || '').trim();
				if (!text || !node.parentElement || !visible(node.parentElement)) {
					continue;
				}
				checkedTextNodes += 1;
				if (/Activate Your License|Activate your license|Sidebar Primary does not have any widget assigned/i.test(text)) {
					badText.push(text.slice(0, 160));
				}
			}
			(doc.body || doc.documentElement).querySelectorAll('*').forEach((element) => {
				if (!visible(element)) {
					return;
				}
				checkedElements += 1;
				const bg = win.getComputedStyle(element).backgroundColor || '';
				const match = bg.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([0-9.]+))?\)/);
				if (!match) {
					return;
				}
				const r = Number(match[1]);
				const g = Number(match[2]);
				const alpha = match[4] === undefined ? 1 : Number(match[4]);
				if (alpha > 0.05 && r > 180 && g < 80) {
					pink.push(element.tagName + '.' + element.className + ' ' + bg);
				}
			});
		});
		return { badText, pink, checkedElements, checkedTextNodes };
	});
	if (proof.badText.length) {
		throw new Error('Elementor licence text is visible' + (label ? ' (' + label + ')' : '') + ': ' + proof.badText.join(' | '));
	}
	if (proof.pink.length) {
		throw new Error('Pink/magenta licence background is visible' + (label ? ' (' + label + ')' : '') + ': ' + proof.pink.slice(0, 6).join(' | '));
	}
	console.log('SHARED CAPTURE CHECK' + (label ? ' ' + label : '') + ': no Elementor licence bar (text 0, pink 0, checked ' + proof.checkedElements + ' elements / ' + proof.checkedTextNodes + ' text nodes)');
	return proof;
}

module.exports = { LICENSE_HIDE_CSS, addCaptureCss, assertNoLicenceBar };
