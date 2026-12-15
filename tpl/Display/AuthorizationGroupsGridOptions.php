		const toolbar = [
			toolbarButton(text.create, 'plus-lg', () => openEditor({ action: 'create_form', submitAction: 'create', title: text.create_title, submitLabel: text.create, successMessage: text.created }), true),
			reload,
			toolbarButton(text.default_group, 'gear', () => openEditor({ action: 'fallback_form', submitAction: 'fallback', title: text.default_group, successMessage: text.default_saved }))
		];
		const fields = [
			{ key: 'source', label: text.source, type: 'select', match: 'equals', options: [
				{ value: '', label: text.all_sources }, { value: 'code', label: text.source_code }, { value: 'managed', label: text.source_managed }
			] },
			{ key: 'editability', label: text.editability, type: 'select', match: 'equals', options: [
				{ value: '', label: text.all_editability }, { value: 'editable', label: text.editable }, { value: 'locked', label: text.locked }
			] },
			...assignmentFields,
			{ key: 'fallbackState', label: text.default_group, type: 'select', match: 'equals', options: [
				{ value: '', label: text.all_fallback_states }, { value: 'yes', label: text.fallback_yes }, { value: 'no', label: text.fallback_no }
			] }
		];
		const rowActions = [
			{ key: 'edit', label: text.edit, isVisible: ({ row }) => row.editability === 'editable', onClick: ({ row }) => openEditor({ row, title: text.edit + ': ' + row.name }) },
			{ key: 'details', icon: 'eye', label: text.details, isVisible: ({ row }) => row.editability === 'locked', onClick: ({ row }) => openEditor({ row, title: text.details + ': ' + row.name, readOnly: true }) },
			{ key: 'delete', label: text.remove_group, isVisible: ({ row }) => row.source === 'managed' && row.editability === 'editable', onClick: ({ row }) => openEditor({ row, action: 'remove_form', submitAction: 'remove', title: text.remove_group + ': ' + row.name, submitLabel: text.remove_group, successMessage: text.removed }) }
		];
		const columns = [
			{ key: 'name', label: text.group_name, width: 240, render: value => createCellLabel(value, { icon: 'person' }) },
			{ key: 'description', label: text.description, width: 340 },
			{ key: 'source', label: text.source, width: 175, render: value => createStatusPill(value === 'code' ? text.source_code : text.source_managed, value === 'code' ? 'builtin' : 'configured') },
			{ key: 'editability', label: text.editability, width: 155, render: value => createStatusPill(text[value], value === 'editable' ? 'enabled' : 'locked') },
			{ key: 'codeMembership', label: text.code_membership, width: 175, render: value => createStatusPill(value === 'fixed' ? text.fixed_criteria : text.no_fixed_criteria, value === 'fixed' ? 'builtin' : 'inactive') },
			{ key: 'audiences', label: text.configured_membership, width: 340, render: value => createCellPills(value, { emptyText: text.no_assignments }) },
			{ key: 'fallbackState', label: text.default_group, width: 200, render: value => createStatusPill(value === 'yes' ? text.fallback_yes : text.fallback_no, value === 'yes' ? 'enabled' : 'inactive') }
		];
		const sortKey = 'name';
