		const toolbar = [reload];
		const fields = [
			...assignmentFields,
			{ key: 'directGroups', label: text.direct_group, type: 'text', match: 'contains' },
			{ key: 'permissions', label: text.permissions, type: 'text', placeholder: text.filter_permission, match: 'contains' }
		];
		const rowActions = [{ key: 'edit', label: text.edit, onClick: ({ row }) => openEditor({ row, title: text.edit + ': ' + row.label }) }];
		const columns = [
			{ key: 'label', label: text.feature_label, width: 260, render: value => createCellLabel(value, { icon: 'gear' }) },
			{ key: 'name', label: text.feature_name, width: 260 },
			{ key: 'description', label: text.description, width: 340 },
			{ key: 'permissions', label: text.permissions, width: 300, render: value => createCellPills(value) },
			{ key: 'audiences', label: text.audiences, width: 340, render: value => createCellPills(value, { emptyText: text.no_assignments }) }
		];
		const sortKey = 'label';
