import { ConversationApi } from '../conversation/ConversationApi.js?build=hitl-lifecycle-1';
import { ConversationView } from '../conversation/ConversationView.js?build=responsive-panel-initial-2';
import { resolveReference } from './ReferencePlugin.js?build=conversation-draft-1';

function getReference(context) {
	return resolveReference(context);
}

function getStateConversation(state, conversationId) {
	return state.conversations.find((conversation) => conversation.id === conversationId) || null;
}

// The artifact list is authoritative for the file name, revision and size.
function artifactDownloadUrl(endpoint, conversationId, artifact) {
	const href = new URL(endpoint);
	href.searchParams.set('workspace_action', 'download');
	href.searchParams.set('conversation_id', conversationId);
	href.searchParams.set('artifact_id', artifact.id);
	href.searchParams.set('etag', artifact.etag);
	return href;
}

export function workspaceArtifactReference(endpoint, conversationId, href) {
	try {
		const actual = new URL(href, window.location.href);
		const id = actual.searchParams.get('artifact_id');
		const etag = actual.searchParams.get('etag');
		if (!conversationId || !id || !etag || !/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/.test(id)
			|| !/^"[^"\r\n]+"$/.test(etag) || actual.hash || actual.username || actual.password) return null;
		const expected = artifactDownloadUrl(endpoint, conversationId, { id, etag });
		actual.searchParams.sort();
		expected.searchParams.sort();
		return actual.href === expected.href ? { id, etag } : null;
	} catch {
		return null;
	}
}

// Presentation convention, not a validation or authorization decision.
// The provider still validates every package at installation.
export function isWorkspaceSkillPackage(filename) {
	return typeof filename === 'string' && /(?:^|-)skill\.zip$/i.test(filename);
}

