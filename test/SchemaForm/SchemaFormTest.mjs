import test from 'node:test';
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';

import {Node,all} from './Fixture/SchemaFormNode.mjs';

globalThis.document={createElement:tag=>new Node(tag)};
const source=await readFile(new URL('../../assets/schemaform/index.js',import.meta.url),'utf8');
const {createEditor,createPolicyEditor,createInput,readEnumList,isEnumListControl,validateEnumList}=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
const labels={policy:'Policy',field_value:'Value',remove_assignment:'Remove',add_assignment:'Add'};
test('typed configuration, required values and numeric validation',()=>{
	const form=createEditor({type:'object',properties:{n:{type:'integer',minimum:1},flag:{type:'boolean'},kind:{type:'string',enum:['a','b']}}},{n:7,flag:true,kind:'b'},labels);
	assert.deepEqual(form.read(),{n:7,flag:true,kind:'b'});
	all(form.element).find(node => node.tagName==='INPUT' && node.type==='number').value='0';
	assert.throws(()=>form.read());
	assert.deepEqual(createEditor({},undefined,labels).read(),{});
});
test('logical policies use existing grammar without client-owned IDs',()=>{
	const opts={intervaljobpolicy:{label:'Interval',id:'intervaljobpolicy',schema:{type:'object',required:['seconds'],properties:{seconds:{type:'integer'},id:{type:'string'}}}},alljobexecutionpolicy:{label:'All',id:'alljobexecutionpolicy',schema:{type:'array',items:{properties:{policy:{type:'string'}}}}}};
	const value={policy:'alljobexecutionpolicy',data:{items:[{policy:'intervaljobpolicy',data:{seconds:60,id:'ignored'}}]}};
	assert.deepEqual(createPolicyEditor(opts,value,labels).read(),{policy:'alljobexecutionpolicy',data:{items:[{policy:'intervaljobpolicy',data:{seconds:60}}]}});
});

test('schema labels and visible hints are associated with their fields',()=>{
	const schema={type:'object',properties:{time:{type:'string',title:'Time',description:'Format HH:MM.'}}};
	const form=createEditor(schema,{time:'08:00'},labels);
	const nodes=all(form.element);
	const input=nodes.find(node=>node.tagName==='INPUT');
	const hint=nodes.find(node=>node.className==='base3-schemaform-hint');
	const label=nodes.find(node=>node.tagName==='LABEL');
	assert.equal(hint.textContent,'Format HH:MM.');
	assert.equal(input.attributes['aria-describedby'],hint.id);
	assert.equal(label.children[0].textContent,'Time');
	assert.ok(label.children.includes(input));
	assert.ok(!nodes.some(node=>node.tagName==='FIELDSET'));
	assert.deepEqual(form.read(),{time:'08:00'});
});

test('calendar checkbox lists preserve typed values, field labels and selection limits',()=>{
	const weekdays={type:'array',title:'Wochentage',description:'Mehrfachauswahl',uniqueItems:true,minItems:1,items:{type:'integer',enum:[1,2,3,4,5,6,7],enumNames:['Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag','Sonntag']}};
	const options={weeklyjobpolicy:{label:'Wöchentlich',id:'weeklyjobpolicy',schema:{title:'Wöchentlich',type:'object',properties:{weekdays,time:{type:'string',default:'08:00'}}}}};
	const form=createPolicyEditor(options,{policy:'weeklyjobpolicy',data:{weekdays:[1,5],time:'10:00'}},labels);
	const nodes=all(form.element);
	const group=nodes.find(isEnumListControl);
	assert.ok(group);
	assert.equal(group.attributes.role,'group');
	assert.equal(nodes.find(node=>node.id===group.attributes['aria-labelledby']).textContent,'Wochentage');
	assert.equal(nodes.find(node=>node.id===group.attributes['aria-describedby']).textContent,'Mehrfachauswahl');
	assert.ok(!nodes.some(node=>node.tagName==='SELECT' && node.multiple));
	const checks=group.querySelectorAll('input[type="checkbox"]');
	assert.equal(checks.length,7);
	assert.deepEqual(group.children.filter(label=>label.children[0].checked).map(label=>label.children[1].textContent),['Montag','Freitag']);
	assert.deepEqual(form.read(),{policy:'weeklyjobpolicy',data:{weekdays:[1,5],time:'10:00'}});
	checks[2].checked=true;
	checks[0].checked=false;
	assert.deepEqual(form.read().data.weekdays,[3,5]);
	checks.forEach(check=>check.checked=false);
	assert.throws(()=>form.read(),/invalid/);
	assert.equal(group.attributes['aria-invalid'],'true');
	assert.equal(checks[0].focused,true);
	checks[1].checked=true;
	checks[1].dispatch('change');
	assert.equal(group.hasAttribute('aria-invalid'),false);
	assert.deepEqual(form.read().data.weekdays,[2]);
	const sameControl=createInput(weekdays,[2,7],{name:'policy_data[weekdays][]'});
	assert.deepEqual(readEnumList(sameControl),[2,7]);
	assert.ok(sameControl.querySelectorAll('input[type="checkbox"]').every(check=>check.name==='policy_data[weekdays][]'));
});

test('configuration checkbox lists support typed string and numeric values, independent lists and empty optional values',()=>{
	const list={type:'array',uniqueItems:true,maxItems:2,items:{enum:['1',1,'x']}};
	const form=createEditor({type:'object',properties:{a:list,b:list,plain:{type:'array',items:{type:'integer'}},kind:{type:'string',enum:['a','b']}}},{a:['1',1],b:[],plain:[2,2],kind:'b'},labels);
	const groups=all(form.element).filter(isEnumListControl);
	assert.equal(groups.length,2);
	assert.deepEqual(form.read(),{a:['1',1],b:[],plain:[2,2],kind:'b'});
	groups[0].querySelectorAll('input[type="checkbox"]')[2].checked=true;
	assert.equal(validateEnumList(groups[0]),false);
	assert.throws(()=>form.read(),/invalid/);
	groups[0].querySelectorAll('input[type="checkbox"]')[0].checked=false;
	assert.deepEqual(form.read(),{a:[1,'x'],b:[],plain:[2,2],kind:'b'});
});
