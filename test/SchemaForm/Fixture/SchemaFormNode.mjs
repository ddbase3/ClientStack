export class Node {
	constructor(tag) { this.tagName=tag.toUpperCase(); this.children=[]; this.value=''; this.checked=false;this.type='';this.selected=false;this.dataset={};this.attributes={};this.events={}; }
	append(...children) { children.forEach(child=>{child.parentNode=this;this.children.push(child);}); }
	appendChild(child) { this.append(child);return child; }
	replaceChildren(...children) { this.children=[];this.append(...children); }
	setAttribute(key,value) { this.attributes[key] = value; }
	getAttribute(key) { return this.attributes[key] ?? null; }
	hasAttribute(key) { return Object.hasOwn(this.attributes,key); }
	removeAttribute(key) { delete this.attributes[key]; }
	addEventListener(key,handler) { (this.events[key] ??= []).push(handler); }
	dispatch(type) {
		(this.events[type] || []).forEach(handler=>handler());
		this.parentNode?.dispatch(type);
	}
	matches(selector) {
		if (selector==='input[type="checkbox"]' || selector==='input[type="checkbox"]:checked') {
			return this.tagName==='INPUT' && this.type==='checkbox' && (!selector.endsWith(':checked') || this.checked);
		}
		if (selector.startsWith('[') && selector.endsWith(']')) return this.hasAttribute(selector.slice(1,-1));
		return selector.split(',').includes(this.tagName.toLowerCase());
	}
	querySelectorAll(selector) {
		return this.children.flatMap(all).filter(node=>node.matches(selector));
	}
	querySelector(selector) { return this.querySelectorAll(selector)[0]; }
	focus() { this.focused=true; }
	checkValidity() { return this.type!=='number'||this.min===undefined||Number(this.value)>=Number(this.min); }
	reportValidity() {}
}
export const all = root => [root,...root.children.flatMap(all)];