function artifactCard(endpoint, conversationId, artifact, strings, install) {
	const card = document.createElement('span');
	card.className = 'base3-chatbot-artifact';
	const link = document.createElement('a');
	link.className = 'base3-chatbot-artifact-download';
	link.href = artifactDownloadUrl(endpoint, conversationId, artifact).href;
	link.target = '_blank';
	link.rel = 'noopener noreferrer';
	link.download = artifact.filename;
	const icon = document.createElement('span');
	icon.className = 'base3-chatbot-artifact-icon';
	icon.setAttribute('aria-hidden', 'true');
	const info = document.createElement('span');
	info.className = 'base3-chatbot-artifact-info';
	const name = document.createElement('span');
	name.className = 'base3-chatbot-artifact-name';
	name.textContent = artifact.filename;
	const size = document.createElement('span');
	size.className = 'base3-chatbot-artifact-size';
	if (Number.isSafeInteger(artifact.size_bytes) && artifact.size_bytes >= 0) {
		size.textContent = new Intl.NumberFormat(undefined, { style: 'unit', unit: 'byte', unitDisplay: 'short' }).format(artifact.size_bytes);
	}
	const label = document.createElement('span');
	label.className = 'base3-chatbot-artifact-label';
	label.textContent = strings.workspaceDownload;
	info.append(name, size);
	link.append(icon, info, label);
	card.append(link);
	if (isWorkspaceSkillPackage(artifact.filename)) {
		const action = document.createElement('button');
		action.type = 'button';
		action.className = 'base3-chatbot-artifact-install';
		action.textContent = strings.workspaceInstall;
		action.setAttribute('aria-label', strings.workspaceInstall + ': ' + artifact.filename);
		const status = document.createElement('span');
		status.className = 'base3-chatbot-artifact-status';
		status.setAttribute('role', 'status');
		action.addEventListener('click', event => {
			if (event.isTrusted) install(artifact, action, status);
		});
		card.append(action, status);
	}
	return card;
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
		if (options.urls?.workspace) this.installWorkspace(context, state, setBusy);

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

	installWorkspace(context, state, setBusy) {
		const strings = state.options.strings;
		const url = new URL(state.options.urls.workspace, window.location.href);
		if (url.origin !== window.location.origin) throw new Error(strings.workspaceFailed);
		const section = document.createElement('details');
		section.className = 'base3-chatbot-workspace';
		const summary = document.createElement('summary');
		summary.textContent = strings.workspaceFiles;
		const list = document.createElement('ul');
		const status = document.createElement('div');
		status.setAttribute('role', 'status');
		const input = document.createElement('input');
		input.type = 'file';
		input.multiple = true;
		input.hidden = true;
		const zip = document.createElement('input');
		zip.type = 'file';
		zip.accept = '.zip,application/zip';
		zip.hidden = true;
		const button = (label, action) => {
			const element = document.createElement('button');
			element.type = 'button';
			element.textContent = label;
			element.addEventListener('click', action, { signal: context.signal });
			return element;
		};
		let catalog = '';
		let nextCursor = null;
		let generation = 0;
		const call = async (id, action, values = {}, file = null) => {
			const body = new FormData();
			body.append('conversation_id', id);
			body.append('workspace_action', action);
			Object.entries(values).forEach(([key, value]) => body.append(key, value));
			if (file) body.append('file', file, file.name);
			const response = await fetch(url, {
				method: 'POST', credentials: 'same-origin', headers: { 'X-BASE3-Workspace': '1' },
				body, signal: context.signal
			});
			const result = await response.json();
			if (!response.ok || result.ok !== true) throw new Error(strings.workspaceFailed);
			return result.data;
		};
		const operation = async (action, create = true, feedback = status) => {
			if (!state.available || state.busy || context.isSending()) {
				feedback.textContent = strings.busy;
				context.chatbot.announce(strings.busy);
				return;
			}
			setBusy(true);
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
						await render(activeId);
					} catch (error) {
						context.events.emit('chatbot:error', error);
					}
					status.textContent = strings.workspaceInstalled;
				}, false, feedback);
			} finally {
				control.disabled = false;
			}
		};
		const render = async (id, append = false) => {
			const current = ++generation;
			let pending = pendingLinks(id);
			let cursor = append ? nextCursor : null;
			const createCard = artifact => artifactCard(url, id, artifact, strings,
				(item, control, feedback) => installArtifact(id, item, control, feedback));
			const visited = new Set();
			do {
				if (cursor && visited.has(cursor)) throw new Error(strings.workspaceFailed);
				if (cursor) visited.add(cursor);
				const data = await call(id, 'list', cursor ? { cursor } : {});
				if (current !== generation || context.getConversationId() !== id) return;
				catalog = data.catalog_etag;
				if (!append && cursor === null) list.replaceChildren();
				for (const artifact of data.items) {
					const row = document.createElement('li');
					row.appendChild(createCard(artifact));
					list.appendChild(row);
					pending = pending.filter(({ link, reference }) => {
						if (reference.id !== artifact.id || reference.etag !== artifact.etag) return true;
						if (link.isConnected) link.replaceWith(createCard(artifact));
						return false;
					});
				}
				cursor = data.next_cursor;
				nextCursor = cursor;
				more.hidden = !cursor;
				// Historical download links may refer to a page beyond the first.
				// Continue the same listing only as far as needed to resolve them.
			} while (cursor && pending.length);
			if (!list.children.length) status.textContent = strings.workspaceEmpty;
		};
		const refreshDownloads = () => {
			const id = context.getConversationId();
			if (id && !state.busy && !context.isSending() && (section.open || pendingLinks(id).length)) {
				operation(activeId => render(activeId), false);
			}
		};
		const upload = (files) => {
			if (!files.length) return;
			section.open = true;
			operation(async (id) => {
				for (const file of files) {
					await call(id, 'upload', {}, file);
					status.textContent = strings.workspaceUploaded + ' ' + file.name;
				}
			});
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
					await render(id);
				} catch (error) {
					context.events.emit('chatbot:error', error);
				}
				status.textContent = strings.workspaceInstalled;
			});
		}, { signal: context.signal });
		const more = button(strings.workspaceMore, () => operation(id => render(id, true), false));
		more.hidden = true;
		section.append(summary,
			button(strings.workspaceUpload, () => input.click()), input,
			button(strings.workspaceInstallZip, () => zip.click()), zip,
			button(strings.workspaceRefresh, () => operation(id => render(id))),
			list, more, status);
		if (state.options.sessionWorkspace) {
			section.appendChild(button(strings.newConversation, () => {
				operation(async () => {
					state.applyState(await state.api.create(getReference(context)), { hydrate: true });
				}, false);
			}));
		}
		section.addEventListener('toggle', () => {
			if (section.open) refreshDownloads();
		}, { signal: context.signal });
		context.ui.addElement('composer-start', context.chatbot.instanceId + '-workspace', section, 30);
		const composer = context.chatbot.elements.composer;
		composer.addEventListener('dragover', (event) => {
			if (Array.from(event.dataTransfer?.types || []).includes('Files')) event.preventDefault();
		}, { signal: context.signal });
		composer.addEventListener('drop', (event) => {
			const files = Array.from(event.dataTransfer?.files || []);
			if (!files.length) return;
			event.preventDefault();
			upload(files);
		}, { signal: context.signal });
		state.unsubscribe.push(context.events.on('conversation:state-applied', ({ hydrated }) => {
			if (hydrated) {
				generation++;
				list.replaceChildren();
				status.textContent = '';
				catalog = '';
				nextCursor = null;
				more.hidden = true;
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
