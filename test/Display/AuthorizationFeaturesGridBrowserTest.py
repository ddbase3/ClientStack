from pathlib import Path
from base64 import b64encode
from playwright.sync_api import sync_playwright
import json,re,subprocess
r=Path(__file__).resolve().parents[3];cs=r/'ClientStack';host=(r/'Base3Template/assets/custom/style.css').read_text()
fixture=Path(__file__).with_name('AuthorizationFeaturesGridBrowserFixture.php')
def php(data):
	p=subprocess.run(['php',str(fixture)],input=json.dumps(data),text=True,capture_output=True,check=True);assert not p.stderr,p.stderr;return json.loads(p.stdout)
def assets(copy):
	imports={};css={}
	roots={copy:cs/('dev/ModularGrid/src' if copy=='dev' else 'assets/modulargrid'),'modulardropdown':cs/('dev/ModularDropdown/src' if copy=='dev' else 'assets/modulardropdown'),'modulardialog':cs/'assets/modulardialog','modularselect':cs/'assets/modularselect'}
	def alias(name,p):
		return 'test/'+name+'/'+str(p.relative_to(roots[name]))
	def dependency(name,p,path):
		# Resolve relative paths in the deployed sibling-library layout.
		public=cs/'assets'/('modulargrid' if name==copy else name)/p.relative_to(roots[name])
		target=(public.parent/path).resolve().relative_to(cs/'assets')
		module=copy if target.parts[0]=='modulargrid' else target.parts[0]
		return 'test/'+module+'/'+Path(*target.parts[1:]).as_posix()
	for name,src in roots.items():
		for p in src.rglob('*.js'):
			source=re.sub(r"([\'\"])(\.{1,2}/[^\'\"\n]+\.js)\1",lambda m:m.group(1)+dependency(name,p,m.group(2))+m.group(1),p.read_text())
			imports[alias(name,p)]='data:text/javascript;base64,'+b64encode(source.encode()).decode()
		for p in src.glob('styles/*.css'):
			content=p.read_text()
			if name==copy:
				content=content.replace('@import url("../../modulardropdown/styles/modulardropdown.css");',(roots['modulardropdown']/'styles/modulardropdown.css').read_text())
			css['https://grid.test/'+name+'/'+str(p.relative_to(src))]='data:text/css;base64,'+b64encode(content.encode()).decode()
	def rewrite(html):
		for name in roots:
			url='https://grid.test/'+name+'/index.js';html=html.replace(url.replace('/','\\/'),'test/'+name+'/index.js').replace(url,'test/'+name+'/index.js')
		for a,b in css.items():html=html.replace(a,b)
		return html
	return imports,rewrite
