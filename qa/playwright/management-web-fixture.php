<?php
declare(strict_types=1);
require __DIR__.'/../../private/app/Domain.php';
demand(cfg('APP_ENV')==='test'&&cfg('DB_HOST')==='ipdams-management-qa-db'&&cfg('DB_NAME')==='ipdams_management_qa','Disposable synthetic QA only',403);
$db=database();
$db->exec('ALTER TABLE audit_events MODIFY entity_type VARCHAR(80) NOT NULL');
// Reconstruct empty baseline tables from source; never import a saved database.
foreach(file(__DIR__.'/../../private/db/migrations/001_initial.sql') as $sql){
    if(preg_match('/^CREATE TABLE (\w+) /',$sql,$m)&&!one($db,'SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',[$m[1]]))$db->exec($sql);
}
foreach(['contact_email'=>'VARCHAR(190) NULL','contact_phone'=>'VARCHAR(60) NULL'] as $name=>$type){
    if(!one($db,"SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='organizations' AND column_name=?",[$name]))$db->exec("ALTER TABLE organizations ADD $name $type");
}
foreach([[105,10],[106,10],[107,11],[108,22]] as [$id,$org]){
    q($db,'INSERT INTO employees(id,full_name,position_title) VALUES (?,?,?)',[$id,'Synthetic Employee '.$id,'QA officer']);
    q($db,'INSERT INTO employee_assignments(employee_id,organization_id,designation,effective_from) VALUES (?,?,?,?)',[$id,$org,'QA appointment','2020-01-01']);
}
echo "PASS source-based empty baseline and synthetic management fixtures prepared\n";
// Fixture-only additions reconstructed from the current Domain list contracts.
// These are not production migration proposals or a claim of full schema parity.
$db->exec('CREATE TABLE IF NOT EXISTS supplier_atcs (supplier_id BIGINT UNSIGNED NOT NULL,atc_code VARCHAR(30) NOT NULL,PRIMARY KEY(supplier_id,atc_code)) ENGINE=InnoDB');
$columns=[
 'purchase_requests'=>['document_date'=>'DATE NULL'],
 'quote_lines'=>['rfq_quantity'=>'DECIMAL(18,3) NULL'],
 'item_catalog'=>['owner_organization_id'=>'BIGINT UNSIGNED NULL','subcategory'=>'VARCHAR(80) NULL'],
 'fund_events'=>['bank_account_id'=>'BIGINT UNSIGNED NULL','bank_credit_date'=>'DATE NULL','bank_credit_ref'=>'VARCHAR(190) NULL','bank_advice_ref'=>'VARCHAR(190) NULL','bank_evidence_ref'=>'VARCHAR(190) NULL'],
 'suppliers'=>['proprietor_name'=>'VARCHAR(190) NULL','zip_code'=>'VARCHAR(12) NULL','business_classification'=>"VARCHAR(30) DEFAULT 'UNSPECIFIED'",'vat_status'=>"VARCHAR(30) DEFAULT 'UNKNOWN'"],
 'tax_atcs'=>['description_full'=>'TEXT NULL','supply_type'=>"VARCHAR(30) DEFAULT 'BOTH'",'business_type'=>"VARCHAR(30) DEFAULT 'BOTH'",'tax_kind'=>'VARCHAR(30) NULL','active'=>'TINYINT DEFAULT 1'],
 'supplier_atcs'=>['profile_type'=>'VARCHAR(30) NULL']
];
foreach(['goods','services','rental','contractor','utilities','other'] as $kind){$columns['suppliers'][$kind.'_profile_active']='TINYINT DEFAULT 0';$columns['tax_atcs'][$kind.'_applicable']='TINYINT DEFAULT 0';if(!in_array($kind,['goods','services']))$columns['supplier_atcs'][$kind.'_profile']='TINYINT DEFAULT 0';}
foreach($columns as $table=>$fields)foreach($fields as $name=>$type){
 if(!one($db,'SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?',[$table,$name]))$db->exec("ALTER TABLE $table ADD $name $type");
}
require_once __DIR__.'/../../private/app/SettingsService.php';
foreach(settingsTaxTransferMigrationStatements() as $sql)$db->exec($sql);
$app=new Domain($db,['id'=>1,'role'=>'SUPER_ADMIN']);$checks=[];
foreach(['pr','rfq','quotes','awards','po','iar','dv','ris','banks','bank_downloads','funds','suppliers','items','all_items','atcs','atc_rates','units'] as $kind){
 try{$app->list(['organization_id'=>10,'kind'=>$kind]);$checks[]=['name'=>'Empty-schema listing '.$kind,'status'=>'PASS'];}
 catch(Throwable $e){$checks[]=['name'=>'Empty-schema listing '.$kind,'status'=>'FAIL','error'=>$e->getMessage()];}
}
try{
 $reviewer=$app->createMooeViewerAccount(['organization_id'=>10,'employee_id'=>105,'username'=>'qa.reviewer','email'=>'reviewer@example.invalid','password'=>'SyntheticReviewer!Long-472']);
 $uid=(int)$reviewer['user_id'];
 demand(ipdamsMooeViewerSchools($db,['id'=>$uid,'role'=>'VIEWER'])===[],'Unappointed reviewer gained school access');
 $checks[]=['name'=>'Reviewer provisioning before appointment grants no school access','status'=>'PASS'];
 $app->saveDivisionMooeAssignment(['organization_id'=>10,'school_id'=>11,'employee_id'=>105,'effective_from'=>date('Y-m-d'),'expected_version'=>0]);
 demand(array_map('intval',ipdamsMooeViewerSchools($db,['id'=>$uid,'role'=>'VIEWER']))===[11],'Reviewer scope differs from explicit appointment');
 $checks[]=['name'=>'Reviewer sees only explicitly assigned school','status'=>'PASS'];
 try{$app->saveDivisionMooeAssignment(['organization_id'=>10,'school_id'=>12,'employee_id'=>106,'effective_from'=>date('Y-m-d'),'expected_version'=>0]);throw new RuntimeException('Unlinked appointment allowed');}catch(DomainError $e){demand($e->status===409,'Unexpected denial');}
 $checks[]=['name'=>'Unlinked MOOE appointment blocked','status'=>'PASS'];
}catch(Throwable $e){$checks[]=['name'=>'Reviewer integration','status'=>'FAIL','error'=>$e->getMessage()];}
try{
 require_once __DIR__.'/../../private/app/PropertyTransferAcceptance.php';
 $app->saveSupplyCustodian(['organization_id'=>11,'employee_id'=>102,'effective_from'=>date('Y-m-d'),'expected_version'=>0,'reason'=>'Synthetic custodian appointment order']);
 $uid=(int)one($db,'SELECT user_id FROM account_employee_links WHERE employee_id=102')['user_id'];
 $binding=(new PropertyTransferAcceptance($db,['id'=>1,'role'=>'SUPER_ADMIN']))->bind(['organization_id'=>11,'user_id'=>$uid,'reason'=>'Synthetic explicit receiving delegation reference']);
 demand((int)$binding['employee_id']===102,'Wrong custodian identity');
 $checks[]=['name'=>'Custodian receiving binding reuses canonical identity and existing membership','status'=>'PASS'];
 try{(new PropertyTransferAcceptance($db,['id'=>2,'role'=>'DIVISION']))->bind(['organization_id'=>11,'user_id'=>$uid,'reason'=>'Synthetic forbidden delegation reference']);throw new RuntimeException('Division bound a receiving login');}catch(DomainError $e){demand($e->status===403,'Unexpected binding denial');}
 $checks[]=['name'=>'Division cannot grant custodian receiving access','status'=>'PASS'];
 $snapshot=json_encode(['signatory'=>'Synthetic historic official','gross'=>'125.50','document_date'=>'2026-10-01','check_date'=>'2026-10-02']);
 q($db,"INSERT INTO document_versions(organization_id,doc_type,entity_id,version_no,snapshot_json,reason,actor_id) VALUES (11,'DV',9001,1,?,'Synthetic immutable historical snapshot',1)",[$snapshot]);
 $before=hash('sha256',(string)one($db,"SELECT snapshot_json FROM document_versions WHERE doc_type='DV' AND entity_id=9001")['snapshot_json']);
 $app->changeStaffEmployee(['organization_id'=>11,'employee_id'=>102,'action'=>'RENAME','full_name'=>'Synthetic Corrected Employee','reason'=>'Synthetic verified legal name correction']);
 demand(one($db,'SELECT full_name FROM users WHERE id=?',[$uid])['full_name']==='Synthetic Corrected Employee','Linked account name not synchronized');
 demand(hash('sha256',(string)one($db,"SELECT snapshot_json FROM document_versions WHERE doc_type='DV' AND entity_id=9001")['snapshot_json'])===$before,'Historical document altered');
 $checks[]=['name'=>'Employee correction synchronizes account while preserving issued snapshot bytes and dates','status'=>'PASS'];
}catch(Throwable $e){$checks[]=['name'=>'Custodian and historical identity integration','status'=>'FAIL','error'=>$e->getMessage()];}
echo json_encode(['results'=>$checks],JSON_PRETTY_PRINT)."\n";
q($db,'INSERT INTO configuration_versions(organization_id,config_key,config_json,effective_from,review_note) VALUES (?,?,?,?,?)',[10,'travel_activity_request_signatories',json_encode(['budget_officer'=>['name'=>'Synthetic unresolved historical official']]),'2026-01-01','Synthetic legacy reconciliation fixture']);
$review=AccountIdentity::review($db,10);
demand(count(array_filter($review,fn($r)=>str_contains($r['issue'],'Saved name')))===1,'Legacy configured-name reconciliation missing');
echo "PASS scoped legacy configured-name review without automatic identity matching\n";
if(array_filter($checks,fn($c)=>$c['status']==='FAIL'))exit(1);
