// Shared dropdown presentation and lifecycle; no grid or application state.
const activeDropdowns = new Map();
let detachObserver = null;

export function isDropdownOpen(details) {
	if (!(details instanceof HTMLElement)) {
		return false;
	}

	if (details instanceof HTMLDetailsElement) {
		return details.open === true;
	}

	return details.classList.contains('mg-dropdown-open');
}

export function setFloatingDropdownOpen(details, isOpen) {
	if (!(details instanceof HTMLElement)) {
		return;
	}

	const open = isOpen === true;

	if (details instanceof HTMLDetailsElement) {
		details.open = open;
		return;
	}

	if (details.classList.contains('mg-dropdown-open') === open) {
		return;
	}

	details.classList.toggle('mg-dropdown-open', open);
	details.dispatchEvent(new CustomEvent('mgdropdown:toggle', {
		detail: { open }
	}));
}

function clamp(value, min, max) {
	return Math.max(min, Math.min(value, max));
}

function resolveHorizontalAlignment(triggerRect, menuWidth, preferredAlign, bounds) {
	const availableStart = bounds.right - triggerRect.left;
	const availableEnd = triggerRect.right - bounds.left;
	let align = preferredAlign === 'start' ? 'start' : 'end';

	if (align === 'start' && menuWidth > availableStart && availableEnd > availableStart) {
		align = 'end';
	}

	if (align === 'end' && menuWidth > availableEnd && availableStart > availableEnd) {
		align = 'start';
	}

	return align;
}

function storeOriginalMenuMount(menu, details) {
	if (!(menu instanceof HTMLElement)) {
		return;
	}

	if (!menu._mgOriginalMount) {
		menu._mgOriginalMount = {
			parent: menu.parentNode || null,
			nextSibling: menu.nextSibling || null
		};
	}

	if (details instanceof HTMLElement) {
		menu._mgDropdownOwner = details;
	}
}

function removeMenuFromCurrentParent(menu) {
	if (!(menu instanceof HTMLElement)) {
		return;
	}

	if (menu.parentNode) {
		menu.parentNode.removeChild(menu);
	}
}

function mountMenu(menu, details, root) {
	if (!(menu instanceof HTMLElement)) {
		return;
	}

	storeOriginalMenuMount(menu, details);

	if (menu.parentNode !== root) {
		root.appendChild(menu);
	}
}

function restoreMenuMount(menu) {
	if (!(menu instanceof HTMLElement)) {
		return;
	}

	const originalMount = menu._mgOriginalMount;

	if (!originalMount?.parent || !originalMount.parent.isConnected) {
		removeMenuFromCurrentParent(menu);
		return;
	}

	if (originalMount.nextSibling && originalMount.nextSibling.parentNode === originalMount.parent) {
		originalMount.parent.insertBefore(menu, originalMount.nextSibling);
		return;
	}

	originalMount.parent.appendChild(menu);
}

