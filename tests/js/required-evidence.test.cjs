// Exercise the actual production frontend functions with a small DOM adapter.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname,'../../public/assets/app.js'),'utf8');
const boot = source.indexOf("$('#menu').onclick=");
assert.ok(boot > 0);
const elements = new Map();
function element(selector) {
 if(!elements.has(selector)) {
  const classes = new Set(), attrs = {};
  elements.set(selector,{checked:false,disabled:false,value:'',textContent:'',innerHTML:'',
   classList:{toggle:(name,enabled)=>enabled?classes.add(name):classes.delete(name),contains:name=>classes.has(name)},
   setAttribute:(key,value)=>attrs[key]=value,getAttribute:key=>attrs[key]});
 }
 return elements.get(selector);
}
const context = vm.createContext({
 assert, console, window:{SITEWAGE_BOOT:{user:{role:'supervisor'},today:'2026-12-24',reports:[],
  workers:[{id:'W001',name:'Worker',rate:10,ot:15,project:'Project'}]}},
 document:{querySelector:element}
});
vm.runInContext(source.slice(0,boot)+`
const photo={name:'evidence.jpg',data:'data:image/jpeg;base64,test'};
const selectSlots=(...slots)=>{for(let i=0;i<5;i++)$('#use'+i).checked=slots.includes(i);updateSummary()};
const save=$('#workform button[type="submit"]');
$('#fw').value='W001';
$('#otstart').value='17:00';$('#otend').value='18:00';
selectSlots();
assert.equal(save.disabled,true);
selectSlots(0);
assert.equal(save.disabled,true);
assert.deepEqual([...missingPhotoSlots()],[0]);
assert.match($('#evidenceState0').textContent,/Photo required/);
assert.equal($('#upload0').getAttribute('aria-invalid'),'true');
slotPhotos[0].push(photo);updateSummary();
assert.equal(save.disabled,false);
assert.match($('#evidenceState0').textContent,/1 photo/);
selectSlots(0,4);
assert.equal(save.disabled,true);
assert.deepEqual([...missingPhotoSlots()],[4]);
assert.equal(remainingPhotoPlaces(0),3);
slotPhotos[4].push(photo);updateSummary();
assert.equal(save.disabled,false);
removePhoto(4,0);
assert.equal(save.disabled,true);
selectSlots(0);
assert.equal(save.disabled,false);
photos.push(photo,photo,photo,photo,photo);
selectSlots(0,1,2,3,4);
assert.equal(selectedPhotoCount(),1);
assert.equal(remainingPhotoPlaces(0),0);
for(let i=1;i<5;i++)slotPhotos[i].push(photo);
updateSummary();
assert.equal(selectedPhotoCount(),5);
assert.equal(save.disabled,false);
pendingUploads=1;updateSummary();assert.equal(save.disabled,true);
pendingUploads=0;updateSummary();assert.equal(save.disabled,false);
assert.match($('#photoCount').textContent,/5 historical photo/);
assert.match(slotEvidenceMarkup(0),/At least one photo/);
assert.doesNotMatch(slotEvidenceMarkup(0),/Optional/);
console.log('PASS: selected regular and OT evidence, save gating, removal, unchecked slots, reserved places, legacy evidence, upload state');
`, context);
