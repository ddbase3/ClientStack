"""Real template and both grid asset trees, deterministic AJAX responses.

PHP service/display tests cover the server's real inventory and access boundary.
This test deliberately does not claim to be an authenticated deployment test.
"""
from pathlib import Path
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright
import json
import os
import subprocess
import threading

ROOT = Path(__file__).resolve().parents[2]
PREFIX = 'Base3\\CoreFoundation\\Api\\'
PARENT = PREFIX + 'IBase'
CHILD = PREFIX + 'IOutput'
PREFERRED = PREFIX + 'IRequest'
IMPLEMENTATION = 'Example\\Output'

def make_row(name, parents, registered):
	return dict(id=PREFIX + name, name=name, namespace=PREFIX[:-1],
		module='CoreFoundation', file='src/Api/' + name + '.php',
		description='Contract ' + name, registered=registered, service=IMPLEMENTATION if registered else None,
		implementationCount=1, methodCount=1, documented=True, deprecated=False,
		parents=parents, constantCount=0)

ROWS = [make_row('IBase', [], False), make_row('IOutput', [PARENT], True),
	make_row('IBaseExtension', [PARENT], False), make_row('IRequest', [], False)]
DOC = ('Returns the output.\n\n@param int $page Index.\n'
	'@return array{rows:array,total:int} Page and count.\n'
	'  Stable ID tie-breaker.\n@throws \\RuntimeException On failure.\n'
	'@see Another contract.')
METHODS = [dict(name='getOutput', signature='public function getOutput(int $page): array;',
	declaringType=PARENT, phpDoc=DOC, deprecated=False)]
IMPLEMENTATION_METHODS = [dict(METHODS[0], declaringType=IMPLEMENTATION, phpDoc='', inContract=True,
	contracts=[dict(id=PARENT, phpDoc=DOC), dict(id=PREFERRED, phpDoc='Second contract documentation.')])]
def detail(row):
	return dict(**row, implementations=[IMPLEMENTATION], phpDoc='Contract documentation.',
		methods=METHODS, constants=[], interfaceLinks=list(set(row['parents'] + [PARENT])))

class Handler(SimpleHTTPRequestHandler):
	def __init__(self, *args, **kwargs):
		super().__init__(*args, directory=str(ROOT / 'assets'), **kwargs)

	def log_message(self, *args):
		pass

	def translate_path(self, path):
		if self.server.source == 'dev' and path.startswith('/modulargrid/'):
			return str(ROOT / 'dev/ModularGrid/src' / urlparse(path).path.removeprefix('/modulargrid/'))
		return super().translate_path(path)

	def reply(self, body, mime='application/json', status=200):
		data = body.encode() if isinstance(body, str) else json.dumps(body).encode()
		self.send_response(status)
		self.send_header('Content-Type', mime)
		self.send_header('Content-Length', str(len(data)))
		self.end_headers()
		try:
			self.wfile.write(data)
		except (BrokenPipeError, ConnectionResetError):
			pass

	def do_GET(self):
		url = urlparse(self.path)
		query = parse_qs(url.query)
		if url.path == '/':
			return self.reply(self.server.html, 'text/html; charset=utf-8')
		if url.path == '/api/list':
			search = query.get('search', [''])[0].lower()
			scope = query.get('filters[scope]', ['preferred'])[0]
			rows = [row for row in ROWS if (scope != 'container' or row['registered'])
				and (scope != 'preferred' or row['id'] == PREFERRED)]
			if search:
				exact = [row['id'] for row in ROWS if search in [row['id'].lower(), row['name'].lower()]]
				rows = [row for row in rows if row['id'] in exact] if exact else [row for row in rows if search in row['id'].lower()]
			list_rows = [{key: value for key, value in row.items() if key not in ('parents','interfaceLinks')} for row in rows]
			return self.reply(dict(ok=True, data=dict(rows=list_rows, total=len(list_rows))))
		if url.path == '/api/detail':
			return self.reply(dict(ok=True, data=detail(next(row for row in ROWS if row['id'] == query['id'][0]))))
		if url.path == '/api/implementation':
			return self.reply(dict(ok=True, data=dict(id=IMPLEMENTATION, name='Output', module='CoreFoundation',
				file='src/Output.php', phpDoc='Implementation documentation.', parents=[],
				interfaces=[CHILD, PREFERRED, PARENT], constructor=None, methods=IMPLEMENTATION_METHODS,
				interfaceLinks=[CHILD, PREFERRED, PARENT])))
		return super().do_GET()

