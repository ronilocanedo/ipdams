<?php
declare(strict_types=1);
require __DIR__.'/../../private/app/Domain.php';
require_once __DIR__.'/../../private/app/SettingsService.php';
demand(PHP_SAPI==='cli'&&cfg('APP_ENV')==='test'&&cfg('DB_HOST')==='ipdams-management-qa-db'&&cfg('DB_NAME')==='ipdams_management_qa','Disposable synthetic QA only',403);
$db=database();$app=new Domain($db,['id'=>1,'role'=>'SUPER_ADMIN']);
$statePath='/tmp/ipdams-financial-qa-state.json';
$state=is_file($statePath)?json_decode(file_get_contents($statePath),true,512,JSON_THROW_ON_ERROR):[];
function step(string $name,callable $fn):mixed{global $state,$statePath;if(array_key_exists($name,$state))return $state[$name];try{$value=$fn();$state[$name]=$value??true;file_put_contents($statePath,json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo 'PASS '.$name."\n";return $state[$name];}catch(Throwable $e){echo json_encode(['status'=>'FAIL','step'=>$name,'error'=>$e->getMessage(),'trace'=>$e->getTraceAsString()],JSON_PRETTY_PRINT)."\n";exit(1);}}
function assertQa(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function rejectQa(callable $fn,string $message):void{try{$fn();}catch(DomainError $e){assertQa(str_contains($e->getMessage(),$message),'Unexpected denial: '.$e->getMessage());return;}throw new RuntimeException('Forbidden operation accepted');}
step('synthetic seed',function()use($db,$app){
 $columns=['rfqs'=>['selected_lines_json'=>'JSON NULL'],'disbursement_vouchers'=>['supplier_id'=>'BIGINT UNSIGNED NULL','business_name_snapshot'=>'VARCHAR(200) NULL','proprietor_name_snapshot'=>'VARCHAR(200) NULL','particulars'=>'TEXT NULL','document_date'=>'DATE NULL'],'checks'=>['payee_name'=>'VARCHAR(200) NULL','payee_basis'=>'VARCHAR(30) NULL']];
 foreach($columns as $table=>$fields)foreach($fields as $name=>$type)if(!one($db,'SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?',[$table,$name]))$db->exec("ALTER TABLE $table ADD $name $type");
 $db->exec("CREATE TABLE IF NOT EXISTS checkbook_leaves (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, organization_id BIGINT UNSIGNED NOT NULL, bank_account_id BIGINT UNSIGNED NOT NULL, book_reference VARCHAR(100) NOT NULL, serial VARCHAR(40) NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'AVAILABLE', created_by BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_check_leaf_bank_serial(bank_account_id,serial)) ENGINE=InnoDB");
 foreach(['sets','lines','events'] as $part)$db->exec(file_get_contents(__DIR__.'/../../private/db/migrations/20261126_finance_allocation_'.$part.'.sql'));
 $db->exec(file_get_contents(__DIR__.'/../../private/db/migrations/20261126_finance_bank_sources.sql'));
 foreach(settingsTravelTimelineMigrationStatements() as $sql)$db->exec($sql);
 foreach(settingsTravelDvMigrationStatements() as $sql)$db->exec($sql);
 foreach(settingsPropertyLinkMigrationStatements() as $sql)$db->exec($sql);
 foreach([11,12] as $org){q($db,'INSERT INTO configuration_versions(organization_id,config_key,config_json,effective_from,review_note) VALUES (?,?,?,?,?)',[$org,'pr_requesting_units',json_encode(['units'=>['Synthetic QA Department']]),'2026-01-01','Synthetic fixture only']);q($db,'INSERT INTO funds(id,organization_id,fiscal_year,name,source_code) VALUES (?,?,?,?,?)',[$org,$org,2026,'Synthetic QA Fund','QA_ONLY']);}
 q($db,"INSERT INTO units(id,code,name) VALUES(900,'qa-piece','Synthetic piece')");
 foreach([[900,'SUPPLY'],[901,'SERVICE'],[902,'PPE'],[903,'SEMI_EXPENDABLE']] as [$id,$cat]){q($db,'INSERT INTO item_catalog(id,name,unit_id,category) VALUES (?,?,900,?)',[$id,'Synthetic QA '.$cat,$cat]);}
 foreach(['5029999099','1990101000'] as $code)q($db,'INSERT INTO uacs_accounts(code,account_name) VALUES (?,?)',[$code,'Synthetic QA classification — NOT an approved accounting policy']);
 foreach([900,901,902,903] as $id)q($db,"INSERT INTO item_account_mappings(item_id,uacs_code,effective_from) VALUES (?,'5029999099','2020-01-01')",[$id]);
 q($db,"INSERT INTO bank_accounts(id,organization_id,bank_name,account_label,masked_account) VALUES(900,11,'Synthetic QA Bank','Fictional test cash','TEST-ONLY')");
 q($db,"INSERT INTO suppliers(id,name,proprietor_name,business_classification,vat_status,address,tax_id) VALUES(900,'Synthetic QA Supplier','Synthetic Proprietor','CORPORATION','NON_VAT','Fictional test address','000-000-000-000')");
 foreach([11,12] as $org)$app->addFundEvent(['organization_id'=>$org,'fund_id'=>$org,'event_type'=>'ADJUSTMENT','amount'=>'100000.00','reference'=>'SYNTHETIC-QA-ONLY','reason'=>'Fictional allocation solely for isolated test; not financial authority']);
 $app->registerPhysicalCheckbook(['organization_id'=>11,'bank_account_id'=>900,'physically_verified_blank'=>true,'book_reference'=>'SYNTHETIC-QA-NOT-NEGOTIABLE','first_serial'=>'990001','last_serial'=>'990030']);
 return ['organizations'=>[11,12],'funds'=>[11,12],'items'=>[900,901,902,903],'bank'=>900];
});
function makePr(int $org,int $item,string $purpose,string $amount='1000.00'):array{global $app;return $app->createPR(['organization_id'=>$org,'fund_id'=>$org,'purpose'=>$purpose,'requesting_unit'=>'Synthetic QA Department','requestor_employee_id'=>$org===11?102:104,'document_date'=>'2026-12-01','method'=>$item===901?'DIRECT_DISBURSEMENT':'RFQ_CANVASS','lines'=>[['item_id'=>$item,'quantity'=>'2','unit_price'=>$amount]]]);}
$pr=step('direct PR draft',fn()=>makePr(11,901,'Synthetic utility lifecycle','500.00'));
$finalPr=step('direct PR finalized',fn()=>$app->finalizePR(['organization_id'=>11,'pr_id'=>$pr['id']]));
$dv=step('direct DV draft',fn()=>$app->createDV(['organization_id'=>11,'fund_id'=>11,'dv_type'=>'DIRECT','payee'=>'Synthetic QA Utility','bill_reference'=>'SYNTHETIC-BILL-ONLY','allocations'=>[['pr_id'=>$pr['id'],'amount'=>'1000.00']]]));
$download=step('verified fictional bank download',fn()=>$app->recordBankDownload(['organization_id'=>11,'fund_id'=>11,'bank_account_id'=>900,'amount'=>'100000.00','bank_credit_date'=>'2026-12-01','bank_credit_ref'=>'SYNTHETIC-QA-CREDIT','bank_advice_ref'=>'SYNTHETIC-QA-ADVICE','bank_evidence_ref'=>'SYNTHETIC-QA-EVIDENCE','particulars'=>'Fictional bank download for isolated QA only']));
step('duplicate source rejected',fn()=>rejectQa(fn()=>$app->createDV(['organization_id'=>11,'fund_id'=>11,'dv_type'=>'DIRECT','payee'=>'Synthetic duplicate','bill_reference'=>'QA','allocations'=>[['pr_id'=>$pr['id'],'amount'=>'1000.00']]]),'already'));
function finalizeQa(int $dvId,string $gross,string $basis='DV_PAYEE'):array{global $db,$app,$download;$leaf=one($db,"SELECT id,serial FROM checkbook_leaves WHERE bank_account_id=900 AND status='AVAILABLE' ORDER BY id LIMIT 1");return $app->finalizeDV(['organization_id'=>11,'dv_id'=>$dvId,'document_date'=>'2026-12-02','bank_account_id'=>900,'expected_leaf_id'=>(int)$leaf['id'],'check_number'=>$leaf['serial'],'confirmed_physical_leaf'=>true,'download_allocations'=>[['kind'=>'GROSS','accounting_line_index'=>1,'download_id'=>$download['id'],'cents'=>moneyCents($gross)]],'allocation_evidence'=>'SYNTHETIC-QA-SOURCE-ATTRIBUTION','bank_cash_verified'=>true,'payee_basis'=>$basis,'accounting'=>[['uacs_code'=>'5029999099','debit'=>$gross,'credit'=>'0'],['uacs_code'=>'1990101000','debit'=>'0','credit'=>$gross]]]);}
$finalDv=step('direct DV finalized with assigned physical check',fn()=>finalizeQa($dv['id'],'1000.00'));
$check=one($db,'SELECT * FROM checks WHERE dv_id=?',[$dv['id']]);
step('check issuance is not payment',function()use($db,$check){assertQa((int)one($db,"SELECT COUNT(*) n FROM fund_events WHERE reference_type='CHECK' AND reference_id=? AND event_type='DISBURSEMENT'",[$check['id']])['n']===0,'Issuance posted payment');});
foreach(['SIGNED','RELEASED','CLEARED'] as $status)step('direct check '.$status,fn()=>$app->updateCheck(['organization_id'=>11,'check_id'=>(int)$check['id'],'status'=>$status,'event_confirmed'=>true,'evidence_reference'=>'SYNTHETIC-TEST-'.$status]));
step('exactly one net payment',function()use($db,$check){$r=one($db,"SELECT COUNT(*) n,SUM(amount) total FROM fund_events WHERE reference_type='CHECK' AND reference_id=? AND event_type='DISBURSEMENT'",[$check['id']]);assertQa((int)$r['n']===1&&$r['total']==='1000.00','Payment ledger mismatch');});
$proc=step('procurement PR',fn()=>makePr(11,900,'Synthetic procurement lifecycle','250.00'));
step('procurement PR finalized',fn()=>$app->finalizePR(['organization_id'=>11,'pr_id'=>$proc['id']]));
$pl=one($db,'SELECT id FROM pr_lines WHERE pr_id=?',[$proc['id']]);
$rfq=step('RFQ issued',fn()=>$app->createRFQ(['organization_id'=>11,'pr_id'=>$proc['id'],'lines'=>[['pr_line_id'=>(int)$pl['id'],'quantity'=>'2']]]));
step('supplier quotation',fn()=>$app->createQuote(['organization_id'=>11,'rfq_id'=>$rfq['id'],'supplier_id'=>900,'evidence_note'=>'SYNTHETIC-QUOTE','lines'=>[['pr_line_id'=>(int)$pl['id'],'price'=>'250.00','compliant'=>true]]]));
$award=step('award recorded',fn()=>$app->createAward(['organization_id'=>11,'pr_id'=>$proc['id'],'rfq_id'=>$rfq['id'],'supplier_id'=>900,'determination_note'=>'Synthetic compliant procurement determination only']));
$po=step('PO issued',fn()=>$app->createPO(['organization_id'=>11,'award_id'=>$award['id'],'lines'=>[['pr_line_id'=>(int)$pl['id'],'quantity'=>'2','unit_price'=>'250.00']]]));
$pol=one($db,'SELECT id FROM po_lines WHERE po_id=?',[$po['id']]);
$iarInput=['organization_id'=>11,'po_id'=>$po['id'],'review_confirmed'=>true,'delivered_at'=>'2026-12-01','accepted_at'=>'2026-12-01','iar_date'=>'2026-12-01','invoice_no'=>'SYNTHETIC-INVOICE','invoice_date'=>'2026-12-01','lines'=>[['po_line_id'=>(int)$pol['id'],'delivered_qty'=>'1','accepted_qty'=>'1']]];
$iar=step('first partial IAR received',fn()=>$app->createIAR($iarInput));
$iar2=step('second partial IAR received',fn()=>$app->createIAR($iarInput));
step('over delivery rejected',fn()=>rejectQa(fn()=>$app->createIAR($iarInput),'exceed'));
$il=one($db,'SELECT id FROM iar_lines WHERE iar_id=?',[$iar['id']]);
$adv=step('documented employee advance',fn()=>$app->createAdvance(['organization_id'=>11,'iar_line_id'=>(int)$il['id'],'original_payer'=>'Synthetic Employee Claimant','source'=>'PERSONAL','amount'=>'250.00','paid_at'=>'2026-12-01','evidence_reference'=>'SYNTHETIC-PAID-RECEIPT']));
$reim=step('reimbursement DV draft',fn()=>$app->createDV(['organization_id'=>11,'fund_id'=>11,'dv_type'=>'REIMBURSEMENT','payee'=>'Synthetic Employee Claimant','allocations'=>[['advance_id'=>$adv['id'],'amount'=>'250.00']]]));
$reimFinal=step('reimbursement DV finalized',fn()=>finalizeQa($reim['id'],'250.00'));
$rc=one($db,'SELECT id FROM checks WHERE dv_id=?',[$reim['id']]);
foreach(['SIGNED','RELEASED','STOPPED'] as $status)step('reimbursement check '.$status,fn()=>$app->updateCheck(['organization_id'=>11,'check_id'=>(int)$rc['id'],'status'=>$status,'event_confirmed'=>true,'evidence_reference'=>'SYNTHETIC-'.$status]));
$replacement=step('stopped check replacement',function()use($db,$app,$rc){$leaf=one($db,"SELECT id,serial FROM checkbook_leaves WHERE bank_account_id=900 AND status='AVAILABLE' ORDER BY id LIMIT 1");return $app->replaceCheck(['organization_id'=>11,'old_check_id'=>(int)$rc['id'],'expected_leaf_id'=>(int)$leaf['id'],'check_number'=>$leaf['serial'],'confirmed_physical_leaf'=>true,'reason'=>'Synthetic authorized replacement test only']);});
foreach(['SIGNED','RELEASED','CLEARED'] as $status)step('replacement check '.$status,fn()=>$app->updateCheck(['organization_id'=>11,'check_id'=>$replacement['id'],'status'=>$status,'event_confirmed'=>true,'evidence_reference'=>'SYNTHETIC-'.$status]));
step('replacement does not duplicate payment',function()use($db,$rc,$replacement){$r=one($db,"SELECT SUM(amount) total FROM fund_events WHERE reference_type='CHECK' AND reference_id IN (?,?) AND event_type='DISBURSEMENT'",[$rc['id'],$replacement['id']]);assertQa($r['total']==='250.00','Replacement duplicated disbursement');});
require __DIR__.'/financial-extended.php';
echo json_encode(['status'=>'PASS','completed_steps'=>array_keys($state),'fixtures'=>$state],JSON_PRETTY_PRINT)."\n";
