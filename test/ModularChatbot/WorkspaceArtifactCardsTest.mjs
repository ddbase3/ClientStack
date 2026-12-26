import test from 'node:test';
import assert from 'node:assert/strict';
import { ConversationPlugin, isWorkspaceSkillPackage, workspaceArtifactReference } from '../../assets/modularchatbot/plugins/ConversationPlugin.js';
import { ChatbotEventBus } from '../../assets/modularchatbot/core/ChatbotEventBus.js';
import { FileManager } from '../../assets/filemanager/FileManager.js';

const endpoint = new URL('https://xrm.example/chatbotconversationworkspaceoutput.php?config_group=chatbot&config_name=default');
const conversationId = 'conversation-test';
const token = etag => 'b64u.' + Buffer.from(etag, 'utf8').toString('base64url');
const artifact = (n, filename) => ({
	id: '12345678-1234-1234-1234-' + String(n).padStart(12, '0'),
	filename, etag: '"file-revision-' + n + '"', sha256: String(n).repeat(64), size_bytes: 5993
});
const pdf = artifact(1, 'report.pdf');
const zip = artifact(2, 'archive.zip');
const skill = artifact(3, 'umsatzanalyse-skill.zip');
const href = (item, conversation = conversationId) => {
	const url = new URL(endpoint);
	url.searchParams.set('conversation_id', conversation);
	url.searchParams.set('workspace_action', 'download');
	url.searchParams.set('artifact_id', item.id);
	url.searchParams.set('etag', item.etag);
	return url.href;
};

test('only the configured host, chatbot, conversation, action and exact revision are eligible', () => {
	const before = globalThis.window;
	globalThis.window = { location: new URL('https://xrm.example/chat.php') };
	try {
		assert.deepEqual(workspaceArtifactReference(endpoint, conversationId, href(skill)), { id: skill.id, etag: skill.etag });
		assert.deepEqual(workspaceArtifactReference(endpoint, conversationId, href(skill).replace('https://xrm.example/', '')), { id: skill.id, etag: skill.etag });
		assert.deepEqual(workspaceArtifactReference(endpoint, conversationId, href({...skill, etag: token(skill.etag)})), { id: skill.id, etag: skill.etag });
		for (const etag of ['"r1"', '"opaque-ä/+😀"', '"!#%+/?=\\~"']) {
			const item = { ...skill, etag };
			const coded = href({ ...item, etag: token(etag) });
			assert.deepEqual(workspaceArtifactReference(endpoint, conversationId, coded), { id: skill.id, etag });
			assert.deepEqual(workspaceArtifactReference(endpoint, conversationId, href(item)), { id: skill.id, etag });
		}
		for (const invalid of [
			href({...skill, etag: token(skill.etag) + '='}),
			href({...skill, etag: 'b64u.'}),
			href({...skill, etag: 'b64u.InIxIh'}),
			href({...skill, etag: token('W/"r1"')}),
			href({...skill, etag: token('"r1"\n')}),
			href({...skill, etag: skill.etag.slice(1,-1)}),
			href(skill, 'other-chat'), href(skill).replace('default', 'other'),
			href(skill).replace('xrm.example', 'external.example'),
			href(skill).replace('workspace_action=download', 'workspace_action=install_artifact'),
			href(skill) + '&artifact_id=' + pdf.id,
			href(skill) + '#fragment', 'https://xrm.example/report.pdf'
		]) assert.equal(workspaceArtifactReference(endpoint, conversationId, invalid), null);
		assert.equal(workspaceArtifactReference(endpoint, '', href(skill)), null);
	} finally { globalThis.window = before; }
});

