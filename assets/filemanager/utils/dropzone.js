/**
 * Bind the FileManager's file-only drop gesture to an existing surface.
 * The consumer retains ownership of its own upload operation and file validation.
 * An optional signal removes the listeners and drag highlight on teardown.
 */
export function bindFileDropZone(element, onFiles, { signal } = {}) {
	let depth = 0;
	const isFileDrag = event => Array.from(event.dataTransfer?.types || []).includes('Files');
	const activate = event => {
		event.preventDefault();
		event.stopPropagation();
		element.classList.add('fm-dropzone-active');
	};
	const clear = () => {
		depth = 0;
		element.classList.remove('fm-dropzone-active');
	};
	element.addEventListener('dragenter', event => {
		if (!isFileDrag(event)) return;
		depth++;
		activate(event);
	}, { signal });
	element.addEventListener('dragover', event => {
		if (!isFileDrag(event)) return;
		activate(event);
	}, { signal });
	element.addEventListener('dragleave', event => {
		if (!element.classList.contains('fm-dropzone-active')) return;
		event.stopPropagation();
		depth = Math.max(0, depth - 1);
		if (event.relatedTarget ? !element.contains(event.relatedTarget) : depth === 0) clear();
	}, { signal });
	element.addEventListener('drop', event => {
		const files = Array.from(event.dataTransfer?.files || []);
		if (!files.length && !isFileDrag(event)) return;
		event.preventDefault();
		event.stopPropagation();
		clear();
		if (files.length) onFiles(files);
	}, { signal });
	element.addEventListener('dragend', clear, { signal });
	signal?.addEventListener('abort', clear, { once: true });
}
