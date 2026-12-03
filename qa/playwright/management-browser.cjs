const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require('/suite/node_modules/playwright');
const root=path.resolve(__dirname,'../..'),out=path.join(__dirname,'results');fs.mkdirSync(out,{recursive:true});
const orgs=[{id:10,kind:'DIVISION',name:'Synthetic Division A',code:'QA-A',active:1},{id:20,kind:'DIVISION',name:'Synthetic Division B',code:'QA-B',active:1},
 ...[11,12,21,22].map(id=>({id,kind:'SCHOOL',name:'Synthetic School '+id,code:'QA-'+id,active:1,parent_division_id:id<20?10:20}))];
const users=[{id:3,full_name:'Synthetic Account Three',email:'three@example.invalid',username:'school.three',role:'SCHOOL',active:1,identity_version:0,employee_id:null,organizations:[orgs[2]]}];
const staff={organization:orgs[2],employees:[{employee_id:101,assignment_id:1,organization_id:11,full_name:'Synthetic Employee One',position_title:'Test officer',designation:'Test officer',active:true}],head:{version_id:0,employee_id:null},dv_signatories:{version_id:0},custodian:{version_id:0},bac:{term_id:0,members:[]}};
const results=[];
(async()=>{
 const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
 try{for(const viewport of [{width:1440,height:1000},{width:390,height:844}]){
  const name=viewport.width===390?'mobile':'desktop';const context=await browser.newContext({viewport});context.setDefaultTimeout(12000);const page=await context.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await context.route('**/*',async route=>{
   const url=new URL(route.request().url());if(url.hostname!=='synthetic.invalid')return route.abort();
   if(url.pathname.startsWith('/api/')){
    const r=url.searchParams.get('route');let data={};
    if(r==='organization.hierarchy')data={organizations:orgs,users,identity_ready:true};
    if(r==='staff.directory')data=staff;
    if(r==='organization.user.identity'||r==='organization.user.create')data={changed:true,id:3};
    return route.fulfill({contentType:'application/json',body:JSON.stringify({data})});
   }
   const relative=url.pathname==='/'?'app.html':url.pathname.slice(1);const file=path.resolve(root,relative);
   if(!file.startsWith(root+path.sep)||!fs.existsSync(file))return route.fulfill({status:404,body:''});
   let body=fs.readFileSync(file);if(relative==='assets/app.js')body=body.toString().replace("ReactDOM.render(React.createElement(App, null), document.getElementById('root'));","App.prototype.componentDidMount=function(){}; window.qaApp=ReactDOM.render(React.createElement(App, null), document.getElementById('root'));");
   const ext=path.extname(file);return route.fulfill({contentType:ext==='.js'?'text/javascript':ext==='.css'?'text/css':ext==='.html'?'text/html':'application/octet-stream',body});
  });
  try{
   await page.goto('http://synthetic.invalid/');await page.waitForFunction(()=>window.qaApp);
   await page.evaluate(({orgs,users,staff})=>new Promise(resolve=>window.qaApp.setState({user:{id:1,role:'SUPER_ADMIN',name:'Synthetic Owner'},sessionStatus:'ready',tab:'Organization',organizationSection:'users',organization_id:'11',orgs,orgHierarchy:orgs,orgUsers:users,managementIdentityReady:true,superAdminViewOnly:false,workspaceLoading:false,loading:false,busy:false,staffData:staff,selected_division_id:'10'},resolve)),{orgs,users,staff});
   await page.getByRole('tab',{name:'User Accounts',exact:true}).waitFor();
   await page.screenshot({path:path.join(out,'management-'+name+'.png'),fullPage:true});
   const add=page.getByRole('button',{name:'Add User',exact:true});await add.click();
   const dialog=page.getByRole('dialog');await dialog.waitFor();
   assert.equal(await dialog.locator('input[type=password]').count(),1);
   await dialog.getByLabel('School *',{exact:true}).selectOption('11');
   await dialog.getByLabel('Verified employee *',{exact:true}).selectOption('101');
   await dialog.getByLabel('Username *',{exact:true}).fill('synthetic.new');
   await page.keyboard.press('Escape');await dialog.waitFor({state:'hidden'});
   assert.equal(await add.evaluate(el=>el===document.activeElement),true);
   await add.click();assert.equal(await page.getByRole('dialog').getByLabel('Username *',{exact:true}).inputValue(),'');await page.keyboard.press('Escape');
   await page.getByRole('button',{name:'Edit',exact:true}).click();
   await page.getByRole('dialog').getByLabel('Authorized office / school').selectOption('11');
   await page.getByRole('dialog').getByLabel('Username',{exact:true}).fill('updated.synthetic');
   await page.getByRole('dialog').getByLabel('Authorization reference / reason').fill('Synthetic reviewed identity correction');
   await page.getByRole('button',{name:'Confirm edit',exact:true}).click();await page.getByRole('dialog').waitFor({state:'hidden'});
   await page.getByRole('tab',{name:'Employees',exact:true}).click();await page.getByText('Employees in this workspace',{exact:true}).waitFor();
   await page.getByRole('button',{name:/^Official Designations/}).click();await page.getByText('School Head',{exact:true}).first().waitFor();
   assert.deepEqual(errors,[]);
   results.push({name:name+' actual React UI: groups, account register, employee selection, dialog Escape/focus return, cleared drafts, edit submission and designation navigation',status:'PASS'});
  }catch(e){results.push({name,status:'FAIL',error:e.stack,pageErrors:errors});await page.screenshot({path:path.join(out,'failure-'+name+'.png'),fullPage:true});}
  await context.close();
 }}finally{await browser.close();}
 fs.writeFileSync(path.join(out,'management-browser.json'),JSON.stringify({scope:'Actual React Chromium desktop/mobile with intercepted synthetic API responses. Does not establish HTTP authorization or database integration.',results},null,2));
 console.log(JSON.stringify(results,null,2));if(results.some(r=>r.status==='FAIL'))process.exitCode=1;
})();