test('ILIAS artifact links retain the full revision without sending quotes', () => {
	const host = new URL('https://ilias.example/ilias11/index.php?baseClass=ilUIPluginRouterGUI&cmdClass=ilBase3IliasAdapterAjaxGUI&cmd=dispatch&name=chatbotconversationworkspaceoutput&out=php&config_group=uihk-chatbot&config_name=default');
	const etag = '"ba226f6ad86c357d487dab17d6b5560aa503549258c49f95af22d89e944acf2f"';
	const url = new URL(host);
	url.searchParams.set('workspace_action', 'download');
	url.searchParams.set('conversation_id', conversationId);
	url.searchParams.set('artifact_id', pdf.id);
	url.searchParams.set('etag', token(etag));
	const before = globalThis.window;
	globalThis.window = { location: new URL('https://ilias.example/ilias11/index.php') };
	try {
		const sanitized = url.searchParams.get('etag').replaceAll('"', '');
		assert.equal(sanitized, token(etag));
		assert.match(sanitized, /^b64u\.[A-Za-z0-9_-]+$/);
		assert.deepEqual(workspaceArtifactReference(host, conversationId, url.href), { id: pdf.id, etag });
		assert.equal(workspaceArtifactReference(host, 'foreign-chat', url.href), null);
		url.searchParams.set('etag', etag);
		assert.deepEqual(workspaceArtifactReference(host, conversationId, url.href), { id: pdf.id, etag });
		url.searchParams.set('etag', etag.replaceAll('"', ''));
		assert.equal(workspaceArtifactReference(host, conversationId, url.href), null);
	} finally { globalThis.window = before; }
});

test('ordinary ZIP, PDF and Excel downloads do not offer the skill operation', () => {
	for (const file of ['report.pdf', 'report.xlsx', 'archive.zip', 'skill.txt', 'skill.zip.exe']) assert.equal(isWorkspaceSkillPackage(file), false);
	for (const file of ['skill.zip', 'umsatzanalyse-skill.zip', 'REPORT-SKILL.ZIP']) assert.equal(isWorkspaceSkillPackage(file), true);
});

// Minimal DOM for exercising the real conversation plugin without adding a DOM dependency.
class Element {
	constructor(tag) {
		this.tag = tag;
		this.children = [];
		this.parentElement = null;
		this.attributes = {};
		this.listeners = {};
		this.classList = {
			contains: name => String(this.className || '').split(' ').includes(name),
			add: name => { if (!this.classList.contains(name)) this.className = [this.className, name].filter(Boolean).join(' '); },
			remove: name => { this.className = String(this.className || '').split(' ').filter(value => value !== name).join(' '); },
			toggle: (name, value) => value ? this.classList.add(name) : this.classList.remove(name)
		};
		this.style = {};
		this.dataset = {};
		this.scrollTop = 0;
		this.textContent = '';
	}
	setAttribute(key, value) { this.attributes[key] = value; }
	getAttribute(key) { return this.attributes[key] ?? null; }
	removeAttribute(key) { delete this.attributes[key]; if (key === 'value') delete this.value; }
	addEventListener(type, handler) { this.listeners[type] = handler; }
	appendChild(child) { this.append(child); }
	append(...children) {
		for (const child of children) {
			child.parentElement?.removeChild(child);
			this.children.push(child);
			child.parentElement = this;
		}
	}
	removeChild(child) { this.children.splice(this.children.indexOf(child), 1); child.parentElement = null; }
	insertBefore(child, next) {
		child.parentElement?.removeChild(child);
		this.children.splice(this.children.indexOf(next), 0, child);
		child.parentElement = this;
	}
	get parentNode() { return this.parentElement; }
	get nextSibling() { return this.parentElement?.children[this.parentElement.children.indexOf(this) + 1] || null; }
	dispatchEvent(event) { this.listeners[event.type]?.(event); }
	contains(child) { return child === this || Boolean(child && this.children.some(element => element.contains(child))); }
	focus() { document.activeElement = this; }
	get offsetWidth() { return 400; }
	get offsetHeight() { return Math.min(140, parseFloat(this.style.maxHeight) || 140); }
	get scrollHeight() { return 140; }
	get clientHeight() { return this.offsetHeight; }
	getBoundingClientRect() {
		if (this.tag === 'root') return { left: 0, top: 0, right: 900, bottom: 900 };
		if (this.classList.contains('base3-chatbot-control')) return { left: 120, top: 500, right: 164, bottom: 544 };
		return { left: parseFloat(this.style.left) || 0, top: parseFloat(this.style.top) || 0 };
	}
	replaceChildren(...children) { for (const child of this.children) child.parentElement = null; this.children = []; this.append(...children); }
	replaceWith(child) {
		const parent = this.parentElement;
		parent.children[parent.children.indexOf(this)] = child;
		child.parentElement = parent;
		this.parentElement = null;
	}
	closest(selector) {
		for (let element = this; element; element = element.parentElement) {
			if (element.className === selector.slice(1)) return element;
		}
		return null;
	}
	get isConnected() { return this.tag === 'root' || Boolean(this.parentElement?.isConnected); }
	findAll(predicate) { return this.children.flatMap(child => [...(predicate(child) ? [child] : []), ...child.findAll(predicate)]); }
	querySelectorAll() { return this.findAll(child => child.tag === 'a' && child.getAttribute('href')); }
	click(trusted = true) { return this.listeners.click?.({ isTrusted: trusted, preventDefault() {}, stopPropagation() {} }); }
}

