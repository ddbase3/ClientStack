// Shared schema controls. Domain validation remains with the server-side schema owner.
// A unique enumerated array uses a group of native checkboxes.
export function isEnumList(schema) {
	return schema.type === 'array' && schema.uniqueItems === true && Array.isArray(schema.items?.enum);
}
export function isEnumListControl(input) {
	return input.hasAttribute('data-base3-schemaform-enum-list');
}
export function readEnumList(input) {
	return Array.from(input.querySelectorAll('input[type="checkbox"]:checked'), option => JSON.parse(option.value));
}
function enumListValid(input) {
	const count = readEnumList(input).length;
	return count >= Number(input.dataset.minItems) &&
		(input.dataset.maxItems === undefined || count <= Number(input.dataset.maxItems));
}
export function validateEnumList(input) {
	if (enumListValid(input)) {
		input.removeAttribute('aria-invalid');
		return true;
	}
	input.setAttribute('aria-invalid', 'true');
	input.querySelector('input[type="checkbox"]')?.focus();
	return false;
}
export function createInput(schema, value, options = {}) {
	const type = Array.isArray(schema.type) ? schema.type.find(t => t !== 'null') : schema.type;
	if (isEnumList(schema)) {
		const input = make('div');
		input.className = 'base3-schemaform-enum-list';
		input.setAttribute('data-base3-schemaform-enum-list', '');
		input.setAttribute('role', 'group');
		input.dataset.minItems = String(schema.minItems ?? 0);
		if (schema.maxItems !== undefined) input.dataset.maxItems = String(schema.maxItems);
		const selected = Array.isArray(value) ? value : [];
		schema.items.enum.forEach((v, i) => {
			const option = make('input');
			option.type = 'checkbox';
			if (options.name) option.name = options.name;
			option.value = JSON.stringify(v);
			option.checked = selected.some(entry => JSON.stringify(entry) === option.value);
			const label = make('label');
			label.append(option, make('span', schema.items.enumNames?.[i] ?? String(v)));
			input.append(label);
		});
		input.addEventListener('change', () => {
			if (enumListValid(input)) input.removeAttribute('aria-invalid');
		});
		return input;
	}
	const input = document.createElement(Array.isArray(schema.enum) ? 'select' : options.textarea ? 'textarea' : 'input');
	if (Array.isArray(schema.enum)) {
		schema.enum.forEach((v, i) => {
			const option = document.createElement('option');
			option.value = String(v);
			option.textContent = schema.enumNames?.[i] ?? String(v);
			input.append(option);
		});
	} else if (input.tagName === 'INPUT') {
		input.type = type === 'boolean' ? 'checkbox' : ['integer','number'].includes(type) ? 'number' : options.password ? 'password' : 'text';
		if (input.type === 'number') input.step = type === 'integer' ? '1' : 'any';
		if (schema.minimum !== undefined) input.min = schema.minimum;
		if (schema.maximum !== undefined) input.max = schema.maximum;
		if (schema.minLength !== undefined) input.minLength = schema.minLength;
		if (schema.maxLength !== undefined) input.maxLength = schema.maxLength;
		if (schema.pattern && input.type === 'text') input.pattern = schema.pattern;
	}
	if (input.type === 'checkbox') input.checked = value === true || value === 1 || value === '1';
	else if (value !== undefined && value !== null) input.value = String(value);
	if (schema.description) input.title = schema.description;
	return input;
}
function make(tag, label) {
	const n = document.createElement(tag);
	if (label !== undefined) n.textContent = label;
	return n;
}
let descriptionId = 0;
function help(schema, container, input) {
	if (!schema.description) return;
	const hint = make('small', schema.description);
	hint.className = 'base3-schemaform-hint';
	hint.id = 'base3-schemaform-hint-' + (++descriptionId);
	if (input) input.setAttribute('aria-describedby', hint.id);
	container.append(hint);
}
function labeledControl(input, title, schema = {}) {
	const field = make('div');
	field.className = 'base3-schemaform-field';
	if (isEnumListControl(input)) {
		const caption = make('span', title);
		caption.className = 'base3-schemaform-label';
		caption.id = 'base3-schemaform-label-' + (++descriptionId);
		input.setAttribute('aria-labelledby', caption.id);
		field.append(caption, input);
		help(schema, field, input);
		return field;
	}
	const label = make('label');
	label.className = input.type === 'checkbox' ? 'base3-schemaform-check' : 'base3-schemaform-label';
	const caption = make('span', title);
	if (input.type === 'checkbox') label.append(input, caption);
	else label.append(caption, input);
	field.append(label);
	help(schema, field, input);
	return field;
}
function actionButton(title) {
	const button = make('button', title);
	button.type = 'button';
	button.className = 'md-button';
	return button;
}
export function createEditor(schema, value, labels, depth = 0) {
	if (depth > 15) throw new Error('schema depth');
	const root = make('div');
	root.className = 'base3-schemaform';
	const type = Array.isArray(schema.type) ? schema.type.find(t => t !== 'null') : schema.type;
	const current = value ?? schema.default;
	let read;
	if (type === 'object' || schema.properties || Object.keys(schema).length === 0) {
		if (schema.title) {
			const heading = make('div', schema.title);
			heading.className = 'base3-schemaform-heading';
			root.append(heading);
		}
		help(schema, root);
		const layout = make('div');
		layout.className = 'base3-schemaform-fields';
		if (Object.keys(schema.properties || {}).length) root.append(layout);
		const fields = Object.entries(schema.properties || {}).map(([key, spec]) => {
			const child = createEditor({...spec,title:spec.title || labels[key] || key}, current?.[key], labels, depth + 1);
			layout.append(child.element);
			return [key, child, (schema.required || []).includes(key)];
		});
		read = () => Object.fromEntries(fields.flatMap(([key, child, required]) => {
			const value = child.read();
			if (value === undefined && required) throw new Error('required');
			return value === undefined ? [] : [[key, value]];
		}));
	} else if (isEnumList(schema)) {
		const input = createInput(schema, current);
		root.append(labeledControl(input, schema.title || labels.field_value, schema));
		read = () => {
			if (!validateEnumList(input)) throw new Error('invalid');
			return readEnumList(input);
		};
	} else if (type === 'array') {
		if (schema.title) {
			const heading = make('div', schema.title);
			heading.className = 'base3-schemaform-heading';
			root.append(heading);
		}
		help(schema, root);
		const list = make('div');
		list.className = 'base3-schemaform-array';
		const rows = [];
		function add(v) {
			const row = make('div');
			row.className = 'base3-schemaform-item';
			const child = createEditor(schema.items || {}, v, labels, depth + 1);
			const button = actionButton(labels.remove_assignment);
			const entry = {row,child};
			button.onclick = () => { rows.splice(rows.indexOf(entry), 1); row.remove(); };
			rows.push(entry);
			row.append(child.element, button);
			list.append(row);
		}
		(Array.isArray(current) ? current : []).forEach(add);
		const button = actionButton(labels.add_assignment);
		button.onclick = () => add();
		root.append(list,button);
		read = () => rows.map(({child}) => child.read());
	} else {
		const input = createInput(schema,current);
		root.append(labeledControl(input, schema.title || labels.field_value, schema));
		read = () => {
			if (!input.checkValidity()) { input.reportValidity(); throw new Error('invalid'); }
			if (input.type === 'checkbox') return input.checked;
			if (input.value === '') return undefined;
			if (Array.isArray(schema.enum)) return schema.enum.find(v => String(v) === input.value);
			return ['integer','number'].includes(type) ? Number(input.value) : input.value;
		};
	}
	return {element:root,read};
}
export function createPolicyEditor(options, value, labels, depth = 0) {
	if (depth > 12) throw new Error('policy depth');
	const root = make('div'), fields = make('div');
	root.className = 'base3-schemaform';
	fields.className = 'base3-schemaform';
	const select = make('select');
	Object.values(options).forEach(option => {
		const node = make('option', labels[option.id] || option.label);
		node.value = option.id;
		select.append(node);
	});
	select.value = value?.policy || 'manualonlyjobpolicy';
	let read;
	function render(data = {}) {
		fields.replaceChildren();
		const schema = options[select.value]?.schema || {};
		if (schema.type === 'array' && schema.items?.properties?.policy) {
			const children = [];
			const list = make('div');
			list.className = 'base3-schemaform-array';
			function add(v) {
				const child = createPolicyEditor(options,v,labels,depth+1);
				const row = make('div'), remove = actionButton(labels.remove_assignment);
				row.className = 'base3-schemaform-item';
				remove.onclick = () => { children.splice(children.indexOf(child),1); row.remove(); };
				children.push(child);
				row.append(child.element, remove);
				list.append(row);
			}
			(data.items || (Array.isArray(data) ? data : [])).forEach(add);
			const addButton = actionButton(labels.add_assignment);
			addButton.onclick = () => add();
			fields.append(list,addButton);
			read = () => ({items:children.map(child => child.read())});
		} else if (schema.properties?.policy && schema.properties?.data) {
			const child = createPolicyEditor(options,data.item || data,labels,depth+1);
			fields.append(child.element);
			read = () => child.read();
		} else {
			const properties = {...schema.properties};
			delete properties.id; delete properties.policy_id;
			const editor = createEditor({...schema,title:undefined,type:'object',properties},data,labels,depth+1);
			fields.append(editor.element);
			read = editor.read;
		}
	}
	select.onchange = () => render();
	render(value?.data);
	root.append(labeledControl(select, labels.policy), fields);
	return {element:root,read:()=>({policy:select.value,data:read()})};
}