function positionFloatingDropdown(details, summary, menu, preferredAlign, preferredVertical, root) {
	if (!(details instanceof HTMLElement) || !(summary instanceof HTMLElement) || !(menu instanceof HTMLElement)) {
		return;
	}

	if (!isDropdownOpen(details) || !details.isConnected || !summary.isConnected) {
		return;
	}

	const margin = 8;
	const gap = 4;
	const triggerRect = summary.getBoundingClientRect();
	const rootRect = root === document.body ? null : root.getBoundingClientRect();
	const bounds = {
		left: Math.max(0, rootRect?.left ?? 0) + margin,
		top: Math.max(0, rootRect?.top ?? 0) + margin,
		right: Math.min(window.innerWidth, rootRect?.right ?? window.innerWidth) - margin,
		bottom: Math.min(window.innerHeight, rootRect?.bottom ?? window.innerHeight) - margin
	};

	const scrollTop = menu.scrollTop;
	menu.classList.add('mg-dropdown-menu-floating');
	menu.style.position = root === document.body ? 'fixed' : 'absolute';
	menu.style.left = '0px';
	menu.style.top = '0px';
	menu.style.maxHeight = '';
	menu.style.overflowY = 'auto';

	// A scoped root (e.g. a translated modal) has a different coordinate origin.
	const origin = menu.getBoundingClientRect();
	const availableWidth = Math.max(0, bounds.right - bounds.left);
	menu.style.maxWidth = '';
	menu.style.minWidth = '';
	const style = window.getComputedStyle(menu);
	const maxWidth = parseFloat(style.maxWidth);
	const minWidth = parseFloat(style.minWidth);
	if (root !== document.body || menu.offsetWidth > availableWidth) {
		menu.style.maxWidth = `${Math.min(Number.isFinite(maxWidth) ? maxWidth : availableWidth, availableWidth)}px`;
		menu.style.minWidth = `${Math.min(Number.isFinite(minWidth) ? minWidth : 180, availableWidth)}px`;
	}
	const menuWidth = Math.ceil(menu.offsetWidth || parseFloat(window.getComputedStyle(menu).minWidth) || 180);
	const align = resolveHorizontalAlignment(triggerRect, menuWidth, preferredAlign, bounds);

	const naturalHeight = menu.scrollHeight + (menu.offsetHeight - menu.clientHeight);
	const availableBelow = Math.max(0, bounds.bottom - triggerRect.bottom - gap);
	const availableAbove = Math.max(0, triggerRect.top - bounds.top - gap);
	const openUpward = (preferredVertical === 'up' && availableAbove > 0)
		|| (naturalHeight > availableBelow && availableAbove > availableBelow);
	const maxHeight = Math.max(0, openUpward ? availableAbove : availableBelow);

	menu.style.maxHeight = `${Math.round(maxHeight)}px`;
	menu.style.overflowY = 'auto';

	const measuredHeight = Math.min(Math.ceil(menu.offsetHeight || maxHeight), maxHeight);

	let left = align === 'start'
		? triggerRect.left
		: triggerRect.right - menuWidth;

	left = clamp(left, bounds.left, bounds.right - menuWidth);

	let top = openUpward
		? triggerRect.top - gap - measuredHeight
		: triggerRect.bottom + gap;

	top = clamp(top, bounds.top, bounds.bottom - measuredHeight);

	menu.style.left = `${Math.round(left - origin.left)}px`;
	menu.style.top = `${Math.round(top - origin.top)}px`;
	menu.style.maxHeight = `${Math.round(maxHeight)}px`;
	menu.dataset.mgDropdownAlign = align;
	menu.dataset.mgDropdownVertical = openUpward ? 'up' : 'down';
	menu.scrollTop = scrollTop;
}

function resetFloatingDropdown(menu) {
	if (!(menu instanceof HTMLElement)) {
		return;
	}

	menu.classList.remove('mg-dropdown-menu-floating');
	menu.style.position = '';
	menu.style.left = '';
	menu.style.top = '';
	menu.style.maxHeight = '';
	menu.style.maxWidth = '';
	menu.style.minWidth = '';
	menu.style.overflowY = '';
	delete menu.dataset.mgDropdownAlign;
	delete menu.dataset.mgDropdownVertical;
}

function cleanupFloatingDropdownMenu(menu) {
	if (!(menu instanceof HTMLElement)) {
		return;
	}

	resetFloatingDropdown(menu);
	restoreMenuMount(menu);
}

export function cleanupDetachedFloatingDropdowns() {
	activeDropdowns.forEach((cleanup, owner) => {
		if (!owner.isConnected || !isDropdownOpen(owner)) {
			cleanup();
		}
	});
}

function observeDetachedDropdowns() {
	if (!detachObserver) {
		detachObserver = new MutationObserver(cleanupDetachedFloatingDropdowns);
		detachObserver.observe(document.body, { childList: true, subtree: true });
	}
}

function stopObservingDetachedDropdowns() {
	if (activeDropdowns.size === 0 && detachObserver) {
		detachObserver.disconnect();
		detachObserver = null;
	}
}

function getFocusableElements(menu) {
	return Array.from(menu.querySelectorAll('button, a[href], input, select, textarea, [tabindex]'))
		.filter(element => !element.disabled && element.tabIndex >= 0 && element.getClientRects().length > 0);
}

/** Populate an action with a caller-owned decorative icon node and translated label. */
export function appendMenuActionContent(button, label, icon = null) {
	if (icon) button.appendChild(icon);
	const text = document.createElement('span');
	text.className = 'mg-menu-action-label';
	text.textContent = label;
	button.appendChild(text);
}

/**
 * Attach to a native details/summary or a wrapper and button. The caller owns
 * content and action state. mountRoot may be a positioned, unscaled container
 * (for example a dialog); otherwise the menu floats in the document body or
 * the containing native fullscreen element. preferredVertical: "auto" (default)
 * or "up" to prefer the available space above the trigger. onToggle receives the open state
 * only for connected owners, so removing a rendered view does not change its
 * application-level preference. Existing native details.open remains supported.
 */
