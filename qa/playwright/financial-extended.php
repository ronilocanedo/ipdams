<?php
// Included only by the guarded disposable financial-lifecycle CLI runner.
if(!isset($statePath,$db,$app))throw new RuntimeException('Use guarded lifecycle runner');
step('synthetic tax policy and schema',function()use($db){
 foreach(['vat_scope'=>"VARCHAR(20) DEFAULT 'ANY'"] as $k=>$type)if(!one($db,"SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tax_atcs' AND column_name=?",[$k]))$db->exec("ALTER TABLE tax_atcs ADD $k $type");
 if(!one($db,"SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='dv_allocation_lines' AND column_name='accounting_uacs_code'"))$db->exec('ALTER TABLE dv_allocation_lines ADD accounting_uacs_code VARCHAR(32) NULL');
 foreach(['2040101000','1990102000'] as $code)q($db,'INSERT INTO uacs_accounts(code,account_name) VALUES (?,?)',[$code,'Fictional QA liability/credit classification only']);
 foreach([[11,'SCHOOL_IMPLEMENTATION_CLASS',['classification'=>'NON_IUS']],[10,'DIVISION_FUND_SOURCES',['sources'=>[['code'=>'QA_ONLY','name'=>'Synthetic QA Fund','active'=>true]]]],[10,'FWP_'.substr(hash('sha256','QA_ONLY|NON_IUS'),0,32),['source_code'=>'QA_ONLY','school_class'=>'NON_IUS','policy'=>'REMIT_TO_DIVISION','authority'=>'SYNTHETIC-ONLY','payment_credit_uacs'=>'1990102000','withholding_liability_uacs'=>'2040101000']]] as [$org,$key,$config])q($db,'INSERT INTO configuration_versions(organization_id,config_key,config_json,effective_from,review_note) VALUES (?,?,?,?,?)',[$org,$key,json_encode($config),'2026-01-01','Synthetic QA not approved accounting policy']);
 q($db,"UPDATE suppliers SET business_classification='CORPORATE',goods_profile_active=1 WHERE id=900");
 q($db,"INSERT INTO tax_atcs(code,description,tax_kind,supply_type,business_type,vat_scope,goods_applicable) VALUES('QA-EWT','Synthetic withholding test','EWT','GOODS','BOTH','ANY',1)");
 q($db,"INSERT INTO tax_rate_versions(atc_code,rate,starts,authority_reference) VALUES('QA-EWT','0.050000','2026-01-01','SYNTHETIC-ONLY')");
 q($db,"INSERT INTO supplier_atcs(supplier_id,atc_code,profile_type) VALUES(900,'QA-EWT','GOODS')");
});
function procurementQa(string $prefix,int $item=900):array{global $db,$app;
 $p=step($prefix.' PR',fn()=>makePr(11,$item,'Synthetic '.$prefix,'250.00'));
 step($prefix.' PR numbered',fn()=>$app->finalizePR(['organization_id'=>11,'pr_id'=>$p['id']]));
 $pl=one($db,'SELECT id FROM pr_lines WHERE pr_id=?',[$p['id']]);
 $r=step($prefix.' RFQ',fn()=>$app->createRFQ(['organization_id'=>11,'pr_id'=>$p['id'],'lines'=>[['pr_line_id'=>(int)$pl['id'],'quantity'=>'2']]]));
 step($prefix.' quote',fn()=>$app->createQuote(['organization_id'=>11,'rfq_id'=>$r['id'],'supplier_id'=>900,'lines'=>[['pr_line_id'=>(int)$pl['id'],'price'=>'250.00','compliant'=>true]]]));
 $a=step($prefix.' award',fn()=>$app->createAward(['organization_id'=>11,'pr_id'=>$p['id'],'rfq_id'=>$r['id'],'supplier_id'=>900,'determination_note'=>'Synthetic compliant award for QA']));
 $p=step($prefix.' PO',fn()=>$app->createPO(['organization_id'=>11,'award_id'=>$a['id'],'lines'=>[['pr_line_id'=>(int)$pl['id'],'quantity'=>'2','unit_price'=>'250.00']]]));
 $pl=one($db,'SELECT id FROM po_lines WHERE po_id=?',[$p['id']]);
 step($prefix.' IAR',fn()=>$app->createIAR(['organization_id'=>11,'po_id'=>$p['id'],'review_confirmed'=>true,'delivered_at'=>'2026-12-01','accepted_at'=>'2026-12-01','iar_date'=>'2026-12-01','invoice_no'=>'SYNTHETIC-'.$prefix,'invoice_date'=>'2026-12-01','lines'=>[['po_line_id'=>(int)$pl['id'],'delivered_qty'=>'2','accepted_qty'=>'2']]]));
 return $p;
}
$taxPo=procurementQa('taxable procurement');
$taxDv=step('regular taxable DV',fn()=>$app->createDV(['organization_id'=>11,'dv_type'=>'REGULAR','po_id'=>$taxPo['id'],'tax_profile'=>'GOODS','expected_vat_version'=>0]));
step('tax arithmetic exact',function()use($taxDv){assertQa($taxDv['gross']==='500.00'&&$taxDv['net']==='475.00','Wrong withholding/net');});
function finalizeTaxQa(int $dvId):array{global $db,$app,$download;
 $leaf=one($db,"SELECT id,serial FROM checkbook_leaves WHERE bank_account_id=900 AND status='AVAILABLE' ORDER BY id LIMIT 1");
 $tax=one($db,'SELECT id,amount FROM withholding_components WHERE dv_id=?',[$dvId]);
 return $app->finalizeDV(['organization_id'=>11,'dv_id'=>$dvId,'document_date'=>'2026-12-02','bank_account_id'=>900,'expected_leaf_id'=>(int)$leaf['id'],'check_number'=>$leaf['serial'],'confirmed_physical_leaf'=>true,'bank_cash_verified'=>true,'payee_basis'=>'BUSINESS','allocation_evidence'=>'SYNTHETIC-TAX-SOURCE','download_allocations'=>[['kind'=>'GROSS','uacs_code'=>'5029999099','download_id'=>$download['id'],'cents'=>50000],['kind'=>'TAX','source_id'=>(int)$tax['id'],'download_id'=>$download['id'],'cents'=>2500]]]);
}
step('regular taxable DV finalized',fn()=>finalizeTaxQa($taxDv['id']));
$taxCheck=one($db,'SELECT id FROM checks WHERE dv_id=?',[$taxDv['id']]);
foreach(['SIGNED','RELEASED','CLEARED'] as $status)step('taxable check '.$status,fn()=>$app->updateCheck(['organization_id'=>11,'check_id'=>(int)$taxCheck['id'],'status'=>$status,'event_confirmed'=>true,'evidence_reference'=>'SYNTHETIC-'.$status]));
$ris=step('RIS draft from procurement',fn()=>$app->createRIS(['organization_id'=>11,'source_mode'=>'PR','pr_id'=>$proc['id']]));
$rl=one($db,'SELECT id FROM ris_lines WHERE ris_id=?',[$ris['id']]);$lot=one($db,'SELECT id FROM inventory_lots WHERE iar_line_id=?',[$il['id']]);
step('RIS issue consumes stock once',fn()=>$app->issueRIS(['organization_id'=>11,'ris_id'=>$ris['id'],'lines'=>[['ris_line_id'=>(int)$rl['id'],'lot_id'=>(int)$lot['id'],'issued_qty'=>'1']]]));
step('duplicate RIS issue rejected',fn()=>rejectQa(fn()=>$app->issueRIS(['organization_id'=>11,'ris_id'=>$ris['id'],'lines'=>[['ris_line_id'=>(int)$rl['id'],'lot_id'=>(int)$lot['id'],'issued_qty'=>'1']]]),'draft'));
step('synthetic remittance prerequisites',function()use($db){
 $db->exec(settingsTaxTransferOptionalBankDdl());
 foreach(['2040101000','1990101000'] as $code)assertQa(one($db,'SELECT code FROM uacs_accounts WHERE code=?',[$code])!==null,'Missing QA accounting');
 q($db,'INSERT INTO configuration_versions(organization_id,config_key,config_json,effective_from,review_note) VALUES (10,?,?,?,?)',['TAX_PAYEE_'.substr(hash('sha256','QA_ONLY'),0,32),json_encode(['source_code'=>'QA_ONLY','payee'=>'Synthetic Division Treasurer']),'2026-01-01','Fictional QA payee only']);
});
$tax=one($db,'SELECT id FROM withholding_components WHERE dv_id=?',[$taxDv['id']]);
$transfer=step('tax transfer DV from original component',fn()=>$app->createTaxTransferDV(['organization_id'=>11,'fund_id'=>11,'component_ids'=>[(int)$tax['id']]]));
$td=one($db,'SELECT * FROM school_tax_transfers WHERE id=?',[$transfer['transfer_id']??$transfer['id']]);
step('synthetic remittance workpaper account',function()use($db){q($db,"INSERT INTO uacs_accounts(code,account_name) VALUES('2020101000','Due to BIR test account; synthetic only')");});
step('tax transfer finalized without new allocation',fn()=>finalizeQa((int)$td['dv_id'],'25.00'));
$tc=one($db,'SELECT id FROM checks WHERE dv_id=?',[$td['dv_id']]);
foreach(['SIGNED','RELEASED'] as $status)step('tax transfer check '.$status,fn()=>$app->updateCheck(['organization_id'=>11,'check_id'=>(int)$tc['id'],'status'=>$status,'event_confirmed'=>true,'evidence_reference'=>'SYNTHETIC-'.$status]));
$receive=['organization_id'=>10,'transfer_id'=>(int)$td['id'],'receipt_reference'=>'SYNTHETIC-DIVISION-RECEIPT','received_at'=>date('Y-m-d'),'received_amount'=>'25.00'];
step('Division acknowledges exact remittance',fn()=>$app->receiveTaxTransfer($receive));
step('duplicate Division receipt rejected',fn()=>rejectQa(fn()=>$app->receiveTaxTransfer($receive),'Only a released'));
step('Division JEV reconciliation',fn()=>$app->reconcileTaxTransfer(['organization_id'=>10,'transfer_id'=>(int)$td['id'],'jev_reference'=>'SYNTHETIC-JEV-ONLY','accounting_authority'=>'SYNTHETIC-ACCOUNTING-TEST']));
require_once __DIR__.'/../../private/app/TravelWorkflow.php';
$travel=new TravelWorkflow($db,['id'=>1,'role'=>'SUPER_ADMIN']);
step('synthetic travel and property report prerequisites',function()use($db){
 // Preserve the deliberately unresolved historical fixture; append a new valid test version.
 $roles=[];foreach(['budget_officer','division_accountant','asds','sds'] as $r)$roles[$r]=['employee_id'=>105,'full_name'=>'Synthetic Division Official','designation'=>'Synthetic QA officer'];
 q($db,'INSERT INTO configuration_versions(organization_id,config_key,config_json,effective_from,review_note) VALUES (10,?,?,?,?)',['travel_activity_request_signatories',json_encode(['roles'=>$roles,'region_heading'=>'SYNTHETIC QA REGION','salutation'=>'Sir/Madam:']),'2026-01-01','Synthetic report fixture only']);
 foreach(['registration_batch_key'=>'VARCHAR(64) NULL','property_profile'=>'LONGTEXT NULL'] as $k=>$type)if(!one($db,"SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='assets' AND column_name=?",[$k]))$db->exec("ALTER TABLE assets ADD $k $type");
});
function travelTx(callable $fn):array{global $db;$db->beginTransaction();try{$v=$fn();$db->commit();return $v;}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}}
$ar=step('travel Activity Request',fn()=>travelTx(fn()=>$travel->createRequest(['organization_id'=>11,'employee_id'=>102,'fund_id'=>11,'request_date'=>'2026-12-01','travel_from'=>'2026-12-02','travel_to'=>'2026-12-02','activity_title'=>'Synthetic QA travel','purpose'=>'Synthetic training and print test','destination'=>'Fictional QA training site','itinerary_reference'=>'SYNTHETIC-ITINERARY'])));
$ta=step('travel Authority from paper review',fn()=>travelTx(fn()=>$travel->createAuthority(['organization_id'=>11,'request_id'=>$ar['id'],'authority_date'=>'2026-12-01','paper_approval_confirmed'=>true,'approval_reference'=>'SYNTHETIC-PAPER-APPROVAL'])));
step('duplicate Travel Authority rejected',fn()=>rejectQa(fn()=>travelTx(fn()=>$travel->createAuthority(['organization_id'=>11,'request_id'=>$ar['id'],'authority_date'=>'2026-12-01','paper_approval_confirmed'=>true,'approval_reference'=>'SYNTHETIC-DUPLICATE'])),'already'));
$books=step('textbook opening',fn()=>$app->textbookOpening(['organization_id'=>11,'title'=>'Synthetic QA Textbook','batch'=>'SYNTHETIC-BATCH','quantity'=>10]));
step('textbook distribution',fn()=>$app->textbookMove(['organization_id'=>11,'batch_id'=>$books['batch_id'],'event_type'=>'DISTRIBUTION','quantity'=>3,'reference'=>'SYNTHETIC-CLASS']));
step('textbook excess distribution rejected',fn()=>rejectQa(fn()=>$app->textbookMove(['organization_id'=>11,'batch_id'=>$books['batch_id'],'event_type'=>'DISTRIBUTION','quantity'=>8,'reference'=>'SYNTHETIC-EXCESS']),'Insufficient'));
step('textbook return',fn()=>$app->textbookMove(['organization_id'=>11,'batch_id'=>$books['batch_id'],'event_type'=>'RETURN','quantity'=>1,'reference'=>'SYNTHETIC-RETURN']));
step('synthetic six-digit property numbering code',function()use($db){q($db,"UPDATE organizations SET code='990011' WHERE id=11");});
foreach([['ICS',903],['PAR',902]] as [$type,$item]){
 $propPo=procurementQa($type.' property',$item);
 $asset=one($db,'SELECT a.id FROM assets a JOIN iar_lines l ON l.id=a.iar_line_id JOIN iars i ON i.id=l.iar_id WHERE i.po_id=? ORDER BY a.id LIMIT 1',[$propPo['id']]);
 step($type.' physical property verified',function()use($app,$asset){$preview=$app->propertyRegistrationDetail(['organization_id'=>11,'asset_id'=>(int)$asset['id']]);return $app->correctPropertyRegistration(['organization_id'=>11,'asset_id'=>(int)$asset['id'],'mode'=>'UNIT','expected_asset_ids'=>[(int)$asset['id']],'expected_versions'=>array_values(array_filter($preview['versions'],fn($v)=>(int)$v['id']===(int)$asset['id'])),'confirm_registration'=>true,'unit'=>['location'=>'Synthetic QA room','condition_note'=>'Serviceable'],'shared'=>[],'reason'=>'Synthetic physical review only']);});
 step($type.' issued',fn()=>$app->issueAccountability(['organization_id'=>11,'asset_id'=>(int)$asset['id'],'doc_type'=>$type,'custodian_employee_id'=>102]));
}
require __DIR__.'/financial-claims.php';
