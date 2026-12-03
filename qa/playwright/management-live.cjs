const fs=require('fs'),path=require('path'),assert=require('assert/strict');
const {chromium}=require('/suite/node_modules/playwright');
const out=path.join(__dirname,'results');
const results=[];
(async()=>{
 const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
 try{for(const viewport of [{width:1440,height:1000},{width:390,height:844}]){
  const label=viewport.width===390?'mobile':'desktop';
  const context=await browser.newContext({viewport});const page=await context.newPage();page.setDefaultTimeout(15000);
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await context.route('**/*',r=>new URL(r.request().url()).hostname==='ipdams-management-qa-web'?r.continue():r.abort());
  try{
   await Promise.all([page.waitForResponse(r=>r.url().includes('route=auth.session')&&r.status()===200),page.goto('http://ipdams-management-qa-web/app.html')]);
   await page.waitForLoadState('networkidle');
   await page.getByLabel('Username or email').fill('person1@example.invalid');
   await page.locator('input[name=loginPassword]').fill('SyntheticOnly!Random-469');
   await page.getByRole('button',{name:/sign in/i}).click();
   await page.locator('.sidebar .navitem').filter({hasText:'Organization'}).click();
   await page.getByRole('button',{name:/^Personnel & Access/}).click();
   await page.getByRole('tab',{name:'User Accounts',exact:true}).click();
   await page.getByRole('table',{name:'User account register'}).waitFor();
   const row=page.getByRole('row').filter({hasText:'person4@example.invalid'});
   await row.getByRole('button',{name:'Edit',exact:true}).click();
   const dialog=page.getByRole('dialog');await dialog.getByLabel('Authorized office / school').selectOption('11');
   await dialog.getByLabel('Username',{exact:true}).fill('school.four.'+label);
   await dialog.getByLabel('Authorization reference / reason').fill('Synthetic live browser identity test '+label);
   await dialog.getByRole('button',{name:'Confirm edit',exact:true}).click();await dialog.waitFor({state:'hidden'});
   await page.getByRole('row').filter({hasText:'person4@example.invalid'}).filter({hasText:'school.four.'+label}).waitFor();
   await row.getByRole('button',{name:/^Manage Access for/}).click();
   const access=page.getByRole('dialog',{name:'Manage Access',exact:true});
   await access.waitFor();assert.equal(await access.getByLabel('Selected user',{exact:true}).isDisabled(),true);
   await page.keyboard.press('Escape');await access.waitFor({state:'hidden'});
   await page.getByRole('tab',{name:'Link Required',exact:true}).click();
   await page.getByRole('heading',{name:'Link Required',exact:true}).waitFor();
   await page.getByRole('tab',{name:'User Accounts',exact:true}).click();
   await page.screenshot({path:path.join(out,'management-live-'+label+'.png'),fullPage:true});
   assert.deepEqual(errors,[]);
   results.push({name:label+' real login, persisted identity edit, locked-target access dialog, Escape and reconciliation navigation',status:'PASS'});
  }catch(e){results.push({name:label,status:'FAIL',error:e.message,pageErrors:errors,body:(await page.locator('body').innerText()).slice(0,3000)});await page.screenshot({path:path.join(out,'management-live-'+label+'-failure.png'),fullPage:true});}
  await context.close();
 }
 for(const [name,email,password,allowed,forbidden] of [
  ['School','person4@example.invalid','SyntheticOnly!Random-469',11,21],
  ['Division A','person2@example.invalid','SyntheticOnly!Random-469',10,20],
  ['Division B','person8@example.invalid','SyntheticOnly!Random-469',20,10],
  ['Restricted reviewer','reviewer@example.invalid','SyntheticReviewer!Long-472',11,21],
  ['Custodian','new@example.invalid','SyntheticOnly!Long-469',11,21]
 ]){
  const c=await browser.newContext();const base='http://ipdams-management-qa-web/api/index.php?route=';
  try{
   const session=await (await c.request.get(base+'auth.session')).json();
   const login=await c.request.post(base+'auth.login',{headers:{'X-CSRF-Token':session.data.csrf},data:{email,password}});assert.equal(login.status(),200);
   const own=await c.request.get(base+'list&kind=pr&organization_id='+allowed);assert.equal(own.status(),200);
   const foreign=await c.request.get(base+'list&kind=pr&organization_id='+forbidden);assert.equal(foreign.status(),403);
   results.push({name:name+' authenticated own-scope read and foreign-scope rejection',status:'PASS'});
  }catch(e){results.push({name:name+' authenticated scope matrix',status:'FAIL',error:e.message});}
  await c.close();
 }
 }finally{await browser.close();}
 fs.writeFileSync(path.join(out,'management-live.json'),JSON.stringify({scope:'Actual app, authenticated PHP HTTP and disposable MariaDB; no intercepted API responses',results},null,2));
 console.log(JSON.stringify(results,null,2));process.exitCode=results.some(r=>r.status==='FAIL')?1:0;
})();




