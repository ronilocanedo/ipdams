<?php
declare(strict_types=1);
require __DIR__.'/../../private/app/Domain.php';
demand(cfg('APP_ENV')==='test'&&cfg('DB_HOST')==='ipdams-management-qa-db'&&cfg('DB_NAME')==='ipdams_management_qa','Disposable synthetic QA database required',403);
$db=database();$results=[];
function check(string $name,callable $fn): void {global $results;try{$fn();$results[]=['name'=>$name,'status'=>'PASS'];}catch(Throwable $e){$results[]=['name'=>$name,'status'=>'FAIL','error'=>$e->getMessage()];}}
function equal(mixed $a,mixed $b): void {if($a!==$b)throw new RuntimeException('Expected '.json_encode($b).', got '.json_encode($a));}
function denied(callable $fn,int $status): void {try{$fn();}catch(DomainError $e){equal($e->status,$status);return;}throw new RuntimeException('Expected denial');}
// Exact baseline table definitions; no historical financial data is imported.
$baseline=file(__DIR__.'/../../private/db/migrations/001_initial.sql');
foreach($baseline as $sql)if(preg_match('/^CREATE TABLE (organizations|users|user_organization_scopes|employees|employee_assignments|configuration_versions|audit_events|idempotency_keys|bank_accounts|bank_reconciliations) /',$sql))$db->exec($sql);
$db->exec('ALTER TABLE organizations ADD parent_division_id BIGINT UNSIGNED NULL');
$db->exec('ALTER TABLE organizations ADD address VARCHAR(400) NULL');
require_once __DIR__.'/../../private/app/SettingsService.php';
foreach(settingsPasswordRecoveryMigrationStatements() as $sql)$db->exec($sql);
$migration=file_get_contents(__DIR__.'/../../private/db/proposals/20261203_management_identity.sql');
check('Additive migration applies twice to synthetic baseline',function()use($db,$migration){$db->exec($migration);$db->exec($migration);equal(AccountIdentity::available($db),true);});
foreach([[10,'DIVISION',null],[20,'DIVISION',null],[11,'SCHOOL',10],[12,'SCHOOL',10],[21,'SCHOOL',20],[22,'SCHOOL',20]] as [$id,$kind,$parent])q($db,'INSERT INTO organizations(id,code,name,kind,parent_division_id) VALUES (?,?,?,?,?)',[$id,'QA'.$id,'Synthetic Office '.$id,$kind,$parent]);
foreach([[1,'SUPER_ADMIN'],[2,'DIVISION'],[3,'SCHOOL'],[4,'SCHOOL'],[5,'SCHOOL'],[6,'SCHOOL'],[7,'VIEWER'],[8,'DIVISION']] as [$id,$role])q($db,'INSERT INTO users(id,email,password_hash,full_name,role) VALUES (?,?,?,?,?)',[$id,'person'.$id.'@example.invalid',password_hash('SyntheticOnly!Random-469',PASSWORD_DEFAULT),'Synthetic Person '.$id,$role]);
foreach([[2,10],[2,11],[2,12],[3,11],[4,11],[5,21],[6,12],[8,20],[8,21],[8,22]] as $s)q($db,'INSERT INTO user_organization_scopes VALUES (?,?)',$s);
foreach([[101,11],[102,11],[103,21],[104,12]] as [$id,$org]){q($db,'INSERT INTO employees(id,full_name,position_title) VALUES (?,?,?)',[$id,'Synthetic Employee '.$id,'Test officer']);q($db,'INSERT INTO employee_assignments(employee_id,organization_id,designation,effective_from) VALUES (?,?,?,?)',[$id,$org,'Synthetic appointment','2020-01-01']);}
$admin=new AccountIdentity($db,['id'=>1,'role'=>'SUPER_ADMIN']);$division=new AccountIdentity($db,['id'=>2,'role'=>'DIVISION']);
$preflight=[];$preflightSql=preg_replace('/^--.*$/m','',file_get_contents(__DIR__.'/../../private/db/proposals/20261203_management_identity_preflight.sql'));
foreach(explode(';',$preflightSql) as $sql)if(trim($sql)!=='')$preflight[]=$db->query($sql)->fetchAll();
$base=['organization_id'=>11,'target_user_id'=>3,'expected_version'=>0,'reason'=>'Synthetic authorized identity review'];
check('Normalize ASCII username',fn()=>equal(AccountIdentity::username('  Example.User  '),'example.user'));
check('Reject email-shaped username',fn()=>denied(fn()=>AccountIdentity::username('test@example.invalid'),422));
check('Legacy mixed-case email login preserved',fn()=>equal((int)AccountIdentity::login($db,'PERSON3@EXAMPLE.INVALID')['id'],3));
check('Division may edit subordinate School identity',fn()=>$division->edit($base+['action'=>'EDIT','username'=>'school.three','email'=>'person3@example.invalid']));
check('Case-insensitive username login',fn()=>equal((int)AccountIdentity::login($db,'SCHOOL.THREE')['id'],3));
check('Stale identity edit rejected',fn()=>denied(fn()=>$division->edit($base+['action'=>'EDIT','username'=>'stale.user','email'=>'person3@example.invalid']),409));
check('Database username constraint rejects case duplicate',function()use($db){try{q($db,"UPDATE users SET username='SCHOOL.THREE' WHERE id=4");}catch(PDOException $e){equal($e->errorInfo[1],1062);return;}throw new RuntimeException('Duplicate accepted');});
check('Division cannot edit other Division school',fn()=>denied(fn()=>$division->edit(array_replace($base,['organization_id'=>21,'target_user_id'=>5,'action'=>'EDIT','username'=>'outside.user','email'=>'person5@example.invalid'])),403));
check('Division cannot edit Division administrator',fn()=>denied(fn()=>$division->edit(array_replace($base,['target_user_id'=>2,'action'=>'LINK','employee_id'=>101])),403));
check('School actor cannot administer accounts',fn()=>denied(fn()=>(new AccountIdentity($db,['id'=>4,'role'=>'SCHOOL']))->edit($base+['action'=>'LINK','employee_id'=>101]),403));
check('Explicit employee link preserves account and employee IDs',fn()=>$division->edit(array_replace($base,['expected_version'=>1,'action'=>'LINK','employee_id'=>101])));
check('Conflicting personal account link rejected',fn()=>denied(fn()=>$admin->edit(array_replace($base,['target_user_id'=>4,'action'=>'LINK','employee_id'=>101])),409));
check('Wrong-scope employee link rejected',fn()=>denied(fn()=>$admin->edit(array_replace($base,['target_user_id'=>4,'action'=>'LINK','employee_id'=>103])),422));
check('New account provisioning binds real employee transactionally',function()use($db){$r=(new Domain($db,['id'=>1,'role'=>'SUPER_ADMIN']))->createOrganizationUser(['role'=>'SCHOOL','target_organization_id'=>11,'full_name'=>'Synthetic Employee 102','email'=>'new@example.invalid','username'=>'new.synthetic','employee_id'=>102,'password'=>'SyntheticOnly!Long-469']);equal((int)one($db,'SELECT employee_id FROM account_employee_links WHERE user_id=?',[$r['id']])['employee_id'],102);});
check('Deactivation preserves identity link and audit history',function()use($admin,$base,$db){$admin->edit(array_replace($base,['expected_version'=>2,'action'=>'DEACTIVATE']));equal((int)one($db,'SELECT active FROM users WHERE id=3')['active'],0);equal((int)one($db,'SELECT employee_id FROM account_employee_links WHERE user_id=3')['employee_id'],101);});
check('Super Admin cannot be deactivated through account UI service',fn()=>denied(fn()=>$admin->edit(array_replace($base,['target_user_id'=>1,'action'=>'DEACTIVATE'])),403));
check('Account identity changes increment session version',fn()=>equal((int)one($db,'SELECT identity_version FROM users WHERE id=3')['identity_version'],3));
check('Audit excludes password material',function()use($db){foreach(q($db,'SELECT details FROM audit_events')->fetchAll() as $r){if(str_contains($r['details'],'password')||str_contains($r['details'],'SyntheticOnly'))throw new RuntimeException('Secret in audit');}});
check('Last organization administrator cannot be deactivated',function()use($db,$admin,$base){q($db,'DELETE FROM user_organization_scopes WHERE user_id=2 AND organization_id=12');denied(fn()=>$admin->edit(array_replace($base,['organization_id'=>12,'target_user_id'=>6,'action'=>'DEACTIVATE'])),409);});
check('New appointment requires explicit employee/account link',fn()=>denied(fn()=>AccountIdentity::requireOfficial($db,104),409));
check('Inactive linked account remains a valid official identity',fn()=>AccountIdentity::requireOfficial($db,101));
check('Official appointment versions preserve prior signatory record',function()use($db){
    $domain=new Domain($db,['id'=>1,'role'=>'SUPER_ADMIN']);
    $first=$domain->saveOfficeHead(['organization_id'=>11,'employee_id'=>101,'expected_version'=>0]);
    $before=one($db,'SELECT config_json FROM configuration_versions WHERE id=?',[$first['version_id']])['config_json'];
    $domain->saveOfficeHead(['organization_id'=>11,'employee_id'=>102,'expected_version'=>$first['version_id']]);
    equal(one($db,'SELECT config_json FROM configuration_versions WHERE id=?',[$first['version_id']])['config_json'],$before);
});
check('Inactive signatory-only provisioning never enables login',function()use($db){
    $r=(new Domain($db,['id'=>1,'role'=>'SUPER_ADMIN']))->createOrganizationUser(['role'=>'SCHOOL','target_organization_id'=>12,'full_name'=>'Synthetic Employee 104','email'=>'official@example.invalid','username'=>'official.identity','employee_id'=>104,'active'=>false,'password'=>'SyntheticOnly!Long-469']);
    equal((int)one($db,'SELECT active FROM users WHERE id=?',[$r['id']])['active'],0);AccountIdentity::requireOfficial($db,104);
});
check('Concurrent username claim rejects second transaction',function()use($db){
    $db->beginTransaction();q($db,"UPDATE users SET username='concurrent.claim' WHERE id=5");
    $child=proc_open(['php',__DIR__.'/identity-concurrent.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    usleep(300000);$db->commit();$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$exit=proc_close($child);
    equal($exit,0);equal(trim($output),'DUPLICATE_REJECTED');equal($error,'');
});
$server=proc_open(['php','-S','127.0.0.1:8765','-t',realpath(__DIR__.'/../..')],[0=>['pipe','r'],1=>['file','/tmp/ipdams-identity-http.log','a'],2=>['file','/tmp/ipdams-identity-http.log','a']],$pipes);
function http(array &$session,string $route,?array $body=null): array {
    $headers=['Content-Type: application/json'];
    if(isset($session['cookie']))$headers[]='Cookie: '.$session['cookie'];
    if($body!==null){$headers[]='X-CSRF-Token: '.($session['csrf']??'');$headers[]='X-Idempotency-Key: '.bin2hex(random_bytes(12));}
    $context=stream_context_create(['http'=>['method'=>$body===null?'GET':'POST','header'=>implode("\r\n",$headers),'content'=>$body===null?'':json_encode($body),'ignore_errors'=>true,'timeout'=>10]]);
    $response=file_get_contents('http://127.0.0.1:8765/api/index.php?route='.urlencode($route),false,$context);
    $status=0;foreach($http_response_header as $h){if(preg_match('/^HTTP\/\S+ (\d+)/',$h,$m))$status=(int)$m[1];if(preg_match('/^Set-Cookie: ([^;]+)/i',$h,$m))$session['cookie']=$m[1];}
    $json=json_decode($response,true,512,JSON_THROW_ON_ERROR);if(isset($json['data']['csrf']))$session['csrf']=$json['data']['csrf'];
    return ['status'=>$status,'json'=>$json];
}
try{
    for($i=0;$i<30;$i++){ $socket=@fsockopen('127.0.0.1',8765,$errno,$message,.1);if($socket){fclose($socket);break;}usleep(100000); }
    $sa=[];$div=[];$school=[];
    foreach([['person1@example.invalid',&$sa],['person2@example.invalid',&$div],['person4@example.invalid',&$school]] as &$entry){http($entry[1],'auth.session');$login=http($entry[1],'auth.login',['email'=>$entry[0],'password'=>'SyntheticOnly!Random-469']);equal($login['status'],200);}unset($entry);
    check('Authenticated API rejects Division editing foreign school',function()use(&$div,$base){$r=http($div,'organization.user.identity',array_replace($base,['organization_id'=>21,'target_user_id'=>5,'action'=>'EDIT','username'=>'foreign.user','email'=>'person5@example.invalid']));equal($r['status'],403);});
    check('Authenticated API rejects School account administration',function()use(&$school,$base){$r=http($school,'organization.user.identity',array_replace($base,['target_user_id'=>4,'action'=>'EDIT','username'=>'school.four','email'=>'person4@example.invalid']));equal($r['status'],403);});
    check('Authenticated API accepts scoped Division edit',function()use(&$div,$base){$r=http($div,'organization.user.identity',array_replace($base,['target_user_id'=>4,'action'=>'EDIT','username'=>'school.four','email'=>'person4@example.invalid']));equal($r['status'],201);});
    check('Identity edit revokes existing authenticated session',function()use(&$school){$r=http($school,'auth.session');equal($r['json']['data']['user'],null);});
    check('Actual login accepts normalized username after edit',function()use(&$school){$r=http($school,'auth.login',['email'=>'SCHOOL.FOUR','password'=>'SyntheticOnly!Random-469']);equal($r['status'],200);equal($r['json']['data']['user']['id'],4);});
    $reset=['target_user_id'=>5,'identity_confirmed'=>true,'current_admin_password'=>'SyntheticOnly!Random-469','new_password'=>'SyntheticReset!Long-472','confirm_password'=>'SyntheticReset!Long-472'];
    check('Authenticated Division direct password reset forbidden',function()use(&$div,$reset){equal(http($div,'organization.user.reset_password',$reset)['status'],403);});
    $target=[];http($target,'auth.session');equal(http($target,'auth.login',['email'=>'person5@example.invalid','password'=>'SyntheticOnly!Random-469'])['status'],200);
    check('Authenticated Super Admin reset preserves existing policy',function()use(&$sa,$reset){equal(http($sa,'organization.user.reset_password',$reset)['status'],201);});
    check('Password reset revokes target session',function()use(&$target){equal(http($target,'auth.session')['json']['data']['user'],null);});
    check('Reset password works without identity reassignment',function()use(&$target){$r=http($target,'auth.login',['email'=>'person5@example.invalid','password'=>'SyntheticReset!Long-472']);equal($r['status'],200);equal($r['json']['data']['user']['id'],5);});
}finally{if(is_resource($server)){proc_terminate($server);proc_close($server);}}
echo json_encode(['scope'=>'Actual AccountIdentity, Domain and authenticated API against disposable synthetic MariaDB; no finance workflow regression','preflight'=>$preflight,'results'=>$results],JSON_PRETTY_PRINT)."\n";
if(count(array_filter($results,fn($r)=>$r['status']==='FAIL')))fwrite(STDERR,file_get_contents('/tmp/ipdams-identity-http.log'));
exit(count(array_filter($results,fn($r)=>$r['status']==='FAIL'))?1:0);
