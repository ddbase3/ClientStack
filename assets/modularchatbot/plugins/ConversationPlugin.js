import { ConversationApi } from '../conversation/ConversationApi.js?build=hitl-lifecycle-1';
import { ConversationView } from '../conversation/ConversationView.js?build=responsive-panel-initial-2';
import { resolveReference } from './ReferencePlugin.js?build=conversation-draft-1';
import { encodeBase64Url } from '../utils/encoding.js';

function getReference(context) {
	return resolveReference(context);
}

function getStateConversation(state, conversationId) {
	return state.conversations.find((conversation) => conversation.id === conversationId) || null;
}

const WORKSPACE_REVISION_PREFIX = 'b64u.';

// Preserve every byte of the quoted strong ETag across host request normalization.
// The JSON listing and runtime continue to use the original opaque ETag.
function encodeWorkspaceRevision(etag) {
	if (typeof etag !== 'string' || etag.length < 3 || etag[0] !== '"' || etag.at(-1) !== '"'
		|| /[\x00-\x20\x22\x7f]/.test(etag.slice(1, -1))) {
		throw new TypeError('Invalid workspace revision');
	}
	return WORKSPACE_REVISION_PREFIX + encodeBase64Url(etag);
}

function decodeWorkspaceRevision(value) {
	if (!value.startsWith(WORKSPACE_REVISION_PREFIX)) {
		// A persisted link may still contain the full quoted original ETag.
		encodeWorkspaceRevision(value);
		return value;
	}
	const payload = value.slice(WORKSPACE_REVISION_PREFIX.length);
	if (!payload || /[^A-Za-z0-9_-]/.test(payload)) throw new TypeError('Invalid workspace revision');
	const bytes = atob(payload.replace(/-/g, '+').replace(/_/g, '/'));
	const etag = new TextDecoder('utf-8', { fatal: true, ignoreBOM: true })
		.decode(Uint8Array.from(bytes, byte => byte.charCodeAt(0)));
	if (encodeWorkspaceRevision(etag) !== value) throw new TypeError('Invalid workspace revision');
	return etag;
}

// The artifact list is authoritative for the file name, revision and size.
function artifactDownloadUrl(endpoint, conversationId, artifactId, revision) {
	const href = new URL(endpoint);
	href.searchParams.set('workspace_action', 'download');
	href.searchParams.set('conversation_id', conversationId);
	href.searchParams.set('artifact_id', artifactId);
	href.searchParams.set('etag', revision);
	return href;
}

export function workspaceArtifactReference(endpoint, conversationId, href) {
	try {
		const actual = new URL(href, window.location.href);
		const id = actual.searchParams.get('artifact_id');
		const revision = actual.searchParams.get('etag');
		if (!conversationId || !id || !revision || !/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/.test(id)
			|| actual.hash || actual.username || actual.password) return null;
		const expected = artifactDownloadUrl(endpoint, conversationId, id, revision);
		actual.searchParams.sort();
		expected.searchParams.sort();
		return actual.href === expected.href ? { id, etag: decodeWorkspaceRevision(revision) } : null;
	} catch {
		return null;
	}
}

// Presentation convention, not a validation or authorization decision.
// The provider still validates every package at installation.
export function isWorkspaceSkillPackage(filename) {
	return typeof filename === 'string' && /(?:^|-)skill\.zip$/i.test(filename);
}

function inputDownloadUrl(endpoint, conversationId, file) {
	const href = new URL(endpoint);
	href.searchParams.set('workspace_action', 'download');
	href.searchParams.set('conversation_id', conversationId);
	href.searchParams.set('area', 'input');
	href.searchParams.set('path', file.path);
	href.searchParams.set('etag', encodeWorkspaceRevision(file.etag));
	return href;
}

function workspaceIcon(url, className = '') {
	const icon = document.createElement('img');
	icon.src = url;
	icon.alt = '';
	icon.className = className;
	icon.setAttribute('aria-hidden', 'true');
	return icon;
}

