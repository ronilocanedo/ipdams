const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict'),path=require('node:path');
const results=[];
const doc={body:{classList:{toggle(){}}},contains:()=>false,activeElement:null,getElementById:()=>null,querySelector:()=>null,querySelectorAll:()=>[]};
const context={console,URL,URLSearchParams,Date,setTimeout,clearTimeout,document:doc,
  window:{location:{search:'',href:'http://synthetic.invalid/'},localStorage:{getItem:()=>null},history:{}},
  React:{Component:class {},createElement:(type,props,...children)=>({type,props,children})},ReactDOM:{render(){}}};
vm.createContext(context);
vm.runInContext(fs.readFileSync(path.join(__dirname,'../../assets/app.js'),'utf8')+'\nthis.TestApp=App;',context);
function harness(){
  const app=new context.TestApp();app.setState=(delta,cb)=>{Object.assign(app.state,typeof delta==='function'?delta(app.state):delta);cb?.();};
  app.state={...app.state,user:{id:1,role:'SUPER_ADMIN'},organization_id:'10',orgs:[],sessionStatus:'ready',tab:'Organization',organizationSection:'users',busy:false};
  for(const key of Object.keys(app))if(key.startsWith('load')&&key!=='loadHierarchy')app[key]=()=>{};
  return app;
}
async function check(name,fn){try{await fn();results.push({name,status:'PASS'});}catch(e){results.push({name,status:'FAIL',error:e.stack});}}
function transition(app,delta){const prev={...app.state};Object.assign(app.state,delta);app.componentDidUpdate({},prev);}
function deferred(){let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b});return {promise,resolve,reject};}
(async()=>{
 await check('Actual source: create clears selected school and credentials',()=>{const h=harness();h.state.new_user_school_id='99';h.state.new_school_user_password='synthetic';h.openManagementAccountDialog('create');assert.equal(h.state.new_user_school_id,'');assert.equal(h.state.new_school_user_password,'');});
 await check('Actual source: Division cannot open direct reset',()=>{const h=harness();h.state.user.role='DIVISION';h.openManagementAccountDialog('reset',{id:2,role:'SCHOOL',active:1});assert.ok(!h.state.managementAccountDialog);});
 await check('Actual source: unknown dialog rejected',()=>{const h=harness();h.openManagementAccountDialog('unknown');assert.ok(!h.state.managementAccountDialog);});
 for(const [name,change] of [
  ['session invalidation',h=>transition(h,{sessionStatus:'expired'})],
  ['scope round-trip',h=>{transition(h,{organization_id:'20'});transition(h,{organization_id:'10'});}],
  ['same-user logout/login',h=>{transition(h,{user:null});transition(h,{user:{id:1,role:'SUPER_ADMIN'}});}],
  ['role revocation',h=>transition(h,{user:{id:1,role:'SCHOOL'}})]
 ])await check('Actual source rejects hierarchy response after '+name,async()=>{const h=harness(),d=deferred();h.get=()=>d.promise;const pending=h.loadHierarchy();change(h);d.resolve({users:[{id:99}]});await pending;assert.equal(h.state.orgUsers.length,0);});
 await check('Actual source ignores out-of-order response',async()=>{const h=harness(),a=deferred(),b=deferred();let i=0;h.get=()=>[a,b][i++].promise;const x=h.loadHierarchy(),y=h.loadHierarchy();b.resolve({users:[{id:4}]});await y;a.resolve({users:[{id:2}]});await x;assert.equal(h.state.orgUsers[0].id,4);});
 await check('Actual source rejects wrong-target reset before API call',async()=>{const h=harness();h.openManagementAccountDialog('reset',{id:2,role:'SCHOOL',active:1});let called=false;h.api=async()=>{called=true;};const r=await h.submitOrganization({preventDefault(){}},'organization.user.reset_password',{target_user_id:3},'ADMIN_PASSWORD_RESET');assert.equal(r,null);assert.equal(called,false);});
 await check('Actual source discards stale successful write callback',async()=>{const h=harness(),d=deferred();h.openManagementAccountDialog('create');h.api=()=>d.promise;let sessionCalls=0;h.session=async()=>{sessionCalls++;};const pending=h.submitOrganization({preventDefault(){}},'organization.user.create',{},'SCHOOL_USER');transition(h,{organization_id:'20'});d.resolve({id:2});assert.equal(await pending,null);assert.equal(sessionCalls,0);assert.equal(h.state.managementAccountDialog,null);assert.equal(h.state.busy,false);});
 console.log(JSON.stringify({scope:'Actual full app.js evaluated with DOM/React state mocks; not authenticated browser coverage',results},null,2));
 if(results.some(r=>r.status==='FAIL'))process.exitCode=1;
})();