mock='''window.requests=[];window.deny='';window.fail=false;window.fetch=async (url,opt={})=>{const u=new URL(url);const body=opt.body?new URLSearchParams(opt.body).toString():'';const params=new URLSearchParams(body);requests.push({url,body});if(u.pathname.includes('authorizationaudienceusersearch')){return new Response(JSON.stringify(params.get('action')==='resolve'?{item:{value:params.get('id'),label:'User Twelve'}}:{items:[{value:'21',label:'User Twentyone'}],hasMore:false}));}const result=await phpFeatureRequest({body,deny,fail});return new Response(result.html,{status:result.status});};'''
with sync_playwright() as p:
	b=p.chromium.launch(executable_path='/usr/bin/chromium',args=['--no-sandbox']);n=0
	for copy in ['modulargrid','dev']:
		for w in [1440,440]:
			for last in [False,True]:
				start=php({'copy':copy});state={'rows':start['rows']};writes=[];imports,rewrite=assets(copy)
				def call(data):
					result=php({**data,'rows':state['rows'],'copy':copy});state['rows']=result['rows'];writes.append(result['writes']);return {'html':rewrite(result['html']),'status':result['status']}
				page=b.new_page(viewport={'width':w,'height':950});errors=[];page.on('pageerror',lambda e:errors.append(str(e)));page.expose_function('phpFeatureRequest',call)
				html='<meta charset="utf-8">'+('' if last else '<style>'+host+'</style>')+'<script type="importmap">'+json.dumps({'imports':imports})+'</script><script>'+mock+'</script><main data-base3-tab-panel>'+rewrite(start['html'])+'</main>'+('<style>'+host+'</style>' if last else '')
				page.set_default_timeout(7000);page.set_content(html);page.wait_for_selector('tbody .mg-row',timeout=10000)
				assert page.locator('tbody .mg-row').count()==3;assert page.locator('.mg-table-scroll').evaluate('(e)=>e.clientHeight')==(540 if w>900 else 420);assert page.locator('thead .mg-row-actions-trigger').count()==1
				assert page.locator('[data-feature-editor]').count()==0
				search=page.locator('input[type=search]');search.fill('Other feature');page.wait_for_function('document.querySelectorAll("tbody .mg-row").length===1');page.locator('.mg-clear-text-button').first.click();page.wait_for_function('document.querySelectorAll("tbody .mg-row").length===3')
				filters=page.locator('.mg-zone[data-zone=filters] select');filters.nth(1).select_option('criterion');page.wait_for_function('document.querySelectorAll("tbody .mg-row").length===1');assert 'Demo feature' in page.locator('tbody .mg-row').inner_text();filters.nth(1).select_option('')
				filters.nth(0).select_option('none');page.wait_for_function('document.querySelectorAll("tbody .mg-row").length===1');assert 'Empty feature' in page.locator('tbody .mg-row').inner_text();filters.nth(0).select_option('')
				group=page.locator('.mg-zone[data-zone=filters] input').first;group.fill('authors');page.wait_for_function('document.querySelectorAll("tbody .mg-row").length===1');assert 'Other feature' in page.locator('tbody .mg-row').inner_text();group.fill('');page.wait_for_function('document.querySelectorAll("tbody .mg-row").length===3')
				permission=page.locator('.mg-zone[data-zone=filters] input').last;permission.fill('system/demo');page.wait_for_function('document.querySelectorAll("tbody .mg-row").length===1');assert 'Demo feature' in page.locator('tbody .mg-row').inner_text();permission.fill('');page.wait_for_function('document.querySelectorAll("tbody .mg-row").length===3')
				def edit(name):
					page.locator('tbody .mg-row').filter(has_text=name).locator('.mg-row-actions-trigger').click();page.locator(".mg-dropdown-menu-floating").get_by_text('Bearbeiten',exact=True).click();page.locator('[data-feature-editor]').wait_for(timeout=5000);return page.locator('[data-feature-editor]')
				editor=edit('Demo feature');editor.locator('[data-audience-group]').first.select_option('authors');page.get_by_role('button',name='Abbrechen',exact=True).click();editor.wait_for(state='detached');assert sum(writes)==0
				editor=edit('Demo feature');rows=editor.locator('[data-audience-list] > [data-audience-row]');assert rows.count()==5;assert rows.locator('[data-audience-kind]').evaluate_all('(els)=>els.map(e=>e.value)')==['group','user','role','criterion','expression'];assert rows.nth(3).locator('[data-audience-json]').input_value()=='{"value":"first", "extra":"keep"}';assert rows.nth(4).locator('[data-audience-json]').input_value()=='{"not":{"group":"development"}}'
				page.wait_for_function('document.querySelector("[data-audience-user-wrap]").textContent.includes("User Twelve") || Array.from(document.querySelectorAll("[data-audience-user-wrap]")).some(e=>e.textContent.includes("User Twelve"))')
				rows.nth(1).locator('.mselect-input').fill('Twentyone');rows.nth(1).locator('.mselect-option').filter(has_text='User Twentyone').click();assert rows.nth(1).locator('[data-audience-number]').input_value()=='21'
				editor.locator('[data-audience-add]').click();assert rows.count()==6;rows.last.locator('[data-audience-kind]').select_option('group');rows.last.locator('[data-audience-group]').select_option('authors');rows.last.locator('[data-audience-remove]').click();assert rows.count()==5
				# Confirm original criterion config survives opening; editing one property preserves unknown keys.
				rows.nth(0).locator('[data-audience-group]').select_option('authors');rows.nth(4).locator('[data-audience-json]').fill('{"not":{"group":"authors"}}');rows.nth(3).locator('[data-audience-properties] input').first.fill('second');assert json.loads(rows.nth(3).locator('[data-audience-json]').input_value())=={'value':'second','extra':'keep'}
				page.evaluate('window.fail=true');page.get_by_role('button',name='Feature-Zielgruppen speichern',exact=True).click();page.wait_for_function('document.body.textContent.includes("nicht gespeichert")',timeout=5000);assert editor.is_visible();assert sum(writes)==0
				page.evaluate('window.fail=false');page.get_by_role('button',name='Feature-Zielgruppen speichern',exact=True).click();editor.wait_for(state='detached',timeout=7000);assert sum(writes)==1;assert state['rows'][0]['rules'][0]['value']=='authors';assert state['rows'][0]['rules'][1]['value']=='21';assert state['rows'][0]['rules'][2]['value']=='4';assert state['rows'][0]['rules'][4]['config']=='{"not":{"group":"authors"}}';assert state['rows'][1]['rules']==start['rows'][1]['rules'];assert json.loads(state['rows'][0]['rules'][3]['config'])=={'value':'second','extra':'keep'}
				editor=edit('Other feature');editor.locator('[data-audience-remove]').click();page.get_by_role('button',name='Feature-Zielgruppen speichern',exact=True).click();editor.wait_for(state='detached',timeout=7000);assert state['rows'][1]['rules']==[];assert len(state['rows'][0]['rules'])==5
				editor=edit('Demo feature');page.evaluate('window.deny="feature"');page.get_by_role('button',name='Feature-Zielgruppen speichern',exact=True).click();page.wait_for_function('document.querySelectorAll("tbody .mg-row").length===0');assert sum(writes)==2
				page.evaluate('document.querySelector("[data-base3-tab-panel]").dispatchEvent(new Event("base3:tab-control:unload"))');assert not errors,errors;print('PASS',copy,w,last,flush=True);page.close();n+=1
	b.close();print('PASS combinations',n)