export function attachFloatingDropdown(details, {
	summary,
	menu,
	preferredAlign = 'end',
	preferredVertical = 'auto',
	mountRoot = null,
	onToggle = null
}) {
	if (!(details instanceof HTMLElement) || !(summary instanceof HTMLElement) || !(menu instanceof HTMLElement)) {
		return details;
	}

	let rafId = 0;
	let root = null;
	let mounted = false;
	let resizeObserver = null;
	const native = details instanceof HTMLDetailsElement;
	storeOriginalMenuMount(menu, details);
	cleanupDetachedFloatingDropdowns();
	menu.classList.add('mg-dropdown-menu');
	if (menu.id) summary.setAttribute('aria-controls', menu.id);

	const requestPosition = () => {
		window.cancelAnimationFrame(rafId);
		rafId = window.requestAnimationFrame(() => {
			positionFloatingDropdown(details, summary, menu, preferredAlign, preferredVertical, root);
		});
	};

	const onWindowScroll = event => {
		// Scrolling the menu itself does not move its anchor.
		if (event.target instanceof Node && menu.contains(event.target)) return;
		requestPosition();
	};

	const closeDropdown = (focus = false) => {
		setFloatingDropdownOpen(details, false);
		if (focus && summary.isConnected) summary.focus({ preventScroll: true });
	};

	const onDocumentPointerDown = (event) => {
		const target = event.target;
		if (!(target instanceof Node) || details.contains(target) || menu.contains(target)) return;
		closeDropdown();
	};

	const onDocumentKeyDown = (event) => {
		if (!isDropdownOpen(details) || !details.isConnected) return;
		if (event.key === 'Escape') {
			event.preventDefault();
			event.stopImmediatePropagation();
			closeDropdown(true);
			return;
		}
		if (event.key !== 'Tab') return;
		const focusable = getFocusableElements(menu);
		if (focusable.length === 0) return;
		const active = document.activeElement;
		if (active === summary && !event.shiftKey) {
			event.preventDefault();
			focusable[0].focus();
		} else if (active === focusable[0] && event.shiftKey) {
			event.preventDefault();
			summary.focus();
		} else if (active === focusable[focusable.length - 1] && !event.shiftKey && !details.contains(menu)) {
			// Return to the trigger's DOM order, not the portal's position at the end of the page.
			summary.focus();
			closeDropdown();
		}
	};

	const cleanup = () => {
		if (!mounted) return;
		mounted = false;
		window.cancelAnimationFrame(rafId);
		if (resizeObserver) {
			resizeObserver.disconnect();
			resizeObserver = null;
		}
		window.removeEventListener('resize', requestPosition);
		window.removeEventListener('scroll', onWindowScroll, true);
		document.removeEventListener('pointerdown', onDocumentPointerDown, true);
		document.removeEventListener('keydown', onDocumentKeyDown, true);
		activeDropdowns.delete(details);
		stopObservingDetachedDropdowns();
		cleanupFloatingDropdownMenu(menu);
		if (!native) menu.hidden = true;
	};

	const handleToggle = () => {
		const open = isDropdownOpen(details);
		summary.setAttribute('aria-expanded', open ? 'true' : 'false');
		if (!native) menu.hidden = !open;
		if (!details.isConnected) {
			cleanup();
			return;
		}
		if (onToggle) onToggle(open);
		if (open) {
			if (mounted) return;
			cleanupDetachedFloatingDropdowns();
			root = mountRoot || (document.fullscreenElement?.contains(details) ? document.fullscreenElement : document.body);
			mountMenu(menu, details, root);
			mounted = true;
			activeDropdowns.set(details, cleanup);
			observeDetachedDropdowns();
			window.addEventListener('resize', requestPosition);
			window.addEventListener('scroll', onWindowScroll, true);
			document.addEventListener('pointerdown', onDocumentPointerDown, true);
			document.addEventListener('keydown', onDocumentKeyDown, true);
			if (typeof ResizeObserver !== 'undefined') {
				resizeObserver = new ResizeObserver(requestPosition);
				resizeObserver.observe(summary);
				resizeObserver.observe(menu);
				if (root !== document.body) resizeObserver.observe(root);
			}
			// Position synchronously so the first keyboard tab sees the visible content.
			positionFloatingDropdown(details, summary, menu, preferredAlign, preferredVertical, root);
		} else {
			cleanup();
		}
	};

	details.addEventListener(native ? 'toggle' : 'mgdropdown:toggle', handleToggle);
	if (!native) {
		menu.hidden = !isDropdownOpen(details);
		summary.addEventListener('click', (event) => {
			event.preventDefault();
			event.stopPropagation();
			setFloatingDropdownOpen(details, !isDropdownOpen(details));
		});
		summary.addEventListener('keydown', (event) => {
			if (event.target !== summary || !['Enter', ' '].includes(event.key)) return;
			event.preventDefault();
			event.stopPropagation();
			setFloatingDropdownOpen(details, !isDropdownOpen(details));
		});
	}
	details.addEventListener('click', event => event.stopPropagation());
	if (native) summary.addEventListener('click', event => event.stopPropagation());
	summary.setAttribute('aria-expanded', isDropdownOpen(details) ? 'true' : 'false');
	return details;
}
