const fs=require('fs'),path=require('path'),assert=require('assert/strict'),crypto=require('crypto');
const {chromium}=require('/suite/node_modules/playwright');
const out=path.join(__dirname,'results-finance'),s=JSON.parse(fs.readFileSync(path.join(out,'financial-state.json')));
const base='http://ipdams-management-qa-web',cases=[],results=[];
const add=(name,url,kind='html')=>cases.push({name,url:'/api/'+url,kind});
for(const [type,key] of [['PR','direct PR finalized'],['RFQ','RFQ issued'],['PO','PO issued'],['IAR','first partial IAR received'],['DV','direct DV finalized with assigned physical check'],['DV','reimbursement DV finalized'],['DV','regular taxable DV finalized'],['RIS','RIS issue consumes stock once'],['ICS','ICS issued'],['PAR','PAR issued']])add(type+'-'+key,'print.php?organization_id=11&type='+type+'&id='+s[key].id);
for(const form of ['ABSTRACT','RESOLUTION'])add('AWARD-'+form,'print.php?organization_id=11&type=AWARD&id='+s['award recorded'].id+'&form='+form);
add('PR-XLSX','pr_xlsx.php?organization_id=11&id='+s['direct PR finalized'].id,'xlsx');
for(const key of ['employee consolidated DV finalized','travel DV finalized','tax transfer finalized without new allocation','retained-tax DV finalized'])add(key,'print.php?organization_id=11&type=DV&id='+s[key].id);
for(const form of ['ris','itr'])add('Textbook-'+form,'textbook-transfer-print.php?organization_id=11&transfer_id='+s['textbook physical dispatch'].id+'&print='+form);
for(const [type,key] of [['AR','travel Activity Request'],['TA','travel Authority from paper review']]){add(type+'-print','travel_print.php?organization_id=11&type='+type+'&id='+s[key].id);add(type+'-Word','travel_word.php?organization_id=11&type='+type+'&id='+s[key].id,'docx');}
for(const annex of ['A1','A4','A5','A6','A7','A8','A9','A10'])add('Property-'+annex,'semi_expendable_reports.php?organization_id=11&from=2026-12-01&through=2026-12-03&annex='+annex);
for(const report of ['A80','S1','A35','A40','A43','A67'])add('Cash-'+report,'cash-fund-reports.php?organization_id=11&bank_account_id=900&fund_id=11&period=2026-12&report='+report);
add('Actual-APP','actual-procurement.php?organization_id=11&fund_id=11&from=2026-12-01&to=2026-12-03');
add('Monthly-issuances','monthly_issuances.php?organization_id=11&year=2026&month=12');
add('Withholding','withholding-reports.php?organization_id=11&from=2026-12-01&to=2026-12-03');
add('Withholding-CSV','withholding-reports.php?organization_id=11&from=2026-12-01&to=2026-12-03&format=csv','csv');
(async()=>{const b=await chromium.launch({headless:true,args:['--no-sandbox']});try{
 const c=await b.newContext({viewport:{width:1440,height:1000}});await c.route('**/*',r=>new URL(r.request().url()).hostname==='ipdams-management-qa-web'?r.continue():r.abort());
 const session=await(await c.request.get(base+'/api/index.php?route=auth.session')).json();assert.equal((await c.request.post(base+'/api/index.php?route=auth.login',{headers:{'X-CSRF-Token':session.data.csrf},data:{email:'person1@example.invalid',password:'SyntheticOnly!Random-469'}})).status(),200);
 for(const t of cases){const safe=t.name.replace(/[^A-Za-z0-9_-]/g,'-');let p;try{
  const response=await c.request.get(base+t.url);const bytes=await response.body();assert.equal(response.status(),200,bytes.toString().slice(0,300));assert.ok(bytes.length>100,'Empty report');
  if(t.kind==='html'){const html=bytes.toString();assert.doesNotMatch(html,/Fatal error|Warning:|SQLSTATE|Uncaught |report unavailable|Unable to (?:print|load)/i);p=await c.newPage();const errors=[];p.on('pageerror',e=>errors.push(e.message));await p.goto(base+t.url);await p.emulateMedia({media:'print'});const pdf=await p.pdf({path:path.join(out,safe+'.pdf'),format:'A4',printBackground:true});assert.equal(pdf.subarray(0,5).toString(),'%PDF-');assert.ok(pdf.length>1000);assert.deepEqual(errors,[]);if(['DV-direct DV finalized with assigned physical check','Cash-A43','Property-A7','AR-print','Actual-APP'].includes(t.name))await p.screenshot({path:path.join(out,safe+'.png'),fullPage:true});await p.close();p=null;
  }else{if(['xlsx','docx'].includes(t.kind))assert.equal(bytes.subarray(0,2).toString(),'PK');if(t.kind==='csv')assert.match(bytes.toString(),/Synthetic|ATC|Tax/i);fs.writeFileSync(path.join(out,safe+'.'+t.kind),bytes);}
  results.push({name:t.name,status:'PASS',bytes:bytes.length,sha256:crypto.createHash('sha256').update(bytes).digest('hex')});
 }catch(e){results.push({name:t.name,status:'FAIL',error:e.message});if(p)await p.close();}}
 // Every report/export must reject a different Division's School account.
 const other=await b.newContext();const se=await(await other.request.get(base+'/api/index.php?route=auth.session')).json();assert.equal((await other.request.post(base+'/api/index.php?route=auth.login',{headers:{'X-CSRF-Token':se.data.csrf},data:{email:'person5@example.invalid',password:'SyntheticReset!Long-472'}})).status(),200);
 for(const t of cases){try{const r=await other.request.get(base+t.url);assert.ok([403,404].includes(r.status()),'Wrong-scope response '+r.status());results.push({name:t.name+' cross-organization denial',status:'PASS'});}catch(e){results.push({name:t.name+' cross-organization denial',status:'FAIL',error:e.message});}}
 await other.close();await c.close();
 }finally{await b.close();fs.writeFileSync(path.join(out,'financial-prints.json'),JSON.stringify({scope:'Authenticated current PHP/MariaDB report endpoints, actual Chromium PDF generation and binary exports; synthetic only',results},null,2));console.log(JSON.stringify({pass:results.filter(x=>x.status==='PASS').length,failures:results.filter(x=>x.status==='FAIL')},null,2));process.exitCode=results.some(x=>x.status==='FAIL')?1:0;}})();