# Reuse the existing browser fixture and module-loading harness for groups.
with sync_playwright() as p:
	b=p.chromium.launch(executable_path='/usr/bin/chromium',args=['--no-sandbox']);n=0
	for copy in ['modulargrid','dev']:
		for w in [1440,440]:
			for last in [False,True]:
				start=php({'kind':'groups','copy':copy})
				state={'entries':start['entries'],'defaultGroup':start['defaultGroup']}
				writes=[];imports,rewrite=assets(copy)
				def call(data):
					result=php({**data,**state,'kind':'groups','copy':copy})
					state.update(entries=result['entries'],defaultGroup=result['defaultGroup'])
					writes.append(result['writes'])
					return {'html':rewrite(result['html']),'status':result['status']}
				page=b.new_page(viewport={'width':w,'height':950});errors=[]
				page.on('pageerror',lambda e:errors.append(str(e)));page.expose_function('phpFeatureRequest',call)
				html='<meta charset="utf-8">'+('' if last else '<style>'+host+'</style>')+'<script type="importmap">'+json.dumps({'imports':imports})+'</script><script>'+mock+'</script><main data-base3-tab-panel>'+rewrite(start['html'])+'</main>'+('<style>'+host+'</style>' if last else '')
				page.set_default_timeout(7000);page.set_content(html);page.wait_for_selector('tbody .mg-row',timeout=10000)
				rows=page.locator('tbody .mg-row');editor=page.locator('[data-group-editor]');dialog=page.get_by_role('dialog');toolbar=page.locator('.mg-zone[data-zone=toolbar]')
				assert rows.count()==5 and editor.count()==0
				assert page.locator('.mg-table-scroll').evaluate('(e)=>e.clientHeight')==(540 if w>900 else 420)
				assert page.locator('thead .mg-row-actions-trigger').count()==1
				assert [s.strip() for s in toolbar.get_by_role('button').all_text_contents()[:3]]==['Gruppe erstellen','Neu laden','Optionale Standardgruppe']
				create=toolbar.get_by_role('button',name='Gruppe erstellen',exact=True)
				reload=toolbar.get_by_role('button',name='Neu laden',exact=True)
				assert create.evaluate('(node)=>getComputedStyle(node).backgroundColor')=='rgb(47, 93, 145)'
				assert create.evaluate('(node)=>getComputedStyle(node).color')=='rgb(255, 255, 255)'
				for button,icon in [(create,'plus-lg'),(reload,'arrow-clockwise')]:
					expected=page.evaluate("async ([url,icon])=>(await import(url)).createIcon(icon).outerHTML",[f'test/{copy}/index.js',icon])
					assert button.locator('svg.mg-icon').evaluate('(node)=>node.outerHTML')==expected
					assert button.evaluate('(node)=>node.parentElement.classList.contains("mg-inline-buttons")')
				assert rows.locator('td[data-mg-column-key="name"] .mg-cell-label > svg.mg-icon').count()==5
				reload.click();page.wait_for_function('window.requests.length>0');page.wait_for_function('document.querySelectorAll("tbody .mg-row").length===5')
				def wait_rows(count):
					page.wait_for_function('(n)=>document.querySelectorAll("tbody .mg-row").length===n',arg=count)
				def action(name,label):
					rows.filter(has_text=name).locator('.mg-row-actions-trigger').click()
					page.locator('.mg-dropdown-menu-floating').get_by_text(label,exact=True).click();editor.wait_for()
				def save(label='Gruppenzuordnungen speichern'):
					dialog.get_by_role('button',name=label,exact=True).click();editor.wait_for(state='detached',timeout=7000)
				def entry(name):
					return next(e for e in state['entries'] if e['name']==name)
				search=page.locator('input[type=search]');search.fill('Author group');wait_rows(1)
				page.locator('.mg-clear-text-button').first.click();wait_rows(5)
				filters=page.locator('.mg-zone[data-zone=filters] select')
				for i,value,count in [(0,'managed',3),(0,'code',2),(1,'locked',1),(2,'assigned',2),(3,'criterion',1),(4,'yes',1)]:
					filters.nth(i).select_option(value);wait_rows(count)
					filters.nth(i).select_option('');wait_rows(5)
				rows.filter(has_text='Code-owned developers').locator('.mg-row-actions-trigger').click()
				assert page.locator('.mg-dropdown-menu-floating').get_by_text('Gruppe löschen',exact=True).count()==0
				page.locator('[data-base3-display=authorizationgroupsdisplay] h3').click()
				action('Locked group','Details');assert editor.get_attribute('data-readonly') is not None
				assert editor.locator('[data-audience-editor]').count()==0 and 'examplecriterion' in editor.inner_text()
				assert dialog.get_by_role('button',name='Gruppenzuordnungen speichern').count()==0
				dialog.get_by_role('button',name='Schließen',exact=True).last.click();editor.wait_for(state='detached')
				action('Code-owned developers','Bearbeiten');assert 'fixed' in editor.inner_text()
				assert editor.locator('[data-audience-list] > [data-audience-row]').count()==0
				dialog.get_by_role('button',name='Abbrechen',exact=True).click();editor.wait_for(state='detached');assert sum(writes)==0
				action('Author group','Bearbeiten');assignments=editor.locator('[data-audience-list] > [data-audience-row]')
				assert assignments.locator('[data-audience-kind]').evaluate_all('(els)=>els.map(e=>e.value)')==['user','role','criterion','expression']
				assert editor.locator('[data-audience-kind] option[value=group]').count()==0
				assert assignments.nth(2).locator('[data-audience-json]').input_value()=='{"value":"first", "extra":"keep"}'
				page.wait_for_function('Array.from(document.querySelectorAll("[data-audience-user-wrap]")).some(e=>e.textContent.includes("User Twelve"))')
				assignments.nth(0).locator('.mselect-input').fill('Twentyone');assignments.nth(0).locator('.mselect-option').filter(has_text='User Twentyone').click()
				assert assignments.nth(0).locator('[data-audience-number]').input_value()=='21'
				assignments.nth(2).locator('[data-audience-properties] input').first.fill('second')
				assert json.loads(assignments.nth(2).locator('[data-audience-json]').input_value())=={'value':'second','extra':'keep'}
				editor.locator('[data-audience-add]').click();assert assignments.count()==5
				assignments.last.locator('[data-audience-remove]').click();assert assignments.count()==4
				page.evaluate('window.fail=true');dialog.get_by_role('button',name='Gruppenzuordnungen speichern',exact=True).click()
				page.wait_for_function('document.body.textContent.includes("nicht gespeichert")');assert editor.is_visible() and sum(writes)==0
				page.evaluate('window.fail=false');save()
				assert entry('authors')['rows'][0]['value']=='21' and len(entry('authors')['rows'])==4
				assert entry('other')['rows']==start['entries'][3]['rows']
				assert entry('development')['codeCriteria']==start['entries'][1]['codeCriteria'] and state['defaultGroup']=='authors'
				action('Other group','Bearbeiten');editor.locator('[data-audience-remove]').click();save()
				assert entry('other')['rows']==[] and len(entry('authors')['rows'])==4
				toolbar.get_by_role('button',name='Gruppe erstellen',exact=True).click();editor.wait_for()
				editor.locator('[name=base3_group_name]').fill('new_group');editor.locator('[name=base3_group_description]').fill('New group');save('Gruppe erstellen');wait_rows(6)
				toolbar.get_by_role('button',name='Optionale Standardgruppe',exact=True).click();editor.wait_for()
				select=editor.locator('[name=base3_default_group]');assert select.input_value()=='authors'
				assert select.locator('option[value=development],option[value=locked]').count()==0
				select.select_option('new_group');save();assert state['defaultGroup']=='new_group'
				action('New group','Gruppe löschen');dialog.get_by_role('button',name='Gruppe löschen',exact=True).click()
				page.wait_for_function('document.body.textContent.includes("nicht gespeichert")');assert editor.is_visible()
				dialog.get_by_role('button',name='Abbrechen',exact=True).click();editor.wait_for(state='detached')
				toolbar.get_by_role('button',name='Optionale Standardgruppe',exact=True).click();editor.wait_for()
				editor.locator('[name=base3_default_group]').select_option('');save();assert state['defaultGroup']==''
				action('New group','Gruppe löschen');save('Gruppe löschen');wait_rows(5);assert len(state['entries'])==5
				action('Referenced group','Gruppe löschen');dialog.get_by_role('button',name='Gruppe löschen',exact=True).click()
				page.wait_for_function('document.body.textContent.includes("nicht gespeichert")');assert editor.is_visible()
				dialog.get_by_role('button',name='Abbrechen',exact=True).click();editor.wait_for(state='detached')
				action('Author group','Bearbeiten');page.evaluate('window.deny="feature"')
				dialog.get_by_role('button',name='Gruppenzuordnungen speichern',exact=True).click();wait_rows(0);assert sum(writes)==6
				page.evaluate('document.querySelector("[data-base3-tab-panel]").dispatchEvent(new Event("base3:tab-control:unload"))')
				assert not errors,errors
				print('PASS groups',copy,w,last,flush=True);page.close();n+=1
	b.close();print('PASS group combinations',n)