function workspaceFileCard(href, file, strings, icons, install = null, remove = null) {
	const card = document.createElement('span');
	card.className = 'base3-chatbot-artifact';
	const link = document.createElement('a');
	link.className = 'base3-chatbot-artifact-download';
	link.href = href.href;
	link.target = '_blank';
	link.rel = 'noopener noreferrer';
	link.download = file.filename.split('/').pop();
	const icon = workspaceIcon(icons.file, 'base3-chatbot-artifact-icon');
	const info = document.createElement('span');
	info.className = 'base3-chatbot-artifact-info';
	const name = document.createElement('span');
	name.className = 'base3-chatbot-artifact-name';
	name.textContent = file.filename;
	const size = document.createElement('span');
	size.className = 'base3-chatbot-artifact-size';
	if (Number.isSafeInteger(file.size_bytes) && file.size_bytes >= 0) {
		size.textContent = new Intl.NumberFormat(undefined, { style: 'unit', unit: 'byte', unitDisplay: 'short' }).format(file.size_bytes);
	}
	link.title = strings.workspaceDownload + ': ' + file.filename;
	link.setAttribute('aria-label', [link.title, size.textContent].filter(Boolean).join(', '));
	info.append(name, size);
	link.append(icon, info, workspaceIcon(icons.download, 'base3-chatbot-artifact-download-icon'));
	card.append(link);
	if (remove) {
		card.classList.add('base3-chatbot-artifact-input');
		const action = document.createElement('button');
		action.type = 'button';
		action.className = 'base3-chatbot-artifact-delete';
		action.title = strings.workspaceDelete + ': ' + file.filename;
		action.setAttribute('aria-label', action.title);
		action.append(workspaceIcon(icons.workspaceDelete));
		action.addEventListener('click', event => {
			if (event.isTrusted) remove(file, action);
		});
		card.append(action);
	}
	if (install && isWorkspaceSkillPackage(file.filename)) {
		const action = document.createElement('button');
		action.type = 'button';
		action.className = 'mg-button base3-chatbot-workspace-action base3-chatbot-artifact-install';
		const label = document.createElement('span');
		label.textContent = strings.workspaceInstall;
		action.append(workspaceIcon(icons.install), label);
		action.setAttribute('aria-label', strings.workspaceInstall + ': ' + file.filename);
		const status = document.createElement('span');
		status.className = 'base3-chatbot-artifact-status';
		status.setAttribute('role', 'status');
		action.addEventListener('click', event => {
			if (event.isTrusted) install(file, action, status);
		});
		card.append(action, status);
	}
	return card;
}

// Only file-bearing requests need XHR: Fetch does not expose upload progress.
// This posts the same multipart body to the same authenticated workspace endpoint.
function postWorkspaceFile(url, body, signal, onProgress, onProcessing) {
	return new Promise((resolve, reject) => {
		if (signal.aborted) {
			reject(new DOMException('Aborted', 'AbortError'));
			return;
		}
		const request = new XMLHttpRequest();
		const abort = () => request.abort();
		const finish = (callback, value) => {
			signal.removeEventListener('abort', abort);
			callback(value);
		};
		request.upload.addEventListener('progress', onProgress);
		request.upload.addEventListener('load', onProcessing);
		request.addEventListener('load', () => finish(resolve, {
			ok: request.status >= 200 && request.status < 300,
			result: request.response
		}));
		request.addEventListener('error', () => finish(reject, new Error('Workspace transfer failed.')));
		request.addEventListener('timeout', () => finish(reject, new Error('Workspace transfer timed out.')));
		request.addEventListener('abort', () => finish(reject, new DOMException('Aborted', 'AbortError')));
		try {
			request.open('POST', url.href);
			request.responseType = 'json';
			request.setRequestHeader('X-BASE3-Workspace', '1');
			signal.addEventListener('abort', abort, { once: true });
			request.send(body);
		} catch (error) {
			finish(reject, error);
		}
	});
}