test('published files share cards and install only through an explicit confirmed host operation', async () => {
	const originals = { document: globalThis.document, window: globalThis.window, fetch: globalThis.fetch, XMLHttpRequest: globalThis.XMLHttpRequest, HTMLElement: globalThis.HTMLElement, HTMLDetailsElement: globalThis.HTMLDetailsElement, Node: globalThis.Node, MutationObserver: globalThis.MutationObserver, ResizeObserver: globalThis.ResizeObserver };
	const root = new Element('root');
	const messages = new Element('messages');
	const composer = new Element('composer');
	root.append(messages, composer);
	const addLink = (url, text) => {
		const link = new Element('a');
		link.setAttribute('href', url);
		link.textContent = text;
		messages.append(link);
		return link;
	};
	const plain = addLink('https://elsewhere.example/report.pdf', 'External');
	const stale = addLink(href({ ...skill, etag: '"stale"' }), 'Stale');
	const foreign = addLink(href(skill, 'other-conversation'), 'Other chat');
	const ordinary = addLink(href(pdf), 'Untrusted model name');
	addLink(href(zip), 'ZIP');
	addLink(href(skill), 'Skill');
	let activeId = conversationId;
	let confirms = true;
	let sending = false;
	let denied = false;
	let refreshDenied = false;
	let deleteDenied = false;
	const removedInputs = new Set();
	let catalog = '"catalog-before"';
	let section;
	const requests = [];
	const events = new ChatbotEventBus();
	const state = {
		available: true, busy: false, unsubscribe: [],
		options: {
			urls: { workspace: endpoint.href },
			icons: { file: '/icons/file-earmark.svg', download: '/icons/download.svg', workspaceDelete: '/icons/trash.svg', install: '/icons/box-arrow-in-down.svg' },
			strings: {
				workspaceFiles: 'Files', workspaceInput: 'Input', workspaceOutput: 'Output', workspaceInputEmpty: 'No inputs', workspaceEmpty: 'No outputs', workspaceDownload: 'Download', workspaceInstall: 'Install',
				workspaceConfirmInstall: 'Confirm', workspaceInstalled: 'Installed',
				workspaceDelete: 'Delete file', workspaceConfirmDelete: 'Delete input?', workspaceDeleted: 'Deleted:', workspaceRefreshFailed: 'Refresh failed.',
				workspaceFailed: 'Failed', workspaceUploading: 'Uploading:', workspaceUploadProcessing: 'Processing:', workspaceUploaded: 'Uploaded:', busy: 'Busy'
			}
		}
	};
	const controller = new AbortController();
	const context = {
		getConversationId: () => activeId,
		isSending: () => sending,
		events, signal: controller.signal,
		chatbot: { root, elements: { messages, composer }, instanceId: 'test', announce() {} },
		ui: { addElement(_slot, _id, element) { section = element; root.append(element); } }
	};
	const settle = async () => { for (let i = 0; i < 30 && state.busy; i++) await new Promise(resolve => setImmediate(resolve)); assert.equal(state.busy, false); };
	const documentEvents = {};
	globalThis.document = {
		createElement: tag => new Element(tag), body: root,
		addEventListener: (type, listener) => { documentEvents[type] = listener; },
		removeEventListener: type => { delete documentEvents[type]; }
	};
	globalThis.HTMLElement = Element;
	globalThis.Node = Element;
	globalThis.HTMLDetailsElement = class extends Element {};
	globalThis.MutationObserver = class { observe() {} disconnect() {} };
	globalThis.ResizeObserver = undefined;
	globalThis.window = {
		location: new URL('https://xrm.example/chat.php'), confirm: () => confirms,
		innerWidth: 900, innerHeight: 900, getComputedStyle: () => ({ maxWidth: '480px', minWidth: '0px' }),
		addEventListener() {}, removeEventListener() {}, cancelAnimationFrame() {}
	};
	globalThis.fetch = async (url, options) => {
		assert.equal(url.href, endpoint.href);
		assert.equal(options.method, 'POST');
		assert.equal(options.credentials, 'same-origin');
		assert.equal(options.headers['X-BASE3-Workspace'], '1');
		const values = Object.fromEntries(options.body);
		requests.push(values);
		if (values.area === 'input') {
			if (values.workspace_action === 'delete') {
				assert.equal(values.etag, token('"input-revision"'));
				if (!deleteDenied) removedInputs.add(values.path);
				return { ok: !deleteDenied, json: async () => ({ ok: !deleteDenied, data: { deleted: !deleteDenied, path: values.path } }) };
			}
			const file = { filename: values.cursor ? 'nested/import.txt' : 'input.csv',
				path: values.cursor ? 'input/nested/import.txt' : 'input/input.csv', size_bytes: 12, etag: '"input-revision"' };
			return { ok: !refreshDenied, json: async () => ({ ok: !refreshDenied, data: {
				items: removedInputs.has(file.path) ? [] : [file], next_cursor: values.cursor ? null : 'input-page'
			} }) };
		}
		const install = values.workspace_action === 'install_artifact';
		if (install && !denied) catalog = '"catalog-after"';
		const ok = install ? !denied : !refreshDenied;
		return { ok, json: async () => ({
			ok,
			data: install ? { installed: true } : {
				catalog_etag: catalog,
				items: values.cursor ? [skill] : [pdf, zip],
				next_cursor: values.cursor ? null : 'second-page'
			}
		}) };
	};
	const fileRequests = [];
	globalThis.XMLHttpRequest = class extends EventTarget {
		upload = new EventTarget();
		open(method, url) { assert.equal(method, 'POST'); assert.equal(url, endpoint.href); }
		setRequestHeader(key, value) { assert.equal(key, 'X-BASE3-Workspace'); assert.equal(value, '1'); }
		send(body) {
			assert.equal(this.responseType, 'json');
			const values = Object.fromEntries(body);
			requests.push(values);
			fileRequests.push(this);
		}
		progress(loaded, total, lengthComputable = true) {
			this.upload.dispatchEvent(Object.assign(new Event('progress'), { loaded, total, lengthComputable }));
		}
		processing() { this.upload.dispatchEvent(new Event('load')); }
		respond(status, response) { this.status = status; this.response = response; this.dispatchEvent(new Event('load')); }
		abort() { this.dispatchEvent(new Event('abort')); }
	};
	const cards = container => container.findAll(child => child.classList.contains('base3-chatbot-artifact'));
	const actions = container => container.findAll(child => child.classList.contains('base3-chatbot-artifact-install'));
	const status = container => container.findAll(child => child.className === 'base3-chatbot-artifact-status')[0];
	const mutations = () => requests.filter(request => request.workspace_action === 'install_artifact');
	try {
		await ConversationPlugin.installWorkspace(context, state, value => { state.busy = value; });
		await settle();
		assert.equal(requests.length, 2, 'resolve existing links via the same paginated list');
		assert.equal(cards(messages).length, 3);
		assert.equal(cards(section).length, 3);
		assert.equal(actions(messages).length, 1);
		assert.equal(actions(section).length, 1);
		assert.ok(plain.isConnected && stale.isConnected && foreign.isConnected && !ordinary.isConnected);
		assert.equal(cards(messages)[0].findAll(element => element.className === 'base3-chatbot-artifact-name')[0].textContent, pdf.filename);
		const download = cards(messages)[0].findAll(element => element.className === 'base3-chatbot-artifact-download')[0];
		assert.equal(new URL(download.href).searchParams.get('etag'), token(pdf.etag));
		assert.match(download.getAttribute('aria-label'), /^Download: report\.pdf,/);
		assert.equal(download.findAll(element => element.className === 'base3-chatbot-artifact-download-icon')[0].src, '/icons/download.svg');
		assert.equal(download.findAll(element => element.className === 'base3-chatbot-artifact-icon')[0].src, '/icons/file-earmark.svg');
		// The actual shared dropdown mounts outside the composer and prefers upward
		// even when a short menu would also fit below.
		const trigger = section.children[0];
		const menu = section.children[1];
		trigger.click();
		await settle();
		assert.equal(menu.parentNode, root);
		assert.equal(menu.hidden, false);
		assert.equal(trigger.getAttribute('aria-expanded'), 'true');
		assert.equal(menu.dataset.mgDropdownVertical, 'up');
		assert.ok(parseFloat(menu.style.top) < 500);
		const inputPanel = menu.findAll(element => element.getAttribute('role') === 'tabpanel')[0];
		const outputPanel = menu.findAll(element => element.getAttribute('role') === 'tabpanel')[1];
		assert.equal(inputPanel.hidden, false);
		assert.equal(outputPanel.hidden, true);
		assert.equal(cards(inputPanel).length, 1);
		const inputLink = cards(inputPanel)[0].children[0];
		const inputUrl = new URL(inputLink.href);
		assert.equal(inputUrl.searchParams.get('area'), 'input');
		assert.equal(inputUrl.searchParams.get('path'), 'input/input.csv');
		assert.equal(inputUrl.searchParams.get('etag'), token('"input-revision"'));
		assert.equal(actions(inputPanel).length, 0);
		inputPanel.children[2].click();
		await settle();
		assert.equal(cards(inputPanel).length, 2);
		assert.equal(requests.at(-1).area, 'input');
		assert.equal(requests.at(-1).cursor, 'input-page');
		const tabs = menu.findAll(element => element.getAttribute('role') === 'tab');
		const deletes = container => container.findAll(child => child.classList.contains('base3-chatbot-artifact-delete'));
		const deletions = () => requests.filter(request => request.workspace_action === 'delete');
		assert.equal(deletes(inputPanel).length, 2);
		assert.equal(deletes(outputPanel).length, 0);
		assert.equal(deletes(messages).length, 0);
		let control = deletes(inputPanel)[1];
		assert.equal(control.getAttribute('aria-label'), 'Delete file: nested/import.txt');
		assert.equal(control.children[0].src, '/icons/trash.svg');
		control.click(false);
		confirms = false;
		control.click();
		confirms = true;
		sending = true;
		control.click();
		await settle();
		sending = false;
		assert.equal(deletions().length, 0);
		deleteDenied = true;
		control.focus();
		control.click();
		await settle();
		assert.equal(deletions().length, 1);
		assert.equal(cards(inputPanel).length, 2, 'denial leaves the visible input intact');
		assert.equal(document.activeElement, control);
		deleteDenied = false;
		control.click();
		await settle();
		assert.deepEqual(deletions()[1], {
			conversation_id: conversationId, workspace_action: 'delete',
			area: 'input', path: 'input/nested/import.txt', etag: token('"input-revision"')
		});
		assert.equal(document.activeElement, tabs[0]);
		assert.equal(cards(inputPanel).length, 1, 'successful deletion refreshes input from the first page');
		inputPanel.children[2].click();
		await settle();
		assert.equal(cards(inputPanel).length, 1, 'deleted file is absent from the next page');
		control.click();
		assert.equal(deletions().length, 2, 'detached control cannot delete again');
		// A failed refresh after provider confirmation must not repeat the mutation.
		const lastInputControl = deletes(inputPanel)[0];
		lastInputControl.focus();
		refreshDenied = true;
		lastInputControl.click();
		await settle();
		assert.equal(deletions().length, 3);
		assert.equal(cards(inputPanel).length, 0);
		assert.equal(document.activeElement, tabs[0]);
		const workspaceStatus = menu.findAll(element => element.className === 'base3-chatbot-workspace-status')[0];
		assert.equal(workspaceStatus.textContent, 'Deleted: input.csv Refresh failed.');
		lastInputControl.click();
		assert.equal(deletions().length, 3);
		refreshDenied = false;
		assert.equal(cards(outputPanel).length, 3);
		tabs[1].click();
		assert.equal(inputPanel.hidden, true);
		assert.equal(outputPanel.hidden, false);
		assert.equal(tabs[1].getAttribute('aria-selected'), 'true');
		assert.equal(cards(outputPanel).length, 3, 'unresolved historical links traverse the artifact pages independently');
		assert.equal(outputPanel.children[2].hidden, true);
		assert.ok(requests.some(request => request.cursor === 'second-page' && request.area === undefined));
		documentEvents.keydown({ key: 'Escape', preventDefault() {}, stopImmediatePropagation() {} });
		assert.equal(menu.hidden, true);
		assert.equal(menu.parentNode, section);
		assert.equal(document.activeElement, trigger);
		// The root (not only the composer) is the same upload path for a file drop.
		assert.equal(composer.listeners.drop, undefined);
		assert.equal(typeof root.listeners.drop, 'function');
		const file = new File(['report'], 'dragged-skill.zip', { type: 'application/zip' });
		const fileTransfer = { types: ['Files'], files: [file] };
		let prevented = false;
		const dispatch = (type, dataTransfer, relatedTarget = null) => root.dispatchEvent({
			type, dataTransfer, relatedTarget,
			preventDefault() { prevented = true; }, stopPropagation() {}
		});
		dispatch('dragover', { types: ['text/plain'], files: [] });
		assert.equal(prevented, false);
		assert.equal(root.classList.contains('fm-dropzone-active'), false);
		dispatch('dragenter', fileTransfer);
		assert.equal(root.classList.contains('fm-dropzone-active'), true);
		dispatch('dragleave', fileTransfer, messages);
		assert.equal(root.classList.contains('fm-dropzone-active'), true);
		dispatch('dragleave', fileTransfer);
		assert.equal(root.classList.contains('fm-dropzone-active'), false);
		dispatch('dragenter', fileTransfer);
		dispatch('drop', fileTransfer);
		assert.equal(state.busy, true);
		const transfer = menu.findAll(element => element.className === 'base3-chatbot-workspace-transfer')[0];
		const [transferLabel, percentage, progress] = transfer.children;
		assert.equal(transfer.hidden, false);
		assert.equal(progress.getAttribute('aria-labelledby'), transferLabel.id);
		assert.equal(transferLabel.textContent, 'Uploading: dragged-skill.zip');
		assert.equal(progress.value, undefined);
		fileRequests[0].progress(25, 100);
		assert.equal(progress.value, 25);
		assert.equal(percentage.textContent, '25%');
		fileRequests[0].progress(5, 0, false);
		assert.equal(progress.value, undefined);
		assert.equal(percentage.textContent, '');
		fileRequests[0].processing();
		assert.equal(transferLabel.textContent, 'Processing: dragged-skill.zip');
		assert.equal(progress.value, undefined);
		assert.equal(state.busy, true);
		fileRequests[0].progress(100, 100);
		assert.equal(transferLabel.textContent, 'Processing: dragged-skill.zip');
		fileRequests[0].respond(200, { ok: true, data: {} });
		await settle();
		assert.equal(transfer.hidden, true);
		assert.equal(workspaceStatus.textContent, 'Uploaded: dragged-skill.zip');
		assert.equal(prevented, true);
		assert.equal(root.classList.contains('fm-dropzone-active'), false);
		assert.equal(menu.hidden, false);
		assert.equal(inputPanel.hidden, false);
		const uploads = () => requests.filter(request => request.workspace_action === 'upload');
		assert.equal(uploads().length, 1);
		assert.equal(uploads()[0].conversation_id, conversationId);
		assert.equal(uploads()[0].file.name, file.name);
		assert.equal(mutations().length, 0, 'dropping a skill ZIP never installs it');
		sending = true;
		dispatch('drop', fileTransfer);
		await settle();
		assert.equal(uploads().length, 1, 'a file drop uses the existing busy guard');
		sending = false;
		documentEvents.keydown({ key: 'Escape', preventDefault() {}, stopImmediatePropagation() {} });
		assert.equal(menu.hidden, true);
		const install = actions(messages)[0];
		assert.equal(install.classList.contains('mg-button'), true);
		assert.equal(install.classList.contains('base3-chatbot-workspace-action'), true);

		// Scripted click and cancelled dialog cannot mutate the catalog.
		install.click(false);
		confirms = false;
		install.click();
		assert.equal(mutations().length, 0);
		confirms = true;
		sending = true;
		install.click();
		await settle();
		assert.equal(mutations().length, 0);
		sending = false;
		denied = true;
		install.click();
		await settle();
		assert.equal(status(messages).textContent, 'Failed');
		assert.equal(mutations().length, 1);
		denied = false;
		refreshDenied = true;
		install.click();
		await settle();
		assert.equal(status(messages).textContent, 'Installed', 'a committed install stays successful even when refresh fails');
		assert.deepEqual(mutations()[1], {
			conversation_id: conversationId, workspace_action: 'install_artifact',
			artifact_id: skill.id, sha256: skill.sha256, catalog_etag: token('"catalog-before"')
		});
		refreshDenied = false;
		// Refresh and a new turn use the same presentation without nesting cards.
		addLink(href(skill), 'Another publication');
		events.emit('message:completed', { interaction: false, error: false });
		await settle();
		assert.equal(cards(messages).length, 4);
		assert.equal(actions(messages).length, 2);
		const fromPanel = actions(section)[0];
		fromPanel.click();
		await settle();
		assert.equal(mutations()[2].catalog_etag, token('"catalog-after"'));
		// An old, detached or out-of-scope control may never mutate a new chat.
		activeId = 'different-chat';
		messages.replaceChildren();
		events.emit('conversation:state-applied', { hydrated: true });
		install.click();
		control.click();
		await settle();
		assert.equal(mutations().length, 3);
		assert.equal(deletions().length, 3);
		assert.equal(cards(section).length, 0);
		const picker = menu.findAll(element => element.tag === 'input' && element.multiple)[0];
		picker.files = [new File(['a'], 'first.txt'), new File(['b'], 'second.txt')];
		picker.dispatchEvent({ type: 'change' });
		assert.equal(transferLabel.textContent, 'Uploading: first.txt (1/2)');
		assert.equal(fileRequests.length, 2);
		fileRequests[1].processing();
		fileRequests[1].respond(200, { ok: true, data: {} });
		await new Promise(resolve => setImmediate(resolve));
		assert.equal(transferLabel.textContent, 'Uploading: second.txt (2/2)');
		fileRequests[2].processing();
		fileRequests[2].respond(403, { ok: false });
		await settle();
		assert.equal(transfer.hidden, true);
		assert.equal(workspaceStatus.textContent, 'Failed');
		picker.files = [new File(['a'], 'network-error.txt')];
		picker.dispatchEvent({ type: 'change' });
		fileRequests[3].dispatchEvent(new Event('error'));
		await settle();
		assert.equal(transfer.hidden, true);
		assert.equal(workspaceStatus.textContent, 'Failed');
		const zipPicker = menu.findAll(element => element.tag === 'input' && !element.multiple)[0];
		zipPicker.files = [new File(['zip'], 'skill.zip')];
		zipPicker.dispatchEvent({ type: 'change' });
		await new Promise(resolve => setImmediate(resolve));
		assert.equal(requests.at(-1).workspace_action, 'install');
		assert.equal(requests.at(-1).catalog_etag, token(catalog));
		assert.equal(transferLabel.textContent, 'Uploading: skill.zip');
		fileRequests[4].processing();
		fileRequests[4].respond(200, { ok: true, data: {} });
		await settle();
		assert.equal(transfer.hidden, true);
		assert.equal(workspaceStatus.textContent, 'Installed');
		picker.files = [new File(['a'], 'aborted.txt')];
		picker.dispatchEvent({ type: 'change' });
		assert.equal(fileRequests.length, 6);
		const beforeAbort = requests.length;
		controller.abort();
		await settle();
		assert.equal(transfer.hidden, true);
		assert.equal(workspaceStatus.textContent, '');
		assert.equal(requests.length, beforeAbort, 'destroy aborts upload without refreshing');
	} finally {
		Object.assign(globalThis, originals);
	}
});

test('the existing FileManager drop zone still calls its own addFiles operation', () => {
	const old = globalThis.document;
	globalThis.document = { createElement: tag => new Element(tag) };
	try {
		const files = [new File(['data'], 'resource.txt')];
		const received = [];
		const manager = {
			mode: { name: 'collection' }, options: { upload: { accept: '' } },
			getString: key => key, addFiles: incoming => received.push(...incoming)
		};
		const surface = FileManager.prototype.renderDropZone.call(manager);
		const transfer = { types: ['Files'], files };
		surface.dispatchEvent({ type: 'dragenter', dataTransfer: transfer, preventDefault() {}, stopPropagation() {} });
		assert.equal(surface.classList.contains('fm-dropzone-active'), true);
		surface.dispatchEvent({ type: 'drop', dataTransfer: transfer, preventDefault() {}, stopPropagation() {} });
		assert.equal(surface.classList.contains('fm-dropzone-active'), false);
		assert.deepEqual(received, files);
	} finally { globalThis.document = old; }
});