def run(browser, url, width):
	page = browser.new_page(viewport={'width': width, 'height': 850})
	errors = []
	page.on('pageerror', lambda error: errors.append(str(error)))
	page.goto(url)
	page.locator('tbody .mg-row').first.wait_for()
	scope = page.locator('select[data-filter-key="scope"]')
	assert scope.input_value() == 'preferred'
	assert page.locator('tbody .mg-row').count() == 1
	assert page.locator('tbody .mg-row [data-mg-column-key="name"]').inner_text().strip() == 'IRequest'
	assert page.locator('tbody .mg-row [data-mg-column-key="service"]').inner_text().strip() == 'Not registered'
	assert page.locator('select[data-filter-key="registered"]').count() == 0
	page.locator('.mg-compact-filter-clear').click()
	assert scope.input_value() == 'all'
	page.wait_for_function('document.querySelectorAll("tbody .mg-row").length === 4')
	assert page.locator('.mg-row-detail-toggle').count() == 0
	assert page.locator('thead [data-mg-column-key="parents"], tbody [data-mg-column-key="parents"]').count() == 0
	search = page.locator('input[type=search]')
	search.fill('ioutput')
	page.wait_for_function('document.querySelectorAll("tbody .mg-row").length === 1 && document.querySelector("tbody .mg-row [data-mg-column-key=name]").textContent.trim() === "IOutput"')
	search.fill('')
	page.wait_for_function('document.querySelectorAll("tbody .mg-row").length === 4')
	row = page.locator('tbody .mg-row').filter(has=page.get_by_text('IOutput', exact=True))
	assert row.locator('[data-mg-column-key="service"]').inner_text().strip() == IMPLEMENTATION
	row.locator('input[type=checkbox]').check()
	assert page.locator('.mg-detail-row').count() == 0
	row.locator('[data-mg-column-key="name"]').click()
	page.get_by_text('Contract documentation.', exact=True).wait_for()
	detail_node = page.locator('.mg-row-detail')
	detail_node.get_by_role('button', name='Container', exact=True).click()
	assert detail_node.get_by_text(IMPLEMENTATION, exact=True).is_visible()
	assert detail_node.get_by_role('button', name='Copy service class', exact=True).is_visible()
	detail_node.get_by_role('button', name='Overview', exact=True).click()
	fullscreen_button = detail_node.get_by_role('button', name='Fullscreen', exact=True)
	assert fullscreen_button.evaluate('(e) => getComputedStyle(e).cssFloat') == 'right'
	copy_group = detail_node.locator('.mg-inline-buttons').filter(has=page.get_by_role('button', name='Copy interface name', exact=True))
	assert float(copy_group.evaluate('(e) => parseFloat(getComputedStyle(e).columnGap)')) > 0
	fullscreen_button.click()
	page.wait_for_function('document.fullscreenElement === document.querySelector(".mg-row-detail")')
	page.evaluate('window.originalFullscreenDetail = document.fullscreenElement')
	assert page.locator('.md-surface').count() == 0
	assert page.evaluate('''() => {
		const el = document.fullscreenElement, r = el.getBoundingClientRect();
		const cs = getComputedStyle(el);
		return r.x === 0 && r.y === 0 && Math.abs(r.width - innerWidth) < 1
			&& Math.abs(r.height - innerHeight) < 1 && cs.margin === '0px'
			&& cs.padding === '10px 12px' && cs.borderTopWidth === '0px';
	}''')
	detail_node.get_by_role('button', name='Methods', exact=True).click()
	method = page.locator('.mg-row-detail-section .mg-row-detail-method').first
	method.locator('summary').click()
	assert method.get_by_role('link', name=PARENT, exact=True).is_visible()
	doc = method.locator('.mg-row-detail-doc')
	assert doc.locator('p').inner_text() == 'Returns the output.'
	assert doc.locator('th').all_text_contents() == ['@param', '@return', '@throws', '@see']
	assert 'Stable ID tie-breaker.' in doc.locator('tr').nth(1).locator('td').inner_text()
	assert float(method.locator('.mg-row-detail-method-body').evaluate('(e) => parseFloat(getComputedStyle(e).paddingBottom)')) >= 12
	assert method.locator('table').first.evaluate('(e) => getComputedStyle(e.querySelector("th")).borderTopWidth') == '1px'
	assert page.evaluate('document.fullscreenElement === window.originalFullscreenDetail')
	detail_node.get_by_role('button', name='Implementations', exact=True).click()
	detail_node.get_by_role('button', name=IMPLEMENTATION, exact=True).click()
	page.get_by_text('Implementation documentation.', exact=True).wait_for()
	interfaces = detail_node.locator('tr').filter(has=page.get_by_role('rowheader', name='Implementations', exact=True))
	assert interfaces.locator('a').all_text_contents() == [CHILD, PREFERRED, PARENT]
	assert interfaces.locator('br').count() == 2
	method = detail_node.locator('.mg-row-detail-method').first
	method.locator('summary').click()
	origins = method.locator('tr').filter(has=page.get_by_role('rowheader', name='Interface declarations', exact=True))
	assert origins.locator('a').all_text_contents() == [PARENT, PREFERRED]
	assert origins.locator('br').count() == 1
	assert method.get_by_text('PHPDoc from interfaces', exact=True).is_visible()
	assert method.get_by_text('Second contract documentation.', exact=True).is_visible()
	assert method.get_by_role('button', name='Copy interface PHPDoc', exact=True).is_visible()
	assert page.evaluate('document.fullscreenElement === window.originalFullscreenDetail')
	detail_node.get_by_role('button', name='Exit fullscreen', exact=True).click()
	page.wait_for_function('document.fullscreenElement === null')
	assert page.get_by_text('Implementation documentation.', exact=True).is_visible()
	# The original row remains open, and keyboard interaction uses the same plugin.
	row.focus()
	row.press('Enter')
	assert page.locator('.mg-detail-row').count() == 0
	row.focus()
	row.press('Space')
	page.get_by_text('Contract documentation.', exact=True).wait_for()
	scope = page.locator('select[data-filter-key="scope"]')
	scope.select_option('container')
	page.wait_for_function('document.querySelectorAll("tbody .mg-row").length === 1')
	# Scope changes close the detail. Reopen, then navigate from its overview.
	row.locator('[data-mg-column-key="name"]').click()
	page.get_by_text('Contract documentation.', exact=True).wait_for()
	fields = page.locator('.mg-row-detail-section table').first
	assert fields.locator('th').all_text_contents()[:3] == ['Fully qualified name', 'Extends', 'Module']
	fields.get_by_role('link', name=PARENT, exact=True).click()
	assert page.locator('input[type=search]').input_value() == PARENT
	assert scope.input_value() == 'all'
	page.wait_for_function('(parent) => document.querySelectorAll("tbody .mg-row").length === 1 && document.querySelector("tbody .mg-row [data-mg-column-key=name]").textContent.trim() === parent', arg='IBase')
	assert page.locator('.mg-detail-row').count() == 0
	# Method declaring type links use the same search command and unrestricted scope.
	# Navigating from fullscreen must also release the old fullscreen detail.
	search.fill('ioutput')
	page.wait_for_function('document.querySelector("tbody .mg-row [data-mg-column-key=name]")?.textContent.trim() === "IOutput"')
	row.locator('[data-mg-column-key="name"]').click()
	page.get_by_text('Contract documentation.', exact=True).wait_for()
	detail_node.get_by_role('button', name='Fullscreen', exact=True).click()
	page.wait_for_function('document.fullscreenElement !== null')
	detail_node.get_by_role('button', name='Methods', exact=True).click()
	method = detail_node.locator('.mg-row-detail-method').first
	method.locator('summary').click()
	method.get_by_role('link', name=PARENT, exact=True).click()
	page.wait_for_function('document.fullscreenElement === null')
	page.wait_for_function('document.querySelector("tbody .mg-row [data-mg-column-key=name]")?.textContent.trim() === "IBase"')
	assert search.input_value() == PARENT
	search.fill('ioutput')
	page.wait_for_function('document.querySelector("tbody .mg-row [data-mg-column-key=name]")?.textContent.trim() === "IOutput"')
	row.locator('[data-mg-column-key="name"]').click()
	page.get_by_text('Contract documentation.', exact=True).wait_for()
	detail_node.get_by_role('button', name='Implementations', exact=True).click()
	detail_node.get_by_role('button', name=IMPLEMENTATION, exact=True).click()
	page.get_by_text('Implementation documentation.', exact=True).wait_for()
	method = detail_node.locator('.mg-row-detail-method').first
	method.locator('summary').click()
	origins = method.locator('tr').filter(has=page.get_by_role('rowheader', name='Interface declarations', exact=True))
	origins.get_by_role('link', name=PREFERRED, exact=True).click()
	page.wait_for_function('document.querySelector("tbody .mg-row [data-mg-column-key=name]")?.textContent.trim() === "IRequest"')
	assert search.input_value() == PREFERRED
	page.locator('tbody .mg-row [data-mg-column-key="name"]').click()
	page.get_by_text('Contract documentation.', exact=True).wait_for()
	page.get_by_role('button', name='Fullscreen', exact=True).click()
	page.wait_for_function('document.fullscreenElement !== null')
	page.evaluate('document.querySelector("[data-base3-tab-panel]").dispatchEvent(new Event("base3:tab-control:unload"))')
	page.wait_for_function('document.fullscreenElement === null')
	assert not errors, errors
	page.close()

if __name__ == '__main__':
	fixture = str(Path(__file__).with_name('InterfacesGridBrowserFixture.php').resolve())
	# ILIAS imports PHP files during static artifact generation. Inclusion must be silent,
	# while the standalone CLI invocation must still render the browser test page.
	assert subprocess.check_output(['php', '-r', 'require $argv[1];', fixture], text=True) == ''
	html = subprocess.check_output(['php', fixture], text=True)
	assert html.startswith('<!doctype html>')
	assert html.rstrip().endswith('</main>')
	with sync_playwright() as pw:
		browser = pw.chromium.launch(executable_path=os.environ.get('CHROMIUM_PATH', '/usr/bin/chromium'), args=['--no-sandbox'])
		server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
		server.html = html
		threading.Thread(target=server.serve_forever, daemon=True).start()
		try:
			for source in ['assets', 'dev']:
				server.source = source
				for width in [1440, 600]:
					run(browser, f'http://127.0.0.1:{server.server_port}/', width)
					print(f'PASS Interfaces template / {source} / {width}', flush=True)
		finally:
			server.shutdown()
			browser.close()