export const ConversationPlugin = {
	name: 'conversation',

	transformRequest(context, payload) {
		const conversationId = context.getConversationId();
		if (!conversationId || payload.conversation_id) {
			return payload;
		}

		return {
			...payload,
			conversation_id: conversationId
		};
	},

	async prepareRequest(context, payload) {
		const state = this.states?.get(context.chatbot);
		if (state?.busy) throw new Error(state.options.strings.busy);
		if (!state?.available || context.getConversationId()) {
			return payload;
		}
		if (!state.draftId) {
			throw new Error(state.options.strings?.conversationUnavailable || context.getString('conversationUnavailable'));
		}

		const conversationState = await state.api.materialize(
			state.draftId,
			getReference(context)
		);
		state.applyState(conversationState, { hydrate: true });
		const conversationId = context.getConversationId();
		if (!conversationId) {
			throw new Error('Conversation draft could not be materialized.');
		}

		return {
			...payload,
			conversation_id: conversationId
		};
	},

	async install(context) {
		const pluginOptions = context.getPluginOptions();
		const options = {
			...pluginOptions,
			strings: {
				...(context.getOptions().strings || {}),
				...(pluginOptions.strings || {})
			}
		};
		if (options.enabled !== true) {
			return;
		}

		const api = new ConversationApi({
			stateUrl: options.urls?.state,
			createUrl: options.urls?.create,
			materializeUrl: options.urls?.materialize,
			activateUrl: options.urls?.activate,
			renameUrl: options.urls?.rename,
			deleteUrl: options.urls?.delete,
			titleUrl: options.urls?.title,
			signal: context.signal
		});
		const state = {
			api,
			options,
			view: null,
			busy: false,
			available: false,
			draftId: '',
			hasUserMessage: false,
			applyState: null,
			unsubscribe: []
		};
		this.states ??= new WeakMap();
		this.states.set(context.chatbot, state);

		const contextualOpening = String(options.firstMessageMode || '') === 'contextual_ai';
		const showOpeningLoading = () => {
			if (!contextualOpening) {
				return false;
			}

			context.chatbot.showConversationLoading();
			return true;
		};

		const setBusy = (busy) => {
			state.busy = Boolean(busy);
			state.view?.setBusy(state.busy || context.isSending());
		};
		const applyState = (conversationState, settings = {}) => {
			const active = conversationState.active_conversation;
			const draft = conversationState.draft;
			const messages = active ? conversationState.messages : (draft?.messages || []);
			context.chatbot.conversationManaged = true;
			state.draftId = draft?.id || '';
			state.hasUserMessage = messages.some((message) =>
				String(message?.role || '').toLowerCase() === 'user'
				&& String(message?.content || '').trim() !== ''
			);
			if (active) {
				context.setConversation(active);
				context.setOpeningMessage(active.opening_message);
				if (settings.hydrate !== false) {
					context.replaceMessages(conversationState.messages);
				}
			} else {
				context.clearConversation();
				context.setOpeningMessage(draft?.opening_message || '');
				if (settings.hydrate !== false) {
					context.replaceMessages(draft?.messages || []);
				}
			}
			state.view.render(conversationState, settings.focusConversationId || '');
			context.events.emit('conversation:state-applied', {
				state: conversationState,
				hydrated: settings.hydrate !== false
			});
			if (conversationState.warnings.length > 0) {
				context.chatbot.announce(conversationState.warnings[0]);
			}
		};
		state.applyState = applyState;
		const runOperation = async (operation, settings = {}) => {
			if (!state.available) {
				context.chatbot.announce(options.strings?.conversationUnavailable || context.getString('conversationUnavailable'));
				return null;
			}
			if (state.busy || context.isSending()) {
				context.chatbot.announce(options.strings?.busy || context.getString('busy'));
				return null;
			}

			const openingLoading = settings.openingLoading === true && showOpeningLoading();
			setBusy(true);
			try {
				const conversationState = await operation();
				const appliedSettings = settings.focusConversationId === '__active__'
					? { ...settings, focusConversationId: conversationState.active_conversation?.id || '' }
					: settings;
				applyState(conversationState, appliedSettings);
				if (settings.announcement) {
					context.chatbot.announce(settings.announcement);
				}
				return conversationState;
			} catch (error) {
				if (openingLoading) {
					context.replaceMessages([]);
				}
				if (error?.name !== 'AbortError') {
					context.events.emit('chatbot:error', error);
					context.chatbot.announce(error?.message || options.strings?.requestFailed || context.getString('requestFailed'));
				}
				return null;
			} finally {
				setBusy(false);
			}
		};

		state.view = new ConversationView(context, {
			multiple: options.multiple === true,
			panelMode: options.panelMode,
			strings: options.strings,
			icons: options.icons,
			onActivate: async (conversation) => {
				const result = await runOperation(
					() => api.activate(conversation.id, getReference(context)),
					{
						hydrate: true,
						announcement: options.strings?.conversationLoaded
					}
				);
				if (result) {
					if (state.view.isCompactLayout()) {
						state.view.setOpen(false, false);
					}
					context.focusComposer();
				}
			},
			onRename: async (conversation, title) => {
				await runOperation(
					() => api.rename(conversation.id, title, getReference(context)),
					{
						hydrate: false,
						focusConversationId: conversation.id,
						announcement: options.strings?.conversationRenamed
					}
				);
			},
			onDelete: async (conversation) => {
				return runOperation(
					() => api.delete(conversation.id, getReference(context)),
					{
						hydrate: true,
						focusConversationId: '__active__',
						announcement: options.strings?.conversationDeleted
					}
				);
			}
		});
		state.view.init();

		let toggleButton = null;
		let newButton = null;
		if (options.multiple === true) {
			toggleButton = context.ui.addControl('composer-start', {
				id: `${context.chatbot.instanceId}-conversation-list`,
				label: options.strings?.showConversations || context.getString('showConversations'),
				icon: options.icons?.list || '',
				order: 10,
				onActivate: () => state.view.toggle()
			});
			newButton = context.ui.addControl('composer-start', {
				id: `${context.chatbot.instanceId}-conversation-new`,
				label: options.strings?.newConversation || context.getString('newConversation'),
				icon: options.icons?.plus || '',
				order: 20,
				onActivate: async () => {
					const result = await runOperation(
						() => api.create(getReference(context)),
						{
							hydrate: true,
							openingLoading: true,
							announcement: options.strings?.conversationCreated
						}
					);
					if (result) {
						context.focusComposer();
					}
				}
			});
		}
		state.view.setControls(toggleButton, newButton);

		if (!api.isAvailable()) {
			state.view.setAvailable(false);
			state.view.renderStatus(options.strings?.conversationUnavailable || context.getString('conversationUnavailable'));
			context.events.emit('chatbot:error', new Error('Conversation endpoints are incomplete.'));
			context.chatbot.announce(options.strings?.conversationUnavailable || context.getString('conversationUnavailable'));
			return;
		}

		state.available = true;
		state.view.setAvailable(true);
		state.view.enable();
		state.view.renderStatus(options.strings?.conversationLoading || context.getString('conversationLoading'));
		const initialOpeningLoading = showOpeningLoading();
		setBusy(true);
		let initialState = null;
		try {
			initialState = await api.getState('', getReference(context));
		} catch (error) {
			if (initialOpeningLoading) {
				context.replaceMessages([]);
			}
			if (error?.name !== 'AbortError') {
				state.view.renderStatus(error?.message || options.strings?.conversationUnavailable || context.getString('conversationUnavailable'));
				context.events.emit('chatbot:error', error);
				context.chatbot.announce(options.strings?.conversationUnavailable || context.getString('conversationUnavailable'));
			}
			return;
		} finally {
			setBusy(false);
		}

		applyState(initialState, { hydrate: true });
		if (options.urls?.workspace) await this.installWorkspace(context, state, setBusy);

		state.unsubscribe.push(
			context.events.on('chatbot:sending-changed', ({ sending }) => {
				state.view.setBusy(state.busy || sending);
			}),
			context.events.on('message:starting', ({ text }) => {
				if (String(text || '').trim() !== '') {
					state.hasUserMessage = true;
				}
			}),
			context.events.on('message:completed', async (message) => {
				if (message.interaction || message.error || !context.getConversationId()) {
					return;
				}

				const conversationId = context.getConversationId();
				try {
					const conversationState = options.automaticTitles === true && state.hasUserMessage
						? await api.generateTitle(conversationId, getReference(context))
						: await api.getState(conversationId, getReference(context));
					if (context.getConversationId() !== conversationId) {
						return;
					}
					const active = getStateConversation(conversationState, conversationId);
					if (!active) {
						return;
					}
					applyState({
						...conversationState,
						active_conversation: active
					}, { hydrate: false });
				} catch (error) {
					if (error?.name !== 'AbortError') {
						context.events.emit('chatbot:error', error);
					}
				}
			})
		);
	},

	async installWorkspace(context, state, setBusy) {
		const strings = state.options.strings;
		const icons = state.options.icons;
		const url = new URL(state.options.urls.workspace, window.location.href);
		if (url.origin !== window.location.origin) throw new Error(strings.workspaceFailed);
		const { attachFloatingDropdown, isDropdownOpen, setFloatingDropdownOpen, appendMenuActionContent } =
			await import('../../modulardropdown/index.js');
		const { bindFileDropZone } = await import('../../filemanager/utils/dropzone.js');
		if (context.signal.aborted) return;

		const idPrefix = context.chatbot.instanceId + '-workspace';
		const section = document.createElement('div');
		section.className = 'base3-chatbot-workspace mg-dropdown';
		const summary = document.createElement('button');
		summary.type = 'button';
		summary.className = 'base3-chatbot-control';
		summary.title = strings.workspaceFiles;
		summary.setAttribute('aria-label', strings.workspaceFiles);
		summary.appendChild(workspaceIcon(icons.file));
		const menu = document.createElement('div');
		menu.id = idPrefix + '-menu';
		menu.className = 'base3-chatbot-workspace-menu mg-dropdown-menu';
		menu.hidden = true;
		section.append(summary, menu);

		const status = document.createElement('div');
		status.className = 'base3-chatbot-workspace-status';
		status.setAttribute('role', 'status');
		const transfer = document.createElement('div');
		transfer.className = 'base3-chatbot-workspace-transfer';
		transfer.hidden = true;
		const transferLabel = document.createElement('span');
		transferLabel.id = idPrefix + '-transfer-label';
		const transferPercent = document.createElement('span');
		transferPercent.className = 'base3-chatbot-workspace-transfer-percent';
		transferPercent.setAttribute('aria-hidden', 'true');
		const progress = document.createElement('progress');
		progress.max = 100;
		progress.setAttribute('aria-labelledby', transferLabel.id);
		transfer.append(transferLabel, transferPercent, progress);
		const percentFormat = new Intl.NumberFormat(undefined, { style: 'percent', maximumFractionDigits: 0 });
		const input = document.createElement('input');
		input.type = 'file';
		input.multiple = true;
		input.hidden = true;
		const zip = document.createElement('input');
		zip.type = 'file';
		zip.accept = '.zip,application/zip';
		zip.hidden = true;
		const button = (label, action, icon = '') => {
			const element = document.createElement('button');
			element.type = 'button';
			element.className = 'mg-button base3-chatbot-workspace-action';
			appendMenuActionContent(element, label, icon ? workspaceIcon(icon) : null);
			element.addEventListener('click', action, { signal: context.signal });
			return element;
		};

		const areas = ['input', 'output'];
		const tabs = document.createElement('div');
		tabs.className = 'base3-chatbot-workspace-tabs';
		tabs.setAttribute('role', 'tablist');
		tabs.setAttribute('aria-label', strings.workspaceFiles);
		const panels = {};
		const selectArea = (area, focus = false) => {
			for (const key of areas) {
				const selected = key === area;
				panels[key].tab.setAttribute('aria-selected', String(selected));
				panels[key].tab.tabIndex = selected ? 0 : -1;
				panels[key].panel.hidden = !selected;
			}
			if (focus) panels[area].tab.focus();
		};
		for (const area of areas) {
			const tab = document.createElement('button');
			tab.type = 'button';
			tab.id = idPrefix + '-' + area + '-tab';
			tab.className = 'base3-chatbot-workspace-tab';
			tab.textContent = area === 'input' ? strings.workspaceInput : strings.workspaceOutput;
			tab.setAttribute('role', 'tab');
			const panel = document.createElement('div');
			panel.id = idPrefix + '-' + area + '-panel';
			panel.className = 'base3-chatbot-workspace-panel';
			panel.setAttribute('role', 'tabpanel');
			panel.setAttribute('aria-labelledby', tab.id);
			panel.tabIndex = 0;
			tab.setAttribute('aria-controls', panel.id);
			tab.addEventListener('click', () => selectArea(area), { signal: context.signal });
			tab.addEventListener('keydown', event => {
				let next;
				if (event.key === 'Home') next = areas[0];
				else if (event.key === 'End') next = areas[areas.length - 1];
				else if (['ArrowLeft', 'ArrowRight'].includes(event.key)) next = areas.find(key => key !== area);
				else return;
				event.preventDefault();
				selectArea(next, true);
			}, { signal: context.signal });
			tabs.appendChild(tab);
			const list = document.createElement('ul');
			const empty = document.createElement('div');
			empty.className = 'base3-chatbot-workspace-empty';
			empty.textContent = area === 'input' ? strings.workspaceInputEmpty : strings.workspaceEmpty;
			const more = button(strings.workspaceMore, () => operation(id => render(id, area, true), false));
			more.hidden = true;
			panel.append(list, empty, more);
			panels[area] = { tab, panel, list, empty, more, nextCursor: null };
		}
		selectArea('input');

		let catalog = '';
		let generation = 0;
		const call = async (id, action, values = {}, file = null, position = '') => {
			const body = new FormData();
			body.append('conversation_id', id);
			body.append('workspace_action', action);
			Object.entries(values).forEach(([key, value]) => body.append(key,
				key === 'etag' || key === 'catalog_etag' ? encodeWorkspaceRevision(value) : value));
			let ok, result;
			if (file) {
				body.append('file', file, file.name);
				const label = file.name + position;
				transferLabel.textContent = strings.workspaceUploading + ' ' + label;
				transferPercent.textContent = '';
				progress.removeAttribute('value');
				transfer.hidden = false;
				context.chatbot.announce(transferLabel.textContent);
				let processing = false;
				const onProcessing = () => {
					if (processing) return;
					processing = true;
					transferLabel.textContent = strings.workspaceUploadProcessing + ' ' + label;
					transferPercent.textContent = '';
					progress.removeAttribute('value');
					context.chatbot.announce(transferLabel.textContent);
				};
				try {
					({ ok, result } = await postWorkspaceFile(url, body, context.signal, event => {
						if (processing) return;
						if (!event.lengthComputable || event.total <= 0) {
							progress.removeAttribute('value');
							transferPercent.textContent = '';
							return;
						}
						const percent = Math.floor(Math.max(0, Math.min(1, event.loaded / event.total)) * 100);
						progress.value = percent;
						transferPercent.textContent = percentFormat.format(percent / 100);
					}, onProcessing));
				} finally {
					transfer.hidden = true;
					transferLabel.textContent = '';
					transferPercent.textContent = '';
					progress.removeAttribute('value');
				}
			} else {
				const response = await fetch(url, {
					method: 'POST', credentials: 'same-origin', headers: { 'X-BASE3-Workspace': '1' },
					body, signal: context.signal
				});
				ok = response.ok;
				result = await response.json();
			}
			if (!ok || result?.ok !== true) throw new Error(strings.workspaceFailed);
			return result.data;
		};
		const operation = async (action, create = true, feedback = status) => {
			if (!state.available || state.busy || context.isSending()) {
				feedback.textContent = strings.busy;
				context.chatbot.announce(strings.busy);
				return;
			}
			setBusy(true);
			menu.setAttribute('aria-busy', 'true');
			feedback.textContent = '';
			try {
				if (!context.getConversationId() && create) {
					if (!state.draftId) throw new Error(strings.conversationUnavailable);
					state.applyState(await state.api.materialize(state.draftId, getReference(context)), { hydrate: true });
				}
				const id = context.getConversationId();
				if (id) await action(id);
			} catch (error) {
				if (error?.name !== 'AbortError') {
					feedback.textContent = strings.workspaceFailed;
					context.chatbot.announce(strings.workspaceFailed);
				}
			} finally {
				menu.setAttribute('aria-busy', 'false');
				setBusy(false);
			}
		};
		// Only links in rendered assistant messages that match the configured host,
		// chatbot, active conversation and immutable artifact revision are enhanced.
		const pendingLinks = (id) => Array.from(context.chatbot.elements.messages.querySelectorAll(
			'.base3-chatbot-message-assistant .base3-chatbot-message-content a[href]'
		)).filter(link => !link.closest('.base3-chatbot-artifact')).map(link => ({
			link, reference: workspaceArtifactReference(url, id, link.getAttribute('href'))
		})).filter(item => item.reference !== null);

		const installArtifact = async (id, artifact, control, feedback) => {
			if (context.getConversationId() !== id || !control.isConnected || !window.confirm(strings.workspaceConfirmInstall)) return;
			control.disabled = true;
			try {
				await operation(async (activeId) => {
					if (activeId !== id) return;
					await call(activeId, 'install_artifact', { artifact_id: artifact.id, sha256: artifact.sha256, catalog_etag: catalog });
					feedback.textContent = strings.workspaceInstalled;
					context.chatbot.announce(strings.workspaceInstalled);
					// Installation is already committed; a later refresh failure must
					// not report it as failed or cause the mutation to be repeated.
					try {
						await render(activeId, 'output');
					} catch (error) {
						context.events.emit('chatbot:error', error);
					}
					status.textContent = strings.workspaceInstalled;
				}, false, feedback);
			} finally {
				control.disabled = false;
			}
		};
		const deleteInput = async (id, file, control) => {
			if (context.getConversationId() !== id || !control.isConnected || control.disabled
				|| !window.confirm(strings.workspaceConfirmDelete + '\n' + file.filename)) return;
			const restoreFocus = document.activeElement === control;
			control.disabled = true;
			try {
				await operation(async (activeId) => {
					if (activeId !== id) return;
					const result = await call(id, 'delete', { area: 'input', path: file.path, etag: file.etag });
					if (result.deleted !== true || result.path !== file.path) throw new Error(strings.workspaceFailed);
					if (context.getConversationId() !== id) return;
					let feedback = strings.workspaceDeleted + ' ' + file.filename;
					// A committed deletion invalidates the input cursor. Refresh only Input,
					// and never repeat or report the committed mutation as failed.
					try {
						await render(id, 'input');
					} catch (error) {
						if (error?.name !== 'AbortError') feedback += ' ' + strings.workspaceRefreshFailed;
					}
					if (context.getConversationId() !== id || context.signal.aborted) return;
					status.textContent = feedback;
					context.chatbot.announce(feedback);
				}, false);
			} finally {
				control.disabled = false;
				if (restoreFocus && context.getConversationId() === id && isDropdownOpen(section)
					&& !panels.input.panel.hidden) {
					(control.isConnected ? control : panels.input.tab).focus();
				}
			}
		};
		const clearPanel = (area) => {
			const pane = panels[area];
			pane.list.replaceChildren();
			pane.nextCursor = null;
			pane.more.hidden = true;
			pane.empty.hidden = false;
		};
		const render = async (id, area, append = false) => {
			const current = ++generation;
			const pane = panels[area];
			let pending = area === 'output' ? pendingLinks(id) : [];
			let cursor = append ? pane.nextCursor : null;
			if (!append) {
				clearPanel(area);
				pane.empty.hidden = true;
				if (area === 'output') catalog = '';
			}
			const createCard = file => area === 'input'
				? workspaceFileCard(inputDownloadUrl(url, id, file), file, strings, icons, null,
					(item, control) => deleteInput(id, item, control))
				: workspaceFileCard(artifactDownloadUrl(url, id, file.id, encodeWorkspaceRevision(file.etag)), file, strings, icons,
					(item, control, feedback) => installArtifact(id, item, control, feedback));
			const visited = new Set();
			do {
				if (cursor && visited.has(cursor)) throw new Error(strings.workspaceFailed);
				if (cursor) visited.add(cursor);
				const data = await call(id, 'list', { ...(area === 'input' ? { area } : {}), ...(cursor ? { cursor } : {}) });
				if (current !== generation || context.getConversationId() !== id) return;
				if (area === 'output') catalog = data.catalog_etag;
				for (const file of data.items) {
					const row = document.createElement('li');
					row.appendChild(createCard(file));
					pane.list.appendChild(row);
					pending = pending.filter(({ link, reference }) => {
						if (reference.id !== file.id || reference.etag !== file.etag) return true;
						if (link.isConnected) link.replaceWith(createCard(file));
						return false;
					});
				}
				cursor = data.next_cursor;
				pane.nextCursor = cursor;
				pane.more.hidden = !cursor;
				// Historical download links may refer to a page beyond the first.
				// Continue the same listing only as far as needed to resolve them.
			} while (cursor && pending.length);
			pane.empty.hidden = Boolean(pane.list.children.length || cursor);
		};
		const refresh = async (id) => {
			try {
				await render(id, 'output');
			} finally {
				if (isDropdownOpen(section)) await render(id, 'input');
			}
		};
		const refreshDownloads = () => {
			const id = context.getConversationId();
			if (id && !state.busy && !context.isSending() && (isDropdownOpen(section) || pendingLinks(id).length)) {
				operation(refresh, false);
			}
		};
		const upload = (files) => {
			if (!files.length) return;
			selectArea('input');
			// Start the operation first, so opening the dropdown does not start a competing refresh.
			operation(async (id) => {
				try {
					for (const [index, file] of files.entries()) {
						const position = files.length > 1 ? ` (${index + 1}/${files.length})` : '';
						await call(id, 'upload', {}, file, position);
						status.textContent = strings.workspaceUploaded + ' ' + file.name;
						context.chatbot.announce(status.textContent);
					}
				} finally {
					try {
						if (!context.signal.aborted) await render(id, 'input');
					} catch (error) {
						if (error?.name !== 'AbortError') context.events.emit('chatbot:error', error);
					}
				}
			});
			setFloatingDropdownOpen(section, true);
		};
		input.addEventListener('change', () => {
			upload(Array.from(input.files || []));
			input.value = '';
		}, { signal: context.signal });
		zip.addEventListener('change', () => {
			const file = zip.files?.[0];
			zip.value = '';
			if (!file || !window.confirm(strings.workspaceConfirmInstall)) return;
			operation(async (id) => {
				const current = await call(id, 'list');
				await call(id, 'install', { catalog_etag: current.catalog_etag }, file);
				context.chatbot.announce(strings.workspaceInstalled);
				try {
					await render(id, 'output');
				} catch (error) {
					context.events.emit('chatbot:error', error);
				}
				status.textContent = strings.workspaceInstalled;
			});
		}, { signal: context.signal });
		const toolbar = document.createElement('div');
		toolbar.className = 'base3-chatbot-workspace-toolbar';
		toolbar.append(
			button(strings.workspaceUpload, () => input.click(), icons.upload), input,
			button(strings.workspaceInstallZip, () => zip.click(), icons.install), zip,
			button(strings.workspaceRefresh, () => operation(refresh, false), icons.refresh));
		if (state.options.sessionWorkspace) {
			toolbar.appendChild(button(strings.newConversation, () => {
				operation(async () => {
					state.applyState(await state.api.create(getReference(context)), { hydrate: true });
				}, false);
			}, icons.plus));
		}
		const header = document.createElement('div');
		header.className = 'base3-chatbot-workspace-header';
		header.append(tabs, toolbar, transfer);
		menu.append(header, panels.input.panel, panels.output.panel, status);
		context.ui.addElement('composer-start', idPrefix, section, 30);
		attachFloatingDropdown(section, {
			summary, menu, preferredAlign: 'start', preferredVertical: 'up',
			mountRoot: context.chatbot.root,
			onToggle: open => { if (open) refreshDownloads(); }
		});
		context.signal.addEventListener('abort', () => setFloatingDropdownOpen(section, false), { once: true });
		bindFileDropZone(context.chatbot.root, upload, { signal: context.signal });
		state.unsubscribe.push(context.events.on('conversation:state-applied', ({ hydrated }) => {
			if (hydrated) {
				generation++;
				for (const area of areas) clearPanel(area);
				selectArea('input');
				status.textContent = '';
				catalog = '';
			}
			// Hydration is inside runOperation; wait until it releases the busy guard.
			if (hydrated) queueMicrotask(refreshDownloads);
		}), context.events.on('message:completed', ({ interaction, error }) => {
			if (!interaction && !error) refreshDownloads();
		}));
		// Initial hydration happened before the workspace UI was installed.
		refreshDownloads();
	},

	destroy(context) {
		const state = this.states?.get(context.chatbot);
		if (!state) {
			return;
		}

		state.unsubscribe.forEach((unsubscribe) => unsubscribe());
		state.view?.destroy();
		this.states.delete(context.chatbot);
	}
};
